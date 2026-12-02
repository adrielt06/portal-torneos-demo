<?php

namespace Tests\Feature\Estado;

use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterio 10 de estado-y-logs.md: esquema https en producción y http en pruebas.
 * Se reinicia la aplicación con APP_ENV=production y APP_URL con https, y el pedido llega por http
 * con encabezados reenviados falsos (la aplicación no debe confiar en ellos).
 */
class HttpsTest extends TestCase
{
    use ConNavegador;

    /**
     * @return list<string>
     */
    private function urlsAbsolutas(string $html): array
    {
        preg_match_all('/\b(?:href|action|src)\s*=\s*["\'](https?:[^"\']*)["\']/i', $html, $coincidencias);

        return $coincidencias[1];
    }

    /**
     * @return array{urls: list<string>, locations: list<string>}
     */
    private function recorrer(string $base): array
    {
        $falsas = ['X-Forwarded-Proto' => 'http', 'X-Forwarded-Host' => 'intruso.ejemplo.test', 'X-Forwarded-For' => '198.51.100.9'];

        $pagina = $this->withHeaders($falsas)->get("{$base}/registro");
        $pagina->assertOk();
        $urls = $this->urlsAbsolutas((string) $pagina->getContent());
        $ingreso = $this->withHeaders($falsas)->get("{$base}/ingreso");
        $ingreso->assertOk();
        $urls = array_merge($urls, $this->urlsAbsolutas((string) $ingreso->getContent()));
        $inicio = $this->withHeaders($falsas)->get("{$base}/");
        $inicio->assertOk();
        $urls = array_merge($urls, $this->urlsAbsolutas((string) $inicio->getContent()));

        $locations = [];
        $registro = $this->enviar("{$base}/registro", $this->datosRegistro(['apodo' => 'x']), [], $falsas);
        $locations[] = (string) $registro->headers->get('Location');
        $ingresoVacio = $this->enviar("{$base}/ingreso", ['correo' => '', 'contrasena' => ''], [], $falsas);
        $locations[] = (string) $ingresoVacio->headers->get('Location');

        return ['urls' => $urls, 'locations' => $locations];
    }

    public function test_estado_10_en_produccion_con_app_url_https_todo_empieza_con_https_aunque_el_pedido_llegue_por_http(): void
    {
        $this->conEntorno(
            ['APP_ENV' => 'production', 'APP_URL' => 'https://portal.ejemplo.test', 'APP_DEBUG' => 'false'],
            function () {
                $this->assertSame('production', $this->app->environment());

                $visto = $this->recorrer('http://portal.ejemplo.test');

                $this->assertNotEmpty($visto['urls'], 'Los formularios y enlaces generan URL absolutas');
                foreach ($visto['urls'] as $url) {
                    $this->assertStringStartsWith('https://', $url, 'Enlace, formulario o recurso sin https');
                    $this->assertStringNotContainsString('intruso', $url, 'No se confía en X-Forwarded-Host');
                }
                $this->assertCount(2, $visto['locations']);
                foreach ($visto['locations'] as $location) {
                    $this->assertStringStartsWith('https://', $location, 'Location de una redirección');
                    $this->assertStringNotContainsString('intruso', $location);
                }
            }
        );
    }

    public function test_estado_10_en_pruebas_los_enlaces_formularios_y_redirecciones_usan_http(): void
    {
        $this->assertSame('testing', $this->app->environment());

        $visto = $this->recorrer('http://localhost');

        $propias = array_filter($visto['urls'], fn (string $url) => str_contains($url, '//localhost'));
        $this->assertNotEmpty($propias, 'Los formularios y enlaces generan URL absolutas');
        foreach ($propias as $url) {
            $this->assertStringStartsWith('http://', $url);
        }
        foreach ($visto['locations'] as $location) {
            $this->assertStringStartsWith('http://', $location);
        }
    }
}
