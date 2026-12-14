<?php

namespace App\Http\Controllers\Admin;

use App\Amistades\Ayudas;
use App\Amistades\ErrorDeRegla;
use App\Asistente\Servicio\Claves;
use App\Excepciones\FallaDeBase;
use App\Http\Controllers\Controller;
use App\Models\Publicacion;
use App\Publicaciones\BitacoraPublicaciones;
use App\Publicaciones\MensajesPublicaciones;
use App\Publicaciones\ServicioPublicaciones;
use App\Publicaciones\ValidadorPublicacion;
use App\Support\HoraArgentina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Administración de publicaciones (contrato publicaciones.md, R-PU-04 a R-PU-10). Páginas Blade, no una API.
 * Las rutas van en el grupo auth + SoloAdministrador (CSRF y sesión los resuelven el grupo web y los middleware).
 * Orden de cada POST (RN-PU-01): contar el pedido en el límite, validar {id} y buscar la fila (404), validar
 * campos (302), transacción con bloqueo, COMMIT y recién después el log y la respuesta. Sin IA ni red.
 */
class PublicacionesAdminController extends Controller
{
    private const TOPE_POST_HORA = 60;

    public function __construct(private readonly ServicioPublicaciones $servicio) {}

    // ------------------------------------------------------------------ GET

    /** R-PU-04 */
    public function index(Request $request): View
    {
        [$error, $aviso] = $this->flash($request);

        return $this->vistaIndex($error, $aviso);
    }

    /** R-PU-05 */
    public function nueva(Request $request): View
    {
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaCrear($error, $aviso, $anterior ?? []);
    }

    /** R-PU-07 */
    public function editarFormulario(Request $request, string $id): View
    {
        $publicacion = $this->buscar($id);
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaEditar($publicacion, $error, $aviso, $anterior);
    }

    // ------------------------------------------------------------------ POST

