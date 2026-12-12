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
    public const TOPE_CUENTA_HORA = 10;

    public const TOPE_CUENTA_DIA = 5;

    public const TOPE_ADMIN_HORA = 30;

    public const TOPE_ADMIN_DIA = 30;

    /** Decisión de la persona responsable del 8/12/2026: 250 (antes 500, D-094). Las variables ASISTENTE_TOPE_* solo pueden bajarlo. */
    public const TOPE_SITIO_DIA = 250;

    /** Decisión de la persona responsable del 8/12/2026: 7.500 (antes 15.000, D-094). Las variables ASISTENTE_TOPE_* solo pueden bajarlo. */
    public const TOPE_SITIO_MES = 7500;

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

    /** Tope de intentos por hora de la cuenta: del administrador (30) o de un jugador (10). */
    public static function topeCuentaHora(bool $esAdministrador = false): int
    {
        return $esAdministrador
            ? self::tope('admin_hora', self::TOPE_ADMIN_HORA)
            : self::tope('cuenta_hora', self::TOPE_CUENTA_HORA);
    }

    /** Tope de respuestas por día de la cuenta: del administrador (30) o de un jugador (5). */
    public static function topeCuentaDia(bool $esAdministrador = false): int
    {
        return $esAdministrador
            ? self::tope('admin_dia', self::TOPE_ADMIN_DIA)
            : self::tope('cuenta_dia', self::TOPE_CUENTA_DIA);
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
     * ASISTENTE_FILTRO_INYECCION: solo el valor exacto `apagado` desactiva la categoría
     * `instrucciones` del filtro; cualquier otro (o ausente) equivale a `activo`
     * (contrato asistente-proteccion, sección 5; apagado solo durante la evaluación, D-076).
     * Lee `demo.asistente.filtro_inyeccion`.
     */
    public static function filtroInyeccionActivo(): bool
    {
        return config('demo.asistente.filtro_inyeccion') !== 'apagado';
    }

    /** Fallas seguidas que abren el disyuntor (1 a 10; por defecto 3). `demo.asistente.disyuntor.fallas`. */
    public static function disyuntorFallas(): int
    {
        return self::entero('demo.asistente.disyuntor.fallas', 3, 1, 10);
    }

    /** Ventana de la racha, en segundos (60 a 3.600; por defecto 600). `demo.asistente.disyuntor.ventana_segundos`. */
    public static function disyuntorVentanaSegundos(): int
    {
        return self::entero('demo.asistente.disyuntor.ventana_segundos', 600, 60, 3600);
    }

    /** Espera con el disyuntor abierto antes de la prueba, en segundos (30 a 3.600; por defecto 300). `demo.asistente.disyuntor.espera_segundos`. */
    public static function disyuntorEsperaSegundos(): int
    {
        return self::entero('demo.asistente.disyuntor.espera_segundos', 300, 30, 3600);
    }

    /**
     * Entero dentro del rango. Ausente, vacío, no entero (solo dígitos) o fuera de rango:
     * el valor por defecto.
     */
    private static function entero(string $clave, int $porDefecto, int $minimo, int $maximo): int
    {
        $crudo = config($clave);

        if (is_int($crudo)) {
            $crudo = (string) $crudo;
        }

        if (! is_string($crudo) || ! ctype_digit($crudo) || strlen($crudo) > 6) {
            return $porDefecto;
        }

        $valor = (int) $crudo;

        return $valor >= $minimo && $valor <= $maximo ? $valor : $porDefecto;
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
