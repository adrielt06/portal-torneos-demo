<?php

namespace App\Logging;

/**
 * Identificador aleatorio del pedido (o del arranque) que lleva cada línea de log.
 * Lo genera el sitio; nunca se toma de un encabezado del cliente.
 */
final class Contexto
{
    private static ?string $solicitud = null;

    public static function solicitud(): string
    {
        return self::$solicitud ??= bin2hex(random_bytes(8));
    }

    public static function reiniciar(): void
    {
        self::$solicitud = bin2hex(random_bytes(8));
    }
}
