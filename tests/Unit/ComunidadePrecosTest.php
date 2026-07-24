<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Testa as funções puras da comunidade de preços (normalização de nome,
 * distância Haversine, mediana, validação de coordenada) — sem PDO. As
 * funções que tocam o banco (agregação com k-anonimato, hook de reporte)
 * são cobertas na suíte de integração.
 */
final class ComunidadePrecosTest extends TestCase
{
    // --- normalizarNomePosto() -------------------------------------------

    public function testNormalizaMinusculoSemAcentoEEspacos(): void
    {
        $this->assertSame('posto sao joao', normalizarNomePosto('  Posto   São   João '));
    }

    public function testNormalizaRemovePontuacao(): void
    {
        $this->assertSame('shell av brasil', normalizarNomePosto('Shell - Av. Brasil!'));
    }

    public function testNomesEquivalentesNormalizamIgual(): void
    {
        $this->assertSame(
            normalizarNomePosto('IPIRANGA da Praça'),
            normalizarNomePosto('ipiranga da praca')
        );
    }

    // --- distanciaKm() ----------------------------------------------------

    public function testDistanciaZeroParaMesmoPonto(): void
    {
        $this->assertSame(0.0, round(distanciaKm(-23.5, -46.6, -23.5, -46.6), 6));
    }

    public function testDistanciaConhecidaAproximada(): void
    {
        // ~0,00090 grau de latitude ≈ 100 m.
        $d = distanciaKm(-23.550000, -46.600000, -23.550900, -46.600000);
        $this->assertEqualsWithDelta(0.100, $d, 0.005);
    }

    public function testDistanciaEntreCidadesNaFaixaEsperada(): void
    {
        // São Paulo -> Rio de Janeiro: ~360 km em linha reta.
        $d = distanciaKm(-23.5505, -46.6333, -22.9068, -43.1729);
        $this->assertEqualsWithDelta(360.0, $d, 20.0);
    }

    // --- medianaFloat() ---------------------------------------------------

    public function testMedianaImparPegaOMeio(): void
    {
        $this->assertSame(5.89, medianaFloat([5.79, 5.89, 6.09]));
    }

    public function testMedianaParEMediaDosDoisCentrais(): void
    {
        $this->assertSame(5.90, medianaFloat([5.80, 6.00, 5.70, 6.10]));
    }

    public function testMedianaIgnoraOrdemDeEntrada(): void
    {
        $this->assertSame(medianaFloat([1.0, 2.0, 3.0]), medianaFloat([3.0, 1.0, 2.0]));
    }

    public function testMedianaResistenteAOutlier(): void
    {
        // Um valor absurdo não desloca a mediana como faria na média.
        $this->assertSame(5.90, medianaFloat([5.85, 5.90, 5.95, 99.0, 5.88]));
    }

    // --- coordenadaValida() -----------------------------------------------

    #[DataProvider('coordenadasValidas')]
    public function testCoordenadaValida(float $lat, float $lng): void
    {
        $this->assertTrue(coordenadaValida($lat, $lng));
    }

    public static function coordenadasValidas(): array
    {
        return [
            'sao paulo' => [-23.5505, -46.6333],
            'limite norte' => [90.0, 0.0],
            'limite sul' => [-90.0, 180.0],
        ];
    }

    #[DataProvider('coordenadasInvalidas')]
    public function testCoordenadaInvalida(float $lat, float $lng): void
    {
        $this->assertFalse(coordenadaValida($lat, $lng));
    }

    public static function coordenadasInvalidas(): array
    {
        return [
            'ilha nula (0,0)' => [0.0, 0.0],
            'lat fora' => [91.0, 10.0],
            'lng fora' => [10.0, 200.0],
        ];
    }
}
