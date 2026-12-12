<?php

namespace App\Http\Controllers;

use App\Amistades\Ayudas;
use App\Amistades\Bitacora;
use App\Amistades\ErrorDeRegla;
use App\Amistades\Mensajes;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\FallaDeBase;
use App\Inscripciones\MisInscripciones;
use App\Inscripciones\PaginaInscripcion;
use App\Inscripciones\ServicioInscripciones;
use App\Models\Torneo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Inscripción de equipos (contrato amistades-e-inscripcion.md, 8.2). Todas las rutas exigen sesión.
 * El capitán, el torneo, el estado y el rol salen de la sesión, la ruta y las reglas: nunca del pedido.
 *
 * Vista inscripciones.mis: inscripciones (lista, ver App\Inscripciones\MisInscripciones), error
 * (null o ['codigo' => data-error, 'mensaje' => ...]) y aviso (null o texto para data-aviso).
 */
class InscripcionesController extends Controller
{
    private const TOPE_INSCRIPCIONES = 10;

    private const TOPE_BAJAS_Y_SALIDAS = 20;

    public function __construct(private readonly ServicioInscripciones $servicio) {}

    /** GET /torneos/{slug}/inscripcion (R-AI-07) */
    public function formulario(Request $request, string $slug): View
    {
        $torneo = $this->torneo($slug);
        $sesion = $request->session();
        $error = $sesion->get('error');
        $anterior = $sesion->get('anterior');
        $aviso = $sesion->get('aviso');

        return view('inscripciones.formulario', PaginaInscripcion::datos(
            $torneo,
            (int) $request->user()->getKey(),
            is_array($error) ? $error : null,
            is_string($aviso) ? $aviso : null,
            is_array($anterior) ? $anterior : [],
        ));
    }

    /** POST /torneos/{slug}/inscripcion (R-AI-08) */
    public function crear(Request $request, string $slug): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();

        // 3. Cuenta el pedido en el límite de 10 por hora y por cuenta, válido o no. 4. Después se busca el torneo.
        $segundos = Ayudas::limite('limite:inscripcion:'.$yo, self::TOPE_INSCRIPCIONES);
        $torneo = $this->torneo($slug);
        $anterior = $this->valoresAnteriores($request);

        if ($segundos !== null) {
            Bitacora::inscripcion('crear', 'bloqueado', 'limite_usuario', $yo, $torneo->slug);

            return $this->responderFormulario($torneo, $yo, ErrorDeRegla::limite($segundos), $anterior);
        }

        try {
            // 5. Forma y formato, sin tocar la base. 6 a 16. Transacción con el bloqueo del torneo y COMMIT.
            $datos = ServicioInscripciones::validar($torneo, $request->post(), $yo);
            $resultado = $this->servicio->crear($yo, (int) $torneo->getKey(), $datos);
        } catch (ErrorDeRegla $e) {
            Bitacora::inscripcion('crear', $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo, $torneo->slug);

            return $this->responderFormulario($torneo, $yo, $e, $anterior);
        } catch (HttpException $e) {
            Bitacora::inscripcion('crear', 'rechazado', 'no_encontrado', $yo, $torneo->slug);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                Bitacora::inscripcion('crear', 'fallido', 'base', $yo, $torneo->slug);
            }

