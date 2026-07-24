<?php

declare(strict_types=1);

namespace Tests\Integration;

/**
 * Testa a retrospectiva anual (calcularRetrospectiva) contra um MySQL real —
 * agrega gasto, km rodado, litros, consumo, mês de maior gasto, variação vs o
 * ano anterior e a quebra por categoria, somando todos os veículos do usuário.
 */
final class RetrospectivaIntegrationTest extends DatabaseTestCase
{
    private function inserir(int $veiculoId, string $tipo, int $km, float $valor, string $data, array $extra = []): void
    {
        $cols = ['veiculo_id', 'data', 'km_atual', 'tipo_registro', 'valor_pago'];
        $vals = [':v', ':d', ':km', ':t', ':val'];
        $params = [':v' => $veiculoId, ':d' => $data, ':km' => $km, ':t' => $tipo, ':val' => $valor];
        foreach ($extra as $col => $val) {
            $cols[] = $col;
            $vals[] = ':' . $col;
            $params[':' . $col] = $val;
        }
        $sql = 'INSERT INTO registros (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')';
        $this->pdo->prepare($sql)->execute($params);
    }

    public function testAnoVazioNaoTemDados(): void
    {
        $uid = $this->criarUsuario();
        $this->criarVeiculo($uid);

        $r = calcularRetrospectiva($this->pdo, $uid, 2019);
        $this->assertFalse($r['tem_dados']);
        $this->assertSame(0.0, $r['gasto']);
    }

    public function testConsolidaOAno(): void
    {
        $uid = $this->criarUsuario();
        $vid = $this->criarVeiculo($uid);

        // Ano anterior (2024): base pra comparação de variação.
        $this->inserir($vid, 'Abastecimento', 900, 100.00, '2024-11-10', ['combustivel' => 'Gasolina Comum', 'litros' => 20.0]);

        // 2025: 3 abastecimentos (tanque cheio) + 1 manutenção + 1 despesa.
        $this->inserir($vid, 'Abastecimento', 1000, 200.00, '2025-01-10', ['combustivel' => 'Gasolina Comum', 'litros' => 40.0, 'tanque_cheio' => 1]);
        $this->inserir($vid, 'Despesa', 1050, 300.00, '2025-01-12', ['categoria_despesa' => 'Seguro']);
        $this->inserir($vid, 'Abastecimento', 1400, 220.00, '2025-02-15', ['combustivel' => 'Gasolina Comum', 'litros' => 40.0, 'tanque_cheio' => 1]);
        $this->inserir($vid, 'Manutencao', 1600, 500.00, '2025-03-05', []);
        $this->inserir($vid, 'Abastecimento', 1800, 240.00, '2025-03-20', ['combustivel' => 'Gasolina Comum', 'litros' => 40.0, 'tanque_cheio' => 1]);

        $r = calcularRetrospectiva($this->pdo, $uid, 2025);

        $this->assertTrue($r['tem_dados']);
        $this->assertSame(1460.0, $r['gasto']);          // 200+300+220+500+240
        $this->assertSame(3, $r['abastecimentos']);
        $this->assertSame(120.0, $r['litros']);          // 40*3
        $this->assertSame(800, $r['km_rodado']);         // 1800 - 1000 (deltas positivos)
        $this->assertSame(10.0, $r['consumo_medio']);    // dois trechos de 400km / 40L
        $this->assertSame('Março', $r['mes_maior_gasto']['label']); // 240 + 500 = 740, o maior mês
        $this->assertSame(740.0, $r['mes_maior_gasto']['total']);
        $this->assertSame(1360, $r['variacao_pct']);     // (1460-100)/100

        // Quebra por categoria: Combustível 660, Manutenção 500, Despesas 300.
        $cats = [];
        foreach ($r['por_categoria'] as $c) {
            $cats[$c['categoria']] = (float) $c['total'];
        }
        $this->assertSame(660.0, $cats['Combustível']);
        $this->assertSame(500.0, $cats['Manutenção']);
        $this->assertSame(300.0, $cats['Despesas']);
    }
}
