<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTime;

/**
 * Testa, contra um MySQL real, o núcleo da comunidade de preços: a
 * canonicalização de estabelecimento (dedup por proximidade + nome), o
 * gating do hook de reporte (opt-in, posto geolocalizado, idempotência,
 * guarda de sanidade), o k-anonimato + mediana da agregação, o backfill ao
 * geolocalizar e a revogação ao sair da comunidade.
 */
final class ComunidadePrecosIntegrationTest extends DatabaseTestCase
{
    private const LAT = -23.550000;
    private const LNG = -46.600000;

    /** Insere um abastecimento vinculado a um posto e devolve o registro_id. */
    private function abastecer(
        int $veiculoId,
        int $postoId,
        float $litros,
        float $valor,
        string $combustivel = 'Gasolina Comum',
        ?string $data = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO registros (veiculo_id, data, km_atual, tipo_registro, combustivel, posto_id, litros, valor_pago)
             VALUES (:v, :d, :km, :t, :c, :p, :l, :val)'
        );
        $stmt->execute([
            ':v'   => $veiculoId,
            ':d'   => $data ?? (new DateTime())->format('Y-m-d'),
            ':km'  => mt_rand(1000, 999999),
            ':t'   => 'Abastecimento',
            ':c'   => $combustivel,
            ':p'   => $postoId,
            ':l'   => $litros,
            ':val' => $valor,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Cria um "reportante" completo: conta opt-in + veículo + posto
     * geolocalizado no ponto/nome dados + um abastecimento ao preço indicado,
     * já registrado na comunidade. Devolve ids úteis.
     */
    private function reportar(
        float $lat,
        float $lng,
        string $nome,
        float $preco,
        string $combustivel = 'Gasolina Comum',
        float $litros = 40.0,
        ?string $data = null
    ): array {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, $nome, null);
        $geo = geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], $lat, $lng);
        $rid = $this->abastecer($vid, (int) $posto['id'], $litros, round($preco * $litros, 2), $combustivel, $data);
        registrarPrecoComunidadePorRegistro($this->pdo, $uid, $rid);

