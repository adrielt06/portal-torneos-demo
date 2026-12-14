<?php

namespace App\Publicaciones;

use App\Logging\Registro;

/**
 * Evento admin.publicacion (contrato publicaciones.md, sección 11). `motivo` es siempre un código. Nunca el
 * título, el texto, la fecha, el torneo, la clave de envío, el número de la publicación, la IP ni excepciones.
 */
final class BitacoraPublicaciones
{
    public static function registrar(string $accion, string $resultado, ?string $motivo, int $usuario, ?string $tipo): void
    {
        $nivel = match ($resultado) {
            'ok' => 'info',
            'fallido' => 'error',
            default => 'warning',
        };

        Registro::evento('admin.publicacion', array_filter([
            'accion' => $accion,
            'resultado' => $resultado,
            'motivo' => $motivo,
            'usuario' => $usuario,
            'tipo' => $tipo,
        ], fn ($valor) => $valor !== null), $nivel);
    }
}
