<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige sesión y rol "administrador". Sin sesión redirige a /ingreso (no depende del
 * orden respecto de "auth"); con otro rol, 403. El rol se lee siempre de la base.
 */
class SoloAdministrador
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User) {
            throw new AuthenticationException;
        }

        if ($usuario->rol !== 'administrador') {
            abort(403);
        }

        return $next($request);
    }
}
