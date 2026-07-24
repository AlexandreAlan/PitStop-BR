<?php

declare(strict_types=1);

namespace Tests\Integration;

/**
 * Testa os helpers de dados da calculadora de viagem: preço médio por litro
 * pago pelo usuário (valor padrão editável) e o catálogo de cidades com
 * coordenadas (base da distância entre cidades). A conta em si (litros/custo)
 * é feita no cliente em assets/js/viagem.js.
 */
final class ViagemIntegrationTest extends DatabaseTestCase
{
    public function testMediaPrecoSemAbastecimentoEhNull(): void
    {
        $uid = $this->criarUsuario();
        $this->criarVeiculo($uid);
        $this->assertNull(mediaPrecoLitroUsuario($this->pdo, $uid));
    }

    public function testMediaPrecoLitro(): void
    {
        $uid = $this->criarUsuario();
        $vid = $this->criarVeiculo($uid);
        // 40 L / R$ 200 = 5,00/L ; 40 L / R$ 240 = 6,00/L ; média = 5,50/L.
        $this->criarAbastecimento($vid, 1000, 40.0, 200.00);
        $this->criarAbastecimento($vid, 1400, 40.0, 240.00);

        $this->assertSame(5.5, mediaPrecoLitroUsuario($this->pdo, $uid));
    }

    public function testMediaPrecoIgnoraVeiculoDeOutraConta(): void
    {
        $uid = $this->criarUsuario();
        $this->criarVeiculo($uid);

        $outro = $this->criarUsuario();
        $vOutro = $this->criarVeiculo($outro);
        $this->criarAbastecimento($vOutro, 1000, 40.0, 400.00); // 10/L, não deve contar

        $this->assertNull(mediaPrecoLitroUsuario($this->pdo, $uid));
    }

    public function testListarCidadesCoordTemCoordenadas(): void
    {
        $cidades = listarCidadesCoord($this->pdo);
        $this->assertGreaterThanOrEqual(20, count($cidades));
        $this->assertArrayHasKey('lat', $cidades[0]);
        $this->assertArrayHasKey('lng', $cidades[0]);
        $this->assertArrayHasKey('nome', $cidades[0]);
    }
}
