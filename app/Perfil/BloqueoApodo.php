<?php

namespace App\Perfil;

use App\Amistades\ErrorDeRegla;
use App\Models\Inscripcion;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * ¿Puede esta cuenta cambiar su apodo ahora? (contrato perfil-e-historial.md, 4.1 y 4.2).
 * La usan la página (informativo) y el cambio (decisivo, con la fila de la cuenta bloqueada).
 * Todo se calcula con el reloj de la aplicación, en UTC.
 */
final class BloqueoApodo
{
    private const ESPERA_SEGUNDOS = 7 * 24 * 3600;

    /**
     * Null si puede cambiarlo. Si se cumplen los dos bloqueos, se informa el del reglamento.
     */
    public static function de(User $cuenta): ?ErrorDeRegla
    {
        return self::porReglamento((int) $cuenta->getKey()) ?? self::porEspera($cuenta);
    }

    /**
     * RN-PH-06: algún torneo con inscripción activa entre su momento límite (incluido) y su inicio
     * (excluido). Se nombra el que venció primero; a igual momento, el torneo de número menor.
     */
    private static function porReglamento(int $cuentaId): ?ErrorDeRegla
    {
        $ahora = Carbon::now('UTC');
        $primero = null;

        foreach (Inscripcion::deLaCuenta($cuentaId)->activas()->with('torneo')->get() as $inscripcion) {
            $torneo = $inscripcion->torneo;
            if ($torneo->dias_limite_apodo === null) {
                continue;
            }

            $inicio = Carbon::createFromFormat('!Y-m-d', $torneo->fecha_inicio->format('Y-m-d'), 'UTC');
            $limite = $inicio->copy()->subDays($torneo->dias_limite_apodo);
            if ($ahora->lt($limite) || $ahora->gte($inicio)) {
                continue;
            }

            $orden = [$limite->getTimestamp(), (int) $torneo->getKey()];
            if ($primero === null || $orden < $primero['orden']) {
                $primero = ['orden' => $orden, 'torneo' => $torneo, 'limite' => $limite];
            }
        }

        if ($primero === null) {
            return null;
        }

        $dias = $primero['torneo']->dias_limite_apodo;

        return new ErrorDeRegla(
            'apodo_bloqueado',
            "No podés cambiar tu apodo: estás inscripto en {$primero['torneo']->nombre} y su reglamento permitía cambiarlo hasta {$dias} días antes del inicio. El plazo venció el {$primero['limite']->format('d/m/Y')} a las 00:00 (UTC)."
        );
    }

    /**
     * RN-PH-07: 168 horas exactas desde el último cambio guardado. El primero es libre.
     */
    private static function porEspera(User $cuenta): ?ErrorDeRegla
    {
        if ($cuenta->apodo_cambiado_en === null) {
            return null;
        }

        $libre = $cuenta->apodo_cambiado_en->copy()->utc()->addSeconds(self::ESPERA_SEGUNDOS);
        if (Carbon::now('UTC')->gte($libre)) {
            return null;
        }

        // Si hay segundos, la hora que se muestra es la del minuto siguiente.
        if ($libre->second > 0 || $libre->microsecond > 0) {
            $libre = $libre->startOfMinute()->addMinute();
        }

        return new ErrorDeRegla(
            'apodo_espera',
            "Cambiaste tu apodo hace poco. Podés volver a cambiarlo desde el {$libre->format('d/m/Y')} a las {$libre->format('H:i')} (UTC)."
        );
    }
}
