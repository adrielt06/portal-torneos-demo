<?php

namespace App\Http\Controllers;

use App\Cuentas\FiltroDeApodos;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\ErrorDeSitio;
use App\Limites\Contador;
use App\Limites\LimiteIp;
use App\Logging\Registro;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegistroController extends Controller
{
    private const TOPE = 30;

    private const VENTANA = 3600;

    public function formulario(): View
    {
        return view('sesion.registro', ['version' => config('demo.reglas_uso_version')]);
    }

    public function guardar(Request $request, Contador $contador, LimiteIp $limiteIp): RedirectResponse|Response
    {
        // 0. (D-080) Tope por IP. Si lo supera: 429 con la página, sin sumar en el tope de registros
        // del sitio ni validar nada. La IP no se guarda ni se registra.
        $porIp = $limiteIp->contarSesion($request, 'registro');
        if ($porIp !== null) {
            Registro::sesion('registro', 'bloqueado', 'limite_ip_registro');

            return response()->view(
                'sesion.registro',
                [
                    'version' => config('demo.reglas_uso_version'),
                    'limite_ip' => LimiteIp::mensajeSesion($porIp->segundos),
                ],
                429,
                ['Retry-After' => (string) max(1, $porIp->segundos)],
            );
        }

        // 1. Cuenta todo POST que llega acá, sea válido o no.
        $conteo = $contador->sumar(Contador::REGISTROS, self::VENTANA);
        if ($conteo->supera(self::TOPE)) {
            Registro::sesion('registro', 'bloqueado', 'limite_registro');

            throw ErrorDeSitio::tope('Hay demasiados registros en este momento. ', $conteo->segundos);
        }

        // 2. Solo el cuerpo del pedido: la cadena de consulta no cuenta.
        $datos = $request->post();
        $errores = ReglasCuenta::validarRegistro($datos);

        if ($errores !== []) {
            Registro::sesion('registro', 'rechazado', $this->motivo($errores));

            return redirect()->route('registro')
                ->withErrors($errores)
                ->withInput($this->valoresAnteriores($datos));
        }

        // 3. La fecha de nacimiento ya se usó para validar la edad: se descarta.
        unset($datos['fecha_nacimiento']);

        // 4. El hash se calcula al asignar la contraseña (cast "hashed" del modelo).
        $usuario = new User([
            'apodo' => ReglasCuenta::normalizarApodo($datos['apodo']),
            'correo' => ReglasCuenta::normalizarCorreo($datos['correo']),
            'password' => $datos['contrasena'],
        ]);
        $usuario->rol = 'jugador';
        $usuario->mayor_de_18_confirmado_en = Carbon::now();
        $usuario->reglas_uso_version = config('demo.reglas_uso_version');
        $usuario->reglas_uso_aceptadas_en = Carbon::now();

        // 5. Los índices únicos del correo y de lower(apodo) (D-095) son la defensa contra duplicados,
        // también con pedidos simultáneos. Nunca se responde 500 por un duplicado.
        try {
            $usuario->save();
        } catch (UniqueConstraintViolationException $e) {
            $detalle = (string) $e->getPrevious()?->getMessage();
            if (! str_contains($detalle, 'users_correo_unique') && ! str_contains($detalle, 'users_apodo_lower_unique')) {
                throw $e;
            }

            // Se mira si el correo existe, sin depender de qué índice nombró la base primero.
            if (User::where('correo', $usuario->correo)->exists()) {
                Registro::sesion('registro', 'rechazado', 'duplicado');
                $errores = ['correo' => ReglasCuenta::MENSAJE_CORREO_REGISTRADO];
            } else {
                Registro::sesion('registro', 'rechazado', 'apodo_duplicado');
                $errores = ['apodo' => ReglasCuenta::MENSAJE_APODO_TOMADO];
            }

            return redirect()->route('registro')
                ->withErrors($errores)
                ->withInput($this->valoresAnteriores($datos));
        }

        // 6. Inicia sesión y regenera el identificador (la sesión anterior se borra).
        Auth::login($usuario);
        Registro::sesion('registro', 'ok', null, $usuario->id);

        return redirect()->route('inicio')->with('mensaje', 'Cuenta creada. Ya podés usar la demo.');
    }

    /**
     * @param  array<string, string>  $errores
     */
    private function motivo(array $errores): string
    {
        if (($errores['apodo'] ?? null) === FiltroDeApodos::MENSAJE) {
            return 'apodo_prohibido';
        }

        if (count($errores) === 1) {
            if (($errores['fecha_nacimiento'] ?? null) === ReglasCuenta::MENSAJE_MENOR) {
                return 'edad';
            }

            if (($errores['apodo'] ?? null) === ReglasCuenta::MENSAJE_APODO_TOMADO) {
                return 'apodo_duplicado';
            }

            if (($errores['correo'] ?? null) === ReglasCuenta::MENSAJE_CORREO_REGISTRADO) {
                return 'duplicado';
            }

            if (isset($errores['correo'])) {
                return 'dominio';
            }
        }

        return 'validacion';
    }

    /**
     * Valores que vuelven al formulario: nunca las contraseñas ni la fecha.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string>
     */
    private function valoresAnteriores(array $datos): array
    {
        return array_filter([
            // 30 caracteres de apodo (hasta 120 bytes) y 254 bytes de correo; "1" para la casilla.
            'apodo' => ReglasCuenta::textoParaFormulario($datos['apodo'] ?? null, 30, 120),
            'correo' => ReglasCuenta::correoParaFormulario($datos['correo'] ?? null),
            'acepta_reglas' => ($datos['acepta_reglas'] ?? null) === '1' ? '1' : null,
        ], fn ($valor) => $valor !== null);
    }
}
