<?php

namespace Tests\Feature\Estado;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Criterios 4, 5, 6 y 7 de estado-y-logs.md: la página pública /estado.
 *
 * La consulta de /estado usa una conexión propia que DB::listen no ve: se cuenta con los eventos
 * estado.consulta que tienen reutilizado en false.
 */
class EstadoTest extends TestCase
{
    public function test_estado_04_con_la_base_disponible_devuelve_200_con_disponible_y_la_hora_de_argentina_sin_cookies(): void
    {
        $this->archivoDeEstado();
        $this->congelar('2026-12-01 15:04:05');

        $respuesta = $this->get('/estado');

        $respuesta->assertOk();
        $this->assertStringContainsString('text/html', (string) $respuesta->headers->get('Content-Type'));
        $texto = $this->textoVisible((string) $respuesta->getContent());
        $this->assertStringContainsString('Portal de Torneos', $texto, 'Nombre del sitio');
        $this->assertStringContainsString('Sitio: En línea', $texto);
        $this->assertStringContainsString('Base de datos: Disponible', $texto);
        $this->assertStringNotContainsString('No disponible', $texto);
        // 15:04:05Z = 12:04:05 de Argentina.
        $this->assertStringContainsString('01/12/2026 12:04:05 (hora de Argentina)', $texto, 'Hora de la revisión en hora de Argentina');
        $this->assertStringNotContainsString('15:04', $texto, 'No se muestra la hora UTC');
        $this->assertSame([], $respuesta->baseResponse->headers->getCookies(), 'Sin Set-Cookie');
        $this->assertFalse($respuesta->headers->has('Set-Cookie'));
        $this->assertFalse($respuesta->headers->has('Retry-After'));
    }

    public function test_estado_05_con_la_base_inalcanzable_devuelve_503_con_retry_after_30_y_sin_detalles(): void
    {
        config(['app.debug' => false]);
        $this->archivoDeEstado();
        $logs = $this->capturarLogs();
        $conexion = $this->app->make('db')->connection();
        $prohibidos = array_filter([
            $conexion->getDatabaseName(), (string) $conexion->getConfig('username'), 'SQLSTATE', 'Connection refused',
            'could not connect', 'PDOException', 'QueryException', '127.0.0.1', 'Stack trace', 'Illuminate\\', 'pgsql',
        ]);
        $this->romperBase();

        $respuesta = $this->get('/estado');

        $respuesta->assertStatus(503);
        $this->assertSame('30', $respuesta->headers->get('Retry-After'));
        $html = (string) $respuesta->getContent();
        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Base de datos: No disponible', $texto);
        $this->assertStringContainsString('Sitio: En línea', $texto, 'Es la misma página');
        $this->assertStringContainsString('Portal de Torneos', $texto);
        $this->assertSame([], $respuesta->baseResponse->headers->getCookies());
        foreach ($prohibidos as $valor) {
            $this->assertStringNotContainsString($valor, $html, "La página muestra «{$valor}»");
        }
        $this->assertSame('falla', $this->eventos($logs, 'estado.consulta')[0]['base'] ?? null);
        // En el log pueden figurar nombres de clase (error.excepcion), pero no mensajes ni direcciones.
        foreach (array_diff($prohibidos, ['PDOException', 'QueryException', 'Illuminate\\', 'pgsql']) as $valor) {
            $this->assertStringNotContainsString($valor, (string) file_get_contents($logs), "El log contiene «{$valor}»");
        }
    }

    public function test_estado_06_dos_aperturas_en_15_segundos_hacen_una_sola_consulta(): void
    {
        $archivo = $this->archivoDeEstado();
        $logs = $this->capturarLogs();
        $inicio = $this->congelar();

        $this->get('/estado')->assertOk();
        $this->travelTo($inicio->copy()->addSeconds(5));
        $segunda = $this->get('/estado');

        $segunda->assertOk();
        $this->assertStringContainsString('Base de datos: Disponible', $this->textoVisible((string) $segunda->getContent()));
        $consultas = $this->eventos($logs, 'estado.consulta');
        $this->assertCount(2, $consultas, 'Cada apertura deja su evento');
        $this->assertSame([false, true], array_column($consultas, 'reutilizado'));
        $this->assertCount(1, array_filter($consultas, fn ($c) => $c['reutilizado'] === false), 'Una sola consulta real a la base');
        $this->assertFileExists($archivo, 'El resultado se guarda en un archivo local');
    }

