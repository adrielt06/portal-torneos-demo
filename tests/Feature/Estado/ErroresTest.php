<?php

namespace Tests\Feature\Estado;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 8, 9 y 13 de estado-y-logs.md: páginas de error sin sesión ni base, sin trazas ni mensajes de excepción.
 * Las rutas de apoyo (/_pt/...) se registran en cada prueba y no existen en la aplicación.
 */
class ErroresTest extends TestCase
{
    private const MARCADOR = 'MARCADOR-SECRETO-123';

    private function rutasDeApoyo(): void
    {
        Route::get('/_pt/abortar/{codigo}', function (int $codigo) {
            abort($codigo);
        })->where('codigo', '[0-9]+');
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function codigos(): array
    {
        $casos = [];
        foreach ([403, 404, 409, 419, 422, 429, 500, 503] as $codigo) {
            $casos["codigo {$codigo}"] = [$codigo];
        }

        return $casos;
    }

    #[DataProvider('codigos')]
    public function test_estado_08_la_vista_de_error_se_muestra_sin_consultar_la_base_ni_la_sesion(int $codigo): void
    {
        config(['app.debug' => false]);
        $this->rutasDeApoyo();
        $this->sesionEnBaseSinTraits();
        $this->romperBase();
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas) {
            $consultas[] = $consulta->sql;
        });

        $respuesta = $this->get("/_pt/abortar/{$codigo}");

