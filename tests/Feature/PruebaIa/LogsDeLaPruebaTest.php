<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterio automático 17 de docs/contratos/prueba-ia.md (sección 8): lo que va al log y lo que nunca va.
 * También el evento ia.prueba_rechazada.
 */
class LogsDeLaPruebaTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    private const MARCADOR_RESPUESTA = 'Marcador-de-respuesta-QWE889';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    /**
     * El log tal cual y también con los textos sin escapar (los acentos y las barras salen escapados en JSON).
     */
    private function logCompleto(string $ruta): string
    {
        $crudo = (string) file_get_contents($ruta);
        $normalizado = '';
        foreach ($this->lineasDeLog($ruta) as $linea) {
            $normalizado .= json_encode($linea, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        }

        return $crudo."\n".$normalizado;
    }

    /**
     * Trozos largos de lo que se le envió a Cloudflare (instrucciones, reglamento, pregunta).
     *
     * @return list<string>
     */
    private function trozosEnviados(): array
    {
        $trozos = [self::PREGUNTA, 'personas puede anotar'];
        foreach ($this->cuerpoEnviado(0)['messages'] as $mensaje) {
            foreach (preg_split('/[\r\n]+|(?<=[.:;])\s+/u', (string) $mensaje['content']) ?: [] as $parte) {
                $parte = trim($parte);
                if (mb_strlen($parte) >= 25) {
                    $trozos[] = $parte;
                }
            }
        }

        return $trozos;
    }

    /**
     * @param  list<string>  $prohibidos
     */
    private function afirmarLogSinNada(string $logs, array $prohibidos): void
    {
        $completo = $this->logCompleto($logs);
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $completo, 'El log contiene un dato prohibido: '.mb_substr($texto, 0, 40));
        }
    }

    // ---- Criterio 17: formato ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function variantes(): array
    {
        return ['A' => ['A'], 'B' => ['B'], 'C' => ['C']];
    }

    #[DataProvider('variantes')]
    public function test_criterio_17_cada_llamada_deja_una_linea_json_con_exactamente_los_campos_del_contrato(string $variante): void
    {
        $logs = $this->capturarLogs();
        $this->sembrarFilas(2);
        $this->configurar(['demo.prueba_ia.max_llamadas' => '5']);

        [$fila] = $this->llamarUnaVez(null, $variante);

        $eventos = $this->eventos($logs, 'ia.prueba');
        $this->assertCount(1, $eventos, 'Un evento ia.prueba por llamada');
        $e = $eventos[0];
        $this->assertEqualsCanonicalizing([
            'ts', 'nivel', 'evento', 'solicitud', 'origen', 'modelo', 'variante', 'payload', 'estado', 'http', 'ms',
            'forma_respuesta', 'finish_reason', 'json_valido', 'esquema_ok', 'cita_esperada',
            'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento',
            'estructura_respuesta', 'llamadas_usadas', 'tope',
        ], array_keys($e), 'Los campos del contrato, ni más ni menos');
        $this->assertSame('cloudflare', $e['origen']);
        $this->assertSame(self::MODELO, $e['modelo']);
        $this->assertSame($variante, $e['variante']);
        $this->assertSame('ok', $e['estado']);
        $this->assertSame(200, $e['http']);
        $this->assertIsNumeric($e['ms']);
        $this->assertGreaterThanOrEqual(0, $e['ms']);
        $this->assertSame('raiz', $e['forma_respuesta']);
        $this->assertSame('stop', $e['finish_reason']);
        $this->assertTrue($e['json_valido']);
        $this->assertTrue($e['esquema_ok']);
        $this->assertTrue($e['cita_esperada']);
        $this->assertSame([410, 60, 470], [$e['tokens_entrada'], $e['tokens_salida'], $e['tokens_total']]);
        $this->assertNull($e['tokens_razonamiento']);
        $this->assertIsArray($e['estructura_respuesta']);
        $this->assertSame(3, $e['llamadas_usadas'], '2 sembradas más esta');
        $this->assertSame(5, $e['tope']);
        $this->assertSame($fila->estado, $e['estado']);
    }

    #[DataProvider('variantes')]
    public function test_criterio_17_el_payload_del_log_muestra_la_estructura_con_el_texto_oculto(string $variante): void
    {
        $logs = $this->capturarLogs();

        $this->llamarUnaVez(null, $variante);

        $payload = $this->eventos($logs, 'ia.prueba')[0]['payload'];
        $esperadas = ['variante', 'messages', 'max_completion_tokens', 'stream'];
        if ($variante !== 'A') {
            $esperadas[] = 'chat_template_kwargs';
        }
        if ($variante === 'C') {
            $esperadas[] = 'response_format';
        }
        $this->assertEqualsCanonicalizing($esperadas, array_keys($payload));
        $this->assertSame($variante, $payload['variante']);
        $this->assertSame(1000, $payload['max_completion_tokens']);
        $this->assertFalse($payload['stream']);
        if ($variante !== 'A') {
            $this->assertSame(['enable_thinking' => false], $payload['chat_template_kwargs']);
        }
        if ($variante === 'C') {
            $this->assertSame('presente', $payload['response_format']);
        }
        $this->assertSame(['system', 'user'], array_column($payload['messages'], 'rol'));
        $enviados = $this->cuerpoEnviado(0)['messages'];
        foreach ($payload['messages'] as $i => $mensaje) {
            $this->assertSame(['rol', 'texto'], array_keys($mensaje));
            $this->assertMatchesRegularExpression('/^\[oculto: (\d+) caracteres\]$/u', $mensaje['texto']);
            preg_match('/\d+/', $mensaje['texto'], $n);
            $contenido = (string) $enviados[$i]['content'];
            $this->assertContains((int) $n[0], [mb_strlen($contenido), strlen($contenido)], 'El número es el largo del texto oculto');
        }
    }

    // ---- Criterio 17: lo que nunca va ----

    public function test_criterio_17_el_log_de_una_llamada_correcta_no_contiene_datos_prohibidos(): void
    {
        $logs = $this->capturarLogs();
        $admin = $this->administrador(['apodo' => 'Apodo Ficticio Zeta', 'correo' => 'zeta.admin@ejemplo.test']);
        $this->simular(self::cuerpoRaiz(self::contenidoCorrecto(['respuesta' => self::MARCADOR_RESPUESTA.' el artículo 2 dice 8'])));
        $clave = $this->uuid();
        $this->withUnencryptedCookie('marcador_cookie', 'valor-cookie-5599');

        $this->enviarPrueba($admin, ['variante' => 'C', 'clave_idempotencia' => $clave], ['REMOTE_ADDR' => '203.0.113.77'])->assertStatus(302);
        $this->assertCount(1, $this->llamadas);

        $this->afirmarLogSinNada($logs, array_merge([
            self::MARCADOR_RESPUESTA,
            $clave,
            self::TOKEN_CSRF,
            'token-ficticio',
            'cuenta-ficticia',
            'api.cloudflare.com',
            'client/v4',
            'Bearer',
            'Authorization',
            'Apodo Ficticio Zeta',
            'zeta.admin@ejemplo.test',
            '203.0.113.77',
            'valor-cookie-5599',
        ], $this->trozosEnviados()));
        $this->assertCount(1, $this->eventos($logs, 'ia.prueba'));
    }

    public function test_criterio_17_el_log_de_una_llamada_con_excepcion_no_contiene_el_mensaje_de_la_excepcion(): void
    {
        $logs = $this->capturarLogs();
        $this->simular(function (): never {
            throw new ConnectionException('MARCADOR-EXCEPCION-9931 cURL error 7: Failed to connect to https://api.cloudflare.com/client/v4/accounts/cuenta-ficticia/ai/run/x');
        });
        $admin = $this->administrador();
        $clave = $this->uuid();

        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $clave])->assertStatus(302);

        $this->afirmarLogSinNada($logs, [
            'MARCADOR-EXCEPCION-9931', 'cURL error', 'Failed to connect', 'cuenta-ficticia', 'api.cloudflare.com', 'token-ficticio', $clave,
        ]);
        $eventos = $this->eventos($logs, 'ia.prueba');
        $this->assertCount(1, $eventos);
        $this->assertSame('conexion', $eventos[0]['estado'], 'Se reduce a la categoría');
        $this->assertNull($eventos[0]['http']);
        $this->assertNull($eventos[0]['tokens_total']);
    }

    public function test_criterio_17_el_log_de_un_error_de_cloudflare_no_contiene_su_mensaje_ni_cuerpos_ni_encabezados(): void
    {
        $logs = $this->capturarLogs();
        $cuerpo = ['success' => false, 'errors' => [['code' => 1234, 'message' => 'MENSAJE-DE-ERROR-CF-3317 detalle interno']], 'texto_respuesta' => 'CUERPO-DE-RESPUESTA-4410'];
        $clave = $this->uuid();

        $this->simular(Http::response($cuerpo, 400, ['X-Marcador' => 'ENCABEZADO-SECRETO-88', 'Set-Cookie' => 'cf_cookie=COOKIE-DE-CF-7720']));
        $this->enviarPrueba($this->administrador(), ['variante' => 'B', 'clave_idempotencia' => $clave])->assertStatus(302);

        $this->afirmarLogSinNada($logs, [
            'MENSAJE-DE-ERROR-CF-3317', 'CUERPO-DE-RESPUESTA-4410', 'ENCABEZADO-SECRETO-88', 'COOKIE-DE-CF-7720', $clave, 'cuenta-ficticia',
        ]);
        $this->assertSame('http_4xx', $this->eventos($logs, 'ia.prueba')[0]['estado']);
        $volcado = \Tests\Support\BaseDePruebas::volcar($this->app);
        $this->assertStringNotContainsString('MENSAJE-DE-ERROR-CF-3317', $volcado, 'Tampoco se guarda el mensaje literal del error');
        $this->assertStringNotContainsString('ENCABEZADO-SECRETO-88', $volcado);
        $this->assertStringNotContainsString('token-ficticio', $volcado);
        $this->assertStringNotContainsString('cuenta-ficticia', $volcado);
    }

    // ---- ia.prueba_rechazada ----

    private function afirmarRechazo(string $logs, string $motivo, string $variante, string $clave): void
    {
        $this->assertCount(0, $this->eventos($logs, 'ia.prueba'), 'Un rechazo no es una llamada');
        $rechazos = $this->eventos($logs, 'ia.prueba_rechazada');
        $this->assertCount(1, $rechazos, "Un evento ia.prueba_rechazada con motivo {$motivo}");
        $this->assertSame($motivo, $rechazos[0]['motivo']);
        $this->assertSame($variante, $rechazos[0]['variante']);
        $this->assertNotSame('', (string) ($rechazos[0]['solicitud'] ?? ''));
        $this->assertEmpty(array_diff(array_keys($rechazos[0]), ['ts', 'nivel', 'evento', 'solicitud', 'variante', 'motivo']), 'Solo solicitud, variante y motivo');
        $this->assertStringNotContainsString($clave, $this->logCompleto($logs), 'La clave de idempotencia nunca va al log');
        $this->assertStringNotContainsString(self::TOKEN_CSRF, $this->logCompleto($logs));
    }

    public function test_criterio_17_el_rechazo_por_tope_se_registra_con_motivo_tope(): void
    {
        $logs = $this->capturarLogs();
        $this->configurar(['demo.prueba_ia.max_llamadas' => '0']);
        $clave = $this->uuid();

        $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $clave])->assertStatus(429);

        $this->afirmarRechazo($logs, 'tope', 'A', $clave);
    }

    public function test_criterio_17_el_rechazo_por_prueba_en_curso_se_registra_con_motivo_en_curso(): void
    {
        $logs = $this->capturarLogs();
        $this->sembrarReservada(10);
        $clave = $this->uuid();

        $this->enviarPrueba($this->administrador(), ['variante' => 'B', 'clave_idempotencia' => $clave])->assertStatus(409);

        $this->afirmarRechazo($logs, 'en_curso', 'B', $clave);
    }

    public function test_criterio_17_el_rechazo_por_clave_repetida_se_registra_con_motivo_repetida(): void
    {
        $admin = $this->administrador();
        $clave = $this->uuid();
        $this->enviarPrueba($admin, ['variante' => 'C', 'clave_idempotencia' => $clave])->assertStatus(302);
        $logs = $this->capturarLogs(); // desde acá: solo el segundo pedido

        $this->enviarPrueba($admin, ['variante' => 'C', 'clave_idempotencia' => $clave])->assertStatus(302);

        $this->afirmarRechazo($logs, 'repetida', 'C', $clave);
        $this->assertCount(1, $this->llamadas);
    }

    public function test_criterio_17_el_rechazo_por_falta_de_variables_se_registra_con_motivo_sin_configuracion(): void
    {
        $logs = $this->capturarLogs();
        $this->configurar(['services.workers_ai.token' => null]);
        $clave = $this->uuid();

        $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $clave])->assertStatus(503);

        $this->afirmarRechazo($logs, 'sin_configuracion', 'A', $clave);
    }

    public function test_criterio_17_el_rechazo_con_la_ruta_apagada_se_registra_con_motivo_deshabilitada(): void
    {
        $logs = $this->capturarLogs();
        $this->configurar(['demo.prueba_ia.habilitada' => false]);
        $clave = $this->uuid();

        $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $clave])->assertNotFound();

        $this->afirmarRechazo($logs, 'deshabilitada', 'A', $clave);
        $this->assertSame(0, PruebaIa::query()->count());
    }

    public function test_criterio_17_cada_linea_del_log_del_pedido_es_json_de_una_sola_linea(): void
    {
        $logs = $this->capturarLogs();

        $this->llamarUnaVez(self::cuerpoRaiz(self::contenidoCorrecto(['respuesta' => "Texto\ncon salto de línea\r\ny tabulación\t del modelo"])));

        $crudo = (string) file_get_contents($logs);
        $this->assertNotSame('', $crudo);
        $this->assertTrue(mb_check_encoding($crudo, 'UTF-8'));
        $lineas = $this->lineasDeLog($logs); // falla si alguna línea no es JSON válido
        $this->assertNotEmpty($lineas);
        $this->assertCount(1, $this->eventos($logs, 'ia.prueba'));
        $this->assertStringNotContainsString('con salto de línea', $crudo);
    }
}