    public function test_estado_06_pasados_los_15_segundos_se_consulta_de_nuevo(): void
    {
        $this->archivoDeEstado();
        $logs = $this->capturarLogs();
        $inicio = $this->congelar();

        $this->get('/estado')->assertOk();
        $this->travelTo($inicio->copy()->addSeconds(14));
        $this->get('/estado')->assertOk();
        $this->travelTo($inicio->copy()->addSeconds(16));
        $this->get('/estado')->assertOk();

        $this->assertSame([false, true, false], array_column($this->eventos($logs, 'estado.consulta'), 'reutilizado'));
    }

    public function test_estado_06_el_resultado_de_una_base_caida_tambien_se_reutiliza_15_segundos(): void
    {
        $this->archivoDeEstado();
        $logs = $this->capturarLogs();
        $inicio = $this->congelar();
        $this->romperBase();

        $this->get('/estado')->assertStatus(503);
        $this->travelTo($inicio->copy()->addSeconds(5));
        $this->get('/estado')->assertStatus(503);

        $this->assertSame([false, true], array_column($this->eventos($logs, 'estado.consulta'), 'reutilizado'));
    }

    public function test_estado_06_el_archivo_local_no_guarda_datos_de_conexion(): void
    {
        $archivo = $this->archivoDeEstado();
        $conexion = $this->app->make('db')->connection();

        $this->get('/estado')->assertOk();

        $contenido = (string) file_get_contents($archivo);
        foreach (array_filter([$conexion->getDatabaseName(), (string) $conexion->getConfig('username'), (string) $conexion->getConfig('password')]) as $valor) {
            $this->assertStringNotContainsString($valor, $contenido);
        }
    }

    public function test_estado_06_la_pagina_no_muestra_versiones_rutas_variables_ni_cantidad_de_cuentas(): void
    {
        $this->archivoDeEstado();
        $this->congelar('2026-12-01 15:04:05');
        $this->usuario(); // al menos una cuenta
        foreach (range(1, 16) as $_) {
            $this->usuario();
        }
        $conexion = $this->app->make('db')->connection();

        $respuesta = $this->get('/estado');

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $texto = $this->textoVisible($html);
        $this->assertDoesNotMatchRegularExpression('/\b17\b/', $texto, 'No muestra la cantidad de cuentas (hay 17)');
        $prohibidos = array_filter([
            PHP_VERSION, $this->app->version(), base_path().DIRECTORY_SEPARATOR, str_replace('\\', '/', base_path()).'/', '/var/www',
            $conexion->getDatabaseName(), (string) $conexion->getConfig('username'), (string) config('app.key'),
            'APP_KEY', 'APP_ENV', 'DB_URL', 'DB_HOST', 'SESSION_DRIVER', 'WORKERS_AI', 'CUENTA_',
        ]);
        foreach ($prohibidos as $valor) {
            $this->assertStringNotContainsString($valor, $html, "La página muestra «{$valor}»");
        }
        $this->assertDoesNotMatchRegularExpression('/(PHP|Laravel|PostgreSQL|Apache|Postgres)\s*v?\d/i', $texto, 'Sin versiones de software');
        $this->assertDoesNotMatchRegularExpression('/\b[0-9a-f]{40}\b/', $texto, 'Sin el commit');
    }

    public function test_estado_06_la_pagina_no_acepta_parametros(): void
    {
        $this->archivoDeEstado();

        $respuesta = $this->get('/estado?base=falla&x=%3Cscript%3Ealert(1)%3C/script%3E&debug=1');

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringContainsString('Base de datos: Disponible', $this->textoVisible($html));
    }

    public function test_estado_07_ningun_pedido_a_salud_estado_ni_reglas_de_uso_llama_al_cliente_de_ia(): void
    {
        Http::fake();
        $this->archivoDeEstado();

        $this->get('/salud')->assertOk();
        $this->get('/estado')->assertOk();
        $this->get('/reglas-de-uso')->assertOk();
        $this->archivoDeEstado(); // resultado guardado nuevo: no reutiliza el 200 de 15 s
        $this->romperBase();
        $this->get('/estado')->assertStatus(503);

        Http::assertNothingSent();
    }
}
