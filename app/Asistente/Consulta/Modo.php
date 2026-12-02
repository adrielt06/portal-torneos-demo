<?php

namespace App\Asistente\Consulta;

/**
 * Modo del modelo (contrato, sección 8.3): A sin opciones, B sin razonamiento,
 * C sin razonamiento y con esquema de respuesta.
 */
enum Modo: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';

    /**
     * Interpreta un valor de configuración o del pedido. Admite minúsculas; cualquier
     * otra cosa (incluidos valores con espacios) da null. Nunca cae en otro modo.
     */
    public static function desde(mixed $valor): ?self
    {
        if ($valor instanceof self) {
            return $valor;
        }
        if (! is_string($valor)) {
            return null;
        }

        return self::tryFrom(strtoupper($valor));
    }
}
