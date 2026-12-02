<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\BaseDePruebas;

abstract class TestCase extends BaseTestCase
{
    /**
     * La protección de la base corre antes que cualquier migración o limpieza (también antes de
     * RefreshDatabase o DatabaseTruncation, que se activan en el método padre).
     */
    protected function setUpTraits()
    {
        BaseDePruebas::proteger($this->app);
        BaseDePruebas::preparar($this->app);
        // Ninguna llamada externa sin simular: una prueba que la necesite usa Http::fake().
        Http::preventStrayRequests();

        return parent::setUpTraits();
    }

    /**
     * Para pruebas que reinician la aplicación con otro entorno (por ejemplo, production).
     *
     * @param  list<string>  $entornos
     */
    protected function reconfigurarAplicacion(array $entornos = ['testing']): void
    {
        BaseDePruebas::proteger($this->app, $entornos);
        BaseDePruebas::aplicarEsquema($this->app, BaseDePruebas::esquemaActual());
        Http::preventStrayRequests();
    }

    /**
     * Reinicia la aplicación con variables de entorno distintas y la deja como estaba al terminar.
     *
     * @param  array<string, string>  $variables
     */
    protected function conEntorno(array $variables, callable $accion): void
    {
        $antes = [];
        foreach ($variables as $nombre => $valor) {
            $antes[$nombre] = [getenv($nombre), $_ENV[$nombre] ?? null, $_SERVER[$nombre] ?? null];
            putenv("{$nombre}={$valor}");
            $_ENV[$nombre] = $valor;
            $_SERVER[$nombre] = $valor;
        }

        try {
            $this->refreshApplication();
            $this->reconfigurarAplicacion(['testing', 'production']);
            $accion();
        } finally {
            foreach ($antes as $nombre => [$entorno, $env, $servidor]) {
                $entorno === false ? putenv($nombre) : putenv("{$nombre}={$entorno}");
                $env === null ? $this->quitar($_ENV, $nombre) : $_ENV[$nombre] = $env;
                $servidor === null ? $this->quitar($_SERVER, $nombre) : $_SERVER[$nombre] = $servidor;
            }
            $this->refreshApplication();
            $this->reconfigurarAplicacion();
        }
    }

    /**
     * @param  array<string, mixed>  $matriz
     */
    private function quitar(array &$matriz, string $clave): void
    {
        unset($matriz[$clave]);
    }

    /**
     * Fija la hora (UTC) y la devuelve. Para saltar en el tiempo, usar travelTo() con una copia.
     */
    protected function congelar(string $fecha = '2026-12-01 15:00:00'): Carbon
    {
        $momento = Carbon::parse($fecha, 'UTC');
        $this->travelTo($momento);

        return $momento;
    }

    /**
     * Manda los logs de la aplicación a un archivo temporal. Va antes del primer log de la prueba.
     */
    protected function capturarLogs(): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'pt_log_');
        $this->beforeApplicationDestroyed(static function () use ($ruta): void {
            @unlink($ruta);
        });

        config([
            'logging.default' => 'stderr',
            'logging.channels.stderr.handler_with.stream' => $ruta,
        ]);
        $this->app->make('log')->forgetChannel();

        return $ruta;
    }

    /**
     * Cada línea del archivo debe ser JSON válido de una sola línea.
     *
     * @return list<array<string, mixed>>
     */
    protected function lineasDeLog(string $ruta): array
    {
        $eventos = [];
        foreach (preg_split('/\R/', (string) file_get_contents($ruta)) ?: [] as $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $json = json_decode($linea, true);
            $this->assertIsArray($json, 'Hay una línea de log que no es JSON válido (largo '.strlen($linea).').');
            $eventos[] = $json;
        }

        return $eventos;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function eventos(string $ruta, string $evento): array
    {
        return array_values(array_filter($this->lineasDeLog($ruta), fn (array $l) => ($l['evento'] ?? null) === $evento));
    }

    /**
     * Texto que ve una persona: sin etiquetas, scripts ni estilos, con espacios simples.
     */
    protected function textoVisible(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html) ?? $html;
        $texto = strip_tags(preg_replace('/<(?!\/)/', ' <', $html) ?? $html);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function usuario(array $atributos = []): User
    {
        return User::factory()->create($atributos);
    }

    /**
     * Apunta la conexión a un puerto cerrado de este equipo, como si la base estuviera caída.
     */
    protected function romperBase(): void
    {
        $nombre = config('database.default');
        config([
            "database.connections.{$nombre}.url" => null,
            "database.connections.{$nombre}.host" => '127.0.0.1',
            "database.connections.{$nombre}.port" => '1',
        ]);
        $this->app->make('db')->purge($nombre);
    }

    /**
     * Archivo temporal para el resultado de /estado, distinto en cada prueba.
     */
    protected function archivoDeEstado(): string
    {
        $ruta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pt_estado_'.bin2hex(random_bytes(6)).'.json';
        $this->beforeApplicationDestroyed(static function () use ($ruta): void {
            @unlink($ruta);
        });
        config(['demo.estado_archivo' => $ruta]);

        return $ruta;
    }
}
