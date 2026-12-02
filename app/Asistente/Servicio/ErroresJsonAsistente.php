<?php

namespace App\Asistente\Servicio;

use App\Excepciones\FallaDeBase;
use App\Logging\Registro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Errores de POST /asistente/consultas que ocurren ANTES del controlador (en el middleware de
 * sesión o de CSRF) y que tienen que salir como JSON y no como página:
 *  - CSRF ausente o vencido: 419 `csrf`.
 *  - Base no disponible (por ejemplo, al leer la sesión): 503 `base_no_disponible`.
 * Se registra en bootstrap/app.php antes del manejador de páginas de error. Cualquier otra
 * excepción sigue su camino normal. Nunca muestra mensajes de excepción.
 */
final class ErroresJsonAsistente
{
    public static function crear(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('asistente/consultas')) {
            return null;
        }

        if ($e instanceof TokenMismatchException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419)) {
            return RespuestaAsistente::error(419, 'csrf', RespuestaAsistente::MENSAJE_CSRF);
        }

        if (FallaDeBase::es($e)) {
            Registro::asistenteRechazada('base_no_disponible', 503);

            return RespuestaAsistente::error(503, 'base_no_disponible', RespuestaAsistente::MENSAJE_BASE);
        }

        return null;
    }
}
