<?php

namespace App\Asistente\Servicio;

use App\Asistente\Consulta\Modo;

/**
 * Lectura de la configuración del asistente (config/demo.php y config/services.php).
 * Los topes máximos son constantes del código: las variables solo pueden bajarlos
 * (contrato reglamentos-y-asistente.md, sección 7).
 */
final class ConfigAsistente
{
    public const TOPE_CUENTA_HORA = 20;

    public const TOPE_CUENTA_DIA = 10;

    public const TOPE_SITIO_DIA = 100;

    public const TOPE_SITIO_MES = 1000;

    /** Una reserva sin terminar de menos de estos segundos cuenta como "en curso". */
    public const SEGUNDOS_EN_CURSO = 60;

    public static function habilitado(): bool
    {
        return config('demo.asistente.habilitado') === true;
    }

    public static function versionConsentimiento(): string
    {
        $version = config('demo.asistente.consentimiento_version');

        return is_string($version) && trim($version) !== '' ? $version : 'v1';
    }

    /** Cuenta y clave de Workers AI presentes (no vacías). */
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

    /**
     * Modo de la variable ASISTENTE_MODO_MODELO. Ausente (o vacía) equivale a C.
     * Un valor que no sea A, B o C (se admiten minúsculas) da null: configuración inválida,
     * nunca cae solo en otro modo.
     */
    public static function modoDeConfiguracion(): ?Modo
    {
        $crudo = config('demo.asistente.modo_modelo');

        if ($crudo === null || $crudo === '') {
            return Modo::C;
        }

        return Modo::desde($crudo);
    }

    public static function topeCuentaHora(): int
    {
        return self::tope('cuenta_hora', self::TOPE_CUENTA_HORA);
    }

    public static function topeCuentaDia(): int
    {
        return self::tope('cuenta_dia', self::TOPE_CUENTA_DIA);
    }

    public static function topeSitioDia(): int
    {
        return self::tope('sitio_dia', self::TOPE_SITIO_DIA);
    }

    public static function topeSitioMes(): int
    {
        return self::tope('sitio_mes', self::TOPE_SITIO_MES);
    }

    /**
     * Tope efectivo = el menor entre la variable y el máximo del código. Variable ausente (o vacía):
     * el máximo. Negativa o no entera: 0 (con 0 no se puede llamar).
     */
    private static function tope(string $nombre, int $maximo): int
    {
        $crudo = config('demo.asistente.topes.'.$nombre);

        if ($crudo === null || $crudo === '') {
            return $maximo;
        }

        if (is_int($crudo)) {
            $crudo = (string) $crudo;
        }

        // Solo dígitos: "-1", "2.5", "abc", " 3" o un booleano valen 0.
        if (! is_string($crudo) || ! ctype_digit($crudo)) {
            return 0;
        }

        return min((int) $crudo, $maximo);
    }
}
