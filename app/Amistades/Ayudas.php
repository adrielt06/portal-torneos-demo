<?php

namespace App\Amistades;

use App\Limites\Contador;
use Illuminate\Support\Carbon;

/**
 * Funciones chicas compartidas por amistades e inscripciones.
 */
final class Ayudas
{
    /**
     * Número de fila de la ruta: entero positivo en texto, sin signo, punto ni ceros a la izquierda.
     * Cualquier otra cosa devuelve null (el controlador responde 404).
     */
    public static function id(mixed $valor): ?int
    {
        // Un entero ya recibido como número (pedidos de prueba o cuerpos JSON) vale igual que su texto.
        if (is_int($valor)) {
            return $valor >= 1 && $valor <= 999_999_999_999_999_999 ? $valor : null;
        }

        return is_string($valor) && preg_match('/\A[1-9][0-9]{0,17}\z/', $valor) === 1 ? (int) $valor : null;
    }

    /**
     * Instante actual como texto para columnas timestamptz (UTC, con desfase). Usa el reloj de la
     * aplicación (controlable en las pruebas), no el de la base.
     */
    public static function ahoraSql(): string
    {
        return Carbon::now()->utc()->format('Y-m-d H:i:sP');
    }

    /**
     * Cuenta un pedido en un límite por cuenta (ventana fija de 1 hora, una sola sentencia atómica).
     * Devuelve los segundos que faltan para cerrar la ventana si se superó el tope, o null si pasa.
     */
    public static function limite(string $clave, int $tope): ?int
    {
        $conteo = app(Contador::class)->sumar($clave, 3600);

        return $conteo->supera($tope) ? $conteo->segundos : null;
    }

    /**
     * ¿Ya empezó el torneo? Empieza a las 00:00 UTC de fecha_inicio (texto AAAA-MM-DD).
     */
    public static function comenzado(string $fechaInicio): bool
    {
        $inicio = Carbon::createFromFormat('!Y-m-d', substr($fechaInicio, 0, 10), 'UTC');

        return Carbon::now()->getTimestamp() >= $inicio->getTimestamp();
    }

    /**
     * Marca de tiempo (segundos) de una columna timestamptz leída como texto, o null.
     */
    public static function marca(mixed $texto): ?int
    {
        return is_string($texto) && $texto !== '' ? Carbon::parse($texto)->getTimestamp() : null;
    }

    public static function formatoCierre(int $marca): string
    {
        return Carbon::createFromTimestampUTC($marca)->format('d/m/Y H:i').' (UTC)';
    }
}
