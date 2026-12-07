<?php

namespace App\Amistades;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Código de amigo (D-096, RN-AI-02): 8 caracteres de un alfabeto sin 0, O, 1 ni I. Se genera al primer
 * uso con un generador seguro; si la base lo rechaza por repetido se prueba con otro, hasta 5 veces.
 * Nunca se escribe en logs y solo lo ve su dueño.
 */
final class CodigoAmigo
{
    public const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const PATRON = '/\A[A-HJ-NP-Z2-9]{8}\z/';

    private const INTENTOS = 5;

    public static function de(int $usuario): string
    {
        $actual = self::leer($usuario);
        if ($actual !== null) {
            return $actual;
        }

        for ($i = 0; $i < self::INTENTOS; $i++) {
            $codigo = self::generar();

            try {
                // Cada intento va en su propia transacción: un choque de unicidad no deja abierta una transacción rota.
                $cambios = DB::transaction(fn () => DB::table('users')
                    ->where('id', $usuario)
                    ->whereNull('codigo_amigo')
                    ->update(['codigo_amigo' => $codigo]));
            } catch (UniqueConstraintViolationException $e) {
                if (! str_contains((string) $e->getPrevious()?->getMessage(), 'users_codigo_amigo_unique')) {
                    throw $e;
                }

                continue;
            }

            if ($cambios === 1) {
                return $codigo;
            }

            // Otro pedido de la misma cuenta lo generó primero.
            $actual = self::leer($usuario);
            if ($actual !== null) {
                return $actual;
            }
        }

        // Mensaje de base no disponible (503 de la página de error).
        abort(503);
    }

    /**
     * Texto escrito por la persona → código normalizado: sin espacios ni guiones, en mayúsculas.
     * Devuelve null si no tiene la forma de un código.
     */
    public static function normalizar(string $texto): ?string
    {
        $limpio = strtoupper(preg_replace('/[ \-]+/', '', $texto) ?? '');

        return preg_match(self::PATRON, $limpio) === 1 ? $limpio : null;
    }

    private static function leer(int $usuario): ?string
    {
        $valor = DB::table('users')->where('id', $usuario)->value('codigo_amigo');

        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    private static function generar(): string
    {
        $codigo = '';
        for ($i = 0; $i < 8; $i++) {
            $codigo .= self::ALFABETO[random_int(0, 31)];
        }

        return $codigo;
    }
}
