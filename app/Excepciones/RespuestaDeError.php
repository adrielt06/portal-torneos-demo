<?php

namespace App\Excepciones;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Página de error HTML con la vista errors.<código> y la variable $mensaje.
 * No lee la sesión ni la base, y no muestra mensajes de excepción.
 */
final class RespuestaDeError
{
    private const PAGINAS = [403, 404, 409, 419, 422, 429, 500, 503];

    private const MENSAJES = [
        403 => 'No tenés permiso para ver esta página.',
        404 => 'La página que buscás no existe.',
        409 => 'Hay una prueba en curso. Esperá unos segundos.',
        419 => 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.',
        422 => 'Pedido inválido. Recargá la página.',
        429 => 'Hay demasiados pedidos en este momento. Probá de nuevo en unos minutos.',
        500 => 'Ocurrió un error interno. Probá de nuevo más tarde.',
        503 => 'El servicio no está disponible en este momento. Probá de nuevo en un minuto.',
    ];

    public static function crear(Throwable $e, Request $request): ?Response
    {
        // Redirecciones y respuestas ya armadas siguen su camino normal.
        if ($e instanceof AuthenticationException || $e instanceof ValidationException || $e instanceof HttpResponseException) {
            return null;
        }

        $mensaje = null;
        $cabeceras = [];

        if (FallaDeBase::es($e)) {
            $original = 503;
        } elseif ($e instanceof HttpExceptionInterface) {
            $original = $e->getStatusCode();
            $cabeceras = $e->getHeaders();
            $mensaje = $e instanceof ErrorDeSitio ? $e->getMessage() : null;
        } elseif (config('app.debug')) {
            // Solo en local: la página de depuración de Laravel.
            return null;
        } else {
            $original = 500;
        }

        // Los códigos sin página propia usan la más cercana: 405 como 404, otros 4xx como 422 y 5xx como 500.
        $codigo = match (true) {
            in_array($original, self::PAGINAS, true) => $original,
            $original === 405 => 404,
            $original >= 500 => 500,
            default => 422,
        };

        if ($codigo !== $original) {
            $cabeceras = [];
        }

        $mensaje ??= self::MENSAJES[$codigo];
        $vista = 'errors.'.$codigo;

        // Sin response(): esa función crea el Redirector, que resuelve la sesión.
        // Si la vista falla, texto fijo: nunca se vuelve a lanzar ni a mostrar la causa.
        try {
            if (view()->exists($vista)) {
                return new Response(
                    view($vista, ['errors' => new ViewErrorBag, 'mensaje' => $mensaje])->render(),
                    $codigo,
                    $cabeceras
                );
            }

            return new Response($mensaje, $codigo, $cabeceras + ['Content-Type' => 'text/plain; charset=UTF-8']);
        } catch (Throwable) {
            return new Response(self::MENSAJES[$codigo], $codigo, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }
}