            throw $e;
        }

        Bitacora::inscripcion('crear', 'ok', $resultado === 'repetida' ? 'repetida' : null, $yo, $torneo->slug);

        return redirect('/torneos/'.$torneo->slug.'/inscripcion')->with(
            'aviso',
            $resultado === 'repetida' ? Mensajes::INSCRIPCION_REPETIDA : Mensajes::INSCRIPCION_CONFIRMADA
        );
    }

    /** GET /mis-inscripciones (R-AI-09) */
    public function mis(Request $request): View
    {
        $sesion = $request->session();
        $error = $sesion->get('error');
        $aviso = $sesion->get('aviso');

        return $this->vistaMis(
            (int) $request->user()->getKey(),
            is_array($error) ? $error : null,
            is_string($aviso) ? $aviso : null,
        );
    }

    /** POST /inscripciones/{inscripcion}/baja (R-AI-10) */
    public function baja(Request $request, string $inscripcion): Response|RedirectResponse
    {
        return $this->accion($request, 'baja', $inscripcion, function (int $id, int $yo) use ($request) {
            $resultado = $this->servicio->baja($id, $yo, $request->post('confirmar') === '1');

            return $resultado === 'ya_baja' ? [Mensajes::BAJA_REPETIDA, 'repetida'] : [Mensajes::BAJA_OK, null];
        });
    }

    /** POST /inscripciones/{inscripcion}/salir (R-AI-15) */
    public function salir(Request $request, string $inscripcion): Response|RedirectResponse
    {
        return $this->accion($request, 'salir', $inscripcion, function (int $id, int $yo) use ($request) {
            $conBaja = $this->servicio->salir($id, $yo, $request->post('confirmar') === '1');

            return $conBaja ? [Mensajes::SALIDA_CON_BAJA, 'equipo_dado_de_baja'] : [Mensajes::SALIDA_OK, null];
        });
    }

    /**
     * Comparten el límite de 20 por hora y por cuenta. La operación devuelve [aviso, motivo|null].
     *
     * @param  callable(int, int): array{0: string, 1: string|null}  $operacion
     */
    private function accion(Request $request, string $accion, string $numero, callable $operacion): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();

        $segundos = Ayudas::limite('limite:baja_salida:'.$yo, self::TOPE_BAJAS_Y_SALIDAS);
        if ($segundos !== null) {
            Bitacora::inscripcion($accion, 'bloqueado', 'limite_usuario', $yo, null);

            return $this->responderMis($yo, ErrorDeRegla::limite($segundos));
        }

        try {
            $id = Ayudas::id($numero) ?? abort(404);
            [$aviso, $motivo] = $operacion($id, $yo);
        } catch (ErrorDeRegla $e) {
            Bitacora::inscripcion($accion, $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo, $this->servicio->torneo);

            return $this->responderMis($yo, $e);
        } catch (HttpException $e) {
            Bitacora::inscripcion($accion, 'rechazado', 'no_encontrado', $yo, $this->servicio->torneo);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                Bitacora::inscripcion($accion, 'fallido', 'base', $yo, $this->servicio->torneo);
            }

            throw $e;
        }

        Bitacora::inscripcion($accion, 'ok', $motivo, $yo, $this->servicio->torneo);

        return redirect('/mis-inscripciones')->with('aviso', $aviso);
    }

    private function torneo(string $slug): Torneo
    {
        if (preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) !== 1) {
            abort(404);
        }

        // Un borrador no existe para el público: 404 (RN-PA-03).
        return Torneo::query()->where('slug', $slug)->whereNotNull('publicado_en')->firstOr(fn () => abort(404));
    }

    /**
     * @param  array<string, mixed>  $anterior
     */
    private function responderFormulario(Torneo $torneo, int $yo, ErrorDeRegla $e, array $anterior): Response|RedirectResponse
    {
        if ($e->redirige()) {
            return redirect('/torneos/'.$torneo->slug.'/inscripcion')->with('error', $e->paraPagina())->with('anterior', $anterior);
        }

        $vista = view('inscripciones.formulario', PaginaInscripcion::datos($torneo, $yo, $e->paraPagina(), null, $anterior));

        return response($vista->render(), $e->http, $e->cabeceras);
    }

    private function responderMis(int $yo, ErrorDeRegla $e): Response|RedirectResponse
    {
        if ($e->redirige()) {
            return redirect('/mis-inscripciones')->with('error', $e->paraPagina());
        }

        return response($this->vistaMis($yo, $e->paraPagina(), null)->render(), $e->http, $e->cabeceras);
    }

    /**
     * @param  array{codigo: string, mensaje: string}|null  $error
     */
    private function vistaMis(int $yo, ?array $error, ?string $aviso): View
    {
        return view('inscripciones.mis', [
            'inscripciones' => MisInscripciones::para($yo),
            'error' => $error,
            'aviso' => $aviso,
        ]);
    }

    /**
     * Valores que vuelven al formulario: solo lo que cabe en los campos. Nunca la clave de envío.
     *
     * @return array<string, mixed>
     */
    private function valoresAnteriores(Request $request): array
    {
        $integrantes = $request->post('integrantes');
        $lista = [];
        if (is_array($integrantes)) {
            foreach (array_slice(array_values($integrantes), 0, 10) as $valor) {
                if (($id = Ayudas::id($valor)) !== null) {
                    $lista[] = $id;
                }
            }
        }

        return array_filter([
            'nombre_equipo' => ReglasCuenta::textoParaFormulario($request->post('nombre_equipo'), 40, 160),
            'integrantes' => $lista === [] ? null : $lista,
            'suplente' => Ayudas::id($request->post('suplente')),
            'acepta_reglamento' => $request->post('acepta_reglamento') === '1' ? '1' : null,
        ], fn ($valor) => $valor !== null);
    }
}
