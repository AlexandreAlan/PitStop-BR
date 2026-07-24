<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTime;

/**
 * Testa a Fase 2 da comunidade de preços: confirmação de preço em 1 toque
 * (gating por opt-in, sanidade, rate-limit, dedup diário), backfill ao entrar
 * na comunidade e o selo de gamificação "Colaborador da Comunidade".
 */
final class ComunidadeFase2IntegrationTest extends DatabaseTestCase
{
    private const LAT = -23.550000;
    private const LNG = -46.600000;

    /** Conta opt-in com um posto geolocalizado; devolve ids úteis. */
    private function usuarioComEstab(float $lat, float $lng, string $nome): array
    {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $posto = criarPosto($this->pdo, $uid, $nome, null);
        $geo = geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], $lat, $lng);
        return ['usuario' => $uid, 'posto' => (int) $posto['id'], 'estab' => (int) $geo['estabelecimento_id']];
    }

    private function contarPrecos(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM precos_comunidade')->fetchColumn();
    }

    private function abastecerNoPosto(int $veiculoId, int $postoId, float $litros, float $valor, ?string $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO registros (veiculo_id, data, km_atual, tipo_registro, combustivel, posto_id, litros, valor_pago)
             VALUES (:v, :d, :km, "Abastecimento", "Gasolina Comum", :p, :l, :val)'
        );
        $stmt->execute([
            ':v' => $veiculoId, ':d' => $data ?? (new DateTime())->format('Y-m-d'),
            ':km' => mt_rand(1000, 999999), ':p' => $postoId, ':l' => $litros, ':val' => $valor,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // --- confirmarPrecoComunidade ----------------------------------------

    public function testConfirmarExigeOptIn(): void
    {
        // Cria um estabelecimento via um usuário opt-in, mas confirma com OUTRO
        // usuário que está fora da comunidade.
        $dono = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');
        $fora = $this->criarUsuario();

        $r = confirmarPrecoComunidade($this->pdo, $fora, $dono['estab'], 'Gasolina Comum', 5.89);

        $this->assertFalse($r['ok']);
    }

    public function testConfirmarRejeitaPrecoForaDaFaixa(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');
        $r = confirmarPrecoComunidade($this->pdo, $u['usuario'], $u['estab'], 'Gasolina Comum', 99.0);
        $this->assertFalse($r['ok']);
        $this->assertSame(0, $this->contarPrecos());
    }

    public function testConfirmarRejeitaEstabelecimentoInexistente(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');
        $r = confirmarPrecoComunidade($this->pdo, $u['usuario'], 999999, 'Gasolina Comum', 5.89);
        $this->assertFalse($r['ok']);
    }

    public function testConfirmarInsereComOrigemConfirmacao(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');

        $r = confirmarPrecoComunidade($this->pdo, $u['usuario'], $u['estab'], 'Etanol', 4.19);
        $this->assertTrue($r['ok']);

        $linha = $this->pdo->query('SELECT origem, registro_id, preco, combustivel FROM precos_comunidade')->fetch();
        $this->assertSame('confirmacao', $linha['origem']);
        $this->assertNull($linha['registro_id']);
        $this->assertSame('Etanol', $linha['combustivel']);
        $this->assertSame('4.190', $linha['preco']);
    }

    public function testConfirmarDeduplicaNoMesmoDia(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');

        confirmarPrecoComunidade($this->pdo, $u['usuario'], $u['estab'], 'Gasolina Comum', 5.79);
        confirmarPrecoComunidade($this->pdo, $u['usuario'], $u['estab'], 'Gasolina Comum', 5.99);

        // Uma confirmação por conta/posto/combustível/dia — a mais recente vence.
        $this->assertSame(1, $this->contarPrecos());
        $preco = $this->pdo->query('SELECT preco FROM precos_comunidade')->fetchColumn();
        $this->assertSame('5.990', $preco);
    }

    public function testConfirmacaoEntraNaAgregacaoComKAnonimato(): void
    {
        // 3 contas distintas confirmam o MESMO posto (mesmo ponto/nome -> mesmo
        // estabelecimento canônico), atingindo o mínimo de reportantes.
        $a = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto Shell');
        $b = $this->usuarioComEstab(self::LAT + 0.0001, self::LNG, 'Posto Shell');
        $c = $this->usuarioComEstab(self::LAT - 0.0001, self::LNG, 'Posto Shell');
        $this->assertSame($a['estab'], $b['estab']);
        $this->assertSame($a['estab'], $c['estab']);

        confirmarPrecoComunidade($this->pdo, $a['usuario'], $a['estab'], 'Gasolina Comum', 5.79);
        confirmarPrecoComunidade($this->pdo, $b['usuario'], $b['estab'], 'Gasolina Comum', 6.09);
        confirmarPrecoComunidade($this->pdo, $c['usuario'], $c['estab'], 'Gasolina Comum', 5.89);

        $lista = precosComunidadeProximos($this->pdo, self::LAT, self::LNG);
        $this->assertCount(1, $lista);
        $this->assertSame(3, $lista[0]['combustiveis'][0]['reportantes']);
        $this->assertSame(5.89, $lista[0]['combustiveis'][0]['preco_mediano']);
    }

    public function testRateLimitBloqueiaExcessoDeConfirmacoes(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');

        // Semeia o teto de confirmações na última hora, direto por SQL.
        $seed = $this->pdo->prepare(
            "INSERT INTO precos_comunidade (estabelecimento_id, usuario_id, combustivel, preco, origem, reportado_em, criado_em)
             VALUES (:e, :u, 'Diesel', 5.5, 'confirmacao', CURDATE(), NOW())"
        );
        for ($i = 0; $i < COMUNIDADE_CONFIRMACAO_MAX_HORA; $i++) {
            $seed->execute([':e' => $u['estab'], ':u' => $u['usuario']]);
        }

        $r = confirmarPrecoComunidade($this->pdo, $u['usuario'], $u['estab'], 'Gasolina Comum', 5.89);
        $this->assertFalse($r['ok']);
    }

    // --- Backfill ao entrar na comunidade ---------------------------------

    public function testBackfillAoEntrarNaComunidade(): void
    {
        // Usuário geolocaliza o posto ANTES de entrar na comunidade.
        $uid = $this->criarUsuario();
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, 'Posto Backfill', null);
        geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], self::LAT, self::LNG);

        $this->abastecerNoPosto($vid, (int) $posto['id'], 40.0, 235.60, (new DateTime('-3 days'))->format('Y-m-d'));
        $this->abastecerNoPosto($vid, (int) $posto['id'], 40.0, 231.60, (new DateTime('-10 days'))->format('Y-m-d'));
        $this->abastecerNoPosto($vid, (int) $posto['id'], 40.0, 243.60, (new DateTime('-60 days'))->format('Y-m-d'));

        // Fora da comunidade: nada reportado.
        $this->assertSame(0, $this->contarPrecos());

        // Ao entrar, backfill dos 2 recentes (o de 60 dias fica de fora).
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $this->assertSame(2, $this->contarPrecos());

        $origens = $this->pdo->query("SELECT DISTINCT origem FROM precos_comunidade")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['abastecimento'], $origens);
    }

    // --- Selo de gamificação ----------------------------------------------

    public function testSeloColaboradorAcendeAos5(): void
    {
        $u = $this->usuarioComEstab(self::LAT, self::LNG, 'Posto X');

        $insere = $this->pdo->prepare(
            "INSERT INTO precos_comunidade (estabelecimento_id, usuario_id, combustivel, preco, origem, reportado_em)
             VALUES (:e, :u, 'Gasolina Comum', 5.8, 'confirmacao', DATE_SUB(CURDATE(), INTERVAL :i DAY))"
        );
        for ($i = 0; $i < 4; $i++) {
            $insere->execute([':e' => $u['estab'], ':u' => $u['usuario'], ':i' => $i]);
        }
        $this->assertSame(4, contarContribuicoesComunidade($this->pdo, $u['usuario']));

        $badges = calcularConquistas($this->pdo, $u['usuario'])['badges'];
        $selo = $this->acharBadge($badges, 'colaborador_comunidade');
        $this->assertFalse($selo['conquistada'], 'com 4 contribuições o selo ainda não acende');

        $insere->execute([':e' => $u['estab'], ':u' => $u['usuario'], ':i' => 4]); // 5ª
        $badges = calcularConquistas($this->pdo, $u['usuario'])['badges'];
        $selo = $this->acharBadge($badges, 'colaborador_comunidade');
        $this->assertTrue($selo['conquistada'], 'com 5 contribuições o selo acende');
    }

    private function acharBadge(array $badges, string $codigo): array
    {
        foreach ($badges as $b) {
            if ($b['codigo'] === $codigo) {
                return $b;
            }
        }
        $this->fail("badge {$codigo} não encontrado");
    }
}
