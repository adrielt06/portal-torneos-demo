<?php

namespace App\Perfil;

use App\Amistades\ErrorDeRegla;
use App\Cuentas\ReglasCuenta;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pasos 6 a 9 del cambio de apodo (contrato perfil-e-historial.md, 4). Recibe el apodo ya
 * normalizado y válido. Cuando vuelve, la transacción ya se cerró.
 */
final class CambioDeApodo
{
    /**
     * @return bool false si la cuenta ya tenía ese apodo (no se escribe nada).
     *
     * @throws ErrorDeRegla apodo_bloqueado, apodo_espera o apodo_tomado.
     */
    public static function guardar(int $cuentaId, string $apodo): bool
    {
        try {
            return DB::transaction(function () use ($cuentaId, $apodo) {
                // El bloqueo de la fila hace que dos cambios de la misma cuenta se atiendan de a uno.
                $cuenta = User::query()->whereKey($cuentaId)->lockForUpdate()->firstOrFail();

                // Doble envío: el primero pudo haber guardado mientras este esperaba el bloqueo.
                if ($cuenta->apodo === $apodo) {
                    return false;
                }

                $bloqueo = BloqueoApodo::de($cuenta);
                if ($bloqueo !== null) {
                    throw $bloqueo;
                }

                $cuenta->apodo = $apodo;
                $cuenta->apodo_cambiado_en = Carbon::now();
                $cuenta->save();

                return true;
            });
        } catch (UniqueConstraintViolationException $e) {
            // RN-PH-01: el índice sobre lower(apodo) decide, también entre pedidos simultáneos.
            if (! str_contains((string) $e->getPrevious()?->getMessage(), 'users_apodo_lower_unique')) {
                throw $e;
            }

            throw ErrorDeRegla::campo('apodo_tomado', ReglasCuenta::MENSAJE_APODO_TOMADO);
        }
    }
}
