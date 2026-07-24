<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTime;

/**
 * Testa a previsão de manutenção (preverManutencao): ritmo de uso (km/mês) a
 * partir dos registros recentes, previsão de data dos lembretes por km no
 * ritmo atual, marcação de vencido e gasto de manutenção dos últimos 12 meses.
 */
final class ManutencaoIntegrationTest extends DatabaseTestCase
{
    private function inserirLembreteKm(int $veiculoId, string $descricao, int $kmAlvo): void
    {
        $this->pdo->prepare(
            "INSERT INTO lembretes (veiculo_id, descricao, tipo_alvo, km_alvo) VALUES (:v, :d, 'KM', :k)"
        )->execute([':v' => $veiculoId, ':d' => $descricao, ':k' => $kmAlvo]);
    }

    public function testSemAcessoRetornaFalse(): void
    {
        $dono = $this->criarUsuario();
        $vid = $this->criarVeiculo($dono);
        $outro = $this->criarUsuario();

        $this->assertFalse(preverManutencao($this->pdo, $outro, $vid)['acesso']);
    }

    public function testRitmoEPrevisaoDeData(): void
    {
        $uid = $this->criarUsuario();
        $vid = $this->criarVeiculo($uid);

        // 1200 km em 60 dias => 20 km/dia => 600 km/mês. Km atual = 2200.
        $this->criarAbastecimento($vid, 1000, 40.0, 200.00, (new DateTime('-60 days'))->format('Y-m-d'));
        $this->criarAbastecimento($vid, 2200, 40.0, 240.00, (new DateTime('today'))->format('Y-m-d'));

        // Manutenção nos últimos 12 meses (km dentro da faixa, não altera o ritmo).
        $this->pdo->prepare(
            "INSERT INTO registros (veiculo_id, data, km_atual, tipo_registro, valor_pago)
             VALUES (:v, :d, 1500, 'Manutencao', 500.00)"
        )->execute([':v' => $vid, ':d' => (new DateTime('-30 days'))->format('Y-m-d')]);

        $this->inserirLembreteKm($vid, 'Troca de óleo', 2500); // faltam 300 km
        $this->inserirLembreteKm($vid, 'Filtro (atrasado)', 2000); // já passou (vencido)

        $p = preverManutencao($this->pdo, $uid, $vid);

        $this->assertTrue($p['acesso']);
        $this->assertSame(2200, $p['km_atual']);
        $this->assertSame(20.0, $p['km_dia']);
        $this->assertSame(600, $p['km_mes']);
        $this->assertSame(500.0, $p['manutencao_12m']);

        // Ordenados por km_alvo: 2000 (vencido) e 2500 (previsto).
        $this->assertCount(2, $p['previsoes']);
        $this->assertTrue($p['previsoes'][0]['vencido']);           // km_alvo 2000
        $this->assertFalse($p['previsoes'][1]['vencido']);          // km_alvo 2500
        $this->assertSame(300, $p['previsoes'][1]['km_faltando']);
        // 300 km / 20 km-dia = 15 dias.
        $esperada = (new DateTime('today'))->modify('+15 days')->format('Y-m-d');
        $this->assertSame($esperada, $p['previsoes'][1]['data_prevista']);
    }

    public function testSemRitmoNaoPreveData(): void
    {
        $uid = $this->criarUsuario();
        $vid = $this->criarVeiculo($uid);
        // Só um abastecimento: não dá pra calcular ritmo.
        $this->criarAbastecimento($vid, 1000, 40.0, 200.00, (new DateTime('today'))->format('Y-m-d'));
        $this->inserirLembreteKm($vid, 'Troca de óleo', 5000);

        $p = preverManutencao($this->pdo, $uid, $vid);
        $this->assertNull($p['km_mes']);
        $this->assertNull($p['previsoes'][0]['data_prevista']);
        $this->assertFalse($p['previsoes'][0]['vencido']);
    }
}
