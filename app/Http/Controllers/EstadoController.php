<?php

namespace App\Http\Controllers;

use App\Estado\ConectorSinReintento;
use App\Logging\Registro;
use App\Support\HoraArgentina;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

/**
 * Estado público del sitio. Consulta la base solo cuando alguien abre la página y reutiliza
 * el resultado 15 s en un archivo local (no en la base). No usa sesión y nunca llama a la IA.
 */
class EstadoController extends Controller
{
    private const SEGUNDOS_DE_REUSO = 15;

    public function __invoke(): Response
    {
        $inicio = hrtime(true);
        $ahora = Carbon::now()->getTimestamp();

        $revision = $this->leer($ahora);
        $reutilizado = $revision !== null;

        if ($revision === null) {
            $revision = ['ts' => $ahora, 'base' => $this->baseDisponible()];
            $this->guardar($revision);
        }

        Registro::evento('estado.consulta', [
            'base' => $revision['base'] ? 'ok' : 'falla',
            'ms' => (int) round((hrtime(true) - $inicio) / 1e6),
            'reutilizado' => $reutilizado,
        ]);

        $estado = $revision['base'] ? 200 : 503;
        $cabeceras = $revision['base'] ? [] : ['Retry-After' => '30'];

        // Sin response(): esa función crea el Redirector, que resuelve la sesión.
        try {
            $html = view('estado', [
                'nombre' => config('app.name'),
                'base_disponible' => $revision['base'],
                'hora_argentina' => HoraArgentina::conSegundos($revision['ts']),
            ])->render();
        } catch (Throwable) {
            return new Response('Estado no disponible.', $estado, $cabeceras + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return new Response($html, $estado, $cabeceras);
    }

    /**
     * Una conexión aparte (sin reintentos, con las opciones de la principal: espera de 5 s,
     * sslmode y zona horaria), cerrada siempre. No toca la conexión principal.
     * Los mensajes de error no se muestran ni se guardan.
     */
    private function baseDisponible(): bool
    {
        $pdo = null;

        try {
            $config = (new ConfigurationUrlParser)->parseConfiguration(config('database.connections.pgsql'));
            $pdo = (new ConectorSinReintento)->connect($config);
            $pdo->query('select 1');

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            $pdo = null;
        }
    }

    /**
     * @return array{ts: int, base: bool}|null
     */
    private function leer(int $ahora): ?array
    {
        $json = @file_get_contents(config('demo.estado_archivo'));
        $datos = $json === false ? null : json_decode($json, true);

        if (! is_array($datos) || ! is_int($datos['ts'] ?? null) || ! is_bool($datos['base'] ?? null)) {
            return null;
        }

        $edad = $ahora - $datos['ts'];

        return $edad >= 0 && $edad < self::SEGUNDOS_DE_REUSO ? ['ts' => $datos['ts'], 'base' => $datos['base']] : null;
    }

    /**
     * @param  array{ts: int, base: bool}  $revision
     */
    private function guardar(array $revision): void
    {
        @file_put_contents(config('demo.estado_archivo'), json_encode($revision), LOCK_EX);
    }
}
