<?php

namespace App\Cuentas;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de las cuentas, compartidas por el registro y por las cuentas de prueba.
 * Ninguna regla modifica la contraseña.
 */
final class ReglasCuenta
{
    public const MENSAJE_APODO = 'El apodo debe tener entre 3 y 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ & ~ ^';

    public const MENSAJE_APODO_TOMADO = 'Ese apodo ya está en uso. Elegí otro.';

    public const MENSAJE_CORREO_REGISTRADO = 'Ese correo ya está registrado. Probá ingresar.';

    public const MENSAJE_CORREO ='Usá un correo con formato nombre@ejemplo.test. En esta demo no se aceptan otros correos.';

    public const MENSAJE_FECHA = 'Ingresá una fecha válida (la demo usa datos ficticios).';

    public const MENSAJE_MENOR = 'Esta demo es solo para personas de 18 años o más.';

    public const MENSAJE_CORTA = 'La contraseña debe tener al menos 8 caracteres.';

    public const MENSAJE_LARGA = 'La contraseña es demasiado larga: el máximo es 72 bytes (las letras con tilde y los emojis ocupan más de un byte).';

    // El contrato exige UTF-8 válido pero no da un texto para este caso (ver informe).
    public const MENSAJE_INVALIDA = 'La contraseña contiene caracteres no válidos.';

    public const MENSAJE_CONFIRMACION = 'Las contraseñas no coinciden.';

    public const MENSAJE_REGLAS = 'Tenés que aceptar las reglas de uso para registrarte.';

    /**
     * Recorta y pasa a minúsculas solo ASCII (así un carácter como la "K" de Kelvin no se vuelve una "k").
     */
    public static function normalizarCorreo(mixed $correo): ?string
    {
        return is_string($correo) ? strtolower(trim($correo)) : null;
    }

    public static function normalizarApodo(mixed $apodo): ?string
    {
        // D-095: se recorta y los espacios internos repetidos pasan a uno solo (antes de validar el largo y de guardar).
        return is_string($apodo) ? preg_replace('/ {2,}/', ' ', trim($apodo)) : null;
    }

    /**
     * D-095: ¿ya hay un apodo igual sin distinguir mayúsculas? Recibe el apodo ya normalizado y válido.
     * La defensa real contra el choque simultáneo es el índice único de la base.
     */
    public static function apodoEnUso(string $apodo): bool
    {
        return DB::table('users')->whereRaw('lower(apodo) = lower(?)', [$apodo])->exists();
    }

    /**
     * Texto que puede volver al formulario (se guarda en la sesión): UTF-8 válido y dentro del máximo del campo.
     */
    public static function textoParaFormulario(mixed $texto, int $maxCaracteres, int $maxBytes): ?string
    {
        if (! is_string($texto) || strlen($texto) > $maxBytes || ! mb_check_encoding($texto, 'UTF-8')) {
            return null;
        }

        return mb_strlen($texto, 'UTF-8') <= $maxCaracteres ? $texto : null;
    }

    public static function correoParaFormulario(mixed $correo): ?string
    {
        return self::textoParaFormulario($correo, 254, 254);
    }

    public static function correoValido(?string $correo): bool
    {
        return $correo !== null
            && strlen($correo) <= 254
            && preg_match('/\A[a-z0-9._+\-]{1,64}@ejemplo\.test\z/', $correo) === 1;
    }

    public static function apodoValido(?string $apodo): bool
    {
        return $apodo !== null && preg_match('/\A[\p{L}\p{N} _.\-!?*+\$&~\^]{3,30}\z/u', $apodo) === 1;
    }

    /**
     * @return 'corta'|'larga'|'invalida'|null
     */
    public static function errorContrasena(mixed $contrasena): ?string
    {
        if (! is_string($contrasena)) {
            return 'corta';
        }

        // bcrypt no admite el byte nulo.
        if (! mb_check_encoding($contrasena, 'UTF-8') || str_contains($contrasena, "\0")) {
            return 'invalida';
        }

        if (mb_strlen($contrasena, 'UTF-8') < 8) {
            return 'corta';
        }

        return strlen($contrasena) > 72 ? 'larga' : null;
    }

