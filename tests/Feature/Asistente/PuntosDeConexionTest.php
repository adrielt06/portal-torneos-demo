<?php

namespace Tests\Feature\Asistente;

use App\Asistente\Servicio\Puntos\FiltroEntrada;
use App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor;
use App\Models\Torneo;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 51 y 52 de docs/contratos/reglamentos-y-asistente.md (sección 13: puntos de conexión).
 * Los puntos se resuelven con app(Clase::class): se reemplazan con app()->instance(Clase::class, $doble).
 * Cada doble guarda lo que recibió para poder comprobarlo.
 */
class PuntosDeConexionTest extends CasoDeAsistente
{
    // ---- Criterio 51: estado del asistente ----

    // Ajustado al contrato de protección (asistente-proteccion.md, 3.1 y 3.7): el estado ya no es un punto que se
    // reemplace con un doble que devuelve un texto; vive en la fila `estado_asistente` y el apagado por clave
    // se muestra como `apagado_manual`. Estas pruebas usan el estado guardado de verdad (las de fondo están en
    // Proteccion/DisyuntorTest e InterruptorTest).

    /**
     * @param  array<string, mixed>  $campos
     */
    private function guardarEstado(array $campos): void
    {
        DB::table('estado_asistente')->insertOrIgnore([
            'id' => 1, 'estado' => 'cerrado', 'fallas_seguidas' => 0, 'apagado_manual' => false,
            'apagado_por_clave' => false, 'cambiado_en' => '2026-12-03 15:30:00+00',
        ]);
        DB::table('estado_asistente')->where('id', 1)->update($campos);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}> estado guardado, motivo público
     */
    public static function motivosDeNoDisponible(): array
    {
        return [
            'apagado manual' => [['apagado_manual' => true], 'apagado_manual'],
            'disyuntor abierto' => [['estado' => 'abierto', 'fallas_seguidas' => 3, 'abierto_hasta' => '2026-12-03 15:33:00+00'], 'disyuntor_abierto'],
            'apagado por clave (se muestra como apagado manual)' => [['apagado_por_clave' => true], 'apagado_manual'],
        ];
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    #[DataProvider('motivosDeNoDisponible')]
    public function test_criterio_51_con_un_estado_que_dice_no_disponible_la_consulta_da_503_con_el_motivo_sin_reservar_contar_ni_llamar(array $estado, string $motivo): void
    {
        $usuario = $this->jugadorConsentido();
        $this->guardarEstado($estado);
        $this->simular();

        $respuesta = $this->consultar($usuario);

        $json = $this->afirmarError($respuesta, 503, 'asistente_no_disponible');
        $this->assertSame($motivo, $json['motivo']);
        $this->afirmarSinClaveSiguiente($json);
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0]);
    }

    public function test_criterio_51_con_un_estado_disponible_la_consulta_sigue_su_recorrido_normal(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->guardarEstado(['estado' => 'cerrado']);

        $this->preguntar($usuario)->assertOk();

        $this->assertCount(1, $this->llamadas);
    }

    public function test_criterio_51_un_filtro_de_entrada_que_rechaza_no_reserva_ni_cuenta_ni_llama_y_recibe_la_pregunta_normalizada_y_el_torneo(): void
    {
        $usuario = $this->jugadorConsentido();
        $filtro = new class extends FiltroEntrada
        {
            /** @var list<array{0: string, 1: string}> */
            public array $recibido = [];

            public function evaluar(string $preguntaNormalizada, Torneo $torneo): ?JsonResponse
            {
                $this->recibido[] = [$preguntaNormalizada, (string) $torneo->slug];

                return new JsonResponse(['codigo' => 'desviada_por_el_doble', 'mensaje' => 'Respuesta propia del filtro.'], 418);
            }
        };
        $this->app->instance(FiltroEntrada::class, $filtro);
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['pregunta' => "  ¿Cuántas   personas hay\npor equipo?  "]));

        $respuesta->assertStatus(418);
        $this->assertSame('desviada_por_el_doble', $respuesta->json('codigo'), 'Se devuelve la respuesta propia del filtro');
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0]);
        $this->assertSame([['¿Cuántas personas hay por equipo?', self::COPA]], $filtro->recibido, 'Recibe la pregunta ya normalizada y el torneo');
    }

    public function test_criterio_51_un_filtro_que_deja_pasar_no_cambia_el_recorrido(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->app->instance(FiltroEntrada::class, new class extends FiltroEntrada
        {
            public function evaluar(string $preguntaNormalizada, Torneo $torneo): ?JsonResponse
            {
                return null;
            }
        });

        $this->preguntar($usuario)->assertOk();

        $this->assertCount(1, $this->llamadas);
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
    }

    // ---- Criterio 52: registro del resultado para el disyuntor ----

    private function registrador(): object
    {
        $doble = new class extends ResultadoParaDisyuntor
        {
            /** @var list<string> */
            public array $clases = [];

            public function registrar(string $clase): void
            {
                $this->clases[] = $clase;
            }
        };
        $this->app->instance(ResultadoParaDisyuntor::class, $doble);

        return $doble;
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function clasesDelResultado(): array
    {
        return [
            'respuesta con cita es exito' => ['cita', 'exito'],
            'no se es exito' => ['no_se', 'exito'],
            'no verificada es exito' => ['no_verificada', 'exito'],
            'tiempo agotado es falla' => ['timeout', 'falla'],
            'conexion es falla' => ['conexion', 'falla'],
            'http 5xx es falla' => ['http500', 'falla'],
            'respuesta invalida es inconclusa' => ['invalida', 'inconclusa'],
            'http 4xx sin otra regla es falla' => ['http404', 'falla'],
            'esquema no cumplido es inconclusa' => ['esquema', 'inconclusa'],
            'clave rechazada es apagar' => ['http401', 'apagar'],
            'limite de cloudflare es cupo' => ['cupo', 'cupo'],
        ];
    }

    #[DataProvider('clasesDelResultado')]
    public function test_criterio_52_el_punto_de_registro_recibe_la_clase_que_corresponde_a_cada_resultado(string $caso, string $clase): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();
        $registrador = $this->registrador();
        $simulado = match (true) {
            $caso === 'esquema' => fn () => Http::response(['success' => false, 'errors' => [['message' => "JSON Mode couldn't be met"]]], 400),
            preg_match('/^http\d{3}$/', $caso) === 1 && $caso !== 'http500' => fn () => Http::response(['success' => false, 'errors' => [['message' => 'x']]], (int) substr($caso, 4)),
            default => $this->simulacionDe($caso),
        };

        $this->preguntar($usuario, $simulado);

        $this->assertSame([$clase], $registrador->clases, 'Una consulta, un registro, con la clase del contrato');
    }

    public function test_criterio_52_un_pedido_rechazado_antes_de_llamar_a_la_ia_no_registra_nada_para_el_disyuntor(): void
    {
        $registrador = $this->registrador();

        $this->consultar($this->jugador())->assertStatus(403); // sin consentimiento
        $this->consultar($this->jugadorConsentido(), $this->cuerpo(['pregunta' => 'ab']))->assertStatus(422);

        $this->assertSame([], $registrador->clases);
    }

    public function test_criterio_52_sin_dobles_el_registro_no_hace_nada_y_la_consulta_responde_igual(): void
    {
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario);

        $respuesta->assertOk();
        $this->assertSame('respuesta_con_cita', $respuesta->json('tipo'));
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
    }
}
