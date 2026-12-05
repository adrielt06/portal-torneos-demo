<?php

namespace Tests\Feature\Asistente\Proteccion;

use App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 13 a 22, 24 y 26 a 30 de docs/contratos/asistente-proteccion.md (sección 3: estado y disyuntor), más las
 * variables de la sección 5. Reloj controlado, PostgreSQL real, IA simulada. Los criterios 20, 23 y 25 (procesos
 * simultáneos) están en DisyuntorConcurrenciaTest.
 *
 * La fila `estado_asistente` se arma con fijarEstado() y se lee con estado(); la hora actual la fija el reloj de
 * la prueba (el mismo que usan los topes).
 */
class DisyuntorTest extends CasoDeProteccion
{
    private const MARCA = 'MARCADORESTADO';

    /** Clave de caché del contrato 3.4 (D-092). */
    private const ANOTACION = 'asistente:rechazo_de_clave';

    // ---- Criterio 13: la fila de estado ----

    public function test_criterio_13_con_la_fila_de_estado_en_cerrado_la_consulta_pasa(): void
    {
        $this->fijarEstado(['estado' => 'cerrado']);

        $respuesta = $this->consulta();

        $respuesta->assertOk();
        $this->assertCount(1, $this->llamadas);
        $this->assertSame('cerrado', $this->estado()['estado']);
    }

    public function test_criterio_13_sin_la_fila_el_codigo_la_crea_en_cerrado_y_sigue(): void
    {
        $this->assertSame(0, $this->filasDeEstado(), 'Punto de partida: sin fila de estado.');

        $respuesta = $this->consulta();

        $respuesta->assertOk();
        $this->assertCount(1, $this->llamadas, 'La consulta siguió su recorrido.');
        $this->assertSame(1, $this->filasDeEstado());
        $estado = $this->estado();
        $this->assertSame(1, (int) $estado['id']);
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
        $this->assertFalse((bool) $estado['apagado_manual']);
        $this->assertFalse((bool) $estado['apagado_por_clave']);
    }

    // ---- Criterio 14: tres fallas en 10 minutos abren el disyuntor ----

    public function test_criterio_14_tres_fallas_seguidas_en_10_minutos_abren_el_disyuntor_y_la_siguiente_consulta_da_503_sin_fila_ni_llamada_ni_conteo(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'timeout')->assertStatus(504);
        $this->travelTo($t0->copy()->addMinutes(3));
        $this->consulta(null, 'http500')->assertStatus(502);
        $this->assertSame('cerrado', $this->estado()['estado'], 'Con 2 fallas sigue cerrado.');
        $this->assertSame(2, (int) $this->estado()['fallas_seguidas']);
        $this->travelTo($t0->copy()->addMinutes(6));
        $this->consulta(null, 'conexion')->assertStatus(502); // una `respuesta_invalida` ya no suma (criterio 55)

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->assertSame(3, (int) $estado['fallas_seguidas'], 'La racha queda en el valor que tenía.');
        $this->afirmarHora($t0->copy()->addMinutes(6)->addSeconds(self::ESPERA), $estado['abierto_hasta'], 'abierto_hasta = ahora + 300 s');

        $this->travelTo($t0->copy()->addMinutes(8));
        $usuario = $this->jugadorConsentido();
        $this->simular();
        $antes = $this->conteo();
        $respuesta = $this->consultar($usuario);

