<?php

namespace Tests\Feature\Asistente\Proteccion;

use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Asistente\GrupoDeProcesos;

/**
 * Criterios 20, 23 y 25 de docs/contratos/asistente-proteccion.md con procesos y conexiones distintos a PostgreSQL
 * real. La IA se simula adentro de cada proceso hijo (hijo_asistente.php) o no se usa (hijo_estado.php).
 * Dos pedidos seguidos no prueban la concurrencia: cada hijo es un proceso con su propia conexión.
 * El reloj de esta prueba se descongela: los hijos usan la hora real, así que el estado se arma con la hora real.
 */
class DisyuntorConcurrenciaTest extends CasoDeProteccion
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelBack();
    }

    private function rutaTemporal(): string
    {
        $ruta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pt_dis_'.bin2hex(random_bytes(6));
        $this->beforeApplicationDestroyed(static function () use ($ruta): void {
            @unlink($ruta);
        });

        return $ruta;
    }

    private function lineas(string $ruta): int
    {
        return is_file($ruta) ? count(file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : 0;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function trabajo(\App\Models\User $usuario, string $contador, array $extra = []): array
    {
        return $extra + [
            'correo' => $usuario->correo,
            'contrasena' => UserFactory::CLAVE_DE_PRUEBA,
            'torneo' => self::COPA,
            'pregunta' => self::PREGUNTA,
            'clave_idempotencia' => $this->uuid(),
            'contador' => $contador,
        ];
    }

    private function grupo(string $hijo = 'hijo_asistente.php'): GrupoDeProcesos
    {
        $grupo = new GrupoDeProcesos($this->app, [], $hijo);
        $this->beforeApplicationDestroyed(static fn () => $grupo->detener());

        return $grupo;
    }

    /**
     * @param  list<array{resultado: array<string, mixed>, errores: string, codigo: int|null, stderr: string}>  $salidas
     * @return list<array<string, mixed>>
     */
    private function resultadosDe(array $salidas): array
    {
        $resultados = [];
        foreach ($salidas as $i => $salida) {
            $this->assertNotEmpty($salida['resultado'], "El proceso {$i} no devolvió resultado (código ".var_export($salida['codigo'], true).'). '.$salida['errores']);
            $this->assertNull($salida['resultado']['error'] ?? null, "El proceso {$i} falló: ".($salida['resultado']['error'] ?? ''));
            $resultados[] = $salida['resultado'];
        }

        return $resultados;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return array<int, int>
     */
    private function porEstado(array $resultados): array
    {
        $cuenta = [];
        foreach ($resultados as $r) {
            $cuenta[$r['estado']] = ($cuenta[$r['estado']] ?? 0) + 1;
        }
        ksort($cuenta);

        return $cuenta;
    }

    // ---- Criterio 20: una sola prueba a la vez ----

    public function test_criterio_20_con_el_simulado_en_espera_20_pedidos_simultaneos_con_el_disyuntor_vencido_dejan_pasar_exactamente_1(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $this->disyuntorVencido(30);
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $trabajos[] = $this->trabajo($this->jugadorConsentido(), $contador, ['dentro' => $dentro, 'liberar' => $liberar]);
        }
        $grupo = $this->grupo();

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        $grupo->esperarQue(fn (GrupoDeProcesos $g) => $g->cantidadTerminados() >= 19 || $this->lineas($contador) >= 2, 'que los otros 19 pedidos terminen mientras la prueba espera');
        $llamadasMientrasEspera = $this->lineas($contador);
        $estadoMientras = $this->estado();
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(1, $llamadasMientrasEspera, 'Mientras la prueba espera, nadie más llega al simulado.');
        $this->assertSame(1, $this->lineas($contador), 'Exactamente una llamada al simulado.');
        $estados = $this->porEstado($resultados);
        $this->assertSame([200 => 1, 503 => 19], $estados, json_encode($estados));
        $this->assertSame('prueba', $estadoMientras['estado'], 'Mientras la prueba espera, el estado es «prueba».');
        foreach ($resultados as $r) {
            if ($r['estado'] === 503) {
                $this->assertSame('asistente_no_disponible', $r['codigo']);
                $this->assertSame('disyuntor_abierto', $r['motivo']);
                $this->assertSame('5', (string) $r['retry_after'], 'Con una prueba en curso, Retry-After es 5.');
            }
        }
        $this->assertSame(1, DB::table('consultas_asistente')->count(), 'Los 19 rechazados no dejan fila ni cuentan.');
        $this->assertSame(1, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'));
        $this->assertSame('cerrado', $this->estado()['estado'], 'La prueba terminó bien: el disyuntor se cerró.');
    }

    // ---- Criterio 58: dos pedidos válidos compiten por la prueba ----

    public function test_criterio_58_si_dos_pedidos_validos_compiten_por_la_prueba_el_que_la_pierde_recibe_503_con_retry_after_5_sin_fila_ni_llamada_ni_conteo(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $this->disyuntorVencido(30);
        $trabajos = [
            $this->trabajo($this->jugadorConsentido(), $contador, ['dentro' => $dentro, 'liberar' => $liberar]),
            $this->trabajo($this->jugadorConsentido(), $contador, ['dentro' => $dentro, 'liberar' => $liberar]),
        ];
        $grupo = $this->grupo();

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        $grupo->esperarQue(fn (GrupoDeProcesos $g) => $g->cantidadTerminados() >= 1 || $this->lineas($contador) >= 2, 'que el pedido que pierde la prueba termine');
        $llamadasMientrasEspera = $this->lineas($contador);
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(1, $llamadasMientrasEspera, 'Solo el que ganó la prueba llegó al simulado.');
        $this->assertSame([200 => 1, 503 => 1], $this->porEstado($resultados));
        foreach ($resultados as $r) {
            if ($r['estado'] === 503) {
                $this->assertSame('disyuntor_abierto', $r['motivo']);
                $this->assertSame('5', (string) $r['retry_after']);
            }
        }
        $this->assertSame(1, DB::table('consultas_asistente')->count(), 'El que perdió no dejó fila.');
        $this->assertSame(1, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'), 'Ni contó llamadas.');
    }

    // ---- Criterio 23: sin transacción ni bloqueos durante la prueba ----

    public function test_criterio_23_durante_la_prueba_la_transaccion_esta_cerrada_y_no_hay_bloqueos_retenidos_mientras_el_simulado_espera(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $this->disyuntorVencido(30);
        $usuario = $this->jugadorConsentido();
        $grupo = $this->grupo();
        $grupo->iniciar([$this->trabajo($usuario, $contador, ['dentro' => $dentro, 'liberar' => $liberar])]);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        // El archivo se crea antes de escribirse su contenido: se espera a que sea JSON completo.
        $grupo->esperarQue(fn () => is_array(json_decode((string) @file_get_contents($dentro), true)), 'el informe de transacción del hijo');
        $informe = json_decode((string) file_get_contents($dentro), true);

        $estado = $this->estado();
        $ociosas = DB::selectOne("select count(*) as n from pg_stat_activity where datname = current_database() and pid <> pg_backend_pid() and state like 'idle in transaction%'");
        $filaLibre = true;
        $reservaLibre = true;
        try {
            DB::transaction(function (): void {
                DB::statement('set local lock_timeout = 0');
                DB::select('select id from estado_asistente where id = 1 for update nowait');
            });
        } catch (\Throwable) {
            $filaLibre = false;
        }
        try {
            DB::transaction(function (): void {
                DB::statement('set local lock_timeout = 0');
                DB::select('select id from asistente_cerrojo where id = 1 for update nowait');
            });
        } catch (\Throwable) {
            $reservaLibre = false;
        }
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(0, $informe['nivel'], 'Durante la prueba no hay transacción abierta (nivel de Laravel).');
        $this->assertFalse($informe['pdo_en_transaccion'], 'Durante la prueba no hay transacción abierta (PDO).');
        $this->assertSame('prueba', $estado['estado'], 'La reserva de la prueba ya está confirmada y se ve desde otra conexión.');
        $this->assertSame(0, (int) $ociosas->n, 'Ninguna sesión quedó «idle in transaction» durante la llamada.');
        $this->assertTrue($filaLibre, 'La fila de estado no está bloqueada mientras se espera a la IA.');
        $this->assertTrue($reservaLibre, 'El bloqueo de reservas de los topes tampoco.');
        $this->assertSame(200, $resultados[0]['estado']);
        $this->assertSame('cerrado', $this->estado()['estado']);
    }

    // ---- Criterio 25: tres fallas a la vez abren una sola vez ----

    /**
     * @param  list<array{resultado: array<string, mixed>, errores: string, codigo: int|null, stderr: string}>  $salidas
     * @return list<array<string, mixed>>
     */
    private function eventosDeEstadoDe(array $salidas): array
    {
        $eventos = [];
        foreach ($salidas as $salida) {
            foreach (preg_split('/\R/', $salida['stderr']) ?: [] as $linea) {
                if (! str_starts_with($linea, '{')) {
                    continue;
                }
                $json = json_decode($linea, true);
                if (is_array($json) && ($json['evento'] ?? null) === 'asistente.estado') {
                    $eventos[] = $json;
                }
            }
        }

        return $eventos;
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function conOSinFilaInicial(): array
    {
        return ['con la fila de estado ya creada' => [true], 'sin la fila de estado (se crea en la carrera)' => [false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('conOSinFilaInicial')]
    public function test_criterio_25_tres_fallas_registradas_a_la_vez_dejan_3_y_abren_una_sola_vez(bool $conFila): void
    {
        if ($conFila) {
            $this->fijarEstado(['estado' => 'cerrado']);
        } else {
            $this->assertSame(0, $this->filasDeEstado());
        }
        $grupo = $this->grupo('hijo_estado.php');

        $grupo->iniciar([['clase' => 'falla'], ['clase' => 'falla'], ['clase' => 'falla']]);
        $grupo->soltar();
        $salidas = $grupo->terminar();

        $this->resultadosDe($salidas);
        $estado = $this->estado();
        $this->assertSame(3, (int) $estado['fallas_seguidas'], 'Las tres fallas se suman, ninguna se pierde.');
        $this->assertSame('abierto', $estado['estado']);
        $this->assertEqualsWithDelta(self::ESPERA, $this->momento($estado['abierto_hasta'])->getTimestamp() - time(), 10, 'abierto_hasta ≈ ahora + 300 s');
        $aperturas = array_values(array_filter($this->eventosDeEstadoDe($salidas), fn (array $e) => $e['a'] === 'abierto'));
        $this->assertCount(1, $aperturas, 'Un único evento asistente.estado de apertura.');
        $this->assertSame('cerrado', $aperturas[0]['de']);
        $this->assertSame('fallas_seguidas', $aperturas[0]['motivo']);
        $this->assertSame(3, $aperturas[0]['fallas']);
        $this->assertSame('warning', $aperturas[0]['nivel']);
    }
}
