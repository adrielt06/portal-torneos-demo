<?php

namespace App\Http\Middleware;

use App\Logging\Contexto;
use App\Logging\Registro;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asigna el identificador del pedido y, al terminar, escribe el evento http.solicitud
 * (salvo en /salud, que Render consulta seguido y taparía los eventos útiles).
 */
class RegistrarSolicitud
{
    private const METODOS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    public function handle(Request $request, Closure $next): Response
    {
        Contexto::reiniciar();
        $request->attributes->set('inicio_ms', hrtime(true) / 1e6);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->path() === 'salud') {
            return;
        }

        $ruta = $request->route();
        $metodo = $request->method();

        Registro::evento('http.solicitud', [
            'metodo' => in_array($metodo, self::METODOS, true) ? $metodo : 'otro',
            // La plantilla de la ruta, nunca la dirección pedida: sin valores ni cadena de consulta.
            'ruta' => $ruta === null ? 'desconocida' : '/'.ltrim($ruta->uri(), '/'),
            'http' => $response->getStatusCode(),
            'ms' => (int) round(hrtime(true) / 1e6 - (float) $request->attributes->get('inicio_ms', hrtime(true) / 1e6)),
        ]);
    }
}
