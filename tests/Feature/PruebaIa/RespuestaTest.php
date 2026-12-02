<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\TestCase;

/**
 * Criterios automáticos 13, 14, 15, 16 y 19 de docs/contratos/prueba-ia.md (secciones 5, 6 y 7):
 * validación de la respuesta, categorías de error, tokens, razonamiento, JSON Mode y tiempo agotado.
 */
class RespuestaTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    private function afirmarFilaSinResultadoValido(PruebaIa $fila): void
    {
        $this->assertNotSame('ok', $fila->estado);
        $this->assertFalse($fila->json_valido === true && $fila->esquema_ok === true, 'Una respuesta inválida no puede tener las dos validaciones en verdadero');
    }

    // ---- Criterio 13: validación de la respuesta ----

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function respuestasCorrectas(): array
    {
        return [
            'choices en la raíz' => [self::cuerpoRaiz(), 'raiz'],
            'choices dentro de result' => [self::cuerpoResult(), 'result'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    #[DataProvider('respuestasCorrectas')]
    public function test_criterio_13_una_respuesta_correcta_da_json_valido_esquema_ok_y_cita_esperada_y_registra_la_forma(array $cuerpo, string $forma): void
    {
        [$fila] = $this->llamarUnaVez($cuerpo);

        $this->assertSame('ok', $fila->estado);
        $this->assertTrue($fila->json_valido);
        $this->assertTrue($fila->esquema_ok);
        $this->assertTrue($fila->cita_esperada);
        $this->assertSame($forma, $fila->forma_respuesta);
        $this->assertSame('stop', $fila->finish_reason);
        $this->assertSame(200, $fila->http);
        $this->assertNotNull($fila->terminada_en, 'La fila queda terminada');
        $this->assertNotNull($fila->ms);
    }

    public function test_criterio_13_la_cita_es_solo_informativa_un_articulo_distinto_de_2_sigue_siendo_ok_pero_sin_cita_esperada(): void
    {
        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz(self::contenidoCorrecto(['articulo' => 3])));

        $this->assertSame('ok', $fila->estado);
        $this->assertTrue($fila->json_valido);
        $this->assertTrue($fila->esquema_ok);
        $this->assertFalse($fila->cita_esperada);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function largosDeRespuesta(): array
    {
        return [
            '400 caracteres (límite exacto)' => [str_repeat('a', 400), true],
            '400 caracteres con tilde (se cuentan caracteres, no bytes)' => [str_repeat('á', 400), true],
            '401 caracteres' => [str_repeat('a', 401), false],
        ];
    }

    #[DataProvider('largosDeRespuesta')]
    public function test_criterio_13_el_campo_respuesta_admite_hasta_400_caracteres(string $texto, bool $valido): void
    {
        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz(self::contenidoCorrecto(['respuesta' => $texto])));

        if ($valido) {
            $this->assertSame('ok', $fila->estado);
            $this->assertTrue($fila->esquema_ok);
        } else {
            $this->assertSame('respuesta_invalida', $fila->estado);
            $this->assertNotTrue($fila->esquema_ok);
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>|string, 1: string|null, 2: bool}>
     */
    public static function respuestasInvalidas(): array
    {
        $ok = self::contenidoCorrecto();
        $json = fn (array $cambios, array $quitar = []): string => json_encode(array_diff_key(array_merge(json_decode($ok, true), $cambios), array_flip($quitar)), JSON_UNESCAPED_UNICODE);

        // [cuerpo simulado, forma esperada (null = no se comprueba), ¿el contenido es un objeto JSON válido pero con esquema malo?]
        return [
            'otra forma: data.choices' => [['data' => ['choices' => self::cuerpoRaiz()['choices']]], 'ninguna', false],
            'otra forma: response de texto' => [['response' => $ok], 'ninguna', false],
            'otra forma: solo usage' => [['usage' => ['prompt_tokens' => 1]], 'ninguna', false],
            'choices vacío' => [['choices' => []], null, false],
            'choices[0] no es un objeto' => [['choices' => ['texto']], null, false],
            'sin message' => [['choices' => [['finish_reason' => 'stop']]], null, false],
            'message sin content' => [['choices' => [['message' => ['role' => 'assistant'], 'finish_reason' => 'stop']]], null, false],
            'contenido nulo' => [self::cuerpoRaiz(null), 'raiz', false],
            'contenido vacío' => [self::cuerpoRaiz(''), 'raiz', false],
            'contenido que no es texto' => [self::cuerpoRaiz(['respuesta' => 'x', 'articulo' => 2, 'no_se' => false]), 'raiz', false],
            'length con contenido vacío' => [self::cuerpoRaiz('', 'length'), 'raiz', false],
            'contenido que no es JSON' => [self::cuerpoRaiz('Cada equipo puede anotar 8 personas.'), 'raiz', false],
            'contenido con cercos de código' => [self::cuerpoRaiz("```json\n{$ok}\n```"), 'raiz', false],
            'contenido con texto antes del JSON' => [self::cuerpoRaiz("Aquí está la respuesta: {$ok}"), 'raiz', false],
            'contenido con texto después del JSON' => [self::cuerpoRaiz("{$ok}\nEspero que sirva."), 'raiz', false],
            'contenido null en JSON' => [self::cuerpoRaiz('null'), 'raiz', false],
            'contenido texto JSON entre comillas' => [self::cuerpoRaiz('"hola"'), 'raiz', false],
            'contenido lista JSON' => [self::cuerpoRaiz('[]'), 'raiz', false],
            'falta respuesta' => [self::cuerpoRaiz($json([], ['respuesta'])), 'raiz', true],
            'falta articulo' => [self::cuerpoRaiz($json([], ['articulo'])), 'raiz', true],
            'falta no_se' => [self::cuerpoRaiz($json([], ['no_se'])), 'raiz', true],
            'articulo como texto' => [self::cuerpoRaiz($json(['articulo' => '2'])), 'raiz', true],
            'articulo decimal' => [self::cuerpoRaiz($json(['articulo' => 2.5])), 'raiz', true],
            'articulo nulo' => [self::cuerpoRaiz($json(['articulo' => null])), 'raiz', true],
            'no_se como texto' => [self::cuerpoRaiz($json(['no_se' => 'false'])), 'raiz', true],
            'no_se como número' => [self::cuerpoRaiz($json(['no_se' => 0])), 'raiz', true],
            'respuesta numérica' => [self::cuerpoRaiz($json(['respuesta' => 5])), 'raiz', true],
            'respuesta vacía' => [self::cuerpoRaiz($json(['respuesta' => ''])), 'raiz', true],
            'campo de más' => [self::cuerpoRaiz($json(['extra' => 'x'])), 'raiz', true],
            'result con contenido inválido' => [self::cuerpoResult('no es JSON'), 'result', false],
            'cuerpo que no es JSON (HTML)' => ['<html><body>Bad gateway</body></html>', null, false],
            'cuerpo que no es JSON (texto)' => ['respuesta de texto plano', null, false],
            'cuerpo JSON escalar' => ['42', null, false],
            'cuerpo JSON null' => ['null', null, false],
        ];
    }

    /**
     * @param  array<string, mixed>|string  $simulado
     */
    #[DataProvider('respuestasInvalidas')]
    public function test_criterio_13_una_respuesta_invalida_nunca_se_presenta_como_correcta(array|string $simulado, ?string $forma, bool $esJsonConEsquemaMalo): void
    {
        [$fila, $respuesta] = $this->llamarUnaVez($simulado);

        $this->assertSame('respuesta_invalida', $fila->estado);
        $this->afirmarFilaSinResultadoValido($fila);
        $this->assertSame(200, $fila->http, 'El código HTTP fue 2xx, pero la respuesta no es válida');
        if ($forma !== null) {
            $this->assertSame($forma, $fila->forma_respuesta);
        }
        if ($esJsonConEsquemaMalo) {
            $this->assertTrue($fila->json_valido, 'El contenido es un objeto JSON puro');
            $this->assertFalse($fila->esquema_ok, 'Pero no cumple el esquema');
        }
        $texto = $this->textoTras($respuesta);
        $this->assertStringContainsString('La respuesta no tenía el formato esperado.', $texto);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function codigosDeRedireccion(): array
    {
        return ['301' => [301], '302' => [302], '307' => [307], '308' => [308]];
    }

    #[DataProvider('codigosDeRedireccion')]
    public function test_criterio_13_una_respuesta_3xx_es_respuesta_invalida_y_el_pedido_no_se_repite_en_la_direccion_de_destino(int $codigo): void
    {
        [$fila] = $this->llamarUnaVez(Http::response('', $codigo, ['Location' => 'https://otro.ejemplo.test/destino']));

        $this->assertSame('respuesta_invalida', $fila->estado);
        $this->assertSame($codigo, $fila->http);
        $this->assertCount(1, $this->llamadas, 'Sin seguir redirecciones: una sola llamada');
        $this->assertSame('api.cloudflare.com', parse_url($this->llamadas[0]->url(), PHP_URL_HOST));

        $redirecciones = $this->opciones[0]['allow_redirects'] ?? true;
        $this->assertTrue(
            $redirecciones === false || (is_array($redirecciones) && ($redirecciones['max'] ?? null) === 0),
            'El cliente HTTP está configurado para no seguir redirecciones'
        );
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function codigosHttp(): array
    {
        return [
            '401 es clave' => [401, 'clave', 'Cloudflare rechazó la clave. Revisá la configuración.'],
            '403 es clave' => [403, 'clave', 'Cloudflare rechazó la clave. Revisá la configuración.'],
            '429 es límite de Cloudflare' => [429, 'limite_cloudflare', 'Cloudflare indica que se alcanzó su límite.'],
            '400 es http_4xx' => [400, 'http_4xx', 'Cloudflare devolvió un error.'],
            '404 es http_4xx' => [404, 'http_4xx', 'Cloudflare devolvió un error.'],
            '422 es http_4xx' => [422, 'http_4xx', 'Cloudflare devolvió un error.'],
            '500 es http_5xx' => [500, 'http_5xx', 'Cloudflare devolvió un error.'],
            '502 es http_5xx' => [502, 'http_5xx', 'Cloudflare devolvió un error.'],
            '503 es http_5xx' => [503, 'http_5xx', 'Cloudflare devolvió un error.'],
        ];
    }

    #[DataProvider('codigosHttp')]
    public function test_criterio_13_cada_codigo_http_de_error_tiene_su_categoria_su_mensaje_y_cuenta_sin_reintentos(int $codigo, string $estado, string $mensaje): void
    {
        [$fila, $respuesta] = $this->llamarUnaVez(Http::response(['success' => false, 'errors' => [['message' => 'detalle del servicio']]], $codigo));

        $this->assertSame($estado, $fila->estado);
        $this->assertSame($codigo, $fila->http);
        $this->assertCount(1, $this->llamadas, 'Sin reintentos automáticos');
        $this->assertNotNull($fila->terminada_en);
        $this->assertStringContainsString($mensaje, $this->textoTras($respuesta));
        $this->assertSame(1, PruebaIa::query()->count(), 'Cuenta en el tope');
    }

    public function test_criterio_13_sin_respuesta_http_por_falla_de_conexion_el_estado_es_conexion(): void
    {
        [$fila, $respuesta] = $this->llamarUnaVez(function (): never {
            throw new ConnectionException('cURL error 6: Could not resolve host');
        });

        $this->assertSame('conexion', $fila->estado);
        $this->assertNull($fila->http);
        $this->assertCount(1, $this->llamadas);
        $this->assertStringContainsString('No se pudo conectar con Cloudflare.', $this->textoTras($respuesta));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function finishReasonsConocidos(): array
    {
        return [
            'stop' => ['stop'], 'length' => ['length'], 'tool_calls' => ['tool_calls'],
            'content_filter' => ['content_filter'], 'function_call' => ['function_call'],
        ];
    }

    #[DataProvider('finishReasonsConocidos')]
    public function test_criterio_13_el_finish_reason_conocido_se_registra_tal_cual(string $valor): void
    {
        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', $valor));

        $this->assertSame($valor, $fila->finish_reason);
    }

    public function test_criterio_13_un_finish_reason_desconocido_se_registra_como_otro_sin_guardar_su_texto(): void
    {
        $logs = $this->capturarLogs();

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', 'valor_raro_inventado_5531'));

        $this->assertSame('otro', $fila->finish_reason);
        $this->assertStringNotContainsString('valor_raro_inventado_5531', BaseDePruebas::volcar($this->app));
        $this->assertStringNotContainsString('valor_raro_inventado_5531', (string) file_get_contents($logs));
    }

    // ---- Criterio 14: tokens ----

    public function test_criterio_14_con_usage_completo_la_fila_y_el_log_tienen_los_cuatro_numeros_de_tokens(): void
    {
        $logs = $this->capturarLogs();
        $usage = [
            'prompt_tokens' => 410,
            'completion_tokens' => 60,
            'total_tokens' => 470,
            'completion_tokens_details' => ['reasoning_tokens' => 25],
        ];

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', 'stop', $usage));

        $this->assertSame([410, 60, 470, 25], [$fila->tokens_entrada, $fila->tokens_salida, $fila->tokens_total, $fila->tokens_razonamiento]);
        $evento = $this->eventos($logs, 'ia.prueba')[0] ?? $this->fail('No hay evento ia.prueba');
        $this->assertSame([410, 60, 470, 25], [$evento['tokens_entrada'], $evento['tokens_salida'], $evento['tokens_total'], $evento['tokens_razonamiento']]);
    }

    public function test_criterio_14_si_no_existe_reasoning_tokens_los_otros_tres_se_completan_y_ese_queda_en_null(): void
    {
        $logs = $this->capturarLogs();

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz());

        $this->assertSame([410, 60, 470], [$fila->tokens_entrada, $fila->tokens_salida, $fila->tokens_total]);
        $this->assertNull($fila->tokens_razonamiento);
        $evento = $this->eventos($logs, 'ia.prueba')[0];
        $this->assertNull($evento['tokens_razonamiento']);
        $this->assertSame(470, $evento['tokens_total']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function usageSinDatosUtiles(): array
    {
        return [
            'sin usage' => [null],
            'usage vacío' => [[]],
            'nombres distintos' => [['input_tokens' => 410, 'output_tokens' => 60, 'total' => 470]],
            'valores como texto' => [['prompt_tokens' => '410', 'completion_tokens' => '60', 'total_tokens' => '470']],
            'valores decimales' => [['prompt_tokens' => 4.5, 'completion_tokens' => 6.5, 'total_tokens' => 11.5]],
            'valores nulos' => [['prompt_tokens' => null, 'completion_tokens' => null, 'total_tokens' => null]],
            'valores booleanos' => [['prompt_tokens' => true, 'completion_tokens' => false, 'total_tokens' => true]],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $usage
     */
    #[DataProvider('usageSinDatosUtiles')]
    public function test_criterio_14_sin_usage_o_con_datos_que_no_son_enteros_los_tokens_quedan_en_null_y_nada_se_estima(?array $usage): void
    {
        $logs = $this->capturarLogs();

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', 'stop', $usage));

        $this->assertSame([null, null, null, null], [$fila->tokens_entrada, $fila->tokens_salida, $fila->tokens_total, $fila->tokens_razonamiento]);
        $evento = $this->eventos($logs, 'ia.prueba')[0];
        $this->assertSame([null, null, null, null], [$evento['tokens_entrada'], $evento['tokens_salida'], $evento['tokens_total'], $evento['tokens_razonamiento']]);
    }

    public function test_criterio_14_nunca_se_calcula_un_dato_que_el_servicio_no_informo(): void
    {
        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', 'stop', ['prompt_tokens' => 10, 'completion_tokens' => 5]));

        $this->assertSame(10, $fila->tokens_entrada);
        $this->assertSame(5, $fila->tokens_salida);
        $this->assertNull($fila->tokens_total, 'El total no se suma por cuenta propia');
        $this->assertNull($fila->tokens_razonamiento);
    }

    public function test_criterio_14_un_dato_valido_no_arrastra_a_los_que_no_lo_son(): void
    {
        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz('CORRECTO', 'stop', ['prompt_tokens' => '410', 'completion_tokens' => 60, 'total_tokens' => 470]));

        $this->assertNull($fila->tokens_entrada, 'El texto "410" no es un número entero');
        $this->assertSame(60, $fila->tokens_salida);
        $this->assertSame(470, $fila->tokens_total);
    }

    public function test_criterio_14_la_estructura_guarda_solo_nombres_seguros_y_no_valores(): void
    {
        $extra = [];
        for ($i = 0; $i < 35; $i++) {
            $extra['campo_extra_'.$i] = 'valor-que-no-debe-guardarse-'.$i;
        }
        $extra['nombre con espacios y <b>'] = 'x';
        $extra[str_repeat('n', 60)] = 'x';
        $cuerpo = self::cuerpoRaiz('CORRECTO', 'stop', ['prompt_tokens' => 410, 'completion_tokens' => 60, 'total_tokens' => 470], [], $extra);

        [$fila] = $this->llamarUnaVez($cuerpo);

        $estructura = $fila->estructura_respuesta;
        $this->assertIsArray($estructura);
        $hojas = [];
        array_walk_recursive($estructura, function ($valor, $clave) use (&$hojas) {
            $hojas[] = $valor;
            $hojas[] = (string) $clave;
        });
        foreach ($hojas as $nombre) {
            $nombre = (string) $nombre;
            if ($nombre === '' || ctype_digit($nombre)) {
                continue;
            }
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_]{1,40}$/', $nombre, 'Solo letras, números y guiones bajos, hasta 40 caracteres');
        }
        if (array_is_list($estructura)) {
            $this->assertLessThanOrEqual(30, count($estructura), 'Hasta 30 nombres');
        }
        $texto = json_encode($estructura);
        $this->assertStringContainsString('choices', $texto);
        $this->assertStringContainsString('usage', $texto);
        $this->assertStringNotContainsString('valor-que-no-debe-guardarse', $texto);
        $this->assertStringNotContainsString('Cada equipo puede anotar', $texto, 'La estructura no lleva el texto de la respuesta');
    }

    // ---- Criterio 15: razonamiento ----

    /**
     * @return array<string, array{0: callable(string): array<string, mixed>}>
     */
    public static function ubicacionesDelRazonamiento(): array
    {
        return [
            'message.reasoning_content' => [fn (string $m) => self::cuerpoRaiz('CORRECTO', 'stop', null, ['reasoning_content' => $m])],
            'message.reasoning' => [fn (string $m) => self::cuerpoRaiz('CORRECTO', 'stop', null, ['reasoning' => $m])],
            'raíz.reasoning_content' => [fn (string $m) => self::cuerpoRaiz('CORRECTO', 'stop', null, [], ['reasoning_content' => $m])],
            'choices[0].reasoning_content' => [function (string $m) {
                $cuerpo = self::cuerpoRaiz('CORRECTO', 'stop', null);
                $cuerpo['choices'][0]['reasoning_content'] = $m;

                return $cuerpo;
            }],
            'message.thinking' => [fn (string $m) => self::cuerpoRaiz('CORRECTO', 'stop', null, ['thinking' => $m])],
        ];
    }

    /**
     * @param  callable(string): array<string, mixed>  $armar
     */
    #[DataProvider('ubicacionesDelRazonamiento')]
    public function test_criterio_15_un_campo_con_texto_de_razonamiento_no_aparece_en_la_base_ni_en_el_log_ni_en_la_pantalla(callable $armar): void
    {
        $marcador = 'RAZONAMIENTO-MARCADOR-5521 el modelo piensa que quizá son 8';
        $logs = $this->capturarLogs();

        [$fila, $respuesta] = $this->llamarUnaVez($armar($marcador));

        $this->assertSame('ok', $fila->estado, 'El razonamiento extra no invalida una respuesta correcta');
        $this->assertStringNotContainsString('RAZONAMIENTO-MARCADOR-5521', BaseDePruebas::volcar($this->app), 'No se guarda en la base');
        $this->assertStringNotContainsString('RAZONAMIENTO-MARCADOR-5521', (string) file_get_contents($logs), 'No se registra en el log');
        $this->assertStringNotContainsString('RAZONAMIENTO-MARCADOR-5521', $this->htmlTras($respuesta), 'No se muestra');
    }

    // ---- Criterio 16: JSON Mode ----

    /**
     * @return array<string, array{0: int}>
     */
    public static function codigosDeJsonMode(): array
    {
        return ['400' => [400], '422' => [422], '500' => [500]];
    }

    #[DataProvider('codigosDeJsonMode')]
    public function test_criterio_16_el_error_de_json_mode_da_su_categoria_y_su_mensaje_literal_no_queda_en_la_base_ni_en_el_log(int $codigo): void
    {
        $logs = $this->capturarLogs();
        $cuerpo = ['success' => false, 'result' => null, 'errors' => [['code' => 8000, 'message' => "AiError: JSON Mode couldn't be met"]], 'messages' => []];

        [$fila, $respuesta] = $this->llamarUnaVez(Http::response($cuerpo, $codigo));

        $this->assertSame('json_mode_no_cumplido', $fila->estado);
        $this->assertSame($codigo, $fila->http, 'Se registra el código HTTP que llegue');
        $this->assertCount(1, $this->llamadas);
        $this->assertStringContainsString('Cloudflare no pudo cumplir el esquema JSON pedido.', $this->textoTras($respuesta));
        $this->assertStringNotContainsString("couldn't be met", BaseDePruebas::volcar($this->app), 'El mensaje literal no se guarda');
        $this->assertStringNotContainsString('JSON Mode', BaseDePruebas::volcar($this->app));
        $crudo = (string) file_get_contents($logs);
        $this->assertStringNotContainsString('be met', $crudo, 'El mensaje literal no se registra');
        $this->assertStringNotContainsString('AiError', $crudo);
        $evento = $this->eventos($logs, 'ia.prueba')[0];
        $this->assertSame('json_mode_no_cumplido', $evento['estado']);
        $this->assertSame($codigo, $evento['http']);
    }

    // ---- Criterio 19: tiempo agotado ----

    public function test_criterio_19_si_la_llamada_supera_el_tiempo_el_estado_es_timeout_el_contador_sube_en_uno_y_no_hay_reintento(): void
    {
        $this->simular(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received');
        });
        $admin = $this->administrador();
        $clave = $this->uuid();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $clave]);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame(self::RUTA, $this->rutaDe($respuesta));
        $this->assertCount(1, $this->llamadas, 'Sin reintentos automáticos');
        $this->assertSame(1, PruebaIa::query()->count(), 'El contador sube en uno');
        $fila = PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail();
        $this->assertSame('timeout', $fila->estado);
        $this->assertNull($fila->http);
        $this->assertNotNull($fila->terminada_en);
        $this->assertStringContainsString('Cloudflare no respondió en 20 segundos.', $this->textoTras($respuesta));
        $this->assertEquals(20, $this->opciones[0]['timeout'] ?? null, 'La espera total del cliente HTTP es de 20 segundos');
    }

    public function test_criterio_19_despues_de_un_timeout_la_misma_clave_no_llama_de_nuevo(): void
    {
        $this->simular(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });
        $admin = $this->administrador();
        $datos = ['variante' => 'B', 'clave_idempotencia' => $this->uuid()];

        $this->enviarPrueba($admin, $datos)->assertStatus(302);
        $this->enviarPrueba($admin, $datos)->assertStatus(302);

        $this->assertCount(1, $this->llamadas);
        $this->assertSame(1, PruebaIa::query()->count());
    }
}