    /** R-PU-06 */
    public function guardar(Request $request): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            'crear',
            null,
            function (?Publicacion $p, int $yo) use ($request) {
                $datos = ValidadorPublicacion::validar($request->post(), null);
                $resultado = $this->servicio->crear($datos, $yo);

                return [
                    redirect('/admin/publicaciones')->with('aviso', $resultado === 'repetida' ? MensajesPublicaciones::CREADA_REPETIDA : MensajesPublicaciones::CREADA),
                    $resultado === 'repetida' ? 'repetida' : null,
                    $datos['tipo'],
                ];
            },
            fn (?Publicacion $p, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/publicaciones/nueva',
                $this->escritos($request),
                fn (array $error) => $this->vistaCrear($error, null, $this->escritos($request)),
            ),
        );
    }

    /** R-PU-08 */
    public function actualizar(Request $request, string $id): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            'editar',
            $id,
            function (Publicacion $p) use ($request) {
                $datos = ValidadorPublicacion::validar($request->post(), (string) $p->tipo);
                $resultado = $this->servicio->editar((int) $p->id, $datos);

                return [
                    redirect('/admin/publicaciones')->with('aviso', $resultado === 'guardado' ? MensajesPublicaciones::EDITADA : MensajesPublicaciones::SIN_CAMBIOS),
                    $resultado === 'guardado' ? null : 'sin_cambios',
                    (string) $p->tipo,
                ];
            },
            fn (?Publicacion $p, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/publicaciones/'.($p?->id ?? 0).'/editar',
                $this->escritos($request),
                // 409 (y 429 o 503): se conserva lo escrito y la versión vieja que se envió.
                fn (array $error) => $this->vistaEditar($this->recargar($p, $id), $error, null, $this->escritos($request)),
            ),
        );
    }

    /** R-PU-09 */
    public function ocultar(Request $request, string $id): Response|RedirectResponse
    {
        return $this->cambiarVisibilidad($request, $id, true);
    }

    /** R-PU-10 */
    public function mostrar(Request $request, string $id): Response|RedirectResponse
    {
        return $this->cambiarVisibilidad($request, $id, false);
    }

    private function cambiarVisibilidad(Request $request, string $id, bool $ocultar): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            $ocultar ? 'ocultar' : 'mostrar',
            $id,
            function (Publicacion $p) use ($ocultar) {
                $resultado = $this->servicio->cambiarVisibilidad((int) $p->id, $ocultar);
                $repetida = $resultado === 'repetida';

                return [
                    redirect('/admin/publicaciones')->with('aviso', match (true) {
                        $ocultar && $repetida => MensajesPublicaciones::YA_OCULTA,
                        $ocultar => MensajesPublicaciones::OCULTADA,
                        $repetida => MensajesPublicaciones::YA_VISIBLE,
                        default => MensajesPublicaciones::VISIBLE,
                    }),
                    $repetida ? 'repetida' : null,
                    (string) $p->tipo,
                ];
            },
            fn (?Publicacion $p, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/publicaciones',
                null,
                fn (array $error) => $this->vistaIndex($error, null),
            ),
        );
    }

    // ------------------------------------------------------------------ pasos comunes

    /**
     * Orden de RN-PU-01 desde el paso 4. La operación devuelve [respuesta, motivo para el log o null, tipo para el log].
     * Un 404 responde sin registrar el número pedido (es texto del pedido).
     *
     * @param  callable(?Publicacion, int): array{0: Response|RedirectResponse, 1: ?string, 2: ?string}  $operacion
     * @param  callable(?Publicacion, ErrorDeRegla): (Response|RedirectResponse)  $fallo
     */
    private function ejecutar(Request $request, string $accion, ?string $id, callable $operacion, callable $fallo): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();
        $publicacion = null;

        // 4. Cuenta el pedido, válido o no. Contador propio, independiente del panel de torneos.
        $segundos = Ayudas::limite('limite:publicaciones:'.$yo, self::TOPE_POST_HORA);

        try {
            if ($segundos !== null) {
                throw ErrorDeRegla::limite($segundos);
            }

            // 5. {id} y fila (404). 6 a 9 los hace la operación.
            if ($id !== null) {
                $publicacion = $this->buscar($id);
            }
            [$respuesta, $motivo, $tipoLog] = $operacion($publicacion, $yo);
        } catch (ErrorDeRegla $e) {
            BitacoraPublicaciones::registrar($accion, $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo, $publicacion?->tipo ?? $this->tipoPedido($request, $accion));

            if ($id !== null && $publicacion === null) {
                $publicacion = $this->encontrar($id);
                if ($publicacion === null) {
                    // Límite superado con un número que no existe: página de error sin datos.
                    return response(
                        view('errors.'.($e->http === 503 ? '503' : '429'), ['mensaje' => $e->getMessage()])->render(),
                        $e->http,
                        $e->cabeceras
                    );
                }
            }

            return $fallo($publicacion, $e);
        } catch (HttpException $e) {
            BitacoraPublicaciones::registrar($accion, 'rechazado', 'no_encontrado', $yo, null);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                BitacoraPublicaciones::registrar($accion, 'fallido', 'base', $yo, $publicacion?->tipo);
            }

            throw $e;
        }

        // 9. Recién después del COMMIT: log y respuesta.
        BitacoraPublicaciones::registrar($accion, 'ok', $motivo, $yo, $tipoLog);

        return $respuesta;
    }

    /**
     * Los errores de campo (302) vuelven a la página de origen con el error y lo escrito; 409, 429 y 503
     * muestran la misma página con ese estado y sus cabeceras.
     *
     * @param  array<string, mixed>|null  $anterior
     * @param  callable(array<string, mixed>): View  $vista
     */
    private function error(ErrorDeRegla $e, string $origen, ?array $anterior, callable $vista): Response|RedirectResponse
    {
        $error = $e->paraPagina();

        if ($e->redirige()) {
            return redirect($origen)->with('error', $error)->with('anterior', $anterior ?? []);
        }

        return response($vista($error)->render(), $e->http, $e->cabeceras);
    }

    /** {id}: entero positivo y existente; si no, 404. */
    private function buscar(string $id): Publicacion
    {
        return $this->encontrar($id) ?? abort(404);
    }

    private function encontrar(string $id): ?Publicacion
    {
        $numero = Ayudas::id($id);

        return $numero === null ? null : Publicacion::query()->with('torneo:id,nombre')->find($numero);
    }

    /** Fila actual para volver a mostrar la página de edición tras un 409, 429 o 503. */
    private function recargar(?Publicacion $p, string $id): Publicacion
    {
        return $this->encontrar($id) ?? $p ?? abort(404);
    }

    /** El tipo pedido solo se registra si es uno de los tres valores fijos (nunca texto libre). */
    private function tipoPedido(Request $request, string $accion): ?string
    {
        $tipo = $request->post('tipo');

        return $accion === 'crear' && is_string($tipo) && in_array($tipo, Publicacion::TIPOS, true) ? $tipo : null;
    }

    /**
     * @return array{0: ?array<string, mixed>, 1: ?string, 2: ?array<string, mixed>}
     */
    private function flash(Request $request): array
    {
        $sesion = $request->session();
        $error = $sesion->get('error');
        $aviso = $sesion->get('aviso');
        $anterior = $sesion->get('anterior');

        return [
            is_array($error) ? $error : null,
            is_string($aviso) ? $aviso : null,
            is_array($anterior) && $anterior !== [] ? $anterior : null,
        ];
    }

    /**
     * Lo escrito en el formulario (solo los campos del contrato) para volver a mostrarlo.
     *
     * @return array<string, string>
     */
    private function escritos(Request $request): array
    {
        $post = $request->post();
        $texto = fn (string $campo, int $max) => is_string($post[$campo] ?? null) ? mb_substr($post[$campo], 0, $max) : '';

        return [
            'tipo' => $texto('tipo', 20),
            'titulo' => $texto('titulo', 200),
            'texto' => $texto('texto', 4000),
            'fecha_evento' => $texto('fecha_evento', 30),
            'torneo' => $texto('torneo', 60),
            'version_base' => $texto('version_base', 12),
        ];
    }

    // ------------------------------------------------------------------ vistas

    /**
     * admin.publicaciones.index: publicaciones (lista de id, tipo, titulo, torneo nombre o null, fecha_evento
     * texto o null, oculta bool; de la más nueva a la más vieja), aviso y error (null o ['codigo','mensaje']).
     *
     * @param  array<string, mixed>|null  $error
     */
    private function vistaIndex(?array $error, ?string $aviso): View
    {
        $filas = Publicacion::query()->with('torneo:id,nombre')
            ->orderByDesc('creado_en')->orderByDesc('id')
            ->limit(ServicioPublicaciones::TOPE)->get();

        return view('admin.publicaciones.index', [
            'publicaciones' => $filas->map(fn (Publicacion $p) => [
                'id' => (int) $p->id,
                'tipo' => (string) $p->tipo,
                'titulo' => (string) $p->titulo,
                'torneo' => $p->torneo?->nombre,
                'fecha_evento' => $p->fecha_evento === null ? null : HoraArgentina::completa($p->fecha_evento),
                'oculta' => $p->oculta_en !== null,
            ])->all(),
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }

    /**
     * admin.publicaciones.crear: clave_envio y claveEnvio (UUID v4 nuevo en cada carga), torneos (lista de
     * slug, nombre, estado; todos, también borradores), anterior (lo escrito), aviso y error.
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>  $anterior
     */
    private function vistaCrear(?array $error, ?string $aviso, array $anterior): View
    {
        $clave = Claves::nueva();
        $torneos = DB::table('torneos')->orderBy('nombre')->orderBy('id')->limit(100)->get(['slug', 'nombre', 'estado'])
            ->map(fn ($t) => ['slug' => (string) $t->slug, 'nombre' => (string) $t->nombre, 'estado' => (string) $t->estado])
            ->all();

        return view('admin.publicaciones.crear', [
            'clave_envio' => $clave,
            'claveEnvio' => $clave,
            'torneos' => $torneos,
            'anterior' => $anterior,
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }

    /**
     * admin.publicaciones.editar: publicacion (id, tipo, titulo, texto, fecha_evento datetime-local en hora de
     * Argentina o '', torneo nombre o null, oculta, version), anterior, aviso y error. Con lo escrito
     * (tras un error), titulo, texto y fecha_evento son lo escrito y version es la versión base enviada.
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>|null  $escritos
     */
    private function vistaEditar(Publicacion $p, ?array $error, ?string $aviso, ?array $escritos): View
    {
        $version = (int) $p->version;
        if ($escritos !== null) {
            $base = $escritos['version_base'] ?? null;
            if (is_string($base) && preg_match('/\A[1-9][0-9]{0,8}\z/', $base) === 1) {
                $version = (int) $base;
            }
        }
        $evento = $p->tipo === Publicacion::TIPO_EVENTO;

        return view('admin.publicaciones.editar', [
            'publicacion' => [
                'id' => (int) $p->id,
                'tipo' => (string) $p->tipo,
                'titulo' => $escritos !== null && is_string($escritos['titulo'] ?? null) ? $escritos['titulo'] : (string) $p->titulo,
                'texto' => $escritos !== null && is_string($escritos['texto'] ?? null) ? $escritos['texto'] : (string) $p->texto,
                'fecha_evento' => $evento && $escritos !== null && is_string($escritos['fecha_evento'] ?? null)
                    ? $escritos['fecha_evento']
                    : ServicioPublicaciones::campoFecha($p),
                'torneo' => $p->torneo?->nombre,
                'oculta' => $p->oculta_en !== null,
                'version' => $version,
            ],
            'anterior' => $escritos ?? [],
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }
}
