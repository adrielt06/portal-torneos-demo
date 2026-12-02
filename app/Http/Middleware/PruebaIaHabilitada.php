<?php

namespace App\Http\Middleware;

use App\Logging\Registro;
use App\PruebaIa\Tope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware global: con PRUEBA_IA_HABILITADA apagada, /admin/prueba-ia da 404 para todos
 * (con o sin sesión, con o sin token CSRF). Se decide por la dirección y no al registrar
 * rutas, así no depende de la caché de rutas.
 */
class PruebaIaHabilitada
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin/prueba-ia') && ! Tope::habilitada()) {
            // Solo la variante, y únicamente si es exactamente A, B o C; ningún otro campo.
            $variante = $request->post('variante');
            Registro::iaPruebaRechazada(in_array($variante, ['A', 'B', 'C'], true) ? $variante : null, 'deshabilitada');

            abort(404);
        }

        return $next($request);
    }
}
