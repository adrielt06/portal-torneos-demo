<?php

namespace Tests\Feature\Asistente;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios automáticos 46 a 50 de docs/contratos/reglamentos-y-asistente.md: datos guardados (11.2) y logs (11.3).
 * Los textos marcador están escritos solo con letras: así no chocan con cifras de la validación de la respuesta.
 */
class DatosYLogsTest extends CasoDeAsistente
{
    private const MARCA_PREGUNTA = 'MARCADORPREGUNTAUNO';

    private const MARCA_RESPUESTA = 'MARCADORRESPUESTADOS';

    private const MARCA_CLAVE_FALSA = 'clave-ficticia-marcador-tres';

    private function preguntaConMarca(): string
    {
        return '¿Cuántas personas puede anotar cada equipo '.self::MARCA_PREGUNTA.' en la lista?';
    }

    /**
     * @return list<string>
     */
    private function columnas(): array
    {
        return array_map(fn ($c) => $c->column_name, DB::select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = 'consultas_asistente'"));
    }

    // ---- Criterio 46 ----

    public function test_criterio_46_la_tabla_tiene_las_columnas_de_11_2_y_ninguna_para_el_texto_de_la_pregunta_ni_datos_de_conexion(): void
    {
        $esperadas = ['id', 'clave_idempotencia', 'usuario_id', 'torneo_id', 'reglamento_id', 'pregunta_hmac', 'pregunta_largo', 'estado', 'categoria_error', 'motivo_validacion', 'articulos_citados', 'modo', 'respuesta_texto', 'llamadas_enviadas', 'http', 'ms', 'forma_respuesta', 'finish_reason', 'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento', 'neuronas', 'creada_en', 'terminada_en'];

        $columnas = $this->columnas();

        foreach ($esperadas as $columna) {
            $this->assertContains($columna, $columnas, "Falta la columna {$columna}");
        }
        foreach ($columnas as $columna) {
            $this->assertDoesNotMatchRegularExpression('/^(pregunta|texto_pregunta|consulta|prompt|question|mensaje|contenido|ip|ip_.*|user_agent|agente.*|correo|apodo|cookie.*)$/i', $columna, "La columna {$columna} podría guardar el texto de la pregunta o datos de la persona");
        }
    }

    public function test_criterio_46_el_texto_de_la_pregunta_no_aparece_en_ninguna_tabla_y_se_guarda_su_largo(): void
    {
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, null, ['pregunta' => $this->preguntaConMarca()])->assertOk();

        $this->assertStringNotContainsString(self::MARCA_PREGUNTA, $this->volcado(), 'El texto de la pregunta no está en ninguna tabla');
        $fila = $this->ultimaFila();
        $this->assertSame(mb_strlen($this->preguntaConMarca()), (int) $fila->pregunta_largo);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $fila->pregunta_hmac, 'HMAC-SHA256 en hexadecimal');
    }

    public function test_criterio_46_el_hmac_cambia_con_la_pregunta_y_es_el_mismo_para_la_misma_pregunta_normalizada(): void
    {
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, null, ['pregunta' => '¿Cuántas personas hay por equipo?'])->assertOk();
        $primera = $this->ultimaFila()->pregunta_hmac;
        $this->preguntar($usuario, null, ['pregunta' => "  ¿Cuántas   personas hay\npor equipo?  "])->assertOk();
        $normalizada = $this->ultimaFila()->pregunta_hmac;
        $this->preguntar($usuario, null, ['pregunta' => '¿Cuántas rondas hay por mapa?'])->assertOk();
        $otra = $this->ultimaFila()->pregunta_hmac;

        $this->assertSame($primera, $normalizada, 'La misma pregunta, normalizada, da el mismo HMAC');
        $this->assertNotSame($primera, $otra);
    }

    public function test_criterio_46_el_hmac_depende_de_la_clave_de_la_aplicacion_y_no_es_un_hash_simple_de_la_pregunta(): void
    {
        $usuario = $this->jugadorConsentido();
        $pregunta = '¿Cuántas personas hay por equipo?';
        $this->preguntar($usuario, null, ['pregunta' => $pregunta])->assertOk();
        $conClaveUno = $this->ultimaFila()->pregunta_hmac;
        DB::table('consultas_asistente')->delete();

        $this->conVariables(['APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $this->preguntar($usuario, null, ['pregunta' => $pregunta])->assertOk();
        $conClaveDos = $this->ultimaFila()->pregunta_hmac;

        $this->assertNotSame($conClaveUno, $conClaveDos, 'Con otra APP_KEY el HMAC cambia: no se puede revertir por diccionario sin la clave');
        foreach ([$conClaveUno, $conClaveDos] as $hmac) {
            $this->assertNotSame(hash('sha256', $pregunta), $hmac);
            $this->assertNotSame(hash('sha256', mb_strtolower($pregunta)), $hmac);
        }
    }

    public function test_criterio_46_el_hmac_incluye_el_torneo_la_misma_pregunta_en_otro_torneo_da_otro_hmac(): void
    {
        $usuario = $this->jugadorConsentido();
        $pregunta = '¿Cuántas personas hay por equipo?';

        $this->preguntar($usuario, null, ['pregunta' => $pregunta, 'torneo' => self::COPA])->assertOk();
        $enCopa = $this->ultimaFila()->pregunta_hmac;
        $this->preguntar($usuario, null, ['pregunta' => $pregunta, 'torneo' => self::LIGA])->assertOk();
        $enLiga = $this->ultimaFila()->pregunta_hmac;

        $this->assertNotSame($enCopa, $enLiga, 'Sección 6: HMAC de la pregunta normalizada y el id del torneo');
    }

    // ---- Criterio 47 ----

    public function test_criterio_47_solo_respuesta_con_cita_guarda_texto_y_articulos_y_toda_fila_guarda_modo(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();
        foreach (['cita', 'no_se', 'no_verificada', 'timeout', 'http500', 'invalida', 'cupo'] as $tipo) {
            $this->preguntar($usuario, $this->simulacionDe($tipo));
        }

        $filas = DB::table('consultas_asistente')->orderBy('id')->get();

        $this->assertCount(7, $filas);
        foreach ($filas as $fila) {
            $this->assertContains($fila->modo, ['A', 'B', 'C'], 'Toda fila guarda el modo');
            if ($fila->estado === 'respuesta_con_cita') {
                $this->assertSame(self::RESPUESTA_ARTICULO_2, $fila->respuesta_texto);
                $this->assertLessThanOrEqual(400, mb_strlen($fila->respuesta_texto));
                $this->assertSame([2], json_decode((string) $fila->articulos_citados, true));
            } else {
                $this->assertNull($fila->respuesta_texto, "El estado {$fila->estado} no guarda texto del modelo");
                $this->assertNull($fila->articulos_citados, "El estado {$fila->estado} no guarda artículos citados");
            }
        }
        $this->assertSame(['respuesta_con_cita', 'no_se', 'no_verificada', 'error', 'error', 'error', 'error'], $filas->pluck('estado')->all());
    }

    public function test_criterio_47_el_texto_del_modelo_de_un_no_se_o_de_una_no_verificada_no_se_guarda_en_ninguna_tabla(): void
    {
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, self::cloudflare(self::contenido('Dice '.self::MARCA_RESPUESTA.' sin cita', [], true)))->assertOk();
        $this->preguntar($usuario, self::cloudflare(self::contenido('Dice '.self::MARCA_RESPUESTA.' con cita falsa', [99])))->assertOk();

        $this->assertStringNotContainsString(self::MARCA_RESPUESTA, $this->volcado());
    }

    // ---- Criterio 48 ----

    /**
     * @return array<string, array{0: array<string, mixed>|null, 1: array<string, int|null>}>
     */
    public static function variantesDeUso(): array
    {
        $nulos = ['tokens_entrada' => null, 'tokens_salida' => null, 'tokens_total' => null, 'tokens_razonamiento' => null, 'neuronas' => null];

        return [
            'usage completo con neuronas y razonamiento' => [
                ['prompt_tokens' => 820, 'completion_tokens' => 424, 'total_tokens' => 1244, 'neurons' => 77.5, 'completion_tokens_details' => ['reasoning_tokens' => 354]],
                ['tokens_entrada' => 820, 'tokens_salida' => 424, 'tokens_total' => 1244, 'tokens_razonamiento' => 354, 'neuronas' => 77.5],
            ],
            'usage sin neuronas ni razonamiento' => [
                ['prompt_tokens' => 820, 'completion_tokens' => 70, 'total_tokens' => 890],
                ['tokens_entrada' => 820, 'tokens_salida' => 70, 'tokens_total' => 890, 'tokens_razonamiento' => null, 'neuronas' => null],
            ],
            'sin usage' => [null, $nulos],
            'usage con nombres distintos' => [['input_tokens' => 820, 'output_tokens' => 70, 'sum' => 890, 'neuronas' => 5], $nulos],
            'valores que no son enteros' => [
                ['prompt_tokens' => '820', 'completion_tokens' => 70.5, 'total_tokens' => null, 'neurons' => 'muchas', 'completion_tokens_details' => ['reasoning_tokens' => 'x']],
                $nulos,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $usage
     * @param  array<string, int|null>  $esperado
     */
    #[DataProvider('variantesDeUso')]
    public function test_criterio_48_los_tokens_y_las_neuronas_salen_del_usage_en_la_fila_y_en_el_log_y_si_no_vienen_quedan_en_null(?array $usage, array $esperado): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, self::cloudflare(self::contenido(), 'result', $usage))->assertOk();

        $fila = (array) $this->ultimaFila();
        $evento = $this->eventos($logs, 'asistente.consulta');
        $this->assertCount(1, $evento);
        foreach ($esperado as $campo => $valor) {
            $this->assertArrayHasKey($campo, $evento[0], "El log trae el campo {$campo} (con null si no se informó)");
            if ($campo === 'neuronas') {
                // Con decimales (D-072): se compara con tolerancia, no como entero.
                if ($valor === null) {
                    $this->assertNull($fila[$campo]);
                    $this->assertNull($evento[0][$campo]);
                } else {
                    $this->assertEqualsWithDelta($valor, (float) $fila[$campo], 0.00005, 'Columna neuronas');
                    $this->assertTrue(is_int($evento[0][$campo]) || is_float($evento[0][$campo]), 'neuronas en el log es un número JSON');
                    $this->assertEqualsWithDelta($valor, $evento[0][$campo], 0.00005, 'Campo neuronas del log');
                }

                continue;
            }
            $this->assertSame($valor, $fila[$campo] === null ? null : (int) $fila[$campo], "Columna {$campo}");
            $this->assertSame($valor, $evento[0][$campo], "Campo {$campo} del log");
        }
    }

    /**
     * Literal JSON de usage.neurons (null = campo ausente), neuronas esperada en la fila (texto de numeric(12,4)) y en el log.
     * Se envía el JSON a mano porque 1e999 no se puede construir con json_encode.
     *
     * @return array<string, array{0: string|null, 1: string|null, 2: float|null}>
     */
    public static function neuronasDelContrato(): array
    {
        return [
            '63 entero' => ['63', '63.0000', 63.0],
            '63.2514 decimal' => ['63.2514', '63.2514', 63.2514],
            '63.25149 mas de 4 decimales, redondeo a 63.2515' => ['63.25149', '63.2515', 63.2515],
            '0' => ['0', '0.0000', 0.0],
            'texto "63.25"' => ['"63.25"', null, null],
            'booleano true' => ['true', null, null],
            'negativo -1' => ['-1', null, null],
            'negativo -0.5' => ['-0.5', null, null],
            'infinito 1e999' => ['1e999', null, null],
            '100000000 no entra en la columna' => ['100000000', null, null],
            'campo ausente' => [null, null, null],
        ];
    }

    /**
     * @return \Closure(int): \GuzzleHttp\Promise\PromiseInterface
     */
    private function simuladoConNeuronas(?string $literal): \Closure
    {
        $usage = ['prompt_tokens' => 820, 'completion_tokens' => 70, 'total_tokens' => 890];
        if ($literal !== null) {
            $usage['neurons'] = '__NEURONAS__';
        }
        $cuerpo = str_replace('"__NEURONAS__"', (string) $literal, (string) json_encode(self::cloudflare(self::contenido(), 'result', $usage), JSON_UNESCAPED_UNICODE));

        return fn (int $n) => \GuzzleHttp\Promise\Create::promiseFor(Http::response($cuerpo, 200, ['Content-Type' => 'application/json']));
    }

    #[DataProvider('neuronasDelContrato')]
    public function test_criterio_48_neuronas_con_decimales_la_fila_y_el_log_siguen_la_tabla_del_contrato_y_el_navegador_no_las_ve(?string $literal, ?string $enFila, ?float $enLog): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, $this->simuladoConNeuronas($literal));

        $respuesta->assertOk();
        $this->assertStringNotContainsStringIgnoringCase('neuron', (string) $respuesta->getContent(), 'La respuesta al navegador no incluye neuronas');
        $fila = (array) $this->ultimaFila();
        $this->assertSame('respuesta_con_cita', $fila['estado'], 'Un neurons inválido no cambia el estado');
        $this->assertSame(200, (int) $fila['http']);
        $this->assertSame([820, 70, 890], [(int) $fila['tokens_entrada'], (int) $fila['tokens_salida'], (int) $fila['tokens_total']], 'Los otros tokens se guardan');
        $this->assertNull($fila['tokens_razonamiento'], 'Nada se estima');
        $this->assertSame($enFila, $fila['neuronas'] === null ? null : (string) $fila['neuronas'], 'Fila: neuronas');

        $evento = $this->eventos($logs, 'asistente.consulta');
        $this->assertCount(1, $evento);
        $this->assertArrayHasKey('neuronas', $evento[0], 'El log trae neuronas (null si no es válida)');
        if ($enLog === null) {
            $this->assertNull($evento[0]['neuronas']);
        } else {
            $this->assertTrue(is_int($evento[0]['neuronas']) || is_float($evento[0]['neuronas']), 'Log: neuronas es número JSON, no texto');
            $this->assertEqualsWithDelta($enLog, $evento[0]['neuronas'], 0.00005, 'Log: neuronas');
            $this->assertEqualsWithDelta((float) $fila['neuronas'], $evento[0]['neuronas'], 0.00005, 'Fila y log tienen el mismo valor');
        }
        $this->assertSame(820, $evento[0]['tokens_entrada']);
        $this->assertSame('ok', $evento[0]['estado']);
        $this->assertSame(200, $evento[0]['http']);
    }

    #[DataProvider('neuronasDelContrato')]
    public function test_criterio_48_un_neurons_invalido_deja_la_consulta_igual_que_si_el_campo_faltara(?string $literal, ?string $enFila, ?float $enLog): void
    {
        $usuario = $this->jugadorConsentido();

        $base = $this->preguntar($usuario, $this->simuladoConNeuronas(null), ['pregunta' => '¿Cuántas personas hay por equipo?']);
        $filaBase = (array) $this->ultimaFila();
        $this->preguntar($usuario, $this->simuladoConNeuronas($literal), ['pregunta' => '¿Cuántas personas hay por equipo?'])->assertStatus($base->getStatusCode());
        $fila = (array) $this->ultimaFila();

        foreach (['estado', 'http', 'categoria_error', 'motivo_validacion', 'articulos_citados', 'respuesta_texto', 'llamadas_enviadas', 'forma_respuesta', 'finish_reason', 'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento'] as $campo) {
            $this->assertEquals($filaBase[$campo], $fila[$campo], "Con neurons={$literal} la columna {$campo} no cambia");
        }
    }

    // ---- Criterio 49 ----

    private const CAMPOS_DEL_LOG = ['ts', 'nivel', 'evento', 'solicitud', 'origen', 'modelo', 'torneo', 'reglamento_version', 'modo', 'por_admin', 'payload', 'estado', 'resultado', 'motivo_validacion', 'llamadas', 'reintento', 'http', 'ms', 'forma_respuesta', 'finish_reason', 'json_valido', 'esquema_ok', 'cita_valida', 'cifras_ok', 'citas', 'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento', 'neuronas', 'estructura_respuesta', 'usadas_cuenta_dia', 'usadas_sitio_dia', 'usadas_sitio_mes'];

    public function test_criterio_49_el_log_de_una_consulta_correcta_es_una_linea_json_con_exactamente_los_campos_de_11_3(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();
        $this->sembrar(2, ['usuario_id' => $usuario->id, 'creada_en' => now()->subHour()]);

        $this->preguntar($usuario)->assertOk();

        $eventos = $this->eventos($logs, 'asistente.consulta');
        $this->assertCount(1, $eventos, 'Un evento por consulta enviada a Cloudflare');
        $log = $eventos[0];
        $this->assertEqualsCanonicalizing(self::CAMPOS_DEL_LOG, array_keys($log));
        $this->assertSame('info', $log['nivel']);
        $this->assertSame('cloudflare', $log['origen']);
        $this->assertSame(self::MODELO, $log['modelo']);
        $this->assertSame($this->torneoId(self::COPA), $log['torneo'], 'Número de torneo, no el slug');
        $this->assertSame(1, $log['reglamento_version']);
        $this->assertSame('C', $log['modo']);
        $this->assertFalse($log['por_admin']);
        $this->assertSame('ok', $log['estado']);
        $this->assertSame('respuesta_con_cita', $log['resultado']);
        $this->assertNull($log['motivo_validacion']);
        $this->assertSame(1, $log['llamadas']);
        $this->assertFalse($log['reintento']);
        $this->assertSame(200, $log['http']);
        $this->assertIsInt($log['ms']);
        $this->assertSame('result', $log['forma_respuesta']);
        $this->assertSame('stop', $log['finish_reason']);
        foreach (['json_valido', 'esquema_ok', 'cita_valida', 'cifras_ok'] as $campo) {
            $this->assertTrue($log[$campo], $campo);
        }
        $this->assertSame(1, $log['citas'], 'La cantidad de artículos citados, no los números');
        $this->assertSame(820, $log['tokens_entrada']);
        $this->assertSame(70, $log['tokens_salida']);
        $this->assertSame(890, $log['tokens_total']);
        $this->assertIsArray($log['estructura_respuesta']);
        $this->assertSame(3, $log['usadas_cuenta_dia'], 'Contadores después de reservar: 2 sembradas más esta');
        $this->assertSame(3, $log['usadas_sitio_dia']);
        $this->assertSame(3, $log['usadas_sitio_mes']);
    }

    public function test_criterio_49_el_payload_del_log_oculta_el_texto_de_los_mensajes_y_trae_los_parametros_de_la_llamada(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario)->assertOk();

        $payload = $this->eventos($logs, 'asistente.consulta')[0]['payload'];
        $this->assertSame('C', $payload['modo']);
        $this->assertFalse($payload['stream']);
        $this->assertIsInt($payload['max_completion_tokens']);
        $this->assertSame('presente', $payload['response_format'], 'En el modo C el esquema va como «presente», no su contenido');
        $this->assertCount(2, $payload['messages']);
        foreach ($payload['messages'] as $mensaje) {
            $this->assertMatchesRegularExpression('/^\[oculto: \d+ caracteres\]$/', $mensaje['texto']);
            $this->assertContains($mensaje['rol'], ['system', 'user']);
        }
        $this->assertSame(['system', 'user'], array_column($payload['messages'], 'rol'));
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function modosDelPayload(): array
    {
        return [
            'modo A: razona, sin response_format' => ['A', true, false],
            'modo B: sin razonamiento, sin response_format' => ['B', false, false],
            'modo C: sin razonamiento, con response_format' => ['C', false, true],
        ];
    }

    #[DataProvider('modosDelPayload')]
    public function test_criterio_49_el_payload_del_log_solo_nombra_las_opciones_que_corresponden_al_modo(string $modo, bool $conRazonamientoEnElLog, bool $conEsquema): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => $modo]);
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario)->assertOk();

        $payload = $this->eventos($logs, 'asistente.consulta')[0]['payload'];
        $this->assertSame($modo, $payload['modo']);
        $this->assertSame($conEsquema, array_key_exists('response_format', $payload));
        $this->assertSame($conEsquema ? 'presente' : null, $payload['response_format'] ?? null);
        $this->assertSame($modo === 'A', ! array_key_exists('chat_template_kwargs', $payload), 'En A no se pasa enable_thinking');
        if ($modo !== 'A') {
            $this->assertFalse($payload['chat_template_kwargs']['enable_thinking']);
        }
    }

    public function test_criterio_49_una_consulta_de_administrador_registra_por_admin_true_sin_decir_cual_y_el_modo_elegido(): void
    {
        $logs = $this->capturarLogs();
        $admin = $this->administradorConsentido();

        $this->preguntar($admin, null, ['modo' => 'B'])->assertOk();

        $log = $this->eventos($logs, 'asistente.consulta')[0];
        $this->assertTrue($log['por_admin']);
        $this->assertSame('B', $log['modo']);
        $this->assertStringNotContainsString($admin->correo, (string) file_get_contents($logs));
    }

    public function test_criterio_49_un_error_del_proveedor_se_registra_en_nivel_warning_con_la_categoria_y_sin_resultado(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, $this->simulacionDe('http500'))->assertStatus(502);

        $log = $this->eventos($logs, 'asistente.consulta')[0];
        $this->assertSame('warning', $log['nivel']);
        $this->assertSame('http_5xx', $log['estado']);
        $this->assertNull($log['resultado']);
        $this->assertSame(500, $log['http']);
        $this->assertNull($log['citas']);
    }

    public function test_criterio_49_una_respuesta_no_verificada_se_registra_en_info_con_el_motivo_y_la_cita_como_no_valida(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario, $this->simulacionDe('no_verificada'))->assertOk();

        $log = $this->eventos($logs, 'asistente.consulta')[0];
        $this->assertSame('info', $log['nivel']);
        $this->assertSame('ok', $log['estado']);
        $this->assertSame('no_verificada', $log['resultado']);
        $this->assertSame('cita_inexistente', $log['motivo_validacion']);
        $this->assertTrue($log['json_valido']);
        $this->assertTrue($log['esquema_ok']);
        $this->assertFalse($log['cita_valida']);
    }

    public function test_criterio_49_el_log_no_contiene_ninguno_de_los_datos_prohibidos_aunque_se_usen_textos_marcador(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido(['apodo' => 'ApodoMarcadorCuatro', 'correo' => 'marcador.correo@ejemplo.test']);
        $clave = $this->uuid();
        $textoDelArticulo = $this->articulosDe(self::COPA)[2][1];
        $simulado = function (int $n) {
            return self::cloudflare(self::contenido('Dice '.self::MARCA_RESPUESTA.' y '.self::RESPUESTA_ARTICULO_2));
        };

        $respuesta = $this->preguntar($usuario, $simulado, ['pregunta' => $this->preguntaConMarca(), 'clave_idempotencia' => $clave]);
        $hmac = (string) $this->ultimaFila()->pregunta_hmac;

        $respuesta->assertOk();
        $log = (string) file_get_contents($logs);
        $this->assertNotSame('', $log);
        $prohibidos = [
            'la pregunta' => self::MARCA_PREGUNTA,
            'el HMAC de la pregunta' => $hmac,
            'el texto de la respuesta' => self::MARCA_RESPUESTA,
            'la respuesta guardada' => self::RESPUESTA_ARTICULO_2,
            'el artículo literal' => mb_substr($textoDelArticulo, 0, 40),
            'la clave de idempotencia' => $clave,
            'el token CSRF' => self::TOKEN_CSRF,
            'el correo' => 'marcador.correo@ejemplo.test',
            'el apodo' => 'ApodoMarcadorCuatro',
            'el identificador de cuenta' => 'cuenta-ficticia',
            'el token del servicio' => 'token-ficticio',
            'la dirección completa del servicio' => 'api.cloudflare.com',
            'el modelo con la ruta' => '/ai/run/',
            'las instrucciones' => 'PREGUNTA>',
        ];
        foreach ($prohibidos as $que => $texto) {
            $this->assertStringNotContainsString($texto, $log, "El log no puede contener {$que}");
        }
        $this->assertDoesNotMatchRegularExpression('/"usuario(_id)?"\s*:/', $log, 'El log no lleva el usuario');
        $this->assertDoesNotMatchRegularExpression('/"(ip|user_agent|cookie|authorization)"\s*:/i', $log);
    }

    public function test_criterio_49_los_errores_de_conexion_se_reducen_a_la_categoria_sin_mensajes_de_excepcion(): void
    {
        Sleep::fake();
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();

        foreach (['timeout', 'conexion'] as $tipo) {
            $this->preguntar($usuario, $this->simulacionDe($tipo));
        }

        $log = (string) file_get_contents($logs);
        foreach (['MARCADOR-EXCEPCION-6032', 'cURL', 'Failed to connect', 'timed out'] as $texto) {
            $this->assertStringNotContainsString($texto, $log);
        }
        $estados = array_column($this->eventos($logs, 'asistente.consulta'), 'estado');
        $this->assertSame(['timeout', 'conexion'], $estados);
    }

    // ---- Criterio 50 ----

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function rechazos(): array
    {
        return [
            'consentimiento' => ['consentimiento', 403],
            'apagado' => ['apagado', 503],
            'no configurado' => ['no_configurado', 503],
            'pedido invalido' => ['pedido_invalido', 422],
            'clave reutilizada' => ['clave_reutilizada', 422],
            'limite de la cuenta por dia' => ['limite_cuenta_dia', 429],
            'limite de la cuenta por hora' => ['limite_cuenta_hora', 429],
            'limite del sitio por dia' => ['limite_sitio_dia', 429],
            'limite del sitio por mes' => ['limite_sitio_mes', 429],
            'en curso' => ['en_curso', 409],
            'interrumpida' => ['interrumpida', 409],
            'base no disponible' => ['base_no_disponible', 503],
        ];
    }

    #[DataProvider('rechazos')]
    public function test_criterio_50_cada_rechazo_genera_consulta_rechazada_con_su_motivo_y_sin_datos_prohibidos(string $motivo, int $http): void
    {
        $clave = $this->uuid();
        $cuerpo = $this->cuerpo(['pregunta' => $this->preguntaConMarca(), 'clave_idempotencia' => $clave]);
        $usuario = null;

        switch ($motivo) {
            case 'apagado':
                $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
                break;
            case 'limite_cuenta_dia':
                $this->conVariables(['ASISTENTE_TOPE_CUENTA_DIA' => '1']);
                break;
            case 'limite_cuenta_hora':
                $this->conVariables(['ASISTENTE_TOPE_CUENTA_HORA' => '1']);
                break;
            case 'limite_sitio_dia':
                $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
                break;
            case 'limite_sitio_mes':
                $this->conVariables(['ASISTENTE_TOPE_SITIO_MES' => '1']);
                break;
        }
        $logs = $this->capturarLogs();
        $usuario = $motivo === 'consentimiento' ? $this->jugador() : $this->jugadorConsentido();

        switch ($motivo) {
            case 'no_configurado':
                config(['services.workers_ai.token' => null]);
                break;
            case 'pedido_invalido':
                $cuerpo['pregunta'] = 'ab';
                break;
            case 'clave_reutilizada':
                $this->preguntar($usuario, null, ['clave_idempotencia' => $clave])->assertOk();
                break;
            case 'limite_cuenta_dia':
            case 'limite_cuenta_hora':
            case 'limite_sitio_dia':
            case 'limite_sitio_mes':
                $this->sembrar(1, ['usuario_id' => $usuario->id, 'creada_en' => now()->subMinutes(10)]);
                break;
            case 'en_curso':
            case 'interrumpida':
                // La misma pregunta que se repite después: si no, sería otra consulta con la misma clave (422).
                $this->preguntar($usuario, null, ['pregunta' => $this->preguntaConMarca(), 'clave_idempotencia' => $clave])->assertOk();
                DB::table('consultas_asistente')->update([
                    'estado' => 'reservada', 'categoria_error' => null, 'motivo_validacion' => null, 'articulos_citados' => null,
                    'respuesta_texto' => null, 'http' => null, 'ms' => null, 'forma_respuesta' => null, 'finish_reason' => null,
                    'tokens_entrada' => null, 'tokens_salida' => null, 'tokens_total' => null, 'tokens_razonamiento' => null,
                    'neuronas' => null, 'terminada_en' => null,
                ]);
                $this->travelTo(now()->addSeconds($motivo === 'interrumpida' ? 120 : 10));
                break;
            case 'base_no_disponible':
                $this->romperBase();
                break;
        }
        $antes = file_exists($logs) ? strlen((string) file_get_contents($logs)) : 0;
        $this->simular();
        if ($motivo === 'clave_reutilizada') {
            $cuerpo['pregunta'] = '¿Cuántas rondas se juegan por mapa?';
        }

        $respuesta = $this->consultar($usuario, $cuerpo);

        $respuesta->assertStatus($http);
        $nuevo = substr((string) file_get_contents($logs), $antes);
        $lineas = array_values(array_filter(preg_split('/\R/', $nuevo) ?: [], fn ($l) => trim($l) !== ''));
        $eventos = array_map(fn ($l) => json_decode($l, true), $lineas);
        $rechazos = array_values(array_filter($eventos, fn ($e) => ($e['evento'] ?? null) === 'asistente.consulta_rechazada'));
        $this->assertCount(1, $rechazos, 'Un rechazo, un evento. Eventos: '.implode(', ', array_column($eventos, 'evento')));
        $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'motivo', 'http'], array_keys($rechazos[0]));
        $this->assertSame($motivo, $rechazos[0]['motivo']);
        $this->assertSame($http, $rechazos[0]['http']);
        $this->assertSame('warning', $rechazos[0]['nivel']);
        $this->assertNotSame('', (string) $rechazos[0]['solicitud']);
        foreach ([self::MARCA_PREGUNTA, $clave, self::TOKEN_CSRF, 'token-ficticio', 'cuenta-ficticia', 'api.cloudflare.com'] as $texto) {
            $this->assertStringNotContainsString($texto, $nuevo, 'El rechazo no registra datos prohibidos');
        }
        if ($motivo === 'base_no_disponible') {
            $this->assertStringNotContainsString('127.0.0.1', $nuevo, 'Sin detalle técnico de la base');
            $this->assertStringNotContainsString('SQLSTATE', (string) $respuesta->getContent());
            $this->assertStringNotContainsString('SQLSTATE', $nuevo);
        }
    }
}
