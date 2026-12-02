<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios automáticos 9, 10 (doble clic), 11 (pedido concurrente) y 20 (proceso nuevo)
 * de docs/contratos/prueba-ia.md, con procesos y conexiones distintos a PostgreSQL real.
 * La IA se simula adentro de cada proceso hijo (hijo_prueba_ia.php): nunca se llama a Cloudflare.
 * Dos pedidos seguidos no prueban la concurrencia: cada hijo es un proceso con su propia conexión.
 */
class ConcurrenciaTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    /**
     * @param  list<array<string, mixed>>  $trabajos
     * @return list<array<string, mixed>>
     */
    private function dispararTodos(array $trabajos): array
    {
        $grupo = new GrupoDeHijos($this->app);
        $this->beforeApplicationDestroyed(static fn () => $grupo->detener());

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $salidas = $grupo->terminar();

        $resultados = [];
        foreach ($salidas as $indice => $salida) {
            $this->assertNotEmpty($salida['resultado'], "El proceso {$indice} no devolvió resultado (código ".var_export($salida['codigo'], true).'). '.$salida['errores']);
            $this->assertNull($salida['resultado']['error'] ?? null, "El proceso {$indice} no pudo prepararse: ".($salida['resultado']['error'] ?? ''));
            $resultados[] = $salida['resultado'];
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

    // ---- Criterio 9 ----

    public function test_criterio_09_con_20_pedidos_simultaneos_con_claves_distintas_y_tope_8_el_simulado_recibe_como_maximo_8_llamadas(): void
    {
        $contador = $this->rutaTemporal();
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $trabajos[] = $this->trabajoHijo($this->administrador(), $this->uuid(), $contador, ['variante' => ['A', 'B', 'C'][$i % 3]]);
        }

        $resultados = $this->dispararTodos($trabajos);

        $this->assertCount(20, $resultados);
        $estados = $this->contarEstados($resultados);
        $this->assertSame([], array_diff(array_keys($estados), [302, 409, 429]), 'Solo 302 (llamada hecha), 409 (en curso) o 429 (tope): '.json_encode($estados));
        $llamadas = $this->lineasDeArchivo($contador);
        $this->assertLessThanOrEqual(8, $llamadas, 'El simulado recibió más de 8 llamadas');
        $this->assertGreaterThanOrEqual(1, $llamadas, 'Al menos un pedido tenía que poder llamar');
        $this->assertSame($llamadas, $estados[302] ?? 0, 'Cada 302 es una llamada hecha');
        $this->assertSame($llamadas, PruebaIa::query()->count(), 'Una fila por llamada, ni más ni menos');
        $this->assertSame(0, PruebaIa::query()->where('estado', 'reservada')->count(), 'Ninguna reserva quedó sin terminar');
    }

    public function test_criterio_09_con_un_solo_uso_disponible_y_20_pedidos_simultaneos_llama_exactamente_una_vez(): void
    {
        $this->sembrarFilas(7); // tope 8: queda el último uso
        $contador = $this->rutaTemporal();
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $trabajos[] = $this->trabajoHijo($this->administrador(), $this->uuid(), $contador);
        }

        $resultados = $this->dispararTodos($trabajos);

        $estados = $this->contarEstados($resultados);
        $this->assertSame([], array_diff(array_keys($estados), [302, 409, 429]), json_encode($estados));
        $this->assertSame(1, $this->lineasDeArchivo($contador), 'El último uso se concede una sola vez');
        $this->assertSame(1, $estados[302] ?? 0);
        $this->assertSame(8, PruebaIa::query()->count(), '7 sembradas más 1: nunca más que el tope');
    }

    // ---- Criterio 10: doble clic ----

    public function test_criterio_10_cinco_pedidos_simultaneos_con_la_misma_clave_producen_una_sola_llamada(): void
    {
        $contador = $this->rutaTemporal();
        $clave = $this->uuid();
        $trabajos = [];
        for ($i = 0; $i < 5; $i++) {
            $trabajos[] = $this->trabajoHijo($this->administrador(), $clave, $contador);
        }

        $resultados = $this->dispararTodos($trabajos);

        $estados = $this->contarEstados($resultados);
        $this->assertSame([], array_diff(array_keys($estados), [302, 409]), 'Con la misma clave: 302 (hecha o repetida) o 409 (en curso): '.json_encode($estados));
        $this->assertSame(1, $this->lineasDeArchivo($contador), 'Una sola llamada para una misma clave');
        $this->assertSame(1, PruebaIa::query()->count(), 'Una sola fila para una misma clave');
        $this->assertSame('ok', PruebaIa::query()->firstOrFail()->estado);
    }

    // ---- Criterio 11: pedido concurrente mientras la llamada espera ----

    public function test_criterio_11_con_una_llamada_en_espera_la_fila_es_visible_desde_otra_conexion_sin_transaccion_y_un_pedido_concurrente_da_409(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $clave = $this->uuid();

        $grupo = new GrupoDeHijos($this->app);
        $this->beforeApplicationDestroyed(static fn () => $grupo->detener());
        $grupo->iniciar([$this->trabajoHijo($this->administrador(), $clave, $contador, ['dentro' => $dentro, 'liberar' => $liberar])]);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);

        // El hijo está "esperando" a Cloudflare. Esta conexión (la del proceso de la prueba) es otra distinta.
        $visto = json_decode((string) file_get_contents($dentro), true);
        $this->assertSame(0, $visto['nivel'], 'Nivel de transacción cero durante la espera');
        $this->assertFalse($visto['pdo_en_transaccion'], 'La conexión del hijo no tiene transacción abierta durante la espera');
        $fila = PruebaIa::query()->where('clave_idempotencia', $clave)->first();
        $this->assertNotNull($fila, 'La fila reservada ya es visible desde otra conexión');
        $this->assertSame('reservada', $fila->estado);

        $this->simular();
        $concurrente = $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
        $this->assertSame(409, $concurrente->getStatusCode(), 'Un pedido concurrente recibe 409');
        $this->assertStringContainsString(self::MSG_EN_CURSO, $this->textoVisible((string) $concurrente->getContent()));
        $this->assertCount(0, $this->llamadas, 'El pedido concurrente no llama');
        $this->assertSame(1, PruebaIa::query()->count(), 'El pedido concurrente no deja fila');

        touch($liberar);
        $salidas = $grupo->terminar();

        $this->assertSame(302, $salidas[0]['resultado']['estado'] ?? null, 'La llamada en espera termina bien al liberarse');
        $this->assertSame(1, $this->lineasDeArchivo($contador));
        $this->assertSame('ok', PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail()->estado);

        // Con la llamada terminada, ya no hay nada en curso.
        $despues = $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
        $this->assertSame(302, $despues->getStatusCode());
    }

    // ---- Criterio 20: proceso nuevo ----

    public function test_criterio_20_un_proceso_nuevo_ve_el_contador_guardado_y_no_llama(): void
    {
        $this->sembrarFilas(8);
        $contador = $this->rutaTemporal();

        $resultados = $this->dispararTodos([$this->trabajoHijo($this->administrador(), $this->uuid(), $contador)]);

        $this->assertSame(429, $resultados[0]['estado'], 'El proceso nuevo ve las 8 filas y rechaza');
        $this->assertSame(0, $this->lineasDeArchivo($contador));
        $this->assertSame(8, PruebaIa::query()->count());
    }
}
