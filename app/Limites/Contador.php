<?php

namespace App\Limites;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

/**
 * Contadores de ventana fija sobre la tabla de la caché de Laravel, siempre en PostgreSQL.
 *
 * Cada intento se cuenta con UNA sola sentencia (insertar o sumar uno y devolver el valor),
 * sin leer antes ni usar transacciones, así pedidos simultáneos no pasan de más.
 * El valor se guarda como lo hace la caché de Laravel ("i:N;"). La ventana arranca en el
 * primer intento y no se corre: al vencer, el contador vuelve a 1.
 */
final class Contador
{
    public const REGISTROS = 'limite:registros';

    public const INGRESOS = 'limite:ingresos';

    public function __construct(private DatabaseManager $db) {}

    /**
     * La clave del correo usa un HMAC con la clave de la aplicación: un hash común
     * de un correo se podría adivinar probando correos.
     */
    public static function claveCorreo(string $correoNormalizado): string
    {
        return 'limite:correo:'.hash_hmac('sha256', $correoNormalizado, (string) config('app.key'));
    }

    public function sumar(string $clave, int $ventanaSegundos): Conteo
    {
        $conexion = $this->conexion();
        $tabla = $conexion->getQueryGrammar()->wrapTable($this->tabla());
        $ahora = Carbon::now()->getTimestamp();

        $sql = <<<SQL
            INSERT INTO {$tabla} AS c ("key", "value", "expiration")
            VALUES (?, 'i:1;', ?)
            ON CONFLICT ("key") DO UPDATE SET
                "value" = CASE WHEN c."expiration" <= ? THEN 'i:1;'
                    ELSE 'i:' || (substring(c."value" from 3 for char_length(c."value") - 3)::bigint + 1) || ';' END,
                "expiration" = CASE WHEN c."expiration" <= ? THEN EXCLUDED."expiration" ELSE c."expiration" END
            RETURNING substring(c."value" from 3 for char_length(c."value") - 3)::bigint AS intentos, c."expiration" AS expira
            SQL;

        $fila = $conexion->selectFromWriteConnection(
            $sql,
            [$this->prefijo().$clave, $ahora + $ventanaSegundos, $ahora, $ahora]
        )[0];

        return new Conteo((int) $fila->intentos, max(1, (int) $fila->expira - $ahora));
    }

    public function reiniciar(string $clave): void
    {
        $this->conexion()->table($this->tabla())->where('key', $this->prefijo().$clave)->delete();
    }

    private function conexion(): Connection
    {
        return $this->db->connection(config('cache.stores.database.connection'));
    }

    private function tabla(): string
    {
        return config('cache.stores.database.table');
    }

    private function prefijo(): string
    {
        return (string) config('cache.prefix');
    }
}
