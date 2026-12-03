<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Tests\Concerns\ConNavegador;
use Tests\Support\Concurrencia;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterio 26 de sesion.md (D-080): con pedidos simultáneos desde la misma IP pasan exactamente 10 en el minuto.
 * Cada proceso hijo tiene su propia conexión a PostgreSQL; la caché de los hijos es la de la base (CACHE_STORE=database),
 * porque un contador en memoria de cada proceso no se compartiría. Dos pedidos seguidos no prueban la concurrencia.
 */
class SimultaneidadIpTest extends TestCase
{
    use ConNavegador;

    /**
     * @param  list<array<string, mixed>>  $trabajos
     * @return list<array<string, mixed>>
     */
    private function lanzar(array $trabajos): array
    {
        $salidas = Concurrencia::ejecutar($this->app, 'http', $trabajos, ['CACHE_STORE' => 'database']);

        $resultados = [];
        foreach ($salidas as $indice => $salida) {
            $this->assertNotEmpty($salida['salida']['resultados'] ?? [], "El proceso {$indice} no devolvió resultados (código ".var_export($salida['codigo'], true).')');
            foreach ($salida['salida']['resultados'] as $resultado) {
                $resultados[] = $resultado;
            }
        }

        return $resultados;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return array<int, int>
     */
    private function contarEstados(array $resultados): array
    {
        $cuenta = [];
        foreach ($resultados as $r) {
            $cuenta[$r['estado']] = ($cuenta[$r['estado']] ?? 0) + 1;
        }
        ksort($cuenta);

        return $cuenta;
    }

    public function test_sesion_26_con_30_pedidos_simultaneos_de_ingreso_desde_la_misma_ip_pasan_exactamente_10(): void
    {
        $trabajos = [];
        for ($p = 0; $p < 6; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 5; $i++) {
                $pedidos[] = [
                    'pagina' => '/ingreso',
                    'ruta' => '/ingreso',
                    'seguir' => false,
                    'ip' => '203.0.113.40',
                    'etiqueta' => 'ip',
                    'buscar' => [],
                    // Un correo distinto por pedido: el tope por correo no interviene.
                    'datos' => ['correo' => 'ipsim'.($p * 5 + $i).'@ejemplo.test', 'contrasena' => 'clave-equivocada-1'],
                ];
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertCount(30, $resultados);
        $this->assertSame([302 => 10, 429 => 20], $this->contarEstados($resultados), 'Exactamente 10 pasan');
        foreach ($resultados as $r) {
            if ($r['estado'] === 429) {
                $this->assertGreaterThanOrEqual(1, (int) $r['reintento'], 'El 429 trae Retry-After');
                $this->assertLessThanOrEqual(60, (int) $r['reintento']);
            } else {
                $this->assertSame('/ingreso', $r['ruta']);
            }
        }
    }

    public function test_sesion_26_con_30_pedidos_simultaneos_de_registro_desde_la_misma_ip_se_crean_exactamente_10_cuentas(): void
    {
        $trabajos = [];
        for ($p = 0; $p < 6; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 5; $i++) {
                $n = $p * 5 + $i;
                $pedidos[] = [
                    'pagina' => '/registro',
                    'ruta' => '/registro',
                    'seguir' => false,
                    'ip' => '203.0.113.41',
                    'etiqueta' => "reg{$n}",
                    'buscar' => [Textos::CORREO_REGISTRADO],
                    'datos' => $this->datosRegistro(['correo' => "ipreg{$n}@ejemplo.test", 'apodo' => "Persona {$n}"]),
                ];
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertCount(30, $resultados);
        $this->assertSame([302 => 10, 429 => 20], $this->contarEstados($resultados), 'Exactamente 10 pasan');
        $this->assertSame(10, User::count(), 'Solo los 10 que pasaron crearon cuenta');
        foreach (array_filter($resultados, fn ($r) => $r['estado'] === 429) as $r) {
            $this->assertGreaterThanOrEqual(1, (int) $r['reintento']);
            $this->assertLessThanOrEqual(60, (int) $r['reintento']);
        }
    }
}
