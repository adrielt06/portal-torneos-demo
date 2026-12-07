<?php

namespace App\Http\Controllers;

use App\Amistades\Ayudas;
use App\Amistades\Bitacora;
use App\Amistades\CodigoAmigo;
use App\Amistades\ConPaginaDeAmigos;
use App\Amistades\ErrorDeRegla;
use App\Amistades\Mensajes;
use App\Amistades\ServicioAmistades;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\FallaDeBase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Amistades (contrato amistades-e-inscripcion.md, 8.1). Todas las rutas exigen sesión (middleware "auth").
 * Lo que sale de la sesión es la persona; ningún campo del pedido decide quién es quién.
 */
class AmistadesController extends Controller
{
    use ConPaginaDeAmigos;

    private const TOPE_ENVIOS = 10;

    public function __construct(private readonly ServicioAmistades $servicio) {}

    /** GET /amigos (R-AI-01) */
    public function index(Request $request): View
    {
        $yo = (int) $request->user()->getKey();
        $sesion = $request->session();

        $error = $sesion->get('error');
        $anterior = $sesion->get('anterior');

        return $this->vistaAmigos(
            $yo,
            is_array($error) ? $error : null,
            is_string($aviso = $sesion->get('aviso')) ? $aviso : null,
            is_array($anterior) ? $anterior : [],
        );
    }

    /** POST /amigos/solicitudes (R-AI-02) */
    public function enviar(Request $request): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();

        // 3. Límite de 10 envíos por hora y por cuenta: cuenta todo pedido que llega acá, válido o no.
        $segundos = Ayudas::limite('limite:amigos_envio:'.$yo, self::TOPE_ENVIOS);
        if ($segundos !== null) {
            Bitacora::amistad('enviar', 'bloqueado', 'limite_usuario', $yo);

            return $this->responderError($yo, ErrorDeRegla::limite($segundos));
        }

        // Solo el cuerpo del pedido. El apodo y el código escritos no se registran en logs ni en otras tablas.
        // En los errores con redirección, el valor queda en la sesión como flash 'anterior' hasta el próximo
        // pedido de esa persona (la sesión usa el controlador "database"). Riesgo menor, aceptado el 7/12 (D-097).
        $apodoCrudo = $request->post('apodo');
        $codigoCrudo = $request->post('codigo');
        $anterior = array_filter([
            'apodo' => ReglasCuenta::textoParaFormulario($apodoCrudo, 30, 120),
            'codigo' => ReglasCuenta::textoParaFormulario($codigoCrudo, 20, 40),
        ], fn ($valor) => $valor !== null);

        try {
            $resultado = $this->procesarEnvio($yo, $apodoCrudo, $codigoCrudo);
        } catch (ErrorDeRegla $e) {
            Bitacora::amistad('enviar', $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo);

            return $this->responderError($yo, $e, $anterior);
        } catch (HttpException $e) {
            Bitacora::amistad('enviar', 'fallido', 'base', $yo);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                Bitacora::amistad('enviar', 'fallido', 'base', $yo);
            }

            throw $e;
        }

        // Todos estos resultados responden exactamente igual. Solo el log interno los distingue.
        if ($resultado === 'destino_no_acepta') {
            Bitacora::amistad('enviar', 'rechazado', 'destino_no_acepta', $yo);
        } else {
            Bitacora::amistad('enviar', 'ok', $resultado === 'ok' ? null : $resultado, $yo);
        }

        return redirect('/amigos')->with('aviso', Mensajes::SOLICITUD_ENVIADA);
    }

    /** POST /amigos/solicitudes/{amistad}/aceptar (R-AI-03) */
    public function aceptar(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'aceptar', $amistad, function (int $id, int $yo) {
            $resultado = $this->servicio->aceptar($id, $yo);

            return [Mensajes::SOLICITUD_ACEPTADA, $resultado === 'ya_aceptada' ? 'repetida' : null];
        });
    }

    /** POST /amigos/solicitudes/{amistad}/rechazar (R-AI-04) */
    public function rechazar(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'rechazar', $amistad, function (int $id, int $yo) {
            $resultado = $this->servicio->rechazar($id, $yo);

            return [Mensajes::SOLICITUD_RECHAZADA, $resultado === 'ya_rechazada' ? 'repetida' : null];
        });
    }

    /** POST /amigos/solicitudes/{amistad}/cancelar (R-AI-05) */
    public function cancelar(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'cancelar', $amistad, function (int $id, int $yo) {
            $this->servicio->cancelar($id, $yo);

            return [Mensajes::SOLICITUD_CANCELADA, null];
        });
    }

    /** POST /amigos/{amistad}/eliminar (R-AI-06) */
    public function eliminar(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'eliminar', $amistad, function (int $id, int $yo) {
            $this->servicio->eliminar($id, $yo);

            return [Mensajes::AMISTAD_ELIMINADA, null];
        });
    }

    /**
     * Pasos 4 a 7 del envío: validar uno solo de apodo o código, buscar la cuenta y enviar.
     * Lanza ErrorDeRegla (302 en los errores de campo, 409 en los de estado).
     */
    private function procesarEnvio(int $yo, mixed $apodoCrudo, mixed $codigoCrudo): string
    {
        $tieneApodo = $apodoCrudo !== null;
        $tieneCodigo = $codigoCrudo !== null;

        if ($tieneApodo === $tieneCodigo) {
            throw ErrorDeRegla::campo('destino_invalido', Mensajes::DESTINO_INVALIDO);
        }

        if ($tieneApodo) {
            $apodo = ReglasCuenta::normalizarApodo($apodoCrudo);
            if (! ReglasCuenta::apodoValido($apodo)) {
                throw ErrorDeRegla::campo('apodo_invalido', Mensajes::APODO_INVALIDO);
            }
        } else {
            $codigo = is_string($codigoCrudo) ? CodigoAmigo::normalizar($codigoCrudo) : null;
            if ($codigo === null) {
                throw ErrorDeRegla::campo('codigo_invalido', Mensajes::CODIGO_INVALIDO);
            }
        }

        // Primer uso: el código propio se genera si todavía no existe (RN-AI-02).
        CodigoAmigo::de($yo);

        // Una sola consulta, con el valor como parámetro. El apodo se compara en la base, sin distinguir mayúsculas.
        $otro = $tieneApodo
            ? DB::table('users')->whereRaw('lower(apodo) = lower(?)', [$apodo])->value('id')
            : DB::table('users')->where('codigo_amigo', $codigo)->value('id');

        if ($otro === null) {
            throw $tieneApodo
                ? ErrorDeRegla::campo('apodo_inexistente', Mensajes::APODO_INEXISTENTE)
                : ErrorDeRegla::campo('codigo_inexistente', Mensajes::CODIGO_INEXISTENTE);
        }

        if ((int) $otro === $yo) {
            throw $tieneApodo
                ? ErrorDeRegla::campo('apodo_propio', Mensajes::A_UNO_MISMO)
                : ErrorDeRegla::campo('codigo_propio', Mensajes::A_UNO_MISMO);
        }

        return $this->servicio->enviar($yo, (int) $otro);
    }
}
