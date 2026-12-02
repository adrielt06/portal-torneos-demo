<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios automáticos 10 y 11 (en un solo proceso) de docs/contratos/prueba-ia.md (sección 4):
 * idempotencia, reserva sin terminar y transacción cerrada durante la llamada.
 * La parte simultánea de estos criterios está en ConcurrenciaTest (procesos separados).
 */
class ReservaTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    // ---- Criterio 10: idempotencia ----

    public function test_criterio_10_la_misma_clave_dos_veces_hace_una_sola_llamada_y_deja_el_mismo_resultado(): void
    {
        $this->simular(self::cuerpoRaiz(self::contenidoCorrecto(['respuesta' => 'Texto-guardado-QX7: el artículo 2 dice 8'])));
        $admin = $this->administrador();
        $clave = $this->uuid();
        $datos = ['variante' => 'A', 'clave_idempotencia' => $clave];

        $primera = $this->enviarPrueba($admin, $datos);
        $this->assertSame(302, $primera->getStatusCode());
        $antes = PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail()->toArray();

        $segunda = $this->enviarPrueba($admin, $datos);

        $this->assertSame(302, $segunda->getStatusCode());
        $this->assertSame(self::RUTA, $this->rutaDe($segunda));
        $this->assertCount(1, $this->llamadas, 'La segunda vez no llama');
        $this->assertSame(1, PruebaIa::query()->count(), 'No hay una fila nueva');
        $despues = PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail()->toArray();
        $this->assertEquals($antes, $despues, 'El resultado guardado no cambia');
        $this->assertSame('ok', $despues['estado']);
        $this->assertStringContainsString('Texto-guardado-QX7', $this->textoTras($segunda), 'Se muestra el resultado guardado');
    }

    public function test_criterio_10_repetir_la_clave_no_cuenta_de_nuevo_aunque_el_tope_este_agotado(): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => '1']);
        $admin = $this->administrador();
        $clave = $this->uuid();
        $datos = ['variante' => 'A', 'clave_idempotencia' => $clave];

        $this->enviarPrueba($admin, $datos)->assertStatus(302);
        $repetida = $this->enviarPrueba($admin, $datos);

        $this->assertSame(302, $repetida->getStatusCode(), 'La clave ya usada se muestra, no es un 429');
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(1, PruebaIa::query()->count());
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function antiguedadesDeReserva(): array
    {
        return ['reserva de hace 10 s' => [10], 'reserva de hace 5 minutos' => [300]];
    }

    #[DataProvider('antiguedadesDeReserva')]
    public function test_criterio_10_la_misma_clave_con_fila_reservada_no_llama_y_avisa_que_esta_en_curso_o_interrumpida(int $segundos): void
    {
        $clave = $this->uuid();
        $this->sembrarReservada($segundos, $clave);
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $clave]);

        $this->assertLessThan(500, $respuesta->getStatusCode(), 'No es un error del servidor');
        $this->assertStringContainsString(self::MSG_REPETIDA, $this->textoTras($respuesta));
        $this->assertCount(0, $this->llamadas, 'No se llama con una clave que ya tiene fila');
        $this->assertSame(1, PruebaIa::query()->count());
        $this->assertSame('reservada', PruebaIa::query()->firstOrFail()->estado, 'La fila no se toca');
    }

    public function test_criterio_10_recargar_y_pulsar_de_nuevo_con_clave_nueva_llama_de_nuevo_y_cuenta(): void
    {
        $admin = $this->administrador();

        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()])->assertStatus(302);
        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()])->assertStatus(302);

        $this->assertCount(2, $this->llamadas);
        $this->assertSame(2, PruebaIa::query()->count());
    }

    public function test_criterio_10_la_clave_ya_usada_se_resuelve_antes_que_el_aviso_de_prueba_en_curso(): void
    {
        $clave = $this->uuid();
        $admin = $this->administrador();
        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $clave])->assertStatus(302);
        $this->sembrarReservada(10); // otra prueba en curso de otra persona

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $clave]);

        $this->assertNotSame(409, $respuesta->getStatusCode(), 'Paso 3.1 (clave repetida) antes del 3.2 (en curso)');
        $this->assertCount(1, $this->llamadas);
    }

    // ---- Criterio 11: transacción cerrada y reserva en curso ----

    public function test_criterio_11_mientras_el_simulado_espera_no_hay_transaccion_ni_bloqueos_y_la_fila_es_visible_desde_otra_conexion(): void
    {
        $clave = $this->uuid();
        $observado = ['error' => null, 'fila' => null, 'bloqueo' => null, 'nivel' => null, 'pdo_en_transaccion' => null];
        // Segunda conexión, registrada con la misma configuración (y el mismo esquema de pruebas).
        config(['database.connections.observadora' => config('database.connections.'.config('database.default'))]);
        $this->simular(function () use (&$observado, $clave) {
            try {
                $observado['nivel'] = DB::transactionLevel();
                $observado['pdo_en_transaccion'] = DB::connection()->getPdo()->inTransaction();

                $otra = DB::connection('observadora');
                $observado['fila'] = $otra->table('pruebas_ia')->where('clave_idempotencia', $clave)->first();
                try {
                    // Si la reserva siguiera bloqueada, esta lectura con NOWAIT fallaría.
                    $otra->select('select 1 from pruebas_ia where clave_idempotencia = ? for update nowait', [$clave]);
                } catch (\Throwable $e) {
                    $observado['bloqueo'] = get_class($e);
                }
                $otra->disconnect();
            } catch (\Throwable $e) {
                $observado['error'] = get_class($e).': '.$e->getMessage();
            }

            return self::cuerpoRaiz();
        });

        $this->enviarPrueba($this->administrador(), ['variante' => 'B', 'clave_idempotencia' => $clave])->assertStatus(302);

        $this->assertCount(1, $this->llamadas);
        $this->assertNull($observado['error'], 'La observación desde la segunda conexión no debe fallar');
        $this->assertSame(0, $observado['nivel'], 'Nivel de transacción cero durante la espera');
        $this->assertFalse($observado['pdo_en_transaccion'], 'La conexión no tiene una transacción abierta');
        $this->assertNotNull($observado['fila'], 'La fila reservada ya es visible desde otra conexión (hubo COMMIT)');
        $this->assertSame('reservada', $observado['fila']->estado);
        $this->assertSame('B', $observado['fila']->variante);
        $this->assertNull($observado['bloqueo'], 'Durante la espera no hay bloqueos sobre la fila');
        $this->assertSame('ok', PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail()->estado, 'Al volver, el resultado se guarda en la misma fila');
        $this->assertSame(1, PruebaIa::query()->count());
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function reservasEnCurso(): array
    {
        // [antigüedad en segundos, ¿bloquea?]: el contrato dice "menos de 60 s".
        return ['hace 5 s' => [5, true], 'hace 55 s' => [55, true], 'hace 65 s' => [65, false], 'hace 10 minutos' => [600, false]];
    }

    #[DataProvider('reservasEnCurso')]
    public function test_criterio_11_una_reserva_sin_terminar_de_menos_de_60_s_da_409_y_una_mas_vieja_no_bloquea(int $segundos, bool $bloquea): void
    {
        $this->sembrarReservada($segundos);
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        if ($bloquea) {
            $this->assertSame(409, $respuesta->getStatusCode());
            $this->assertStringContainsString(self::MSG_EN_CURSO, $this->textoVisible((string) $respuesta->getContent()));
            $this->assertCount(0, $this->llamadas, 'Con una prueba en curso no se llama');
            $this->assertSame(1, PruebaIa::query()->count(), 'El rechazo no deja fila');
        } else {
            $this->assertSame(302, $respuesta->getStatusCode());
            $this->assertCount(1, $this->llamadas);
            $this->assertSame(2, PruebaIa::query()->count());
        }
    }

    public function test_criterio_11_la_prueba_en_curso_se_informa_antes_que_el_tope(): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => '1']);
        $this->sembrarReservada(10); // ocupa el único uso y además está en curso

        $respuesta = $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(409, $respuesta->getStatusCode(), 'Paso 3.2 (en curso) antes del 3.3 (tope)');
        $this->assertCount(0, $this->llamadas);
    }
}
