<?php

namespace Tests\Feature\Asistente;

use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;

/**
 * Criterios automáticos 33, 34, 35, 37 y 39 de docs/contratos/reglamentos-y-asistente.md con procesos y
 * conexiones distintos a PostgreSQL real. La IA se simula adentro de cada proceso hijo (hijo_asistente.php).
 * Dos pedidos seguidos no prueban la concurrencia: cada hijo es un proceso con su propia conexión.
 * El reloj de esta prueba se descongela: los hijos usan la hora real.
 */
class ConcurrenciaTest extends CasoDeAsistente
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelBack();
        // Estas pruebas no son de la creación de la fila de estado (eso lo cubre Proteccion/DisyuntorConcurrenciaTest):
        // la fila ya existe, así los 20 procesos no compiten por crearla al abrir la página del torneo.
        \Illuminate\Support\Facades\DB::statement("INSERT INTO estado_asistente (id, estado) VALUES (1, 'cerrado') ON CONFLICT (id) DO NOTHING");
    }

    private function rutaTemporal(): string
    {
        $ruta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pt_as_'.bin2hex(random_bytes(6));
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
    private function trabajo(\App\Models\User $usuario, string $clave, string $contador, array $extra = []): array
    {
        return $extra + [
            'correo' => $usuario->correo,
            'contrasena' => UserFactory::CLAVE_DE_PRUEBA,
            'torneo' => self::COPA,
            'pregunta' => self::PREGUNTA,
            'clave_idempotencia' => $clave,
            'contador' => $contador,
        ];
    }

    /**
     * @param  array<string, string>  $entorno
     */
    private function grupo(array $entorno = []): GrupoDeProcesos
    {
        $grupo = new GrupoDeProcesos($this->app, $entorno);
        $this->beforeApplicationDestroyed(static fn () => $grupo->detener());

        return $grupo;
    }

    /**
     * @param  list<array{resultado: array<string, mixed>, errores: string, codigo: int|null}>  $salidas
     * @return list<array<string, mixed>>
     */
    private function resultadosDe(array $salidas): array
    {
        $resultados = [];
        foreach ($salidas as $i => $salida) {
            $this->assertNotEmpty($salida['resultado'], "El proceso {$i} no devolvió resultado (código ".var_export($salida['codigo'], true).'). '.$salida['errores']);
            $this->assertNull($salida['resultado']['error'] ?? null, "El proceso {$i} no pudo prepararse: ".($salida['resultado']['error'] ?? ''));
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

    // ---- Criterio 33 ----

    public function test_criterio_33_con_20_pedidos_simultaneos_de_cuentas_distintas_y_tope_del_sitio_8_el_simulado_recibe_como_maximo_8_llamadas(): void
    {
        $contador = $this->rutaTemporal();
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $trabajos[] = $this->trabajo($this->jugadorConsentido(), $this->uuid(), $contador);
        }
        $grupo = $this->grupo(['ASISTENTE_TOPE_SITIO_DIA' => '8']);

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $resultados = $this->resultadosDe($grupo->terminar());

        $estados = $this->porEstado($resultados);
        $this->assertSame([], array_diff(array_keys($estados), [200, 409, 429]), 'Solo 200 (llamada hecha), 409 (ocupado) o 429 (tope): '.json_encode($estados));
        $llamadas = $this->lineas($contador);
        $this->assertLessThanOrEqual(8, $llamadas, 'El simulado recibió más de 8 llamadas: '.json_encode($estados));
        $this->assertGreaterThanOrEqual(1, $llamadas, 'Alguna consulta tenía que llegar al simulado');
        $this->assertSame($llamadas, $estados[200] ?? 0, 'Cada 200 corresponde a una llamada al simulado');
        $this->assertSame($llamadas, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'), 'Las llamadas contadas coinciden con las que recibió el simulado');
        $this->assertSame($llamadas, (int) DB::table('consultas_asistente')->count(), 'Una fila por llamada hecha; las rechazadas no dejan fila');
        $this->assertSame(0, DB::table('consultas_asistente')->where('estado', 'reservada')->count(), 'Ninguna reserva quedó sin cerrar');
    }

    // ---- Criterio 37 (variante con procesos) ----

    public function test_criterio_37_con_6_pedidos_simultaneos_de_la_misma_cuenta_y_9_respondidas_solo_una_llega_al_simulado(): void
    {
        $contador = $this->rutaTemporal();
        $usuario = $this->jugadorConsentido();
        $this->sembrar(9, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subMinutes(5 + $i)]);
        $trabajos = [];
        for ($i = 0; $i < 6; $i++) {
            $trabajos[] = $this->trabajo($usuario, $this->uuid(), $contador);
        }
        $grupo = $this->grupo();

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $resultados = $this->resultadosDe($grupo->terminar());

        $estados = $this->porEstado($resultados);
        $this->assertSame([], array_diff(array_keys($estados), [200, 409, 429]), json_encode($estados));
        $this->assertSame(1, $this->lineas($contador), 'Solo quedaba un uso: una sola llamada. '.json_encode($estados));
        $this->assertSame(1, $estados[200] ?? 0);
        $this->assertSame(10, DB::table('consultas_asistente')->where('usuario_id', $usuario->id)->where('estado', 'respuesta_con_cita')->count(), 'Nunca más de 10 respondidas');
        $this->assertSame(10, DB::table('consultas_asistente')->where('usuario_id', $usuario->id)->count());
    }

    // ---- Criterio 34 ----

    public function test_criterio_34_con_una_llamada_en_espera_los_otros_19_pedidos_reciben_409_ocupado_y_solo_hay_una_llamada(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $trabajos[] = $this->trabajo($this->jugadorConsentido(), $this->uuid(), $contador, ['dentro' => $dentro, 'liberar' => $liberar]);
        }
        $grupo = $this->grupo();

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        $grupo->esperarQue(fn (GrupoDeProcesos $g) => $g->cantidadTerminados() >= 19 || $this->lineas($contador) >= 2, 'que los otros 19 pedidos terminen mientras la llamada espera');
        $llamadasMientrasEspera = $this->lineas($contador);
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(1, $llamadasMientrasEspera, 'Mientras la llamada espera, nadie más llega al simulado');
        $this->assertSame(1, $this->lineas($contador), 'Exactamente una llamada');
        $estados = $this->porEstado($resultados);
        $this->assertSame([200 => 1, 409 => 19], $estados, json_encode($estados));
        foreach ($resultados as $r) {
            if ($r['estado'] === 409) {
                $this->assertSame('ocupado', $r['codigo'], 'El código del contrato para el asistente atendiendo otra consulta');
            }
        }
        $this->assertSame(1, DB::table('consultas_asistente')->count(), 'Los 409 no dejan fila ni cuentan');
    }

    // ---- Criterio 35 ----

    public function test_criterio_35_la_transaccion_esta_cerrada_durante_la_llamada_la_reserva_se_ve_desde_otra_conexion_y_el_cerrojo_esta_libre(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $usuario = $this->jugadorConsentido();
        $grupo = $this->grupo();
        $grupo->iniciar([$this->trabajo($usuario, $this->uuid(), $contador, ['dentro' => $dentro, 'liberar' => $liberar])]);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        // El archivo se crea antes de escribirse su contenido: se espera a que sea JSON completo.
        $grupo->esperarQue(fn () => is_array(json_decode((string) @file_get_contents($dentro), true)), 'el informe de transacción del hijo');
        $informe = json_decode((string) file_get_contents($dentro), true);

        $reservadas = DB::table('consultas_asistente')->where('usuario_id', $usuario->id)->where('estado', 'reservada')->count();
        $ociosas = DB::selectOne("select count(*) as n from pg_stat_activity where datname = current_database() and pid <> pg_backend_pid() and state like 'idle in transaction%'");
        $cerrojoLibre = true;
        try {
            DB::transaction(function (): void {
                DB::statement('set local lock_timeout = 0');
                DB::select('select id from asistente_cerrojo where id = 1 for update nowait');
            });
        } catch (\Throwable) {
            $cerrojoLibre = false;
        }
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(0, $informe['nivel'], 'Durante la llamada a la IA no hay transacción abierta (nivel de Laravel)');
        $this->assertFalse($informe['pdo_en_transaccion'], 'Durante la llamada a la IA no hay transacción abierta (PDO)');
        $this->assertSame(1, $reservadas, 'La reserva ya está confirmada y se ve desde otra conexión, en estado reservada');
        $this->assertSame(0, (int) $ociosas->n, 'Ninguna sesión quedó "idle in transaction" durante la llamada');
        $this->assertTrue($cerrojoLibre, 'El cerrojo no está tomado mientras se espera a la IA');
        $this->assertSame(200, $resultados[0]['estado']);
        $this->assertSame(1, DB::table('consultas_asistente')->where('estado', 'respuesta_con_cita')->count(), 'La misma fila pasó de reservada a respondida');
        $this->assertSame(0, DB::table('consultas_asistente')->where('estado', 'reservada')->count());
    }

    // ---- Criterio 39 ----

    public function test_criterio_39_la_misma_clave_en_pedidos_simultaneos_hace_una_sola_llamada_y_los_demas_reciben_409(): void
    {
        $contador = $this->rutaTemporal();
        $dentro = $this->rutaTemporal();
        $liberar = $this->rutaTemporal();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $trabajos = [];
        for ($i = 0; $i < 8; $i++) {
            $trabajos[] = $this->trabajo($usuario, $clave, $contador, ['dentro' => $dentro, 'liberar' => $liberar]);
        }
        $grupo = $this->grupo();

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $grupo->esperarArchivo($dentro);
        $grupo->esperarQue(fn (GrupoDeProcesos $g) => $g->cantidadTerminados() >= 7 || $this->lineas($contador) >= 2, 'que los otros 7 pedidos terminen mientras la llamada espera');
        $llamadasMientrasEspera = $this->lineas($contador);
        file_put_contents($liberar, '1');
        $resultados = $this->resultadosDe($grupo->terminar());

        $this->assertSame(1, $llamadasMientrasEspera);
        $this->assertSame(1, $this->lineas($contador), 'Una sola llamada para la misma clave');
        $estados = $this->porEstado($resultados);
        $this->assertSame([200 => 1, 409 => 7], $estados, json_encode($estados));
        foreach ($resultados as $r) {
            if ($r['estado'] === 409) {
                $this->assertContains($r['codigo'], ['en_curso', 'ocupado'], 'El 409 del contrato (en curso por la misma clave u ocupado por el cerrojo)');
            }
        }
        $this->assertSame(1, DB::table('consultas_asistente')->count(), 'Una sola fila para la clave');
        $this->assertSame(1, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'));
    }
}
