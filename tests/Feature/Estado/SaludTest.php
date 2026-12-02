<?php

namespace Tests\Feature\Estado;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios 1, 2 y 3 de estado-y-logs.md: /salud no usa base, sesión, caché ni logs.
 */
class SaludTest extends TestCase
{
    use ConNavegador;

    /**
     * Sesión y caché en la base: si alguna parte de la ruta las usara, dejaría filas.
     */
    private function conSesionYCacheEnBase(): void
    {
        $this->sesionEnBase();
        config(['cache.default' => 'database']);
        $this->app->make('cache')->forgetDriver();
    }

    public function test_estado_01_salud_devuelve_200_json_con_estado_ok_y_sin_cookies(): void
    {
        $respuesta = $this->get('/salud');

        $respuesta->assertOk();
        $this->assertStringStartsWith('application/json', (string) $respuesta->headers->get('Content-Type'));
        $respuesta->assertExactJson(['estado' => 'ok']);
        $this->assertStringContainsString('no-store', (string) $respuesta->headers->get('Cache-Control'));
        $this->assertSame([], $respuesta->baseResponse->headers->getCookies(), 'Sin Set-Cookie');
        $this->assertFalse($respuesta->headers->has('Set-Cookie'));
    }

    public function test_estado_01_salud_responde_igual_con_cabeceras_de_cualquier_cliente(): void
    {
        $respuesta = $this->withHeaders(['Cookie' => 'laravel_session=inventada', 'X-Forwarded-Proto' => 'http'])->get('/salud');

        $respuesta->assertOk()->assertExactJson(['estado' => 'ok']);
        $this->assertFalse($respuesta->headers->has('Set-Cookie'));
    }

    public function test_estado_02_con_la_base_inalcanzable_salud_sigue_devolviendo_200(): void
    {
        $this->conSesionYCacheEnBase();
        $this->romperBase();

        $respuesta = $this->get('/salud');

        $respuesta->assertOk()->assertExactJson(['estado' => 'ok']);
        $this->assertFalse($respuesta->headers->has('Set-Cookie'));
    }

    public function test_estado_03_salud_no_hace_consultas_ni_crea_filas_de_sesion_o_cache_ni_escribe_logs(): void
    {
        $this->conSesionYCacheEnBase();
        $logs = $this->capturarLogs();
        $consultas = [];
        DB::listen(function ($consulta) use (&$consultas) {
            $consultas[] = $consulta->sql;
        });

        $this->get('/salud')->assertOk();

        $this->assertSame([], $consultas, 'Cero consultas a la base durante /salud');
        $this->assertSame(0, DB::table('sessions')->count(), 'Ninguna fila de sesión');
        $this->assertSame(0, DB::table('cache')->count(), 'Ninguna fila de caché');
        $this->assertSame('', trim((string) file_get_contents($logs)), '/salud no escribe líneas de log');
    }

    public function test_estado_03_muchos_pedidos_a_salud_no_activan_ningun_limitador(): void
    {
        $this->conSesionYCacheEnBase();
        $logs = $this->capturarLogs();

        for ($i = 1; $i <= 150; $i++) {
            $this->get('/salud')->assertOk();
        }

        $this->assertSame(0, DB::table('cache')->count(), 'Un limitador de velocidad dejaría contadores');
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertSame('', trim((string) file_get_contents($logs)));
    }

    public function test_estado_07_salud_no_llama_a_la_ia(): void
    {
        Http::fake();

        $this->get('/salud')->assertOk();

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rutasSinSesion(): array
    {
        return [
            'salud' => ['/salud'],
            'estado' => ['/estado'],
            'reglas de uso' => ['/reglas-de-uso'],
            'ruta inexistente (404)' => ['/esta-ruta-no-existe'],
        ];
    }

    #[DataProvider('rutasSinSesion')]
    public function test_estado_03_las_rutas_sin_sesion_no_crean_filas_de_sesion_ni_cookies_con_la_sesion_en_la_base(string $ruta): void
    {
        $this->conSesionYCacheEnBase();
        $this->archivoDeEstado();

        $respuesta = $this->get($ruta);

        $this->assertContains($respuesta->getStatusCode(), [200, 404, 503], "Respuesta inesperada en {$ruta}");
        $this->assertSame([], $respuesta->baseResponse->headers->getCookies(), "{$ruta} no manda cookies");
        $this->assertFalse($respuesta->headers->has('Set-Cookie'));
        $this->assertSame(0, DB::table('sessions')->count(), "{$ruta} no crea filas de sesión");
        $this->assertSame(0, DB::table('cache')->count(), "{$ruta} no usa la caché de la base");
    }

    public function test_estado_03_una_cookie_de_sesion_enviada_a_las_rutas_sin_sesion_se_ignora(): void
    {
        $this->conSesionYCacheEnBase();
        $this->archivoDeEstado();
        $this->iniciarSesion($this->usuario(['apodo' => 'Persona Propia']));
        $filas = DB::table('sessions')->count();

        foreach (['/salud', '/estado', '/reglas-de-uso', '/esta-ruta-no-existe'] as $ruta) {
            $respuesta = $this->pedir('GET', $ruta);
            $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $respuesta->getContent()), "{$ruta} no lee la sesión");
        }

        $this->assertSame($filas, DB::table('sessions')->count(), 'Las rutas sin sesión no tocan la tabla de sesiones');
    }
}
