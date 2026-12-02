<?php

namespace App\PruebaIa;

/**
 * Tope efectivo de llamadas de la prueba: el menor entre PRUEBA_IA_MAX_LLAMADAS y un máximo fijo.
 * Un valor ausente, negativo o no entero equivale a 0 (con 0 no se puede llamar).
 */
final class Tope
{
    /** Máximo fijo en el código; la variable de entorno no puede superarlo. */
    public const MAXIMO = 12;

    public static function efectivo(): int
    {
        $crudo = config('demo.prueba_ia.max_llamadas');

        if (is_int($crudo)) {
            $crudo = (string) $crudo;
        }

        // Solo dígitos: "-1", "2.5", "abc", " 3" o vacío valen 0.
        if (! is_string($crudo) || ! ctype_digit($crudo)) {
            return 0;
        }

        return min((int) $crudo, self::MAXIMO);
    }

    public static function habilitada(): bool
    {
        return config('demo.prueba_ia.habilitada') === true;
    }

    /**
     * Cuenta y clave de Workers AI presentes (no vacías).
     */
    public static function iaConfigurada(): bool
    {
        foreach (['account_id', 'token'] as $campo) {
            $valor = config('services.workers_ai.'.$campo);

            if (! is_string($valor) || trim($valor) === '') {
                return false;
            }
        }

        return true;
    }
}
