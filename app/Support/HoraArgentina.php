<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Único lugar con la zona horaria America/Argentina/Buenos_Aires. La base guarda instantes (timestamptz) y
 * `config/app.php` sigue en UTC: esta clase solo interpreta y muestra horas. Los logs y las ventanas de los
 * topes siguen en UTC y no pasan por acá. Usa el reloj de Carbon (controlable en las pruebas).
 */
final class HoraArgentina
{
    public const ZONA = 'America/Argentina/Buenos_Aires';

    private const MESES = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
        7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    /** Ahora, en la zona de Argentina. */
    public static function ahora(): Carbon
    {
        return Carbon::now(self::ZONA);
    }

    /** El día de hoy en Argentina, como `AAAA-MM-DD`. */
    public static function hoy(): string
    {
        return self::ahora()->format('Y-m-d');
    }

    /** El día de un instante en Argentina, como `AAAA-MM-DD`. */
    public static function dia(mixed $instante): string
    {
        return self::enZona($instante)->format('Y-m-d');
    }

    /** `dd/mm/aaaa HH:mm (hora de Argentina)` */
    public static function completa(mixed $instante): string
    {
        return self::enZona($instante)->format('d/m/Y H:i').' (hora de Argentina)';
    }

    /** `dd/mm/aaaa`, el día de Argentina de ese instante. */
    public static function fecha(mixed $instante): string
    {
        return self::enZona($instante)->format('d/m/Y');
    }

    /** `dd/mm/aaaa HH:mm:ss` en hora de Argentina (sin la leyenda). */
    public static function conSegundos(mixed $instante): string
    {
        return self::enZona($instante)->format('d/m/Y H:i:s');
    }

    /** `HH:mm` en hora de Argentina. */
    public static function hora(mixed $instante): string
    {
        return self::enZona($instante)->format('H:i');
    }

    /** Instante (en UTC) de las 00:00 de Argentina del día `AAAA-MM-DD` (los 10 primeros caracteres del texto). */
    public static function inicioDelDia(string $fecha): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', substr($fecha, 0, 10), self::ZONA)->utc();
    }

    /** Valor de un campo `datetime-local` (`AAAA-MM-DDTHH:MM`) en hora de Argentina. */
    public static function paraCampo(mixed $instante): string
    {
        return self::enZona($instante)->format('Y-m-d\TH:i');
    }

    /** Nombre del mes en español, con la inicial en mayúscula (1 a 12). */
    public static function nombreDelMes(int $mes): string
    {
        return self::MESES[$mes] ?? '';
    }

    /**
     * Interpreta `AAAA-MM-DDTHH:MM` como hora de Argentina y devuelve el instante (en UTC).
     * Devuelve null si no es texto con ese formato o si la fecha y la hora no son reales.
     */
    public static function interpretar(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2})\z/', $valor, $m) !== 1) {
            return null;
        }

        [$anio, $mes, $dia, $hora, $minuto] = [(int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5]];
        if ($anio < 1 || ! checkdate($mes, $dia, $anio) || $hora > 23 || $minuto > 59) {
            return null;
        }

        $instante = Carbon::create($anio, $mes, $dia, $hora, $minuto, 0, self::ZONA);

        // Una hora local que no existió (salto de horario) no es real: no coincide al volver a escribirla.
        if ($instante->format('Y-m-d\TH:i') !== $valor) {
            return null;
        }

        return $instante->utc();
    }

    /** Instante (objeto de fecha, marca de tiempo o texto con o sin desfase; sin desfase se toma UTC) en la zona de Argentina. */
    private static function enZona(mixed $instante): Carbon
    {
        $carbon = match (true) {
            $instante instanceof DateTimeInterface => Carbon::instance($instante),
            is_int($instante) => Carbon::createFromTimestampUTC($instante),
            default => Carbon::parse((string) $instante, 'UTC'),
        };

        return $carbon->setTimezone(self::ZONA);
    }
}
