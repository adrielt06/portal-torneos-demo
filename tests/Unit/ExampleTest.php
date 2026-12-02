<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\BaseDePruebas;

/**
 * Regla de protección de la base: solo portal_pruebas, ci_base o nombres que terminan en _pruebas.
 */
class ExampleTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function nombresDeBase(): array
    {
        return [
            'la base local de pruebas' => ['portal_pruebas', true],
            'la base del CI' => ['ci_base', true],
            'otra que termina en _pruebas' => ['demo_pruebas', true],
            'la base de desarrollo' => ['portal', false],
            'una base de producción' => ['neondb', false],
            'pruebas al principio' => ['pruebas_portal', false],
            'con un sufijo extra' => ['portal_pruebas_prod', false],
            'ci_base con sufijo' => ['ci_base2', false],
            'en mayúsculas' => ['PORTAL_PRUEBAS', false],
            'vacía' => ['', false],
            'con una inyección' => ["x_pruebas;\nDROP", false],
            'solo el sufijo, sin nombre' => ['_pruebas', false],
        ];
    }

    #[DataProvider('nombresDeBase')]
    public function test_la_proteccion_solo_acepta_bases_de_pruebas(string $nombre, bool $esperado): void
    {
        $this->assertSame($esperado, BaseDePruebas::nombreEsDePruebas($nombre));
    }
}