        $respuesta->assertStatus($codigo);
        $this->assertSame([], $consultas, 'La vista de error no consulta la base');
        $this->assertSame([], $respuesta->baseResponse->headers->getCookies(), 'No inicia sesión');
        $html = (string) $respuesta->getContent();
        $this->assertNotSame('', trim($this->textoVisible($html)), 'La página de error tiene contenido');
        foreach (['_token', 'csrf', 'Illuminate\\', 'Stack trace', 'SQLSTATE'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html, "La vista {$codigo} contiene «{$prohibido}»");
        }
        $this->assertSinRutasInternas($html);
        $this->assertDoesNotMatchRegularExpression('/\.php\b/', $this->textoVisible($html), 'Sin rutas internas');
        $textos = [404 => Textos::ERROR_404, 429 => Textos::ERROR_429, 500 => Textos::ERROR_500];
        if (isset($textos[$codigo])) {
            $this->assertStringContainsString($textos[$codigo], $this->textoVisible($html));
        }
    }

    private function sesionEnBaseSinTraits(): void
    {
        config(['session.driver' => 'database']);
        $this->app->forgetInstance('session.store');
        $this->app->make('session')->forgetDrivers();
    }

    public function test_estado_08_la_vista_de_error_no_muestra_el_apodo_de_quien_tiene_sesion(): void
    {
        config(['app.debug' => false]);
        $this->rutasDeApoyo();
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);

        foreach ([403, 404, 429, 500, 503] as $codigo) {
            $respuesta = $this->actingAs($usuario)->get("/_pt/abortar/{$codigo}");
            $respuesta->assertStatus($codigo);
            $this->assertStringNotContainsString('Persona Propia', (string) $respuesta->getContent(), "La vista {$codigo} muestra el apodo");
        }

        $respuesta = $this->actingAs($usuario)->get('/ruta-que-no-existe');
        $respuesta->assertStatus(404);
        $this->assertStringNotContainsString('Persona Propia', (string) $respuesta->getContent());
    }

    public function test_estado_09_una_ruta_inexistente_devuelve_una_pagina_sin_trazas(): void
    {
        config(['app.debug' => false]);

        $respuesta = $this->get('/ruta-que-no-existe');

        $respuesta->assertStatus(404);
        $html = (string) $respuesta->getContent();
        $this->assertStringContainsString(Textos::ERROR_404, $this->textoVisible($html));
        $this->assertSinTrazas($html);
    }

    public function test_estado_09_un_error_interno_provocado_devuelve_una_pagina_sin_trazas(): void
    {
        config(['app.debug' => false]);
        Route::get('/_pt/explotar', function () {
            throw new RuntimeException(self::MARCADOR);
        });

        $respuesta = $this->get('/_pt/explotar');

        $respuesta->assertStatus(500);
        $html = (string) $respuesta->getContent();
        $this->assertStringContainsString(Textos::ERROR_500, $this->textoVisible($html));
        $this->assertStringNotContainsString(self::MARCADOR, $html);
        $this->assertStringNotContainsString('RuntimeException', $html);
        $this->assertSinTrazas($html);
    }

    /** Rutas del servidor, sin chocar con recursos públicos como /css/app.css. */
    private function assertSinRutasInternas(string $html): void
    {
        $base = [base_path().DIRECTORY_SEPARATOR, str_replace('\\', '/', base_path()).'/'];
        $internas = ['/app/vendor', '/app/storage', '/app/app/', '/app/bootstrap', '/app/resources', '/app/config', '/app/routes'];
        foreach (array_merge($base, $internas) as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html, "La página muestra la ruta interna «{$prohibido}»");
        }
    }

    private function assertSinTrazas(string $html): void
    {
        foreach (['Stack trace', 'Whoops', 'vendor/', 'vendor\\', 'Illuminate\\', '#0 '] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html, "La página muestra «{$prohibido}»");
        }
        $this->assertSinRutasInternas($html);
        $this->assertDoesNotMatchRegularExpression('/\.php\b/', $this->textoVisible($html));
    }

    public function test_estado_13_una_excepcion_se_registra_solo_con_clase_archivo_y_linea(): void
    {
        config(['app.debug' => false]);
        $logs = $this->capturarLogs();
        $linea = 0;
        Route::get('/_pt/explotar', function () use (&$linea) {
            $linea = __LINE__ + 1;
            throw new RuntimeException(self::MARCADOR.' correo=privado@ejemplo.test');
        });

        $this->get('/_pt/explotar')->assertStatus(500);

        $log = (string) file_get_contents($logs);
        $this->assertStringNotContainsString(self::MARCADOR, $log, 'El mensaje de la excepción no se registra');
        $this->assertStringNotContainsString('privado@ejemplo.test', $log);
        $this->assertStringNotContainsString('Stack trace', $log);
        $eventos = $this->eventos($logs, 'error.excepcion');
        $this->assertCount(1, $eventos);
        $evento = $eventos[0];
        $this->assertEmpty(array_diff(array_keys($evento), ['ts', 'nivel', 'evento', 'solicitud', 'clase', 'archivo', 'linea']), 'Solo clase, archivo y línea');
        $this->assertSame('RuntimeException', ltrim($evento['clase'], '\\'));
        $this->assertSame(basename(__FILE__), $evento['archivo'], 'Solo el nombre del archivo, sin carpetas');
        $this->assertSame($linea, $evento['linea']);
        $this->assertSame('error', $evento['nivel']);
    }

    public function test_estado_13_un_aviso_de_php_tambien_sale_como_json_sin_su_mensaje(): void
    {
        config(['app.debug' => false]);
        $logs = $this->capturarLogs();
        Route::get('/_pt/aviso', function () {
            trigger_error(self::MARCADOR, E_USER_WARNING);

            return 'no llega';
        });

        $this->get('/_pt/aviso')->assertStatus(500);

        $log = (string) file_get_contents($logs);
        $this->assertStringNotContainsString(self::MARCADOR, $log);
        foreach ($this->lineasDeLog($logs) as $linea) {
            $this->assertArrayHasKey('evento', $linea);
        }
        $this->assertNotEmpty($this->eventos($logs, 'error.excepcion'));
    }

    public function test_estado_13_un_error_http_controlado_no_registra_error_excepcion(): void
    {
        $logs = $this->capturarLogs();

        $this->get('/ruta-que-no-existe')->assertStatus(404);

        $this->assertSame([], $this->eventos($logs, 'error.excepcion'));
        $this->assertCount(1, $this->eventos($logs, 'http.solicitud'));
    }
}
