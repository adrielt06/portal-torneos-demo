<?php

namespace App\Http\Controllers;

use App\Amistades\Ayudas;
use App\Amistades\ErrorDeRegla;
use App\Cuentas\FiltroDeApodos;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\FallaDeBase;
use App\Logging\Registro;
use App\Models\User;
use App\Perfil\BloqueoApodo;
use App\Perfil\CambioDeApodo;
use App\Perfil\Historial;
use App\Support\HoraArgentina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Throwable;

/**
 * Perfil e historial (contrato perfil-e-historial.md). Las dos rutas exigen sesión y la cuenta sale
 * siempre de la sesión: ningún dato del pedido elige de quién es el perfil.
 */
class PerfilController extends Controller
{
    private const TOPE_CAMBIOS = 10;

    /** GET /perfil */
    public function mostrar(Request $request): View
    {
        $sesion = $request->session();
        $error = $sesion->get('error');
        $aviso = $sesion->get('aviso');
        $anterior = $sesion->get('anterior');

        return $this->vista(
            (int) $request->user()->getKey(),
            is_array($error) ? $error : null,
            is_string($aviso) ? $aviso : null,
            is_array($anterior) ? $anterior : [],
        );
    }

    /** POST /perfil/apodo */
    public function cambiarApodo(Request $request): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();
        // Solo el cuerpo del pedido, y de él solo "apodo".
        $crudo = $request->post('apodo');

        try {
            // 3. Cuenta el pedido en el límite de 10 por hora y por cuenta, válido o no.
            $segundos = Ayudas::limite('limite:perfil_apodo:'.$yo, self::TOPE_CAMBIOS);
            if ($segundos !== null) {
                $limite = ErrorDeRegla::limite($segundos);
                $this->registrar('bloqueado', $limite->codigo, $yo);

                return $this->responderConPagina($yo, $limite);
            }

            // 4. Normalizar y validar, con las reglas del registro.
            $apodo = ReglasCuenta::normalizarApodo($crudo);
            if (! ReglasCuenta::apodoValido($apodo)) {
                throw ErrorDeRegla::campo('apodo_invalido', ReglasCuenta::MENSAJE_APODO);
            }

            // 5. Si es igual al actual, no se escribe (responde antes del filtro).
            if ($apodo === $request->user()->apodo) {
                $cambiado = false;
            } else {
                // Sección 14: filtro de palabras, antes de abrir la transacción (y antes del 409).
                if (FiltroDeApodos::prohibido($apodo)) {
                    throw ErrorDeRegla::campo('apodo_prohibido', FiltroDeApodos::MENSAJE);
                }

                // 6 a 9. Transacción y COMMIT.
                $cambiado = CambioDeApodo::guardar($yo, $apodo);
            }
        } catch (ErrorDeRegla $e) {
            $this->registrar('rechazado', $e->codigo, $yo);

            if (! $e->redirige()) {
                return $this->responderConPagina($yo, $e);
            }

            $escrito = ReglasCuenta::textoParaFormulario($crudo, 60, 240);

            return redirect('/perfil')
                ->with('error', $e->paraPagina())
                ->with('anterior', $escrito === null ? [] : ['apodo' => $escrito]);
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                $this->registrar('fallido', null, $yo);
            }

            throw $e;
        }

        // 10. Recién después del COMMIT, log y respuesta.
        $this->registrar('ok', $cambiado ? null : 'sin_cambios', $yo);

        return redirect('/perfil')->with(
            'aviso',
            $cambiado ? 'Apodo actualizado.' : 'Ese ya es tu apodo. No hubo cambios.'
        );
    }

    /** 409 y 429: la misma página, con el estado y las cabeceras del error. */
    private function responderConPagina(int $yo, ErrorDeRegla $e): Response
    {
        return response($this->vista($yo, $e->paraPagina(), null, [])->render(), $e->http, $e->cabeceras);
    }

    /**
     * @param  array{codigo: string, mensaje: string}|null  $error
     * @param  array<string, mixed>  $anterior
     */
    private function vista(int $yo, ?array $error, ?string $aviso, array $anterior): View
    {
        $cuenta = User::query()->findOrFail($yo);

        return view('perfil.index', [
            'apodo' => $cuenta->apodo,
            'correo' => $cuenta->correo,
            'fechaAlta' => $cuenta->created_at === null ? null : HoraArgentina::fecha($cuenta->created_at),
            'reglasVersion' => $cuenta->reglas_uso_version,
            'reglasFecha' => $cuenta->reglas_uso_aceptadas_en === null ? null : HoraArgentina::fecha($cuenta->reglas_uso_aceptadas_en),
            'bloqueo' => BloqueoApodo::de($cuenta)?->paraPagina(),
            'historial' => Historial::para($yo),
            'error' => $error,
            'aviso' => $aviso,
            'anterior' => $anterior,
        ]);
    }

    /**
     * Evento perfil.apodo: solo resultado, motivo y el número propio. Nunca apodos ni correos.
     */
    private function registrar(string $resultado, ?string $motivo, int $usuario): void
    {
        Registro::evento('perfil.apodo', array_filter([
            'resultado' => $resultado,
            'motivo' => $motivo,
            'usuario' => $usuario,
        ], fn ($valor) => $valor !== null), match ($resultado) {
            'ok' => 'info',
            'fallido' => 'error',
            default => 'warning',
        });
    }
}
