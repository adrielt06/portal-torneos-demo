<?php

namespace App\Amistades;

use App\Logging\Registro;

/**
 * Eventos amistad.* e inscripcion.* (contrato amistades-e-inscripcion.md, 12.2). Solo resultado, motivo,
 * usuario (el propio) y, en inscripciones, el slug del torneo (público). Nunca apodos, códigos, nombres
 * de equipo, números de otras personas, IP, clave de envío ni mensajes de excepción.
 */
final class Bitacora
{
    public static function amistad(string $accion, string $resultado, ?string $motivo, int $usuario): void
    {
        self::escribir('amistad.'.$accion, [
            'resultado' => $resultado,
            'motivo' => $motivo,
            'usuario' => $usuario,
        ], $resultado);
    }

    public static function inscripcion(string $accion, string $resultado, ?string $motivo, int $usuario, ?string $torneo): void
    {
        self::escribir('inscripcion.'.$accion, [
            'resultado' => $resultado,
            'motivo' => $motivo,
            'usuario' => $usuario,
            'torneo' => $torneo,
        ], $resultado);
    }

    /**
     * @param  array<string, mixed>  $campos
     */
    private static function escribir(string $evento, array $campos, string $resultado): void
    {
        $nivel = match ($resultado) {
            'ok' => 'info',
            'fallido' => 'error',
            default => 'warning',
        };

        Registro::evento($evento, array_filter($campos, fn ($valor) => $valor !== null), $nivel);
    }
}
