<?php

declare(strict_types=1);

namespace Tests\Integration;

/**
 * Testa a Fase 3 da comunidade: o catálogo de cidades (seed) e o caminho de
 * dados das páginas públicas por cidade (agregação anônima rodada no centro
 * da cidade, dentro do raio dela).
 */
final class ComunidadeFase3IntegrationTest extends DatabaseTestCase
{
    /** Cria um reportante opt-in com posto geolocalizado no ponto/nome e um abastecimento ao preço dado. */
    private function reportar(float $lat, float $lng, string $nome, float $preco): void
    {
        $uid = $this->criarUsuario();
        definirParticipacaoComunidade($this->pdo, $uid, true);
        $vid = $this->criarVeiculo($uid);
        $posto = criarPosto($this->pdo, $uid, $nome, null);
        geolocalizarPosto($this->pdo, $uid, (int) $posto['id'], $lat, $lng);

        $litros = 40.0;
        $stmt = $this->pdo->prepare(
            'INSERT INTO registros (veiculo_id, data, km_atual, tipo_registro, combustivel, posto_id, litros, valor_pago)
             VALUES (:v, CURDATE(), :km, "Abastecimento", "Gasolina Comum", :p, :l, :val)'
        );
        $stmt->execute([':v' => $vid, ':km' => mt_rand(1000, 999999), ':p' => (int) $posto['id'], ':l' => $litros, ':val' => round($preco * $litros, 2)]);
        registrarPrecoComunidadePorRegistro($this->pdo, $uid, (int) $this->pdo->lastInsertId());
    }

    public function testBuscarCidadePorSlugConhecida(): void
    {
        $cidade = buscarCidadePorSlug($this->pdo, 'sao-paulo-sp');
        $this->assertNotNull($cidade);
        $this->assertSame('São Paulo', $cidade['nome']);
        $this->assertSame('SP', $cidade['uf']);
    }

    public function testBuscarCidadePorSlugInexistenteDevolveNull(): void
    {
        $this->assertNull(buscarCidadePorSlug($this->pdo, 'cidade-que-nao-existe-zz'));
    }

    public function testListarCidadesTrazOSeed(): void
    {
        $cidades = listarCidades($this->pdo);
        $this->assertGreaterThanOrEqual(20, count($cidades));
        // Ordenado por nome e com os campos usados no diretório público.
        $this->assertArrayHasKey('slug', $cidades[0]);
        $this->assertArrayHasKey('nome', $cidades[0]);
        $this->assertArrayHasKey('uf', $cidades[0]);
    }

    public function testAgregacaoNoCentroDaCidade(): void
    {
        $sp = buscarCidadePorSlug($this->pdo, 'sao-paulo-sp');
        $lat = (float) $sp['lat'];
        $lng = (float) $sp['lng'];

        // 3 contas distintas reportam o mesmo posto perto do centro de SP.
        $this->reportar($lat, $lng, 'Posto Centro', 5.79);
        $this->reportar($lat + 0.0001, $lng, 'Posto Centro', 6.09);
        $this->reportar($lat - 0.0001, $lng, 'Posto Centro', 5.89);

        $postos = precosComunidadeProximos($this->pdo, $lat, $lng, null, (float) $sp['raio_km'], 60);
        $this->assertCount(1, $postos);
        $this->assertSame(5.89, $postos[0]['combustiveis'][0]['preco_mediano']);
        $this->assertSame(3, $postos[0]['combustiveis'][0]['reportantes']);
    }

    public function testCidadeSemDadosVemVazia(): void
    {
        // Manaus, sem nenhum reporte -> lista vazia (a página mostra o CTA).
        $manaus = buscarCidadePorSlug($this->pdo, 'manaus-am');
        $postos = precosComunidadeProximos($this->pdo, (float) $manaus['lat'], (float) $manaus['lng'], null, (float) $manaus['raio_km'], 60);
        $this->assertSame([], $postos);
    }
}