    public static function mensajeContrasena(string $error): string
    {
        return match ($error) {
            'larga' => self::MENSAJE_LARGA,
            'invalida' => self::MENSAJE_INVALIDA,
            default => self::MENSAJE_CORTA,
        };
    }

    /**
     * Fecha AAAA-MM-DD real, entre 1900-01-01 y hoy (UTC), con 18 años cumplidos.
     * Quien nació un 29 de febrero cumple años el 1 de marzo en los años no bisiestos.
     *
     * @return 'invalida'|'menor'|null
     */
    public static function errorFecha(mixed $fecha): ?string
    {
        if (! is_string($fecha) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $fecha, $m) !== 1) {
            return 'invalida';
        }

        [$anio, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if ($anio < 1900 || ! checkdate($mes, $dia, $anio)) {
            return 'invalida';
        }

        $hoy = Carbon::now('UTC');
        $diaDelAnioHoy = $hoy->month * 100 + $hoy->day;
        $diaDelAnioNacimiento = $mes * 100 + $dia;

        if ($anio * 10000 + $diaDelAnioNacimiento > $hoy->year * 10000 + $diaDelAnioHoy) {
            return 'invalida';
        }

        $edad = $hoy->year - $anio - ($diaDelAnioHoy < $diaDelAnioNacimiento ? 1 : 0);

        return $edad >= 18 ? null : 'menor';
    }

    /**
     * Valida los campos del registro. Devuelve un mensaje por campo con error.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    public static function validarRegistro(array $datos): array
    {
        $errores = [];

        $apodo = self::normalizarApodo($datos['apodo'] ?? null);
        if (! self::apodoValido($apodo)) {
            $errores['apodo'] = self::MENSAJE_APODO;
        }

        $correo = self::normalizarCorreo($datos['correo'] ?? null);
        if (! self::correoValido($correo)) {
            $errores['correo'] = self::MENSAJE_CORREO;
        }

        // Sección 14 del contrato: filtro de palabras, antes de cualquier consulta a la base.
        if (! isset($errores['apodo']) && FiltroDeApodos::prohibido($apodo)) {
            $errores['apodo'] = FiltroDeApodos::MENSAJE;
        }

        // D-095: con el apodo tomado, si el correo también existe se informa solo el del correo.
        if (! isset($errores['apodo']) && self::apodoEnUso($apodo)) {
            if (! isset($errores['correo']) && DB::table('users')->where('correo', $correo)->exists()) {
                $errores['correo'] = self::MENSAJE_CORREO_REGISTRADO;
            } else {
                $errores['apodo'] = self::MENSAJE_APODO_TOMADO;
            }
        }

        $fecha = self::errorFecha($datos['fecha_nacimiento'] ?? null);
        if ($fecha !== null) {
            $errores['fecha_nacimiento'] = $fecha === 'menor' ? self::MENSAJE_MENOR : self::MENSAJE_FECHA;
        }

        $contrasena = $datos['contrasena'] ?? null;
        $error = self::errorContrasena($contrasena);
        if ($error !== null) {
            $errores['contrasena'] = self::mensajeContrasena($error);
        }

        $confirmacion = $datos['contrasena_confirmation'] ?? null;
        if (! is_string($confirmacion) || ! is_string($contrasena) || ! hash_equals($contrasena, $confirmacion)) {
            $errores['contrasena_confirmation'] = self::MENSAJE_CONFIRMACION;
        }

        if (($datos['acepta_reglas'] ?? null) !== '1') {
            $errores['acepta_reglas'] = self::MENSAJE_REGLAS;
        }

        return $errores;
    }
}