        return ['usuario' => $uid, 'veiculo' => $vid, 'posto' => (int) $posto['id'], 'estabelecimento' => $geo['estabelecimento_id'], 'registro' => $rid];
    }

    private function contarPrecos(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM precos_comunidade')->fetchColumn();
    }

    // --- Canonicalização de estabelecimento -------------------------------

    public function testPostosProximosComMesmoNomeFundemNoMesmoEstabelecimento(): void
    {
        $a = $this->reportar(self::LAT, self::LNG, 'Posto Shell Centro', 5.89);
        // ~11 m ao norte, mesmo nome (com acento/caixa diferentes) -> mesmo estabelecimento.
        $b = $this->reportar(self::LAT + 0.0001, self::LNG, 'POSTO SHELL CENTRO', 5.79);

        $this->assertSame($a['estabelecimento'], $b['estabelecimento']);
    }

    public function testPostoDistanteCriaOutroEstabelecimento(): void
    {
        $a = $this->reportar(self::LAT, self::LNG, 'Posto Shell Centro', 5.89);
        // ~1,1 km ao sul, mesmo nome -> estabelecimento diferente.
        $b = $this->reportar(self::LAT - 0.01, self::LNG, 'Posto Shell Centro', 5.79);

        $this->assertNotSame($a['estabelecimento'], $b['estabelecimento']);
    }

    public function testNomeDiferenteNoMesmoPontoCriaOutroEstabelecimento(): void
    {
        $a = $this->reportar(self::LAT, self::LNG, 'Posto Shell', 5.89);
        $b = $this->reportar(self::LAT, self::LNG, 'Posto Ipiranga', 5.79);

        $this->assertNotSame($a['estabelecimento'], $b['estabelecimento']);
    }

    // --- Gating do hook de reporte ----------------------------------------

    public function testContaSemOptInNaoReporta(): void
    {
        $uid = $this->criarUsuario(); // sem definirParticipacaoComunidade -> fora
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, 'Posto X', null);
        geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], self::LAT, self::LNG);
        $rid = $this->abastecer($vid, (int) $posto['id'], 40.0, 235.60);

        registrarPrecoComunidadePorRegistro($this->pdo, $uid, $rid);

        $this->assertSame(0, $this->contarPrecos());
    }

    public function testPostoNaoGeolocalizadoNaoReporta(): void
    {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, 'Posto X', null); // sem geolocalizar
        $rid = $this->abastecer($vid, (int) $posto['id'], 40.0, 235.60);

        registrarPrecoComunidadePorRegistro($this->pdo, $uid, $rid);

        $this->assertSame(0, $this->contarPrecos());
    }

    public function testReporteEIdempotentePorRegistro(): void
    {
        $r = $this->reportar(self::LAT, self::LNG, 'Posto X', 5.89);
        // Chamar de novo (ex.: replay da fila offline) não duplica.
        registrarPrecoComunidadePorRegistro($this->pdo, $r['usuario'], $r['registro']);

        $this->assertSame(1, $this->contarPrecos());
    }

    public function testPrecoForaDaFaixaDeSanidadeNaoEntra(): void
    {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, 'Posto X', null);
        geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], self::LAT, self::LNG);
        // Preço absurdo: R$ 50/L (acima de COMUNIDADE_PRECO_MAX).
        $rid = $this->abastecer($vid, (int) $posto['id'], 40.0, 2000.00);

        registrarPrecoComunidadePorRegistro($this->pdo, $uid, $rid);

        $this->assertSame(0, $this->contarPrecos());
    }

    // --- k-anonimato + mediana na agregação -------------------------------

    public function testKAnonimatoEscondePostoComPoucosReportantes(): void
    {
        // Dois reportantes distintos no mesmo posto — abaixo do mínimo (3).
        $this->reportar(self::LAT, self::LNG, 'Posto Shell', 5.89);
        $this->reportar(self::LAT + 0.0001, self::LNG, 'Posto Shell', 5.79);

        $lista = precosComunidadeProximos($this->pdo, self::LAT, self::LNG);
        $this->assertSame([], $lista);
    }

    public function testAgregadoApareceComMedianaAoAtingirOMinimo(): void
    {
        $this->reportar(self::LAT, self::LNG, 'Posto Shell', 5.79);
        $this->reportar(self::LAT + 0.0001, self::LNG, 'Posto Shell', 6.09);
        $this->reportar(self::LAT - 0.0001, self::LNG, 'Posto Shell', 5.89);

        $lista = precosComunidadeProximos($this->pdo, self::LAT, self::LNG);
        $this->assertCount(1, $lista);
        $this->assertSame('Posto Shell', $lista[0]['nome']);

        $gasolina = $lista[0]['combustiveis'][0];
        $this->assertSame('Gasolina Comum', $gasolina['combustivel']);
        $this->assertSame(3, $gasolina['reportantes']);
        // Mediana de [5.79, 5.89, 6.09] = 5.89.
        $this->assertSame(5.89, $gasolina['preco_mediano']);
    }

    public function testPostoForaDoRaioNaoAparece(): void
    {
        // 3 reportantes válidos, mas a ~110 km da consulta.
        $longe = -22.55;
        $this->reportar($longe, self::LNG, 'Posto Longe', 5.79);
        $this->reportar($longe + 0.0001, self::LNG, 'Posto Longe', 5.89);
        $this->reportar($longe - 0.0001, self::LNG, 'Posto Longe', 5.99);

        $lista = precosComunidadeProximos($this->pdo, self::LAT, self::LNG);
        $this->assertSame([], $lista);
    }

    public function testFiltroPorCombustivelSoRetornaOSolicitado(): void
    {
        // 3 em Etanol, 3 em Gasolina, no mesmo ponto/nome.
        foreach ([5.79, 5.89, 5.99] as $i => $p) {
            $this->reportar(self::LAT + $i * 0.0001, self::LNG, 'Posto Multi', $p, 'Etanol');
        }
        foreach ([6.79, 6.89, 6.99] as $i => $p) {
            $this->reportar(self::LAT + $i * 0.0001, self::LNG, 'Posto Multi', $p, 'Gasolina Comum');
        }

        $etanol = precosComunidadeProximos($this->pdo, self::LAT, self::LNG, 'Etanol');
        $this->assertCount(1, $etanol);
        $this->assertCount(1, $etanol[0]['combustiveis']);
        $this->assertSame('Etanol', $etanol[0]['combustiveis'][0]['combustivel']);
        $this->assertSame(5.89, $etanol[0]['combustiveis'][0]['preco_mediano']);
    }

    // --- Backfill ao geolocalizar -----------------------------------------

    public function testGeolocalizarFazBackfillDosAbastecimentosRecentes(): void
    {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, 'Posto Backfill', null);

        // 2 abastecimentos recentes + 1 antigo (fora da janela de 45 dias).
        $this->abastecer($vid, (int) $posto['id'], 40.0, 235.60, 'Gasolina Comum', (new DateTime('-2 days'))->format('Y-m-d'));
        $this->abastecer($vid, (int) $posto['id'], 40.0, 231.60, 'Gasolina Comum', (new DateTime('-10 days'))->format('Y-m-d'));
        $this->abastecer($vid, (int) $posto['id'], 40.0, 243.60, 'Gasolina Comum', (new DateTime('-60 days'))->format('Y-m-d'));

        // Antes de geolocalizar, nada é reportado (posto sem estabelecimento).
        $this->assertSame(0, $this->contarPrecos());

        geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], self::LAT, self::LNG);

        // Só os 2 recentes entram; o de 60 dias fica de fora.
        $this->assertSame(2, $this->contarPrecos());
    }

    // --- Revogação --------------------------------------------------------

    public function testSairDaComunidadeApagaOsReportes(): void
    {
        $r = $this->reportar(self::LAT, self::LNG, 'Posto X', 5.89);
        $this->assertSame(1, $this->contarPrecos());

        definirParticipacaoComunidade($this->pdo, $r['usuario'], false);

        $this->assertSame(0, $this->contarPrecos());
        $this->assertFalse(usuarioParticipaComunidade($this->pdo, $r['usuario']));
    }
}