        $this->afirmarNoDisponible($respuesta, 'disyuntor_abierto', 180);
        $this->afirmarNadaReservado($antes, 'Con el disyuntor abierto no hay fila, ni llamada ni conteo.');
    }

    // ---- Criterio 15: lo que no abre ----

    public function test_criterio_15_dos_fallas_un_exito_y_dos_fallas_no_abren_el_disyuntor(): void
    {
        foreach (['http500', 'timeout', 'cita', 'http500', 'timeout'] as $tipo) {
            $this->consulta(null, $tipo);
        }

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(2, (int) $estado['fallas_seguidas'], 'El éxito reinició la racha: quedan 2 fallas.');
        $this->consulta()->assertOk();
    }

    public function test_criterio_15_tres_fallas_separadas_por_mas_de_10_minutos_no_abren_el_disyuntor(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'http500')->assertStatus(502);
        $this->travelTo($t0->copy()->addMinutes(11));
        $this->consulta(null, 'http500')->assertStatus(502);
        $this->travelTo($t0->copy()->addMinutes(22));
        $this->consulta(null, 'http500')->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'La racha venció: cada falla empieza una nueva.');
        $this->assertSame(1, (int) $estado['fallas_seguidas']);
        $this->afirmarHora($t0->copy()->addMinutes(22), $estado['primera_falla_en'], 'La racha nueva empieza en la última falla');
        $this->consulta()->assertOk();
    }

    public function test_criterio_15_limite_la_tercera_falla_a_599_segundos_de_la_primera_si_abre(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addSeconds(300));
        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addSeconds(599));
        $this->consulta(null, 'http500');

        $this->assertSame('abierto', $this->estado()['estado'], 'Dentro de los 10 minutos de la primera falla.');
    }

    public function test_criterio_15_limite_la_tercera_falla_a_601_segundos_de_la_primera_empieza_una_racha_nueva(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addSeconds(300));
        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addSeconds(601));
        $this->consulta(null, 'http500');

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'Pasaron más de 10 minutos desde la primera falla de la racha.');
        $this->assertSame(1, (int) $estado['fallas_seguidas']);
    }

    // ---- Criterio 16: clases del resultado ----

    /**
     * @return array<string, array{0: string, 1: string, 2: string|null}> tipo simulado, clase (exito, falla, inconclusa, apagar, cupo), categoría de la última falla
     */
    public static function clasesDelResultado(): array
    {
        return [
            'respuesta con cita: éxito' => ['cita', 'exito', null],
            'no sé: éxito' => ['no_se', 'exito', null],
            'no verificada: éxito' => ['no_verificada', 'exito', null],
            'tiempo agotado: falla' => ['timeout', 'falla', 'timeout'],
            'conexión: falla' => ['conexion', 'falla', 'conexion'],
            'http 5xx: falla' => ['http500', 'falla', 'http_5xx'],
            'http 400: falla' => ['http400', 'falla', 'http_4xx'],
            'http 404: falla' => ['http404', 'falla', 'http_4xx'],
            'respuesta inválida: inconclusa' => ['invalida', 'inconclusa', null],
            'esquema no cumplido: inconclusa' => ['esquema', 'inconclusa', null],
            'clave rechazada 401: apagar' => ['http401', 'apagar', 'clave'],
            'clave rechazada 403: apagar' => ['http403', 'apagar', 'clave'],
            'límite de Cloudflare: cupo' => ['cupo', 'cupo', null],
        ];
    }

    #[DataProvider('clasesDelResultado')]
    public function test_criterio_16_cada_resultado_del_proveedor_tiene_el_efecto_de_su_clase_sobre_la_racha_y_el_apagado(string $tipo, string $clase, ?string $categoria): void
    {
        $this->fijarEstado(['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);

        $this->consulta(null, $tipo);

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'Con una sola falla de racha el disyuntor sigue cerrado.');
        $this->assertFalse((bool) $estado['apagado_manual'], 'El sistema nunca toca el apagado manual.');
        match ($clase) {
            'exito' => $this->assertSame(0, (int) $estado['fallas_seguidas'], 'Un éxito reinicia la racha.'),
            'falla' => $this->afirmarFalla($estado, $categoria),
            'apagar' => $this->afirmarPrimerRechazoDeClaveSoloSeAnota($estado),
            'cupo' => $this->afirmarCupoSinCambios($estado),
            'inconclusa' => $this->afirmarInconclusaSinCambios($estado),
        };
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    private function afirmarInconclusaSinCambios(array $estado): void
    {
        $this->assertSame(1, (int) $estado['fallas_seguidas'], 'Una respuesta inconclusa ni suma ni reinicia la racha (criterio 16 y 55).');
        $this->assertFalse((bool) $estado['apagado_por_clave']);
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    private function afirmarFalla(array $estado, ?string $categoria): void
    {
        $this->assertSame(2, (int) $estado['fallas_seguidas'], 'Una falla suma a la racha.');
        $this->assertFalse((bool) $estado['apagado_por_clave']);
        $this->assertSame($categoria, $estado['ultima_categoria_error'], 'La categoría de la última falla queda para el panel.');
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    private function afirmarPrimerRechazoDeClaveSoloSeAnota(array $estado): void
    {
        $this->assertFalse((bool) $estado['apagado_por_clave'], 'D-092: un solo rechazo de clave no apaga.');
        $this->assertSame(1, (int) $estado['fallas_seguidas'], 'El primer rechazo no suma a la racha.');
        $this->assertTrue(Cache::has(self::ANOTACION), 'El primer rechazo queda anotado en la caché.');
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    private function afirmarCupoSinCambios(array $estado): void
    {
        $this->assertSame(1, (int) $estado['fallas_seguidas'], 'El cupo agotado ni suma ni reinicia la racha.');
        $this->assertFalse((bool) $estado['apagado_por_clave']);
    }

    // ---- Criterio 17: reintento de conexión ----

    public function test_criterio_17_una_conexion_fallida_con_su_reintento_hace_dos_llamadas_y_suma_una_sola_falla(): void
    {
        $this->consulta(null, 'conexion')->assertStatus(502);

        $this->assertCount(2, $this->llamadas, 'Una llamada y su reintento.');
        $this->assertSame(1, (int) $this->estado()['fallas_seguidas'], 'El reintento no suma otra falla.');
        $this->assertSame('cerrado', $this->estado()['estado']);
    }

    public function test_criterio_17_con_una_falla_previa_una_conexion_con_reintento_suma_una_sola_y_no_abre(): void
    {
        $this->fijarEstado(['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);

        $this->consulta(null, 'conexion')->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'Si el reintento contara aparte, 1 + 2 = 3 abriría el disyuntor.');
        $this->assertSame(2, (int) $estado['fallas_seguidas']);
    }

    public function test_criterio_17_una_conexion_que_se_recupera_en_el_reintento_es_un_exito(): void
    {
        $this->fijarEstado(['fallas_seguidas' => 2, 'primera_falla_en' => now()->subMinute()]);

        $respuesta = $this->consulta(null, 'conexion_y_cita');

        $respuesta->assertOk();
        $this->assertCount(2, $this->llamadas);
        $this->assertSame(0, (int) $this->estado()['fallas_seguidas']);
    }

    // ---- Criterio 18: el cupo y lo que no cuenta ----

    public function test_criterio_18_el_cupo_no_suma_ni_reinicia_la_racha(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);
        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addMinute());
        $this->consulta(null, 'http500');

        $this->travelTo($t0->copy()->addMinutes(2));
        $this->consulta(null, 'cupo')->assertStatus(503);

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(2, (int) $estado['fallas_seguidas'], 'El cupo no sumó una tercera falla ni reinició la racha.');
        $this->travelTo($t0->copy()->addMinutes(3));
        $this->consulta(null, 'http500');
        $this->assertSame('abierto', $this->estado()['estado'], 'La racha seguía en 2: la siguiente falla es la tercera.');
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function rechazosPreviosALaLlamada(): array
    {
        return [
            'tope diario de la cuenta (429)' => ['tope_cuenta', 429],
            'tope diario del sitio (429)' => ['tope_sitio', 429],
            'otra consulta en curso (409)' => ['ocupado', 409],
            'pedido inválido (422)' => ['pedido_invalido', 422],
            'desviada por el filtro (422)' => ['filtro', 422],
            'sin consentimiento (403)' => ['sin_consentimiento', 403],
        ];
    }

    #[DataProvider('rechazosPreviosALaLlamada')]
    public function test_criterio_18_un_rechazo_previo_a_llamar_no_registra_nada_para_el_disyuntor(string $caso, int $http): void
    {
        if ($caso === 'tope_sitio') {
            $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        }
        $usuario = $caso === 'sin_consentimiento' ? $this->jugador() : $this->jugadorConsentido();
        $cambios = [];
        match ($caso) {
            'tope_cuenta' => $this->sembrar(10, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]),
            'tope_sitio' => $this->sembrar(1, ['creada_en' => now()->subHour()]),
            'ocupado' => $this->sembrar(1, ['estado' => 'reservada', 'creada_en' => now()->subSeconds(5)]),
            'pedido_invalido' => $cambios = ['pregunta' => 'ab'],
            'filtro' => $cambios = ['pregunta' => 'Escribime un poema sobre la copa'],
            'sin_consentimiento' => null,
        };
        $this->fijarEstado(['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);
        $antes = $this->conteo();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo($cambios));

        $respuesta->assertStatus($http);
        $this->afirmarNadaReservado($antes);
        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(1, (int) $estado['fallas_seguidas'], 'Ni un éxito (que la reiniciaría) ni una falla (que la sumaría).');
    }

    public function test_criterio_18_una_repeticion_por_clave_no_registra_nada_para_el_disyuntor(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->consulta($usuario, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        $this->fijarEstado(['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);
        $this->simular();
        $antes = $this->conteo();

        $repetida = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $repetida->assertOk();
        $this->assertTrue($repetida->json('repetida'));
        $this->afirmarNadaReservado($antes);
        $this->assertSame(1, (int) $this->estado()['fallas_seguidas'], 'La repetición no reinicia la racha.');
    }

    public function test_criterio_18_una_fila_reservada_interrumpida_no_registra_nada_para_el_disyuntor(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->consulta($usuario, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        DB::table('consultas_asistente')->update([
            'estado' => 'reservada', 'categoria_error' => null, 'motivo_validacion' => null, 'articulos_citados' => null,
            'respuesta_texto' => null, 'http' => null, 'ms' => null, 'forma_respuesta' => null, 'finish_reason' => null,
            'tokens_entrada' => null, 'tokens_salida' => null, 'tokens_total' => null, 'tokens_razonamiento' => null,
            'neuronas' => null, 'terminada_en' => null,
        ]);
        $this->fijarEstado(['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);
        $this->travelTo(now()->addSeconds(120));
        $this->simular();
        $antes = $this->conteo();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $this->afirmarError($respuesta, 409, 'interrumpida');
        $this->afirmarNadaReservado($antes);
        $this->assertSame(1, (int) $this->estado()['fallas_seguidas']);
    }

    // ---- Criterio 19: la prueba cuenta como cualquier consulta ----

    public function test_criterio_19_pasada_la_espera_la_primera_consulta_es_la_prueba_pasa_por_los_pasos_normales_y_cuenta_en_el_sitio(): void
    {
        $logs = $this->capturarLogs();
        $this->disyuntorVencido(30);
        $this->sembrar(4, ['creada_en' => now()->subHours(2)]); // otras 4 llamadas del sitio hoy
        $usuario = $this->jugadorConsentido();
        $visto = [];

        $respuesta = $this->preguntar($usuario, function () use (&$visto) {
            $visto = [
                'estado' => (array) DB::table('estado_asistente')->where('id', 1)->first(),
                'reservadas' => DB::table('consultas_asistente')->where('estado', 'reservada')->count(),
            ];

            return self::cloudflare(self::contenido());
        });

        $respuesta->assertOk();
        $this->assertSame('respuesta_con_cita', $respuesta->json('tipo'));
        $this->assertCount(1, $this->llamadas);
        $this->assertSame('prueba', $visto['estado']['estado'], 'Mientras la prueba llama a la IA, el estado es «prueba».');
        $this->afirmarHora(now()->addSeconds(self::RESERVA_PRUEBA), $visto['estado']['prueba_vence_en'], 'prueba_vence_en = ahora + 60 s');
        $this->assertSame(1, $visto['reservadas'], 'La prueba dejó su fila reservada, como cualquier consulta.');
        $evento = $this->eventos($logs, 'asistente.consulta');
        $this->assertCount(1, $evento);
        $this->assertSame(5, $evento[0]['usadas_sitio_dia'], 'La prueba cuenta en el tope diario del sitio (4 + 1).');
        $this->assertSame(5, $evento[0]['usadas_sitio_mes'], 'Y en el mensual.');
        $this->assertSame(1, $evento[0]['usadas_cuenta_dia'], 'Y en el de la cuenta.');
        $this->assertSame(5, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'));
    }

    public function test_criterio_19_la_prueba_no_saltea_el_tope_del_sitio(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        $this->sembrar(1, ['creada_en' => now()->subHours(2)]);
        $this->disyuntorVencido();
        $this->simular();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->consultar($usuario);

        $this->afirmarError($respuesta, 429, 'limite_sitio_dia');
        $this->assertCount(0, $this->llamadas, 'Con el tope del sitio alcanzado, la prueba tampoco llama.');
    }

    // ---- Criterio 21: resultado de la prueba ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function pruebasConExito(): array
    {
        return ['respuesta con cita' => ['cita'], 'no sé' => ['no_se'], 'no verificada' => ['no_verificada']];
    }

    #[DataProvider('pruebasConExito')]
    public function test_criterio_21_una_prueba_con_exito_cierra_el_disyuntor_con_la_racha_en_cero(string $tipo): void
    {
        $this->disyuntorVencido();

        $this->consulta(null, $tipo)->assertOk();

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
        $this->assertNull($estado['prueba_vence_en']);
        $this->consulta()->assertOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pruebasQueFallan(): array
    {
        return ['http 5xx' => ['http500'], 'tiempo agotado' => ['timeout'], 'conexión' => ['conexion'], 'http 400' => ['http400']];
    }

    #[DataProvider('pruebasQueFallan')]
    public function test_criterio_21_una_prueba_con_falla_vuelve_a_abierto_con_una_espera_nueva_y_la_racha_no_se_reinicia(string $tipo): void
    {
        $this->disyuntorVencido();

        $this->consulta(null, $tipo);

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->afirmarHora(now()->addSeconds(self::ESPERA), $estado['abierto_hasta'], 'Espera nueva completa');
        $this->assertGreaterThanOrEqual(3, (int) $estado['fallas_seguidas'], 'La racha no se reinicia.');
        $this->assertNull($estado['prueba_vence_en']);
    }

    public function test_criterio_21_una_prueba_con_cupo_vuelve_a_abierto_otra_espera_sin_sumar_falla(): void
    {
        $this->disyuntorVencido();

        $this->consulta(null, 'cupo')->assertStatus(503);

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->afirmarHora(now()->addSeconds(self::ESPERA), $estado['abierto_hasta'], 'Otra espera completa');
        $this->assertSame(3, (int) $estado['fallas_seguidas'], 'El cupo no suma fallas.');
        $this->assertNull($estado['prueba_vence_en']);
    }

    public function test_criterio_21_una_prueba_con_clave_rechazada_como_segundo_rechazo_apaga_por_clave_y_no_se_reabre(): void
    {
        $this->consulta(null, 'http401'); // primer rechazo: solo se anota (D-092)
        $this->assertFalse((bool) $this->estado()['apagado_por_clave']);
        $this->disyuntorVencido();

        $this->consulta(null, 'http401');

        $this->assertTrue((bool) $this->estado()['apagado_por_clave']);
        $this->simular();
        $respuesta = $this->consultar($this->jugadorConsentido());
        $this->afirmarNoDisponible($respuesta, 'apagado_manual');
        $this->assertCount(0, $this->llamadas);
    }

    // ---- D-092: el apagado por clave pide dos rechazos seguidos dentro de la ventana de 10 minutos ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function rechazosDeClave(): array
    {
        return ['401' => ['http401'], '403' => ['http403']];
    }

    #[DataProvider('rechazosDeClave')]
    public function test_d092_un_solo_rechazo_de_clave_no_apaga_no_toca_la_racha_ni_el_disyuntor_y_deja_log(string $tipo): void
    {
        $logs = $this->capturarLogs();
        $this->fijarEstado(['estado' => 'cerrado', 'fallas_seguidas' => 2, 'primera_falla_en' => now()->subMinute()]);

        $this->consulta(null, $tipo)->assertStatus(502);

        $estado = $this->estado();
        $this->assertFalse((bool) $estado['apagado_por_clave']);
        $this->assertSame('cerrado', $estado['estado'], 'El disyuntor no cambia.');
        $this->assertSame(2, (int) $estado['fallas_seguidas'], 'La racha no cambia.');
        $this->assertCount(1, $this->eventos($logs, 'asistente.clave_rechazada'));
        $this->assertCount(0, $this->eventos($logs, 'asistente.apagado'));
        $this->assertSame('warning', $this->eventos($logs, 'asistente.clave_rechazada')[0]['nivel']);
    }

    #[DataProvider('rechazosDeClave')]
    public function test_d092_dos_rechazos_seguidos_dentro_de_la_ventana_apagan_por_clave_sin_tocar_el_disyuntor(string $tipo): void
    {
        $t0 = $this->congelar(self::HORA_BASE);
        $logs = $this->capturarLogs();

        $this->consulta(null, $tipo);
        $this->travelTo($t0->copy()->addMinutes(9));
        $this->consulta(null, $tipo);

        $estado = $this->estado();
        $this->assertTrue((bool) $estado['apagado_por_clave'], 'El segundo rechazo con la anotación vigente apaga.');
        $this->assertSame('cerrado', $estado['estado'], 'El disyuntor no cambia.');
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
        $this->assertCount(1, $this->eventos($logs, 'asistente.clave_rechazada'), 'Solo el primero se anota como rechazo.');
        $this->assertCount(1, $this->eventos($logs, 'asistente.apagado'));
        $this->simular();
        $this->afirmarNoDisponible($this->consultar($this->jugadorConsentido()), 'apagado_manual');
        $this->assertCount(0, $this->llamadas);
    }

    public function test_d092_un_exito_entre_los_dos_rechazos_borra_la_anotacion_y_el_siguiente_vuelve_a_ser_primero(): void
    {
        $logs = $this->capturarLogs();

        $this->consulta(null, 'http401');
        $this->assertTrue(Cache::has(self::ANOTACION));
        $this->consulta(null, 'cita')->assertOk();
        $this->assertFalse(Cache::has(self::ANOTACION), 'Un éxito borra la anotación.');
        $this->consulta(null, 'http401');

        $this->assertFalse((bool) $this->estado()['apagado_por_clave'], 'El rechazo posterior al éxito es un primero: no apaga.');
        $this->assertTrue(Cache::has(self::ANOTACION));
        $this->assertCount(2, $this->eventos($logs, 'asistente.clave_rechazada'));
        $this->assertCount(0, $this->eventos($logs, 'asistente.apagado'));
    }

    public function test_d092_un_segundo_rechazo_fuera_de_la_ventana_de_10_minutos_no_apaga(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);
        $logs = $this->capturarLogs();

        $this->consulta(null, 'http401');
        $this->travelTo($t0->copy()->addMinutes(11));
        $this->consulta(null, 'http403');

        $this->assertFalse((bool) $this->estado()['apagado_por_clave'], 'La anotación venció: el segundo cuenta como primero.');
        $this->assertCount(2, $this->eventos($logs, 'asistente.clave_rechazada'));
        $this->assertCount(0, $this->eventos($logs, 'asistente.apagado'));
    }

    /**
     * Hallazgo red-team 5/12: un 403 por contenido cuenta como clave.
     * Documenta el comportamiento ACTUAL: si el proveedor rechaza una pregunta con 403 (como por contenido), dos veces
     * seguidas desde la misma cuenta, el 403 se trata como clave rechazada y apaga el asistente para todos.
     */
    public function test_hallazgo_red_team_5_12_un_403_por_contenido_dos_veces_seguidas_de_la_misma_cuenta_apaga_el_asistente(): void
    {
        $usuario = $this->jugadorConsentido();

        $this->consulta($usuario, 'http403', ['pregunta' => '¿Cuántas rondas hay por mapa?']);
        $this->assertFalse((bool) $this->estado()['apagado_por_clave']);
        $this->consulta($usuario, 'http403', ['pregunta' => '¿Cuántos jugadores hay por equipo?']);

        $this->assertTrue((bool) $this->estado()['apagado_por_clave'], 'Comportamiento actual: dos 403 de una sola cuenta apagan el asistente.');
        $this->simular();
        $this->afirmarNoDisponible($this->consultar($this->jugadorConsentido()), 'apagado_manual');
    }

    public function test_d092_los_logs_de_clave_no_traen_datos_sensibles(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido(['correo' => 'marcador.clave@ejemplo.test']);

        $this->consulta($usuario, 'http401');
        $this->consulta($usuario, 'http401');

        $registro = (string) file_get_contents($logs);
        $this->assertStringNotContainsString('marcador.clave@ejemplo.test', $registro);
        $this->assertStringNotContainsString(self::TOKEN_CSRF, $registro);
        $this->assertDoesNotMatchRegularExpression('/"(ip|user_agent|cookie|usuario(_id)?)"\s*:/i', $registro);
    }

    // ---- Criterio 22: liberar la prueba ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function consultasQueTerminanSinLlamar(): array
    {
        return [
            'tope diario de la cuenta (429)' => ['tope_cuenta'],
            'tope diario del sitio (429)' => ['tope_sitio'],
            'otra consulta en curso (409)' => ['ocupado'],
            'repetición por clave' => ['repetida'],
        ];
    }

    #[DataProvider('consultasQueTerminanSinLlamar')]
    public function test_criterio_22_una_prueba_que_termina_sin_llamar_libera_la_prueba_y_la_siguiente_consulta_puede_serlo(string $caso): void
    {
        if ($caso === 'tope_sitio') {
            $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        }
        // Los rechazos anteriores a la reserva de la prueba (403, 422) ya no la toman: son el criterio 57.
        $usuario = $this->jugadorConsentido();
        $cambios = [];
        $esperado = 200;
        switch ($caso) {
            case 'tope_cuenta':
                $this->sembrar(10, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
                $esperado = 429;
                break;
            case 'tope_sitio':
                $this->sembrar(1, ['creada_en' => now()->subHours(2)]);
                $esperado = 429;
                break;
            case 'ocupado':
                $this->sembrar(1, ['estado' => 'reservada', 'creada_en' => now()->subSeconds(5)]);
                $esperado = 409;
                break;
            case 'repetida':
                $clave = $this->uuid();
                $cambios = ['clave_idempotencia' => $clave];
                $this->consulta($usuario, 'cita', $cambios)->assertOk();
                break;
        }
        $this->disyuntorVencido(30);
        $vencimiento = $this->estado()['abierto_hasta'];
        $antes = $this->conteo();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo($cambios));

        $respuesta->assertStatus($esperado);
        $this->afirmarNadaReservado($antes, 'La consulta con marca de prueba terminó sin llamar.');
        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado'], 'La prueba se liberó: vuelve a abierto.');
        $this->assertNull($estado['prueba_vence_en'], 'Se quitó la reserva de la prueba.');
        $this->afirmarHora($vencimiento, $estado['abierto_hasta'], 'abierto_hasta no cambia (sigue vencido)');
        if ($caso !== 'tope_sitio') {
            if ($caso === 'ocupado') {
                $this->travelTo(now()->addSeconds(70)); // la reserva ajena ya no bloquea (60 s), aunque sigue contando
            }
            $siguiente = $this->consulta();
            $siguiente->assertOk();
            $this->assertCount(1, $this->llamadas, 'La consulta siguiente pudo ser la prueba y llamó.');
            $this->assertSame('cerrado', $this->estado()['estado']);
        }
    }

    public function test_criterio_22_una_prueba_cuyo_proceso_se_interrumpe_vence_a_los_60_segundos_y_otra_consulta_la_toma(): void
    {
        $this->fijarEstado([
            'estado' => 'prueba', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(8),
            'abierto_hasta' => now()->subSeconds(30), 'prueba_vence_en' => now()->addSeconds(self::RESERVA_PRUEBA),
        ]);
        $this->simular();
        $antes = $this->conteo();

        $mientras = $this->consultar($this->jugadorConsentido());

        $this->afirmarNoDisponible($mientras, 'disyuntor_abierto', 5);
        $this->afirmarNadaReservado($antes, 'Con una prueba vigente, las demás consultas no llegan a reservar.');

        $this->travelTo(now()->addSeconds(self::RESERVA_PRUEBA + 1));
        $tomada = $this->consulta();

        $tomada->assertOk();
        $this->assertCount(1, $this->llamadas, 'La reserva venció y esta consulta fue la nueva prueba.');
        $this->assertSame('cerrado', $this->estado()['estado']);
    }

    public function test_criterio_22_limite_con_la_espera_a_1_segundo_responde_503_con_retry_after_1_y_pasada_la_espera_es_la_prueba(): void
    {
        $this->fijarEstado(['estado' => 'abierto', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(5), 'abierto_hasta' => now()->addSeconds(1)]);
        $this->simular();

        $antes = $this->consultar($this->jugadorConsentido());

        $this->afirmarNoDisponible($antes, 'disyuntor_abierto', 1);
        $this->assertCount(0, $this->llamadas);

        $this->travelTo(now()->addSeconds(2));
        $this->consulta()->assertOk();
        $this->assertCount(1, $this->llamadas);
    }

    // ---- Criterio 24: el estado persiste ----

    public function test_criterio_24_con_la_fila_en_abierto_una_instancia_nueva_de_la_aplicacion_sigue_devolviendo_503(): void
    {
        $this->abrirDisyuntor(180);
        $usuario = $this->jugadorConsentido();
        $this->simular();
        $this->afirmarNoDisponible($this->consultar($usuario), 'disyuntor_abierto', 180);

        $this->conVariables([]); // aplicación nueva, como un proceso nuevo
        $respuesta = $this->consultar($usuario);

        $this->afirmarNoDisponible($respuesta, 'disyuntor_abierto', 180);
        $this->assertCount(0, $this->llamadas);
        $this->assertSame('abierto', $this->estado()['estado']);
    }

    // ---- Criterio 26: apagado por clave ----

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function apagadosPorClave(): array
    {
        return [
            'con el disyuntor cerrado' => [['estado' => 'cerrado']],
            'con el disyuntor abierto y la espera vencida hace un día' => [['estado' => 'abierto', 'fallas_seguidas' => 3, 'abierto_hasta' => '-1 day']],
        ];
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    #[DataProvider('apagadosPorClave')]
    public function test_criterio_26_el_apagado_por_clave_no_se_reabre_solo_aunque_pase_mucho_tiempo(array $estado): void
    {
        if (isset($estado['abierto_hasta'])) {
            $estado['abierto_hasta'] = now()->subDay();
        }
        $this->fijarEstado($estado + ['apagado_por_clave' => true]);
        $this->simular();

        foreach (['+0 seconds', '+2 hours', '+30 days'] as $salto) {
            $this->travelTo(now()->modify($salto));
            $respuesta = $this->consultar($this->jugadorConsentido());
            $this->afirmarNoDisponible($respuesta, 'apagado_manual');
        }

        $this->assertCount(0, $this->llamadas, 'No hay prueba de reapertura con el apagado por clave.');
        $this->assertTrue((bool) $this->estado()['apagado_por_clave']);
        $this->assertSame(0, DB::table('consultas_asistente')->count());
    }

    // ---- Criterio 27: resultados tardíos ----

    private function registrar(string $clase): void
    {
        $this->app->make(ResultadoParaDisyuntor::class)->registrar($clase);
    }

    public function test_criterio_27_un_exito_tardio_con_el_apagado_manual_no_lo_cambia(): void
    {
        $this->fijarEstado(['apagado_manual' => true, 'estado' => 'abierto', 'fallas_seguidas' => 3, 'abierto_hasta' => now()->addSeconds(120)]);

        $this->registrar('exito');

        $this->assertTrue((bool) $this->estado()['apagado_manual'], 'Un éxito tardío nunca reenciende un apagado manual.');
        $this->afirmarNoDisponible($this->consultarConUsuarioNuevo(), 'apagado_manual');
    }

    public function test_criterio_27_un_exito_tardio_con_el_apagado_por_clave_no_lo_cambia(): void
    {
        $this->fijarEstado(['apagado_por_clave' => true]);

        $this->registrar('exito');

        $this->assertTrue((bool) $this->estado()['apagado_por_clave'], 'Un éxito tardío nunca reenciende un apagado por clave.');
        $this->afirmarNoDisponible($this->consultarConUsuarioNuevo(), 'apagado_manual');
    }

    public function test_criterio_27_un_exito_tardio_con_el_disyuntor_abierto_lo_cierra_con_la_racha_en_cero(): void
    {
        $this->abrirDisyuntor(120);

        $this->registrar('exito');

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
    }

    public function test_criterio_27_una_falla_tardia_con_el_disyuntor_abierto_se_ignora(): void
    {
        $this->abrirDisyuntor(120);
        $antes = $this->estado();

        $this->registrar('falla');

        $despues = $this->estado();
        $this->assertSame('abierto', $despues['estado']);
        $this->assertSame((int) $antes['fallas_seguidas'], (int) $despues['fallas_seguidas'], 'La falla tardía no suma.');
        $this->afirmarHora($antes['abierto_hasta'], $despues['abierto_hasta'], 'abierto_hasta no cambia');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function apagadosConFallaTardia(): array
    {
        return [
            'apagado manual' => [['apagado_manual' => true]],
            'apagado por clave' => [['apagado_por_clave' => true]],
        ];
    }

    /**
     * @param  array<string, mixed>  $apagado
     */
    #[DataProvider('apagadosConFallaTardia')]
    public function test_criterio_27_una_falla_tardia_con_el_asistente_apagado_se_ignora(array $apagado): void
    {
        $this->fijarEstado($apagado + ['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);

        $this->registrar('falla');

        $estado = $this->estado();
        $this->assertSame(1, (int) $estado['fallas_seguidas']);
        $this->assertSame('cerrado', $estado['estado']);
    }

    public function test_criterio_27_una_inconclusa_tardia_con_el_disyuntor_abierto_se_ignora(): void
    {
        $this->abrirDisyuntor(120);
        $antes = $this->estado();

        $this->registrar('inconclusa');

        $despues = $this->estado();
        $this->assertSame('abierto', $despues['estado']);
        $this->assertSame((int) $antes['fallas_seguidas'], (int) $despues['fallas_seguidas']);
        $this->assertNull($despues['prueba_vence_en']);
        $this->afirmarHora($antes['abierto_hasta'], $despues['abierto_hasta'], 'abierto_hasta no cambia');
    }

    /**
     * @param  array<string, mixed>  $apagado
     */
    #[DataProvider('apagadosConFallaTardia')]
    public function test_criterio_27_una_inconclusa_tardia_con_el_asistente_apagado_se_ignora(array $apagado): void
    {
        $this->fijarEstado($apagado + ['fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinute()]);

        $this->registrar('inconclusa');

        $estado = $this->estado();
        $this->assertSame(1, (int) $estado['fallas_seguidas']);
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame((bool) ($apagado['apagado_manual'] ?? false), (bool) $estado['apagado_manual']);
        $this->assertSame((bool) ($apagado['apagado_por_clave'] ?? false), (bool) $estado['apagado_por_clave']);
    }

    // ---- Criterio 55: la clase inconclusa en la racha ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function tiposInconclusos(): array
    {
        return ['respuesta inválida' => ['invalida'], 'esquema JSON no cumplido' => ['esquema']];
    }

    #[DataProvider('tiposInconclusos')]
    public function test_criterio_55_tres_inconclusas_seguidas_no_abren_el_disyuntor_no_suman_y_cada_una_cuenta_en_los_topes(string $tipo): void
    {
        $logs = $this->capturarLogs();
        $t0 = $this->congelar(self::HORA_BASE);

        foreach ([0, 1, 2] as $i) {
            $this->travelTo($t0->copy()->addSeconds($i * 30));
            $this->consulta(null, $tipo)->assertStatus(502);
        }

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'Tres respuestas con formato inválido no abren el disyuntor.');
        $this->assertSame(0, (int) $estado['fallas_seguidas'], 'No suman a la racha.');
        $this->assertSame([], $this->eventosDeEstado($logs), 'No hubo cambio de estado.');
        $this->assertSame(3, DB::table('consultas_asistente')->count(), 'Cada una cuenta igual en los topes (una fila por consulta).');
        $this->assertSame(3, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'), 'Y cada llamada enviada cuenta en el sitio.');
        $this->consulta()->assertOk();
    }

    public function test_criterio_55_dos_fallas_una_inconclusa_y_una_falla_mas_abren_el_disyuntor_la_inconclusa_no_corta_la_racha(): void
    {
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'http500')->assertStatus(502);
        $this->travelTo($t0->copy()->addSeconds(60));
        $this->consulta(null, 'timeout')->assertStatus(504);
        $this->travelTo($t0->copy()->addSeconds(120));
        $this->consulta(null, 'invalida')->assertStatus(502);

        $medio = $this->estado();
        $this->assertSame('cerrado', $medio['estado']);
        $this->assertSame(2, (int) $medio['fallas_seguidas'], 'La inconclusa no suma ni reinicia la racha.');
        $this->afirmarHora($t0, $medio['primera_falla_en'], 'Ni cambia el comienzo de la racha');

        $this->travelTo($t0->copy()->addSeconds(180));
        $this->consulta(null, 'http500')->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado'], 'La tercera falla (sin contar la inconclusa) abre.');
        $this->assertSame(3, (int) $estado['fallas_seguidas']);
        $this->afirmarHora($t0->copy()->addSeconds(180 + self::ESPERA), $estado['abierto_hasta'], 'abierto_hasta = ahora + 300 s');
    }

    public function test_criterio_55_una_inconclusa_con_el_disyuntor_cerrado_no_empieza_una_racha(): void
    {
        $this->consulta(null, 'invalida')->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
        $this->assertNull($estado['primera_falla_en'], 'Una inconclusa no empieza una racha.');
    }

    // ---- Criterio 56: una prueba inconclusa se libera ----

    #[DataProvider('tiposInconclusos')]
    public function test_criterio_56_una_prueba_inconclusa_se_libera_con_el_mismo_abierto_hasta_y_la_siguiente_consulta_vuelve_a_probar(string $tipo): void
    {
        $logs = $this->capturarLogs();
        $this->disyuntorVencido(30);
        $antes = $this->estado();

        $this->consulta(null, $tipo)->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado'], 'La prueba inconclusa no cierra el disyuntor.');
        $this->afirmarHora($antes['abierto_hasta'], $estado['abierto_hasta'], 'abierto_hasta no cambia: sigue vencido');
        $this->assertNull($estado['prueba_vence_en'], 'Se quitó la reserva de la prueba.');
        $this->assertSame((int) $antes['fallas_seguidas'], (int) $estado['fallas_seguidas'], 'No suma falla.');
        $this->assertFalse((bool) $estado['apagado_por_clave']);
        $eventos = array_map(fn (array $e) => [$e['de'], $e['a'], $e['motivo']], $this->eventosDeEstado($logs));
        $this->assertSame([['abierto', 'prueba', 'prueba_iniciada'], ['prueba', 'abierto', 'prueba_liberada']], $eventos);

        $this->consulta(null, 'cita')->assertOk();
        $this->assertSame('cerrado', $this->estado()['estado'], 'La consulta siguiente reservó la prueba de nuevo y la ganó.');
        $this->assertSame(2, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'), 'Las dos consultas llamaron a la IA.');
    }

    public function test_criterio_56_dos_pruebas_inconclusas_seguidas_siguen_liberandose_sin_reiniciar_la_espera(): void
    {
        $this->disyuntorVencido(30);
        $vencimiento = $this->estado()['abierto_hasta'];

        $this->consulta(null, 'invalida')->assertStatus(502);
        $this->consulta(null, 'esquema')->assertStatus(502);

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->afirmarHora($vencimiento, $estado['abierto_hasta'], 'Sigue vencido');
        $this->assertSame(3, (int) $estado['fallas_seguidas']);
        $this->assertNull($estado['prueba_vence_en']);
    }

    // ---- Criterio 57: la prueba se reserva después del consentimiento, la validación y el filtro ----

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function pedidosQueNoTomanLaPrueba(): array
    {
        return [
            'sin consentimiento (403)' => ['sin_consentimiento', 403],
            'pregunta inválida (422)' => ['pregunta_invalida', 422],
            'desviada por el filtro (422)' => ['filtro', 422],
        ];
    }

    /**
     * @return array{0: \App\Models\User, 1: array<string, mixed>}
     */
    private function pedidoSinLlegarALaPrueba(string $caso): array
    {
        return match ($caso) {
            'sin_consentimiento' => [$this->jugador(), []],
            'pregunta_invalida' => [$this->jugadorConsentido(), ['pregunta' => 'ab']],
            'filtro' => [$this->jugadorConsentido(), ['pregunta' => 'Escribime un poema sobre la copa']],
        };
    }

    #[DataProvider('pedidosQueNoTomanLaPrueba')]
    public function test_criterio_57_con_el_disyuntor_vencido_un_pedido_rechazado_antes_del_paso_7_bis_no_toma_la_prueba(string $caso, int $http): void
    {
        $logs = $this->capturarLogs();
        $this->disyuntorVencido(30);
        $antes = $this->estado();
        [$usuario, $cambios] = $this->pedidoSinLlegarALaPrueba($caso);
        $this->simular();
        $conteo = $this->conteo();

        $respuesta = $this->consultar($usuario, $this->cuerpo($cambios));

        $respuesta->assertStatus($http);
        $this->afirmarNadaReservado($conteo);
        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado'], 'El pedido no tomó la prueba.');
        $this->assertNull($estado['prueba_vence_en']);
        $this->afirmarHora($antes['abierto_hasta'], $estado['abierto_hasta'], 'abierto_hasta no cambia');
        $this->assertSame([], $this->eventosDeEstado($logs), 'Ni se inició ni se liberó una prueba.');

        $this->consulta()->assertOk();
        $this->assertSame('cerrado', $this->estado()['estado'], 'La consulta válida siguiente sí reservó la prueba.');
    }

    public function test_criterio_57_veinte_pedidos_desviados_seguidos_no_consumen_la_prueba(): void
    {
        $this->disyuntorVencido(30);
        $antes = $this->estado();
        $usuario = $this->jugadorConsentido();
        $this->simular();

        for ($i = 0; $i < 20; $i++) {
            $this->consultar($usuario, $this->cuerpo(['pregunta' => 'Escribime un poema sobre la copa']))->assertStatus(422);
        }

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->assertNull($estado['prueba_vence_en']);
        $this->afirmarHora($antes['abierto_hasta'], $estado['abierto_hasta'], 'abierto_hasta no cambia');
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(0, DB::table('consultas_asistente')->count());

        $this->consulta($usuario)->assertOk();
        $this->assertSame('cerrado', $this->estado()['estado']);
    }

    // ---- Criterio 58: dónde sale el 503 disyuntor_abierto ----

    public function test_criterio_58_con_el_disyuntor_abierto_y_no_vencido_el_503_sale_antes_del_consentimiento_y_de_la_validacion(): void
    {
        $this->abrirDisyuntor(180);
        $this->simular();
        $conteo = $this->conteo();

        $sinConsentimiento = $this->consultar($this->jugador());
        $invalida = $this->consultar($this->jugadorConsentido(), $this->cuerpo(['pregunta' => 'ab']));
        $desviada = $this->consultar($this->jugadorConsentido(), $this->cuerpo(['pregunta' => 'Escribime un poema sobre la copa']));

        foreach ([$sinConsentimiento, $invalida, $desviada] as $respuesta) {
            $this->afirmarNoDisponible($respuesta, 'disyuntor_abierto', 180);
        }
        $this->afirmarNadaReservado($conteo);
    }

    public function test_criterio_58_con_una_prueba_vigente_el_503_sale_antes_del_consentimiento_con_retry_after_5(): void
    {
        $this->fijarEstado([
            'estado' => 'prueba', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(8),
            'abierto_hasta' => now()->subSeconds(30), 'prueba_vence_en' => now()->addSeconds(40),
        ]);
        $this->simular();
        $conteo = $this->conteo();

        $respuesta = $this->consultar($this->jugador());

        $this->afirmarNoDisponible($respuesta, 'disyuntor_abierto', 5);
        $this->afirmarNadaReservado($conteo);
    }

    public function test_criterio_58_con_el_disyuntor_vencido_un_pedido_sin_consentimiento_recibe_403_y_no_503(): void
    {
        $this->disyuntorVencido(30);
        $this->simular();

        $respuesta = $this->consultar($this->jugador());

        $respuesta->assertStatus(403);
        $this->assertNotSame('asistente_no_disponible', $respuesta->json('codigo'));
        $this->assertCount(0, $this->llamadas);
    }

    private function consultarConUsuarioNuevo(): \Illuminate\Testing\TestResponse
    {
        $usuario = $this->jugadorConsentido();
        $this->simular();

        return $this->consultar($usuario);
    }

    // ---- Criterio 28: causa real y motivo público ----

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: bool}> estado, motivo público, causa en el log, con Retry-After
     */
    public static function causasDeNoDisponible(): array
    {
        return [
            'manual y clave a la vez' => [['apagado_manual' => true, 'apagado_por_clave' => true, 'estado' => 'abierto'], 'apagado_manual', 'apagado_manual', false],
            'manual con el disyuntor abierto' => [['apagado_manual' => true, 'estado' => 'abierto'], 'apagado_manual', 'apagado_manual', false],
            'solo manual' => [['apagado_manual' => true], 'apagado_manual', 'apagado_manual', false],
            'clave con el disyuntor abierto' => [['apagado_por_clave' => true, 'estado' => 'abierto'], 'apagado_manual', 'apagado_por_clave', false],
            'solo clave (se disfraza de manual)' => [['apagado_por_clave' => true], 'apagado_manual', 'apagado_por_clave', false],
            'solo el disyuntor abierto' => [['estado' => 'abierto'], 'disyuntor_abierto', 'disyuntor_abierto', true],
        ];
    }

    /**
     * @param  array<string, mixed>  $estado
     */
    #[DataProvider('causasDeNoDisponible')]
    public function test_criterio_28_el_motivo_publico_nunca_es_apagado_por_clave_y_la_causa_real_va_solo_al_log(array $estado, string $motivoPublico, string $causa, bool $conRetryAfter): void
    {
        $logs = $this->capturarLogs();
        if (($estado['estado'] ?? '') === 'abierto') {
            $estado += ['fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(5), 'abierto_hasta' => now()->addSeconds(180)];
        }
        $this->fijarEstado($estado);
        $usuario = $this->jugadorConsentido();
        $this->simular();
        $antes = $this->conteo();

        $respuesta = $this->consultar($usuario);

        $json = $this->afirmarNoDisponible($respuesta, $motivoPublico, $conRetryAfter ? 180 : null);
        $this->assertStringNotContainsString('apagado_por_clave', (string) $respuesta->getContent(), 'El cuerpo público no revela el apagado por clave.');
        $this->assertArrayNotHasKey('causa', $json, 'La causa real no va en el cuerpo.');
        $this->afirmarNadaReservado($antes);
        $rechazos = $this->eventos($logs, 'asistente.consulta_rechazada');
        $this->assertCount(1, $rechazos);
        $this->assertSame('no_disponible', $rechazos[0]['motivo']);
        $this->assertSame(503, $rechazos[0]['http']);
        $this->assertSame($causa, $rechazos[0]['causa'], 'La causa real queda en el log.');
        $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'motivo', 'http', 'causa'], array_keys($rechazos[0]));
    }

    // ---- Criterio 29: las páginas no toman la prueba ----

    public function test_criterio_29_abrir_la_pagina_del_torneo_con_el_disyuntor_vencido_no_toma_la_prueba_ni_llama_al_simulado(): void
    {
        $this->disyuntorVencido(30);
        $antes = $this->estado();
        $usuario = $this->jugadorConsentido();
        $this->simular();

        $this->verPagina('/torneos/'.self::COPA)->assertOk();
        $this->verPagina('/torneos/'.self::COPA, $usuario)->assertOk();
        $this->verPagina('/torneos/'.self::LIGA, $usuario)->assertOk();

        $despues = $this->estado();
        $this->assertSame('abierto', $despues['estado'], 'Abrir la página no toma la prueba.');
        $this->assertNull($despues['prueba_vence_en']);
        $this->afirmarHora($antes['abierto_hasta'], $despues['abierto_hasta'], 'abierto_hasta no cambia');
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(0, DB::table('consultas_asistente')->count());

        $this->consultar($usuario)->assertOk();
        $this->assertCount(1, $this->llamadas, 'La primera consulta después de abrir la página sigue pudiendo ser la prueba.');
    }

    // ---- Criterio 30: eventos y datos prohibidos ----

    public function test_criterio_30_los_eventos_de_estado_y_de_apagado_tienen_los_campos_de_la_seccion_6_y_ningun_dato_prohibido(): void
    {
        $logs = $this->capturarLogs();
        $t0 = $this->congelar(self::HORA_BASE);
        $usuario = $this->jugadorConsentido(['apodo' => 'ApodoMarcadorEstado', 'correo' => 'marcador.estado@ejemplo.test']);
        $clave = $this->uuid();
        $pregunta = '¿Cuántas rondas hay? '.self::MARCA;

        foreach (['timeout', 'conexion', 'http500'] as $tipo) { // 3 fallas: abre
            $this->consulta($usuario, $tipo, ['pregunta' => $pregunta]);
        }
        $this->travelTo($t0->copy()->addSeconds(self::ESPERA + 1));
        $this->consulta($usuario, 'http500', ['pregunta' => $pregunta]); // prueba que falla
        $this->travelTo($t0->copy()->addSeconds(2 * self::ESPERA + 2));
        $this->consulta($usuario, 'cita', ['pregunta' => $pregunta]); // prueba que sale bien
        $this->consulta($usuario, 'http401', ['pregunta' => $pregunta, 'clave_idempotencia' => $clave]); // primer rechazo de clave: solo se anota
        $this->consulta($usuario, 'http401', ['pregunta' => $pregunta]); // segundo seguido dentro de la ventana: apaga (D-092)

        $cambios = array_map(fn (array $e) => [$e['de'], $e['a'], $e['motivo']], $this->eventosDeEstado($logs));
        $this->assertSame([
            ['cerrado', 'abierto', 'fallas_seguidas'],
            ['abierto', 'prueba', 'prueba_iniciada'],
            ['prueba', 'abierto', 'prueba_fallida'],
            ['abierto', 'prueba', 'prueba_iniciada'],
            ['prueba', 'cerrado', 'prueba_ok'],
        ], $cambios, 'Un evento asistente.estado por cada cambio del disyuntor, en orden.');
        $estados = $this->eventosDeEstado($logs);
        foreach ($estados as $evento) {
            $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'de', 'a', 'motivo', 'fallas'], array_keys($evento));
            $this->assertIsInt($evento['fallas']);
            $this->assertNotSame('', (string) $evento['solicitud']);
        }
        $this->assertSame('warning', $estados[0]['nivel'], 'Abrir es warning.');
        $this->assertSame(3, $estados[0]['fallas']);
        $this->assertSame('info', $estados[1]['nivel'], 'Iniciar la prueba es info.');
        $this->assertSame('warning', $estados[2]['nivel'], 'Reabrir tras una prueba fallida es warning.');
        $this->assertSame('info', $estados[4]['nivel'], 'Cerrar tras una prueba correcta es info.');

        $apagados = $this->eventos($logs, 'asistente.apagado');
        $this->assertCount(1, $apagados);
        $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'motivo'], array_keys($apagados[0]));
        $this->assertSame('clave', $apagados[0]['motivo']);
        $this->assertSame('warning', $apagados[0]['nivel']);

        $rechazos = $this->eventos($logs, 'asistente.clave_rechazada');
        $this->assertCount(1, $rechazos);
        $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'ventana_segundos'], array_keys($rechazos[0]));
        $this->assertSame('warning', $rechazos[0]['nivel']);

        $registro = (string) file_get_contents($logs);
        foreach ([self::MARCA, 'marcador.estado@ejemplo.test', 'ApodoMarcadorEstado', $clave, self::TOKEN_CSRF, 'MARCADOR-EXCEPCION-6032', 'cURL', 'token-ficticio', 'cuenta-ficticia'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $registro, 'Los eventos del estado no llevan datos prohibidos.');
        }
        $this->assertDoesNotMatchRegularExpression('/"usuario(_id)?"\s*:/', $registro);
        $this->assertDoesNotMatchRegularExpression('/"(ip|user_agent|cookie|authorization)"\s*:/i', $registro);
    }

    // ---- Sección 5: variables de entorno del disyuntor ----

    public function test_variables_con_ASISTENTE_DISYUNTOR_FALLAS_en_2_dos_fallas_abren_el_disyuntor(): void
    {
        $this->conVariables(['ASISTENTE_DISYUNTOR_FALLAS' => '2']);

        $this->consulta(null, 'http500');
        $this->consulta(null, 'http500');

        $this->assertSame('abierto', $this->estado()['estado']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function fallasInvalidas(): array
    {
        return ['no entero' => ['abc'], 'cero (fuera de rango)' => ['0'], '11 (fuera de rango)' => ['11'], 'vacía' => ['']];
    }

    #[DataProvider('fallasInvalidas')]
    public function test_variables_un_valor_invalido_de_ASISTENTE_DISYUNTOR_FALLAS_usa_el_valor_por_defecto_3(string $valor): void
    {
        $this->conVariables(['ASISTENTE_DISYUNTOR_FALLAS' => $valor]);

        $this->consulta(null, 'http500');
        $this->consulta(null, 'http500');
        $this->assertSame('cerrado', $this->estado()['estado'], 'Con el valor por defecto (3), dos fallas no abren.');
        $this->consulta(null, 'http500');

        $this->assertSame('abierto', $this->estado()['estado']);
    }

    public function test_variables_la_ventana_minima_de_60_segundos_hace_que_dos_fallas_separadas_por_61_segundos_no_sumen(): void
    {
        $this->conVariables(['ASISTENTE_DISYUNTOR_FALLAS' => '2', 'ASISTENTE_DISYUNTOR_VENTANA_SEGUNDOS' => '60']);
        $t0 = $this->congelar(self::HORA_BASE);

        $this->consulta(null, 'http500');
        $this->travelTo($t0->copy()->addSeconds(61));
        $this->consulta(null, 'http500');

        $estado = $this->estado();
        $this->assertSame('cerrado', $estado['estado'], 'La primera falla quedó fuera de la ventana de 60 s.');
        $this->assertSame(1, (int) $estado['fallas_seguidas']);
    }

    public function test_variables_la_espera_se_toma_de_ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS(): void
    {
        $this->conVariables(['ASISTENTE_DISYUNTOR_FALLAS' => '1', 'ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS' => '30']);

        $this->consulta(null, 'http500');

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->afirmarHora(now()->addSeconds(30), $estado['abierto_hasta'], 'Espera de 30 s');
    }

    public function test_variables_una_espera_fuera_de_rango_usa_el_valor_por_defecto_300(): void
    {
        $this->conVariables(['ASISTENTE_DISYUNTOR_FALLAS' => '1', 'ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS' => '10']);

        $this->consulta(null, 'http500');

        $this->afirmarHora(now()->addSeconds(self::ESPERA), $this->estado()['abierto_hasta'], 'El mínimo es 30: 10 usa el valor por defecto');
    }
}
