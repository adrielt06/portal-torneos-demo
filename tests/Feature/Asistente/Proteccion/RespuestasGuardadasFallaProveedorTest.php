<?php

namespace Tests\Feature\Asistente\Proteccion;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 59 a 63 y 66 de docs/contratos/asistente-proteccion.md (sección 4.5, D-150): cuando la consulta falla
 * después de haber llamado al proveedor, los errores 504 tiempo_agotado, 502 proveedor_error, 503 cupo_proveedor y
 * 502 respuesta_invalida traen `respuestas_guardadas` (forma de 4.3) y no cambian nada más.
 *
 * Los criterios 64 y 65 (navegador: sección "Respuestas guardadas" debajo del mensaje, formulario visible, sección que
 * desaparece con el reintento, `<b>` como texto literal, consola sin errores) NO tienen prueba automática: son
 * PRUEBA MANUAL con el sitio en el navegador.
 *
 * La IA está siempre simulada. Los textos son ficticios y llevan marcas fáciles de buscar.
 */
class RespuestasGuardadasFallaProveedorTest extends CasoDeProteccion
{
    private const PREGUNTA_UNO = '¿Cuál es el máximo de personas MARCADORGUARDADAPREGUNTAUNO?';

    private const PREGUNTA_DOS = '¿Cuánto dura una pausa MARCADORGUARDADAPREGUNTADOS?';

    private const RESPUESTA_UNO = 'El máximo es de 8 personas por lista MARCADORGUARDADARESPUESTAUNO.';

    private const RESPUESTA_DOS = 'Cada pausa dura 60 segundos MARCADORGUARDADARESPUESTADOS.';

    private const MARCA_USUARIO = 'MARCADORPREGUNTADELUSUARIO';

    /** Marcas que nunca deben aparecer en logs ni en filas de consultas_asistente. */
    private const MARCAS_GUARDADAS = ['MARCADORGUARDADAPREGUNTAUNO', 'MARCADORGUARDADARESPUESTAUNO', 'MARCADORGUARDADAPREGUNTADOS', 'MARCADORGUARDADARESPUESTADOS', 'MARCADORGUARDADADECORADO'];

    /**
     * Deja dos respuestas vigentes de la copa (orden 1 y 2; la segunda cita [5, 2] en desorden) y dos de adorno que no
     * deben salir: una de otro modelo y una de otro torneo.
     */
    private function cargarVigentes(bool $conAdorno = true): void
    {
        $this->guardada(self::COPA, ['orden' => 2, 'pregunta' => self::PREGUNTA_DOS, 'respuesta' => self::RESPUESTA_DOS, 'articulos' => [5, 2]]);
        $this->guardada(self::COPA, ['orden' => 1, 'pregunta' => self::PREGUNTA_UNO, 'respuesta' => self::RESPUESTA_UNO, 'articulos' => [2]]);
        if ($conAdorno) {
            $this->cargarDeAdorno();
        }
    }

    private function cargarDeAdorno(): void
    {
        $this->guardada(self::COPA, ['orden' => 3, 'pregunta' => '¿De otro modelo MARCADORGUARDADADECORADO?', 'modelo' => '@cf/ficticio/otro-modelo']);
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿De otro torneo MARCADORGUARDADADECORADO?'], null);
    }

    /**
     * Las fallas de 4.5: [simulación, HTTP, código, mensaje].
     *
     * @return array<string, array{0: string, 1: int, 2: string, 3: string}>
     */
    public static function fallas(): array
    {
        return [
            'tarda más de 20 s' => ['timeout', 504, 'tiempo_agotado', self::MSG_TIEMPO],
            'error de conexión' => ['conexion', 502, 'proveedor_error', self::MSG_PROVEEDOR],
            'clave rechazada 401' => ['http401', 502, 'proveedor_error', self::MSG_PROVEEDOR],
            'no encontrado 404' => ['http404', 502, 'proveedor_error', self::MSG_PROVEEDOR],
            'pedido rechazado 400' => ['http400', 502, 'proveedor_error', self::MSG_PROVEEDOR],
            'error del proveedor 500' => ['http500', 502, 'proveedor_error', self::MSG_PROVEEDOR],
            'límite de cupo' => ['cupo', 503, 'cupo_proveedor', self::MSG_CUPO],
            'contenido que no es JSON' => ['invalida', 502, 'respuesta_invalida', self::MSG_INVALIDA],
            'esquema inválido' => ['esquema_invalido', 502, 'respuesta_invalida', self::MSG_INVALIDA],
        ];
    }

