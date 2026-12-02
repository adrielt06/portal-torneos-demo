<?php

namespace App\Excepciones;

use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final class FallaDeBase
{
    /**
     * Errores de la base. La conexión que falla antes de enviar una consulta
     * (por ejemplo, al abrir una transacción) llega como PDOException sin envolver.
     */
    public static function es(Throwable $e): bool
    {
        return $e instanceof QueryException
            || $e instanceof PDOException
            || $e instanceof LostConnectionException;
    }
}
