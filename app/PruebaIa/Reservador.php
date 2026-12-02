<?php

namespace App\PruebaIa;

use App\Models\PruebaIa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Reserva el uso de una llamada en una transacción corta. No llama a Cloudflare:
 * al volver, la transacción ya está cerrada (con COMMIT) y el bloqueo liberado.
 *
 * Bloqueo: pg_advisory_xact_lock sobre una constante. Se elige en vez de lockForUpdate
 * porque no hay una fila estable que bloquear (el tope cuenta filas que todavía no existen,
 * y FOR UPDATE no frena a quien inserta una nueva). El bloqueo se libera solo al terminar
 * la transacción y no depende de qué conexión use el proceso entre pedidos. Con nivel de
 * aislamiento READ COMMITTED, cada consulta posterior al bloqueo ve las filas ya confirmadas
 * por quien lo tuvo antes. La unicidad de clave_idempotencia respalda al bloqueo.
 */
final class Reservador
{
    /** Número fijo del bloqueo (solo lo usa esta tabla). */
    private const BLOQUEO = 7340201201;

    /** Una reserva sin terminar de menos de estos segundos cuenta como "en curso". */
    private const SEGUNDOS_EN_CURSO = 60;

    public function reservar(string $clave, string $variante, ?int $usuario, int $tope): ResultadoReserva
    {
        try {
            return DB::transaction(function () use ($clave, $variante, $usuario, $tope) {
                DB::select('select pg_advisory_xact_lock(?)', [self::BLOQUEO]);

                // 1. Misma clave: no se llama.
                $existente = PruebaIa::where('clave_idempotencia', $clave)->first();
                if ($existente !== null) {
                    return new ResultadoReserva(ResultadoReserva::REPETIDA, $existente);
                }

                // 2. Otra reserva sin terminar de menos de 60 s (reloj de la base).
                $enCurso = PruebaIa::where('estado', PruebaIa::ESTADO_RESERVADA)
                    ->whereRaw('created_at > clock_timestamp() - make_interval(secs => ?)', [self::SEGUNDOS_EN_CURSO])
                    ->exists();
                if ($enCurso) {
                    return new ResultadoReserva(ResultadoReserva::EN_CURSO);
                }

                // 3. Toda fila cuenta, termine como termine.
                $usadas = PruebaIa::count();
                if ($usadas >= $tope) {
                    return new ResultadoReserva(ResultadoReserva::TOPE, null, $usadas);
                }

                // 4. Reserva. created_at lo completa la base.
                $fila = new PruebaIa;
                $fila->fill(['clave_idempotencia' => $clave, 'variante' => $variante]);
                $fila->estado = PruebaIa::ESTADO_RESERVADA;
                $fila->user_id = $usuario;
                $fila->save();

                return new ResultadoReserva(ResultadoReserva::RESERVADA, $fila, $usadas + 1);
            });
        } catch (UniqueConstraintViolationException) {
            // Respaldo: la clave ya estaba (no debería pasar con el bloqueo).
            $existente = PruebaIa::where('clave_idempotencia', $clave)->first();

            return $existente === null
                ? new ResultadoReserva(ResultadoReserva::EN_CURSO)
                : new ResultadoReserva(ResultadoReserva::REPETIDA, $existente);
        }
    }
}
