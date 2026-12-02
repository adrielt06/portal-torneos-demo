<?php

namespace App\Asistente\Servicio;

/**
 * Claves y huellas del asistente. Todo se deriva de APP_KEY con etiquetas distintas:
 * la clave de la aplicación nunca se usa directamente.
 */
final class Claves
{
    /** UUID versión 4 aleatorio. */
    public static function nueva(): string
    {
        return self::formato(random_bytes(16));
    }

    /** ¿Es un UUID versión 4 (variante RFC 4122)? */
    public static function esUuidV4(mixed $valor): bool
    {
        return is_string($valor)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $valor) === 1;
    }

    /**
     * HMAC-SHA256 (hexadecimal, 64 caracteres) de la pregunta normalizada y el id del torneo.
     * Permite comprobar que es la misma consulta sin guardar la pregunta.
     */
    public static function hmacPregunta(string $preguntaNormalizada, int $torneoId): string
    {
        return hash_hmac('sha256', $torneoId."\0".$preguntaNormalizada, self::derivada('asistente.pregunta.v1'));
    }

    /**
     * `clave_siguiente` de una consulta: un UUID v4 derivado de la clave de la consulta. Así la
     * repetición de una consulta devuelve el mismo cuerpo. No se puede adivinar sin APP_KEY.
     */
    public static function siguiente(string $clave): string
    {
        $bytes = substr(hash_hmac('sha256', strtolower($clave), self::derivada('asistente.siguiente.v1'), true), 0, 16);

        return self::formato($bytes);
    }

    private static function derivada(string $etiqueta): string
    {
        return hash_hmac('sha256', $etiqueta, (string) config('app.key'), true);
    }

    private static function formato(string $bytes): string
    {
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }
}
