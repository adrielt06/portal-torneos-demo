<?php

namespace App\Cuentas;

use Illuminate\Support\Facades\Hash;

/**
 * Hash bcrypt de una clave que nadie conoce, con el mismo costo que los hashes reales.
 * El ingreso lo compara cuando la cuenta no existe, para que la demora no delate nada.
 * Se crea una sola vez y queda en un archivo local, así un pedido no paga dos hashes.
 */
final class HashFalso
{
    /** @var array<int, string> */
    private static array $memoria = [];

    public static function comprobar(): void
    {
        Hash::check('clave-descartada', self::obtener());
    }

    public static function obtener(): string
    {
        $costo = (int) config('hashing.bcrypt.rounds');

        if (isset(self::$memoria[$costo])) {
            return self::$memoria[$costo];
        }

        $ruta = storage_path("framework/hash-falso-{$costo}.txt");
        $hash = is_file($ruta) ? trim((string) @file_get_contents($ruta)) : '';

        if (preg_match('/\A\$2y\$'.sprintf('%02d', $costo).'\$[.\/A-Za-z0-9]{53}\z/', $hash) !== 1) {
            $hash = Hash::make(bin2hex(random_bytes(16)));
            @file_put_contents($ruta, $hash, LOCK_EX);
        }

        return self::$memoria[$costo] = $hash;
    }
}
