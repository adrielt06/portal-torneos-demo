<?php

namespace App\Asistente\Servicio\Estado;

use App\Logging\Registro;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Acceso a la fila única de `estado_asistente` (contrato asistente-proteccion, 3.1).
 * Nunca abre una transacción ni deja un bloqueo mientras se espera a Cloudflare: quien la use
 * solo la llama antes y después de esa espera.
 */
final class AlmacenEstado
{
    private const TABLA = 'estado_asistente';

    /** La fila (id = 1) lista para filtrar y actualizar. */
    public static function fila(): Builder
    {
        return DB::table(self::TABLA)->where('id', 1);
    }

    /**
     * Lee el estado. Si la fila no existe la crea en `cerrado` (sin fallar si otro proceso la
     * creó antes). Con $bloquear, SELECT ... FOR UPDATE: solo dentro de una transacción corta.
     */
    public static function leer(CarbonImmutable $ahora, bool $bloquear = false): LecturaEstado
    {
        $fila = self::consultar($bloquear);

        if ($fila === null) {
            DB::statement('INSERT INTO estado_asistente (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
            $fila = self::consultar($bloquear);
        }

        if ($fila === null) {
            throw new RuntimeException('Falta la fila del estado del asistente.');
        }

        return LecturaEstado::desdeFila($fila, $ahora);
    }

    /** Evento asistente.estado: solo `de`, `a`, `motivo` y `fallas` (contrato, sección 6). */
    public static function registrarCambio(string $de, string $a, string $motivo, int $fallas, string $nivel): void
    {
        Registro::evento('asistente.estado', ['de' => $de, 'a' => $a, 'motivo' => $motivo, 'fallas' => $fallas], $nivel);
    }

    private static function consultar(bool $bloquear): ?object
    {
        $consulta = self::fila();

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->first();
    }
}
