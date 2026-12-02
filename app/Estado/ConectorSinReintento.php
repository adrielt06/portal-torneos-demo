<?php

namespace App\Estado;

use Illuminate\Database\Connectors\PostgresConnector;
use Throwable;

/**
 * Conector de PostgreSQL que no repite la conexión si falla (Laravel lo hace una vez
 * en algunos errores). Solo lo usa /estado.
 */
class ConectorSinReintento extends PostgresConnector
{
    protected function tryAgainIfCausedByLostConnection(Throwable $e, $dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        throw $e;
    }
}
