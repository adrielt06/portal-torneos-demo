<?php

namespace App\Amistades;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Transacción con los tiempos del contrato (6.1 y 6.3): espera de bloqueo de 3 s y 5 s por sentencia.
 * Reintenta toda la transacción hasta 2 veces ante 40001 o 40P01 (pausa de 50 a 150 ms) y después
 * responde "ocupado". Una violación de unicidad (23505) se traduce con el callable recibido.
 * No hay llamadas de red dentro de la transacción: cuando esta función vuelve, ya hubo COMMIT.
 */
final class Transaccion
{
    public const REINTENTOS = 2;

    /**
     * @param  callable(): mixed  $trabajo
     * @param  (callable(string): mixed)|null  $traducirUnico  Recibe el nombre de la restricción. Devuelve un
     *                                                          ErrorDeRegla (se lanza), otro valor (resultado final) o null (se relanza el error).
     */
    public static function ejecutar(callable $trabajo, ?callable $traducirUnico = null): mixed
    {
        $reintentos = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($trabajo) {
                    DB::statement("SET LOCAL lock_timeout = '3s'");
                    DB::statement("SET LOCAL statement_timeout = '5s'");

                    return $trabajo();
                }, 1);
            } catch (UniqueConstraintViolationException $e) {
                $traducido = $traducirUnico === null ? null : $traducirUnico(self::restriccion($e));
                if ($traducido === null) {
                    throw $e;
                }
                if ($traducido instanceof Throwable) {
                    throw $traducido;
                }

                return $traducido;
            } catch (QueryException $e) {
                $estado = self::estado($e);

                if ($estado === '55P03') {
                    throw ErrorDeRegla::ocupado();
                }

                if ($estado === '40001' || $estado === '40P01') {
                    if ($reintentos >= self::REINTENTOS) {
                        throw ErrorDeRegla::ocupado();
                    }
                    $reintentos++;
                    usleep(random_int(50_000, 150_000));

                    continue;
                }

                throw $e;
            }
        }
    }

    private static function estado(QueryException $e): string
    {
        return (string) ($e->getPrevious()?->getCode() ?? $e->getCode());
    }

    private static function restriccion(QueryException $e): string
    {
        $detalle = (string) $e->getPrevious()?->getMessage();

        // El mensaje de PostgreSQL nombra la restricción entre comillas dobles.
        return preg_match('/"([a-z0-9_]+)"/', $detalle, $m) === 1 ? $m[1] : '';
    }
}
