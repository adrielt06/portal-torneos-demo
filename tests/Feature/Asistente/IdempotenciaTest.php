<?php

namespace Tests\Feature\Asistente;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios automáticos 38, 40 a 45 de docs/contratos/reglamentos-y-asistente.md: idempotencia (sección 6),
 * tiempos y reintento (sección 9). Los pedidos simultáneos con la misma clave (39) están en ConcurrenciaTest.
 * La IA se simula siempre. Una falla "a los 100 ms" o "a los 3 s" espera de verdad ese tiempo adentro del simulado
 * (y además adelanta el reloj controlado), para no depender de cómo mida el tiempo la aplicación.
 */
class IdempotenciaTest extends CasoDeAsistente
{
    private function pregunta(\App\Models\User $usuario, string $tipo = 'cita', array $cambios = []): TestResponse
    {
        return $this->preguntar($usuario, $this->simulacionDe($tipo), $cambios);
    }

    /**
     * Falla de conexión después de $milisegundos de espera real (y de reloj controlado).
     */
    private function fallaLenta(int $milisegundos): \Closure
    {
        return function () use ($milisegundos): never {
            usleep($milisegundos * 1000);
            Carbon::setTestNow(Carbon::now()->addMilliseconds($milisegundos));
            throw self::fallaDeConexion();
        };
    }

    // ---- Criterio 38 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function resultadosResueltos(): array
    {
        return [
            'respuesta con cita' => ['cita'],
            'no se' => ['no_se'],
            'no verificada' => ['no_verificada'],
            'tiempo agotado' => ['timeout'],
            'error del proveedor' => ['http500'],
            'cupo del proveedor' => ['cupo'],
            'respuesta invalida' => ['invalida'],
            'falla de conexion' => ['conexion'],
        ];
    }

    #[DataProvider('resultadosResueltos')]
    public function test_criterio_38_la_misma_clave_tras_una_consulta_resuelta_no_llama_ni_cuenta_y_devuelve_el_mismo_codigo_y_cuerpo_con_repetida_true(string $tipo): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $primera = $this->pregunta($usuario, $tipo, ['clave_idempotencia' => $clave]);
        $this->assertSame(self::HTTP_DE_SIMULACION[$tipo], $primera->getStatusCode());
        $antes = $this->conteo();
        $this->simular($this->simulacionDe('cita')); // si se llamara de nuevo, el simulado lo registraría