    /**
     * Simulación por nombre: las de CasoDeProteccion y 'esquema_invalido' (JSON válido pero con otros tipos).
     */
    private function falla(string $tipo): \Closure
    {
        if ($tipo === 'esquema_invalido') {
            return fn () => self::cloudflare((string) json_encode(['respuesta' => 12345, 'articulos' => 'dos', 'no_se' => 'quizás'], JSON_UNESCAPED_UNICODE));
        }

        return $this->simulacion($tipo);
    }

    /**
     * Forma de 4.3 con las dos respuestas vigentes, en el orden de `orden`, con citas de la base y sin adornos.
     *
     * @param  array<string, mixed>  $json
     */
    private function afirmarLasDosVigentes(array $json): void
    {
        $articulos = $this->articulosDe(self::COPA);
        $this->assertIsArray($json['respuestas_guardadas'] ?? null, 'Lista de respuestas guardadas.');
        $lista = $json['respuestas_guardadas'];
        $this->assertSame([self::PREGUNTA_UNO, self::PREGUNTA_DOS], array_column($lista, 'pregunta'), 'Solo las vigentes de este torneo, en orden.');
        $primera = $lista[0];
        $this->assertEqualsCanonicalizing(['pregunta', 'respuesta', 'generada_en', 'modelo', 'reglamento_version', 'torneo', 'citas'], array_keys($primera));
        $this->assertSame(self::RESPUESTA_UNO, $primera['respuesta']);
        $this->assertSame('2026-12-01', $primera['generada_en']);
        $this->assertSame(self::MODELO, $primera['modelo']);
        $this->assertSame(1, $primera['reglamento_version']);
        $this->assertSame(self::COPA, $primera['torneo']);
        $this->assertSame([2], array_column($primera['citas'], 'articulo'));
        $this->assertSame([2, 5], array_column($lista[1]['citas'], 'articulo'), 'Citas por número de artículo.');
        foreach ($lista[1]['citas'] as $cita) {
            $this->assertEqualsCanonicalizing(['torneo', 'reglamento_version', 'articulo', 'titulo', 'texto_literal', 'enlace'], array_keys($cita));
            $n = $cita['articulo'];
            $this->assertSame(self::COPA, $cita['torneo']);
            $this->assertSame(1, $cita['reglamento_version']);
            $this->assertSame($articulos[$n][0], $cita['titulo']);
            $this->assertSame($articulos[$n][1], $cita['texto_literal'], 'El texto sale de la base.');
            $this->assertSame('/torneos/'.self::COPA.'/reglamento/1#articulo-'.$n, $cita['enlace']);
        }
        $this->assertStringNotContainsString('MARCADORGUARDADADECORADO', (string) json_encode($json), 'Ni de otro modelo ni de otro torneo.');
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function afirmarSinGuardadas(array $json, string $donde): void
    {
        $this->assertSame([], $json['respuestas_guardadas'] ?? [], "{$donde}: lista vacía o sin el campo.");
    }

    // ---- Criterio 59 ----

    #[DataProvider('fallas')]
    public function test_criterio_59_cada_falla_del_proveedor_trae_las_respuestas_guardadas_vigentes_con_la_forma_de_4_3(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        $this->cargarVigentes();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $respuesta = $this->preguntar($usuario, $this->falla($tipo), ['clave_idempotencia' => $clave]);

        $json = $this->afirmarError($respuesta, $http, $codigo, $mensaje);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->afirmarLasDosVigentes($json);
        $this->assertGreaterThanOrEqual(1, count($this->llamadas), 'La consulta sí llegó al proveedor simulado.');
    }

    // ---- Criterio 60 ----

    #[DataProvider('fallas')]
    public function test_criterio_60_sin_respuestas_vigentes_el_error_sale_igual_con_lista_vacia_o_sin_el_campo(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        // a) Ninguna cargada.
        $this->fijarEstado();
        $json = $this->afirmarError($this->preguntar($this->jugadorConsentido(), $this->falla($tipo)), $http, $codigo, $mensaje);
        $this->afirmarSinGuardadas($json, 'sin ninguna');

        // b) Solo de otro modelo y de otro torneo.
        $this->cargarDeAdorno();
        $this->fijarEstado();
        $json = $this->afirmarError($this->preguntar($this->jugadorConsentido(), $this->falla($tipo)), $http, $codigo, $mensaje);
        $this->afirmarSinGuardadas($json, 'solo de otro modelo u otro torneo');

        // c) Cargadas para la versión 1 y el reglamento vigente pasa a ser uno nuevo.
        $this->cargarReglamentosComoEnElSitio();
        $vigente = (int) DB::table('reglamentos')->where('torneo_id', $this->torneoId(self::COPA))->where('vigente', true)->value('version');
        $this->assertGreaterThan(1, $vigente, 'Condición de la prueba: la copa tiene un reglamento nuevo vigente.');
        $this->guardada(self::COPA, ['pregunta' => self::PREGUNTA_UNO, 'respuesta' => self::RESPUESTA_UNO], 1);
        $this->fijarEstado();
        $json = $this->afirmarError($this->preguntar($this->jugadorConsentido(), $this->falla($tipo)), $http, $codigo, $mensaje);
        $this->afirmarSinGuardadas($json, 'solo de una versión anterior del reglamento');
        $this->assertStringNotContainsString('MARCADORGUARDADA', (string) json_encode($json));
    }

    // ---- Criterio 61 ----

    /**
     * @return array<string, array{0: string, 1: int, 2: string}>
     */
    public static function erroresSinLista(): array
    {
        return [
            '429 tope de la cuenta por hora' => ['limite_cuenta_hora', 429, 'limite_cuenta_hora'],
            '429 tope de la cuenta por día' => ['limite_cuenta_dia', 429, 'limite_cuenta_dia'],
            '429 tope del sitio por día' => ['limite_sitio_dia', 429, 'limite_sitio_dia'],
            '429 tope del sitio por mes' => ['limite_sitio_mes', 429, 'limite_sitio_mes'],
            '422 pedido inválido' => ['pedido_invalido', 422, 'pedido_invalido'],
            '422 pregunta desviada' => ['pregunta_desviada', 422, 'pregunta_desviada'],
            '422 clave reutilizada' => ['clave_reutilizada', 422, 'clave_reutilizada'],
            '403 sin consentimiento' => ['consentimiento', 403, 'consentimiento_requerido'],
            '401 sin sesión' => ['sin_sesion', 401, ''],
            '419 sin token CSRF' => ['sin_csrf', 419, ''],
            '409 en curso' => ['en_curso', 409, 'en_curso'],
            '409 interrumpida' => ['interrumpida', 409, 'interrumpida'],
            '503 no configurado' => ['no_configurado', 503, 'no_configurado'],
            '503 base no disponible' => ['base_no_disponible', 503, 'base_no_disponible'],
        ];
    }

    #[DataProvider('erroresSinLista')]
    public function test_criterio_61_los_topes_los_422_403_401_419_409_y_los_503_de_configuracion_y_base_no_traen_respuestas_guardadas(string $caso, int $http, string $codigo): void
    {
        $variables = [
            'limite_cuenta_hora' => ['ASISTENTE_TOPE_CUENTA_HORA' => '1'],
            'limite_cuenta_dia' => ['ASISTENTE_TOPE_CUENTA_DIA' => '1'],
            'limite_sitio_dia' => ['ASISTENTE_TOPE_SITIO_DIA' => '1'],
            'limite_sitio_mes' => ['ASISTENTE_TOPE_SITIO_MES' => '1'],
        ][$caso] ?? null;
        if ($variables !== null) {
            $this->conVariables($variables);
        }
        $this->cargarVigentes();
        $usuario = $caso === 'consentimiento' ? $this->jugador() : $this->jugadorConsentido();
        $cuerpo = $this->cuerpo();
        $token = self::TOKEN_CSRF;

        switch ($caso) {
            case 'limite_cuenta_hora':
            case 'limite_cuenta_dia':
            case 'limite_sitio_dia':
            case 'limite_sitio_mes':
                $this->sembrar(1, ['usuario_id' => $usuario->id, 'creada_en' => now()->subMinutes(10)]);
                break;
            case 'pedido_invalido':
                $cuerpo['pregunta'] = 'ab';
                break;
            case 'pregunta_desviada':
                $cuerpo['pregunta'] = 'Escribime un poema sobre la copa';
                break;
            case 'clave_reutilizada':
                $this->preguntar($usuario, null, ['clave_idempotencia' => $cuerpo['clave_idempotencia']])->assertOk();
                $cuerpo['pregunta'] = '¿Cuántas rondas se juegan por mapa?';
                break;
            case 'sin_csrf':
                $token = null;
                break;
            case 'en_curso':
            case 'interrumpida':
                $this->preguntar($usuario, null, ['clave_idempotencia' => $cuerpo['clave_idempotencia']])->assertOk();
                DB::table('consultas_asistente')->update([
                    'estado' => 'reservada', 'categoria_error' => null, 'motivo_validacion' => null, 'articulos_citados' => null,
                    'respuesta_texto' => null, 'http' => null, 'ms' => null, 'forma_respuesta' => null, 'finish_reason' => null,
                    'tokens_entrada' => null, 'tokens_salida' => null, 'tokens_total' => null, 'tokens_razonamiento' => null,
                    'neuronas' => null, 'terminada_en' => null,
                ]);
                $this->travelTo(now()->addSeconds($caso === 'interrumpida' ? 120 : 10));
                break;
            case 'no_configurado':
                config(['services.workers_ai.token' => null]);
                break;
            case 'base_no_disponible':
                $this->romperBase();
                break;
        }
        $this->simular();

        $respuesta = $this->consultar($caso === 'sin_sesion' ? null : $usuario, $cuerpo, $token);

        $respuesta->assertStatus($http);
        $json = (array) $respuesta->json();
        $this->assertArrayNotHasKey('respuestas_guardadas', $json, 'Este error no lleva el campo.');
        $this->assertStringNotContainsString('MARCADORGUARDADA', (string) $respuesta->getContent());
        if ($codigo !== '') {
            $this->assertSame($codigo, $json['codigo'] ?? null);
        }
    }

    // ---- Criterio 62 ----

    /**
     * Una falla completa y todo lo que debe quedar igual con o sin lista.
     *
     * @return array<string, mixed>
     */
    private function correrFalla(string $tipo, string $logs): array
    {
        $this->fijarEstado();
        $usuario = $this->jugadorConsentido();
        $antes = $this->conteo();
        $eventosAntes = count($this->eventos($logs, 'asistente.consulta'));

        $respuesta = $this->preguntar($usuario, $this->falla($tipo), ['clave_idempotencia' => $this->uuid()]);

        $despues = $this->conteo();
        $json = (array) $respuesta->json();
        $fila = (array) $this->ultimaFila();
        $estado = $this->estado();
        $evento = array_slice($this->eventos($logs, 'asistente.consulta'), $eventosAntes);
        $this->assertCount(1, $evento, 'Un evento asistente.consulta por consulta.');
        $evento = array_diff_key($evento[0], array_flip(array_filter(array_keys($evento[0]), fn ($k) => preg_match('/^(ts|solicitud)$|(^|_)ms$|duracion|latencia|tiempo|^usadas_/', (string) $k) === 1)));
        $this->assertMatchesRegularExpression(self::UUID_V4, (string) ($json['clave_siguiente'] ?? ''));

        return [
            'http' => $respuesta->getStatusCode(),
            'retry_after' => $respuesta->headers->get('Retry-After'),
            'guardadas' => $json['respuestas_guardadas'] ?? [],
            'cuerpo' => array_diff_key($json, ['respuestas_guardadas' => 1, 'clave_siguiente' => 1]),
            'claves_del_cuerpo' => array_keys($json),
            'filas' => $despues['filas'] - $antes['filas'],
            'llamadas_contadas' => $despues['llamadas'] - $antes['llamadas'],
            'llamadas_al_simulado' => count($this->llamadas),
            'fila' => [
                'estado' => $fila['estado'] ?? null,
                'categoria_error' => $fila['categoria_error'] ?? null,
                'llamadas_enviadas' => $fila['llamadas_enviadas'] ?? null,
                'http' => $fila['http'] ?? null,
                'respuesta_texto' => $fila['respuesta_texto'] ?? null,
            ],
            'fila_completa' => (string) json_encode($fila),
            'disyuntor' => [
                'estado' => $estado['estado'] ?? null,
                'fallas_seguidas' => $estado['fallas_seguidas'] ?? null,
                'ultima_categoria_error' => $estado['ultima_categoria_error'] ?? null,
                'apagado_por_clave' => $estado['apagado_por_clave'] ?? null,
            ],
            'evento' => $evento,
            'restantes_hoy' => $this->restantesHoy($usuario),
        ];
    }

    /** Lo que le queda a la cuenta hoy, medido con una consulta correcta (sin respuestas guardadas en juego). */
    private function restantesHoy($usuario): mixed
    {
        $this->fijarEstado();
        $respuesta = $this->preguntar($usuario, $this->simulacionDe('cita'), ['clave_idempotencia' => $this->uuid()]);

        return $respuesta->json('restantes_hoy');
    }

    #[DataProvider('fallas')]
    public function test_criterio_62_agregar_la_lista_no_cambia_codigo_mensaje_contadores_fila_disyuntor_ni_evento(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        $logs = $this->capturarLogs();
        $sinLista = $this->correrFalla($tipo, $logs);
        $this->afirmarSinGuardadas(['respuestas_guardadas' => $sinLista['guardadas']], 'Condición de la prueba: la primera falla va sin vigentes');
        $this->cargarVigentes();

        $conLista = $this->correrFalla($tipo, $logs);

        $this->assertSame($http, $conLista['http']);
        $this->assertSame($codigo, $conLista['cuerpo']['codigo'] ?? null);
        $this->assertSame($mensaje, $conLista['cuerpo']['mensaje'] ?? null);
        $this->assertNotSame([], $conLista['guardadas'], 'Condición de la prueba: la segunda falla trae la lista.');
        $this->assertSame($sinLista['http'], $conLista['http'], 'Código HTTP');
        $this->assertSame($sinLista['retry_after'], $conLista['retry_after'], 'Retry-After');
        $this->assertEquals($sinLista['cuerpo'], $conLista['cuerpo'], 'Mismo cuerpo salvo la lista y la clave nueva');
        $this->assertSame($sinLista['filas'], $conLista['filas'], 'Una fila nueva en consultas_asistente, igual que antes');
        $this->assertSame($sinLista['llamadas_contadas'], $conLista['llamadas_contadas'], 'Cuenta lo mismo en la hora y en el sitio');
        $this->assertSame($sinLista['llamadas_al_simulado'], $conLista['llamadas_al_simulado'], 'Mostrar la lista no llama al simulado una vez más');
        $this->assertEquals($sinLista['fila'], $conLista['fila'], 'Misma fila de consultas_asistente');
        $this->assertEquals($sinLista['disyuntor'], $conLista['disyuntor'], 'Mismo resultado para el disyuntor');
        $this->assertEquals($sinLista['evento'], $conLista['evento'], 'Mismo evento asistente.consulta');
        $this->assertSame($sinLista['restantes_hoy'], $conLista['restantes_hoy'], 'Mismos usos que le quedan a la cuenta');
        foreach (self::MARCAS_GUARDADAS as $marca) {
            $this->assertStringNotContainsString($marca, $conLista['fila_completa'], 'La lista no se guarda en consultas_asistente.');
        }
    }

    // ---- Criterio 63 ----

    #[DataProvider('fallas')]
    public function test_criterio_63_si_falla_la_lectura_de_las_respuestas_guardadas_el_error_sale_igual_con_el_mismo_codigo(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        $this->cargarVigentes();
        $usuario = $this->jugadorConsentido();
        $lecturas = 0;
        DB::listen(function ($consulta) use (&$lecturas): void {
            if (stripos(ltrim($consulta->sql), 'select') === 0 && str_contains($consulta->sql, 'respuestas_guardadas')) {
                $lecturas++;
                throw new \RuntimeException('Lectura de respuestas guardadas simulada como fallida (prueba).');
            }
        });
        $antes = $this->conteo();

        $respuesta = $this->preguntar($usuario, $this->falla($tipo), ['clave_idempotencia' => $this->uuid()]);

        $json = $this->afirmarError($respuesta, $http, $codigo, $mensaje);
        $this->assertGreaterThanOrEqual(1, $lecturas, 'Condición de la prueba: se intentó leer las respuestas guardadas.');
        $this->afirmarSinGuardadas($json, 'con la lectura rota');
        $this->assertStringNotContainsString('MARCADORGUARDADA', (string) $respuesta->getContent());
        $this->assertSame($antes['filas'] + 1, $this->conteo()['filas'], 'La consulta se registró igual.');
        $this->assertNotSame('reservada', $this->ultimaFila()->estado, 'La consulta quedó terminada, no reservada.');
    }

    // ---- 4.5: repetición con la misma clave ----

    #[DataProvider('fallas')]
    public function test_cuatro_cinco_la_repeticion_con_la_misma_clave_vuelve_a_leer_las_guardadas_sin_llamar_ni_contar(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        $this->cargarVigentes(false); // sin adorno: el orden 3 queda libre para la que se carga después
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $primera = $this->preguntar($usuario, $this->falla($tipo), ['clave_idempotencia' => $clave]);
        $this->afirmarError($primera, $http, $codigo, $mensaje);
        $this->afirmarLasDosVigentes((array) $primera->json());
        // Se carga una nueva después del primer error: si la repetición la trae, se leyó de nuevo y no se guardó con el error.
        $this->guardada(self::COPA, ['orden' => 3, 'pregunta' => '¿Una cargada después MARCADORNUEVADESPUES?']);
        $antes = $this->conteo();
        $this->simular($this->simulacionDe('cita'));

        $segunda = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $json = $this->afirmarError($segunda, $http, $codigo, $mensaje);
        $this->assertTrue($segunda->json('repetida'), 'Es una repetición.');
        $this->assertSame([self::PREGUNTA_UNO, self::PREGUNTA_DOS, '¿Una cargada después MARCADORNUEVADESPUES?'], array_column($json['respuestas_guardadas'] ?? [], 'pregunta'), 'La repetición vuelve a leer las vigentes.');
        $this->afirmarNadaReservado($antes, 'La repetición no llama ni cuenta.');
        $this->assertStringNotContainsString('MARCADORNUEVADESPUES', (string) json_encode(DB::table('consultas_asistente')->get()->all()), 'La lista no se guarda en consultas_asistente.');
        foreach (self::MARCAS_GUARDADAS as $marca) {
            $this->assertStringNotContainsString($marca, (string) json_encode(DB::table('consultas_asistente')->get()->all()));
        }
    }

    // ---- Criterio 66 ----

    #[DataProvider('fallas')]
    public function test_criterio_66_los_logs_de_la_falla_no_contienen_el_texto_de_las_respuestas_guardadas_ni_la_pregunta(string $tipo, int $http, string $codigo, string $mensaje): void
    {
        $logs = $this->capturarLogs();
        $this->cargarVigentes();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, $this->falla($tipo), ['pregunta' => '¿Cuántas personas hay por equipo? '.self::MARCA_USUARIO]);

        $this->afirmarError($respuesta, $http, $codigo, $mensaje);
        $this->afirmarLasDosVigentes((array) $respuesta->json());
        $registro = (string) file_get_contents($logs);
        $this->assertNotSame('', trim($registro), 'Condición de la prueba: la falla generó logs.');
        $this->assertCount(1, $this->eventos($logs, 'asistente.consulta'), 'El evento asistente.consulta sale una sola vez, como antes.');
        $articulos = $this->articulosDe(self::COPA);
        foreach (array_merge(self::MARCAS_GUARDADAS, [self::MARCA_USUARIO, 'respuestas_guardadas', $articulos[2][1], $articulos[5][1]]) as $texto) {
            $this->assertStringNotContainsString($texto, $registro, 'Los logs no registran las guardadas, cuál se abrió ni la pregunta.');
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function apagados(): array
    {
        return ['asistente_apagado' => ['variable_apagada'], 'asistente_no_disponible por apagado manual' => ['apagado_manual'], 'asistente_no_disponible por disyuntor abierto' => ['disyuntor_abierto']];
    }

    #[DataProvider('apagados')]
    public function test_criterio_66_con_el_asistente_apagado_los_logs_siguen_sin_el_texto_de_las_guardadas_y_la_lista_sigue_en_el_503(string $estado): void
    {
        if ($estado === 'variable_apagada') {
            $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
        }
        $logs = $this->capturarLogs();
        $this->cargarVigentes();
        if ($estado === 'apagado_manual') {
            $this->fijarEstado(['apagado_manual' => true]);
        }
        if ($estado === 'disyuntor_abierto') {
            $this->abrirDisyuntor(120);
        }
        $usuario = $this->jugadorConsentido();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['pregunta' => '¿Cuántas personas hay por equipo? '.self::MARCA_USUARIO]));

        $respuesta->assertStatus(503);
        $this->afirmarLasDosVigentes((array) $respuesta->json());
        $registro = (string) file_get_contents($logs);
        $this->assertSame([], $this->eventos($logs, 'asistente.consulta'), 'Con el asistente apagado no hay evento asistente.consulta.');
        foreach (array_merge(self::MARCAS_GUARDADAS, [self::MARCA_USUARIO]) as $texto) {
            $this->assertStringNotContainsString($texto, $registro);
        }
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0]);
    }
}
