<?php

namespace App\Http\Controllers;

use App\Cuentas\HashFalso;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\ErrorDeSitio;
use App\Limites\Contador;
use App\Limites\LimiteIp;
use App\Logging\Registro;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;

class IngresoController extends Controller
{
    private const TOPE_GLOBAL = 100;

    private const TOPE_CORREO = 10;

    private const VENTANA = 900;

    public function formulario(): View
    {
        return view('sesion.ingreso');
    }

    public function guardar(Request $request, Contador $contador, LimiteIp $limiteIp): RedirectResponse|Response
    {
        // 0. (D-080) Tope por IP. Si lo supera: 429 con la página, sin tocar los otros contadores
        // ni verificar nada. La IP no se guarda ni se registra.
        $porIp = $limiteIp->contarSesion($request, 'ingreso');
        if ($porIp !== null) {
            Registro::sesion('ingreso', 'bloqueado', 'limite_ip_ingreso');

            return response()->view(
                'sesion.ingreso',
                ['errors' => (new ViewErrorBag)->put('default', new MessageBag(['ingreso' => [LimiteIp::mensajeSesion($porIp->segundos)]]))],
                429,
                ['Retry-After' => (string) max(1, $porIp->segundos)],
            );
        }

        // 1. Cuenta el pedido en el tope global de ingresos.
        $global = $contador->sumar(Contador::INGRESOS, self::VENTANA);
        if ($global->supera(self::TOPE_GLOBAL)) {
            Registro::sesion('ingreso', 'bloqueado', 'limite_ingreso_global');

            throw ErrorDeSitio::tope('Demasiados intentos. ', $global->segundos);
        }

        // 2. Campos vacíos (o que no son texto).
        $datos = $request->post();
        $correo = ReglasCuenta::normalizarCorreo($datos['correo'] ?? null);
        $clave = $datos['contrasena'] ?? null;

        if ($correo === null || $correo === '' || ! is_string($clave) || $clave === '') {
            Registro::sesion('ingreso', 'rechazado', 'validacion');

            return $this->volver('Completá el correo y la contraseña.', $correo);
        }

        // 3. Tope por correo, contado antes de verificar la contraseña.
        $claveCorreo = Contador::claveCorreo($correo);
        $delCorreo = $contador->sumar($claveCorreo, self::VENTANA);
        if ($delCorreo->supera(self::TOPE_CORREO)) {
            Registro::sesion('ingreso', 'bloqueado', 'limite_ingreso_correo');

            throw ErrorDeSitio::tope('Demasiados intentos. ', $delCorreo->segundos);
        }

        // 4. Siempre se comprueba un hash, real o falso, del mismo costo.
        $usuario = ReglasCuenta::correoValido($correo) ? User::where('correo', $correo)->first() : null;
        $largaOInvalida = strlen($clave) > 72 || str_contains($clave, "\0");

        if ($usuario !== null && ! $largaOInvalida) {
            $correcta = Hash::check($clave, $usuario->password);
        } else {
            HashFalso::comprobar();
            $correcta = false;
        }

        if (! $correcta) {
            Registro::sesion('ingreso', 'fallido', 'credenciales');

            return $this->volver('Correo o contraseña incorrectos.', $correo);
        }

        // 5. Reinicia solo el contador de este correo y regenera la sesión.
        $contador->reiniciar($claveCorreo);
        Auth::login($usuario);
        Registro::sesion('ingreso', 'ok', null, $usuario->id);

        return redirect()->route('inicio');
    }

    public function salir(Request $request): RedirectResponse
    {
        $usuario = Auth::id();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Registro::sesion('salida', 'ok', null, is_int($usuario) ? $usuario : null);

        return redirect()->route('inicio')->with('mensaje', 'Cerraste la sesión.');
    }

    private function volver(string $mensaje, ?string $correo): RedirectResponse
    {
        $correo = ReglasCuenta::correoParaFormulario($correo);

        return redirect()->route('ingreso')
            ->withErrors(['ingreso' => $mensaje])
            ->withInput($correo === null ? [] : ['correo' => $correo]);
    }
}
