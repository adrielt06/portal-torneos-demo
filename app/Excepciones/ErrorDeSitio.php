<?php

namespace App\Excepciones;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Error HTTP con un mensaje propio, seguro para mostrar. Los mensajes de las demás
 * excepciones nunca se muestran: la página de error usa un texto fijo por código.
 */
class ErrorDeSitio extends HttpException
{
    /**
     * 429 con Retry-After en segundos enteros (al menos 1) y el mensaje en minutos redondeados hacia arriba.
     */
    public static function tope(string $inicio, int $segundos): self
    {
        $segundos = max(1, $segundos);
        $minutos = (int) ceil($segundos / 60);

        return new self(429, "{$inicio}Probá de nuevo en {$minutos} minutos.", null, ['Retry-After' => (string) $segundos]);
    }
}