        $segunda = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $this->assertSame($primera->getStatusCode(), $segunda->getStatusCode(), 'Mismo código');
        $esperado = (array) $primera->json();
        $esperado['repetida'] = true;
        $this->assertEquals($esperado, $segunda->json(), 'Mismo cuerpo, con repetida: true');
        $this->assertTrue($segunda->json('repetida'));
        $this->afirmarNadaReservado($antes, 'La repetición no llama ni cuenta.');
    }

    public function test_criterio_38_la_repeticion_devuelve_el_resultado_aunque_con_esa_consulta_se_haya_alcanzado_un_tope(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->sembrar(4, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
        $clave = $this->uuid();
        $primera = $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave]);
        $primera->assertOk();
        $this->assertSame(0, $primera->json('restantes_hoy'), 'La quinta respondida');
        $antes = $this->conteo();
        $this->simular();

        $segunda = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $segunda->assertOk();
        $this->assertTrue($segunda->json('repetida'));
        $this->assertSame(0, $segunda->json('restantes_hoy'));
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_38_la_misma_pregunta_con_otros_espacios_y_la_misma_clave_es_una_repeticion(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave, 'pregunta' => '¿Cuántas personas puede anotar cada equipo en la lista?'])->assertOk();
        $antes = $this->conteo();
        $this->simular();

        $segunda = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave, 'pregunta' => "  ¿Cuántas   personas puede\nanotar cada equipo en la lista?  "]));

        $segunda->assertOk();
        $this->assertTrue($segunda->json('repetida'), 'La pregunta normalizada es la misma');
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_38_el_modo_no_forma_parte_de_la_identidad_de_la_consulta(): void
    {
        $admin = $this->administradorConsentido();
        $clave = $this->uuid();
        $primera = $this->pregunta($admin, 'cita', ['clave_idempotencia' => $clave, 'modo' => 'B']);
        $primera->assertOk();
        $antes = $this->conteo();
        $this->simular();

        $segunda = $this->consultar($admin, $this->cuerpo(['clave_idempotencia' => $clave, 'modo' => 'A']));

        $segunda->assertOk();
        $this->assertTrue($segunda->json('repetida'), 'Repetir la misma clave con otro modo devuelve el resultado guardado');
        $this->afirmarNadaReservado($antes);
        $this->assertSame('B', $this->ultimaFila()->modo, 'La fila conserva el modo de la primera llamada');
    }

    public function test_criterio_38_una_pregunta_nueva_o_la_misma_con_clave_nueva_es_una_consulta_nueva_que_llama_y_cuenta(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->pregunta($usuario)->assertOk();

        $otraClave = $this->pregunta($usuario);
        $otraPregunta = $this->pregunta($usuario, 'cita', ['pregunta' => '¿Cuántas personas hay por equipo?']);

        $this->assertFalse($otraClave->json('repetida'));
        $this->assertCount(1, $this->llamadas);
        $this->assertFalse($otraPregunta->json('repetida'));
        $this->assertSame(2, $otraPregunta->json('restantes_hoy'), '3 respondidas de 5');
        $this->assertSame(3, $this->conteo()['filas']);
    }

    // ---- Criterio 40 ----

    public function test_criterio_40_la_misma_clave_con_otra_pregunta_da_422_clave_reutilizada_sin_datos_de_la_otra_consulta(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        $antes = $this->conteo();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave, 'pregunta' => '¿Cuántas rondas se juegan por mapa?']));

        $json = $this->afirmarError($respuesta, 422, 'clave_reutilizada', self::MSG_CLAVE);
        $this->assertSame([], array_values(array_diff(array_keys($json), ['codigo', 'mensaje'])), 'No revela nada de la otra consulta');
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_40_la_misma_clave_con_otro_torneo_da_422_clave_reutilizada(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave, 'torneo' => self::COPA])->assertOk();
        $antes = $this->conteo();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave, 'torneo' => self::LIGA]));

        $json = $this->afirmarError($respuesta, 422, 'clave_reutilizada', self::MSG_CLAVE);
        $this->assertSame([], array_values(array_diff(array_keys($json), ['codigo', 'mensaje'])));
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_40_la_misma_clave_de_otra_cuenta_da_422_clave_reutilizada_sin_revelar_el_resultado_de_la_primera(): void
    {
        $duena = $this->jugadorConsentido();
        $intrusa = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();
        $clave = $this->uuid();
        $original = $this->pregunta($duena, 'cita', ['clave_idempotencia' => $clave]);
        $original->assertOk();
        $antes = $this->conteo();
        $this->simular();

        foreach ([$intrusa, $admin] as $otra) {
            $respuesta = $this->consultar($otra, $this->cuerpo(['clave_idempotencia' => $clave]));

            $json = $this->afirmarError($respuesta, 422, 'clave_reutilizada', self::MSG_CLAVE);
            $this->assertSame([], array_values(array_diff(array_keys($json), ['codigo', 'mensaje'])), 'Ni el texto, ni las citas, ni la clave siguiente de la otra cuenta');
            $this->assertStringNotContainsString('Lista del equipo', (string) $respuesta->getContent());
        }
        $this->afirmarNadaReservado($antes);

        // La dueña sigue pudiendo recuperar su resultado.
        $this->simular();
        $recuperada = $this->consultar($duena, $this->cuerpo(['clave_idempotencia' => $clave]));
        $recuperada->assertOk();
        $this->assertTrue($recuperada->json('repetida'));
    }

    public function test_criterio_40_la_clave_reutilizada_tambien_se_detecta_si_la_primera_consulta_termino_en_error(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'timeout', ['clave_idempotencia' => $clave])->assertStatus(504);
        $antes = $this->conteo();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave, 'pregunta' => '¿Otra pregunta distinta?']));

        $this->afirmarError($respuesta, 422, 'clave_reutilizada', self::MSG_CLAVE);
        $this->afirmarNadaReservado($antes);
    }

    // ---- Criterio 41 ----

    /**
     * Deja la fila de la consulta como si el proceso hubiera muerto después del COMMIT: reservada, sin resultado.
     */
    private function dejarInterrumpida(): void
    {
        DB::table('consultas_asistente')->update([
            'estado' => 'reservada',
            'categoria_error' => null,
            'motivo_validacion' => null,
            'articulos_citados' => null,
            'respuesta_texto' => null,
            'http' => null,
            'ms' => null,
            'forma_respuesta' => null,
            'finish_reason' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
            'neuronas' => null,
            'terminada_en' => null,
        ]);
    }

    public function test_criterio_41_la_misma_clave_con_una_reserva_de_60_s_o_mas_da_409_interrumpida_con_clave_siguiente_sin_llamar_ni_contar_de_nuevo(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        $this->dejarInterrumpida();
        $antes = $this->conteo();
        $this->simular();

        $this->travelTo(now()->addSeconds(60));
        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $json = $this->afirmarError($respuesta, 409, 'interrumpida', self::MSG_INTERRUMPIDA);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->afirmarNadaReservado($antes, 'Ya contó: no se cuenta de nuevo.');

        // La clave siguiente sirve para consultar de nuevo.
        $siguiente = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $json['clave_siguiente']]));
        $siguiente->assertOk();
        $this->assertFalse($siguiente->json('repetida'));
        $this->assertCount(1, $this->llamadas);
    }

    public function test_criterio_41_con_una_reserva_de_menos_de_60_s_la_misma_clave_da_409_en_curso_con_retry_after_5(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($usuario, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        $this->dejarInterrumpida();
        $antes = $this->conteo();
        $this->simular();

        $this->travelTo(now()->addSeconds(59));
        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $json = $this->afirmarError($respuesta, 409, 'en_curso', self::MSG_EN_CURSO);
        $this->assertSame('5', $respuesta->headers->get('Retry-After'));
        $this->afirmarSinClaveSiguiente($json);
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_41_otra_cuenta_con_la_clave_de_una_consulta_interrumpida_recibe_422_y_no_se_entera_de_nada(): void
    {
        $duena = $this->jugadorConsentido();
        $otra = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->pregunta($duena, 'cita', ['clave_idempotencia' => $clave])->assertOk();
        $this->dejarInterrumpida();
        $this->simular();
        $this->travelTo(now()->addSeconds(120));

        $respuesta = $this->consultar($otra, $this->cuerpo(['clave_idempotencia' => $clave]));

        $json = $this->afirmarError($respuesta, 422, 'clave_reutilizada', self::MSG_CLAVE);
        $this->assertSame([], array_values(array_diff(array_keys($json), ['codigo', 'mensaje'])));
    }

    // ---- Criterio 42: tiempo agotado ----

    public function test_criterio_42_si_cloudflare_no_responde_en_20_s_es_504_cuenta_en_la_hora_y_en_el_sitio_no_en_las_respondidas_y_no_hay_reintento(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $respuesta = $this->preguntar($usuario, $this->simulacionDe('timeout'), ['clave_idempotencia' => $clave]);

        $json = $this->afirmarError($respuesta, 504, 'tiempo_agotado', self::MSG_TIEMPO);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->assertCount(1, $this->llamadas, 'Sin reintento tras un tiempo agotado');
        $fila = $this->ultimaFila();
        $this->assertSame('error', $fila->estado);
        $this->assertSame('timeout', $fila->categoria_error);
        $this->assertSame(1, (int) $fila->llamadas_enviadas);
        $this->assertEquals(20, $this->opciones[0]['timeout'] ?? null, 'La espera total del cliente HTTP es de 20 segundos');
        $this->assertArrayHasKey('connect_timeout', $this->opciones[0], 'Hay un tiempo propio para conectar');
        $this->assertLessThanOrEqual(5, $this->opciones[0]['connect_timeout']);
        $this->assertGreaterThan(0, $this->opciones[0]['connect_timeout']);

        $siguiente = $this->pregunta($usuario);
        $this->assertSame(4, $siguiente->json('restantes_hoy'), 'No cuenta como respondida en el tope diario');
    }

    public function test_criterio_42_el_tiempo_agotado_cuenta_en_el_tope_de_la_hora_de_la_cuenta(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_CUENTA_HORA' => '1']);
        $usuario = $this->jugadorConsentido();

        $this->pregunta($usuario, 'timeout')->assertStatus(504);
        $segunda = $this->pregunta($usuario);

        $this->afirmarError($segunda, 429, 'limite_cuenta_hora');
        $this->assertCount(0, $this->llamadas);
    }

    public function test_criterio_42_el_tiempo_agotado_cuenta_en_el_tope_del_sitio_pero_no_en_el_diario_de_la_cuenta(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1', 'ASISTENTE_TOPE_CUENTA_DIA' => '1']);
        $usuario = $this->jugadorConsentido();
        $otra = $this->jugadorConsentido();

        $this->pregunta($usuario, 'timeout')->assertStatus(504);

        $this->afirmarError($this->pregunta($otra), 429, 'limite_sitio_dia');
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
        $this->assertSame(0, DB::table('consultas_asistente')->whereIn('estado', ['respuesta_con_cita', 'no_se', 'no_verificada'])->count(), 'Ninguna respondida');
    }

    // ---- Criterio 43: un reintento de conexión ----

    public function test_criterio_43_con_una_falla_de_conexion_a_los_100_ms_se_hace_exactamente_un_reintento_y_si_responde_bien_la_respuesta_es_la_correcta(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, function (int $n) {
            if ($n === 1) {
                return $this->fallaLenta(100)();
            }

            return self::cloudflare(self::contenido());
        });

        $respuesta->assertOk();
        $this->assertSame('respuesta_con_cita', $respuesta->json('tipo'), 'La respuesta del segundo intento es la correcta');
        $this->assertSame(4, $respuesta->json('restantes_hoy'));
        $this->assertCount(2, $this->llamadas, 'Exactamente un reintento: 2 llamadas simuladas');
        $this->assertSame(2, (int) $this->ultimaFila()->llamadas_enviadas);
        $this->assertSame(['filas' => 1, 'llamadas' => 2], $this->conteo());
    }

    public function test_criterio_43_el_reintento_suma_2_en_el_tope_del_sitio_por_dia(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '2']);
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $this->pregunta($usuario, 'conexion_y_cita')->assertOk();
        $this->assertCount(2, $this->llamadas);

        $this->afirmarError($this->pregunta($this->jugadorConsentido()), 429, 'limite_sitio_dia');
        $this->assertCount(0, $this->llamadas);
    }

    public function test_criterio_43_el_reintento_suma_2_en_el_tope_del_sitio_por_mes(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_MES' => '2']);
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $this->pregunta($usuario, 'conexion_y_cita')->assertOk();

        $this->afirmarError($this->pregunta($this->jugadorConsentido()), 429, 'limite_sitio_mes');
    }

    public function test_criterio_43_el_reintento_suma_solo_1_en_el_tope_de_la_hora_de_la_cuenta(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_CUENTA_HORA' => '2']);
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $this->pregunta($usuario, 'conexion_y_cita')->assertOk();
        $this->assertSame(200, $this->pregunta($usuario)->getStatusCode(), 'Con un reintento que no suma, todavía queda el segundo intento');

        $this->afirmarError($this->pregunta($usuario), 429, 'limite_cuenta_hora');
    }

    public function test_criterio_43_si_el_segundo_intento_tambien_falla_son_2_llamadas_y_502_proveedor_error(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->pregunta($usuario, 'conexion');

        $this->afirmarError($respuesta, 502, 'proveedor_error', self::MSG_PROVEEDOR);
        $this->assertCount(2, $this->llamadas);
        $this->assertSame(2, (int) $this->ultimaFila()->llamadas_enviadas);
        $this->assertSame('conexion', $this->ultimaFila()->categoria_error);
    }

    // ---- Criterio 44: cuándo no hay reintento ----

    public function test_criterio_44_no_hay_reintento_con_una_falla_de_conexion_a_los_3_s(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, function () {
            return $this->fallaLenta(2100)();
        });

        $this->afirmarError($respuesta, 502, 'proveedor_error', self::MSG_PROVEEDOR);
        $this->assertCount(1, $this->llamadas, 'Pasaron más de 2 s: no se reintenta');
        $this->assertSame(1, (int) $this->ultimaFila()->llamadas_enviadas);
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function casosSinReintento(): array
    {
        return [
            'codigo http 5xx' => ['http500'],
            'tiempo agotado' => ['timeout'],
            'respuesta invalida' => ['invalida'],
            'limite del proveedor 429' => ['cupo'],
        ];
    }

    #[DataProvider('casosSinReintento')]
    public function test_criterio_44_no_hay_reintento_con_un_codigo_http_una_respuesta_invalida_ni_un_tiempo_agotado(string $tipo): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->pregunta($usuario, $tipo);

        $this->assertSame(self::HTTP_DE_SIMULACION[$tipo], $respuesta->getStatusCode());
        $this->assertCount(1, $this->llamadas, 'Una sola llamada');
        $this->assertSame(1, (int) $this->ultimaFila()->llamadas_enviadas);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function topesDelSitio(): array
    {
        return ['por dia' => ['ASISTENTE_TOPE_SITIO_DIA'], 'por mes' => ['ASISTENTE_TOPE_SITIO_MES']];
    }

    #[DataProvider('topesDelSitio')]
    public function test_criterio_44_con_el_tope_del_sitio_alcanzado_despues_de_la_primera_llamada_tampoco_hay_reintento(string $variable): void
    {
        $this->conVariables([$variable => '1']);
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->pregunta($usuario, 'conexion');

        $this->afirmarError($respuesta, 502, 'proveedor_error', self::MSG_PROVEEDOR);
        $this->assertCount(1, $this->llamadas, 'El reintento es una llamada más y el tope ya estaba alcanzado');
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
    }

    public function test_criterio_44_con_un_solo_uso_del_sitio_disponible_despues_de_la_primera_llamada_el_reintento_no_se_hace(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '3']);
        Sleep::fake();
        $this->sembrar(1, ['creada_en' => now()->subMinutes(5)]);
        $this->sembrar(1, ['creada_en' => now()->subMinutes(6)]);
        $usuario = $this->jugadorConsentido();

        // Quedaba 1 uso: la primera llamada lo consume y el reintento ya no cabe.
        $respuesta = $this->pregunta($usuario, 'conexion_y_cita');

        $this->assertSame(502, $respuesta->getStatusCode());
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(3, $this->conteo()['llamadas']);
    }

    // ---- Criterio 45: el tiempo total ----

    public function test_criterio_45_la_primera_espera_la_pausa_y_el_reintento_no_superan_los_20_s_totales(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, function (int $n) {
            if ($n === 1) {
                return $this->fallaLenta(100)();
            }

            return self::cloudflare(self::contenido());
        })->assertOk();

        $this->assertCount(2, $this->llamadas);
        $primera = (float) ($this->opciones[0]['timeout'] ?? 0);
        $segunda = (float) ($this->opciones[1]['timeout'] ?? 0);
        $this->assertGreaterThan(0, $primera);
        $this->assertLessThanOrEqual(20.0, $primera, 'La primera espera no pasa de 20 s');
        $this->assertGreaterThan(0, $segunda);
        $this->assertLessThanOrEqual(20.0 - 1.0, $segunda, 'Con la pausa de 1 s, el reintento espera como mucho lo que quede de los 20 s (19 s o menos)');
        foreach ([0, 1] as $i) {
            $this->assertArrayHasKey('connect_timeout', $this->opciones[$i]);
            $this->assertLessThanOrEqual(5, $this->opciones[$i]['connect_timeout']);
        }
    }
}
