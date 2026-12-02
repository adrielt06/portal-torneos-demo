<?php

namespace App\Console\Commands;

use App\Cuentas\HashFalso;
use App\Cuentas\ReglasCuenta;
use App\Logging\Contexto;
use App\Logging\Registro;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class PrepararDemo extends Command
{
    /** Número fijo del bloqueo de la base: dos arranques simultáneos no duplican las cuentas. */
    private const BLOQUEO = 7340211;

    protected $signature = 'demo:preparar';

    protected $description = 'Crea las tres cuentas de prueba si no hay usuarios. Nunca modifica ni borra usuarios existentes.';

    /**
     * Siempre termina con código 0: una falla acá no debe impedir que el sitio arranque.
     * La salida es una sola línea JSON (app.arranque) con el resultado y nada más.
     */
    public function handle(): int
    {
        Contexto::reiniciar();
        $inicio = hrtime(true);

        try {
            $resultado = $this->preparar();
        } catch (Throwable) {
            $resultado = 'error';
        }

        Registro::evento('app.arranque', [
            'cuentas_prueba' => $resultado,
            'ms' => (int) round((hrtime(true) - $inicio) / 1e6),
        ], $resultado === 'error' ? 'error' : 'info');

        // Deja listo el hash falso del ingreso, así el primer ingreso con una cuenta inexistente no tarda más.
        // Si falla, no cambia el resultado informado ni el código de salida.
        try {
            HashFalso::obtener();
        } catch (Throwable) {
        }

        return self::SUCCESS;
    }

    /**
     * @return 'creadas'|'omitidas'|'sin_variables'|'invalidas'
     */
    private function preparar(): string
    {
        $cuentas = [];

        foreach (config('demo.cuentas_prueba') as $cuenta) {
            $correo = ReglasCuenta::normalizarCorreo($cuenta['correo']);

            if ($correo === null || $correo === '' || ! is_string($cuenta['clave']) || $cuenta['clave'] === '') {
                return 'sin_variables';
            }

            $cuentas[] = [...$cuenta, 'correo' => $correo];
        }

        if ($cuentas === []) {
            return 'sin_variables';
        }

        $correos = array_column($cuentas, 'correo');

        if (count(array_unique($correos)) !== count($correos)) {
            return 'invalidas';
        }

        foreach ($cuentas as $cuenta) {
            if (! ReglasCuenta::correoValido($cuenta['correo']) || ReglasCuenta::errorContrasena($cuenta['clave']) !== null) {
                return 'invalidas';
            }
        }

        // Primero el bloqueo, después la comprobación de que no haya usuarios y por último las cuentas.
        return DB::transaction(function () use ($cuentas) {
            DB::select('select pg_advisory_xact_lock(?)', [self::BLOQUEO]);

            if (User::query()->exists()) {
                return 'omitidas';
            }

            $ahora = Carbon::now();

            foreach ($cuentas as $cuenta) {
                $usuario = new User([
                    'apodo' => $cuenta['apodo'],
                    'correo' => $cuenta['correo'],
                    'password' => $cuenta['clave'],
                ]);
                $usuario->rol = $cuenta['rol'];
                $usuario->mayor_de_18_confirmado_en = $ahora;
                $usuario->reglas_uso_version = config('demo.reglas_uso_version');
                $usuario->reglas_uso_aceptadas_en = $ahora;
                $usuario->save();
            }

            return 'creadas';
        });
    }
}
