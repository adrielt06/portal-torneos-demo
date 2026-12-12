<?php

namespace App\Http\Controllers\Admin;

use App\Amistades\Ayudas;
use App\Amistades\Bitacora;
use App\Amistades\ErrorDeRegla;
use App\Asistente\Servicio\Claves;
use App\Cuentas\ReglasCuenta;
use App\Excepciones\FallaDeBase;
use App\Http\Controllers\Controller;
use App\Support\Panel\AnalizadorReglamento;
use App\Support\Panel\AnalisisReglamento;
use App\Support\Panel\DatosPanel;
use App\Support\Panel\MensajesPanel;
use App\Support\Panel\ServicioPanel;
use App\Support\Panel\ValidadorTorneo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Panel del administrador de torneos (contrato panel-administrador.md). Páginas Blade, no una API.
 * Las rutas van en el grupo auth + SoloAdministrador (el rol se lee de la base en cada pedido; el CSRF lo
 * exige el grupo web antes que la sesión). Orden de cada POST (RN-PA-08): contar el pedido en el límite,
 * validar slug e inscripción (404), validar campos (302), transacción con el torneo bloqueado, COMMIT y
 * recién después el log y la respuesta. No llama a la IA ni a ningún servicio externo.
 *
 * Variables de las vistas: ver el comentario de cada método vista*().
 */
class TorneosAdminController extends Controller
{
    private const TOPE_POST_HORA = 60;

    private const TOPE_PREVIAS_HORA = 120;

    public function __construct(private readonly ServicioPanel $servicio) {}

    // ------------------------------------------------------------------ GET

    /** R-PA-01 */
    public function index(Request $request): View
    {
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaIndex($error, $aviso, $anterior);
    }

    /** R-PA-02 */
    public function nuevo(Request $request): View
    {
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaCrear($error, $aviso, $anterior ?? []);
    }

    /** R-PA-04 */
    public function editarFormulario(Request $request, string $slug): View
    {
        $torneo = $this->torneo($slug);
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaEditar($torneo, $error, $aviso, $anterior);
    }

    /** R-PA-06 */
    public function inscriptos(Request $request, string $slug): View
    {
        $torneo = $this->torneo($slug);
        [$error, $aviso, $anterior] = $this->flash($request);

        return $this->vistaInscriptos($torneo, $error, $aviso, $anterior);
    }

    /** R-PA-09 */
    public function reglamentoFormulario(Request $request, string $slug): View
    {
        $torneo = $this->torneo($slug);
        [$error, $aviso] = $this->flash($request);

        return $this->vistaReglamento($torneo, $error, $aviso, null, null, null);
    }

    // ------------------------------------------------------------------ POST

    /** R-PA-03 */
    public function crear(Request $request): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            'crear',
            null,
            function (?object $torneo, int $yo) use ($request) {
                $datos = ValidadorTorneo::validar($request->post(), true);
                [$resultado, $slug] = $this->servicio->crear($datos);

                return [
                    redirect('/admin/torneos/'.$slug.'/reglamento')->with('aviso', $resultado === 'repetida' ? MensajesPanel::CREADO_REPETIDO : MensajesPanel::CREADO),
                    $resultado === 'repetida' ? 'repetida' : null,
                    $slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos/nuevo',
                DatosPanel::valoresEscritos($request->post()),
                [],
                fn (array $error) => $this->vistaCrear($error, null, DatosPanel::valoresEscritos($request->post())),
            ),
        );
    }

    /** R-PA-05 */
    public function editar(Request $request, string $slug): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            'editar',
            $slug,
            function (object $torneo) use ($request) {
                $datos = ValidadorTorneo::validar($request->post(), false);
                $resultado = $this->servicio->editar((int) $torneo->id, $datos);

                return [
                    redirect('/admin/torneos/'.$torneo->slug.'/editar')->with('aviso', $resultado === 'guardado' ? MensajesPanel::EDITADO : MensajesPanel::SIN_CAMBIOS),
                    $resultado === 'guardado' ? null : 'sin_cambios',
                    $torneo->slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos/'.$slug.'/editar',
                DatosPanel::valoresEscritos($request->post()),
                [],
                fn (array $error) => $this->vistaEditar($torneo, $error, null, DatosPanel::valoresEscritos($request->post())),
                $torneo,
            ),
        );
    }

    /** R-PA-07 */
    public function cancelar(Request $request, string $slug): Response|RedirectResponse
    {
        $anterior = ['slug' => $slug, 'motivo' => ReglasCuenta::textoParaFormulario($request->post('motivo'), 300, 1200) ?? ''];

        return $this->ejecutar(
            $request,
            'cancelar',
            $slug,
            function (object $torneo, int $yo) use ($request) {
                // Un torneo que nunca se publicó se cancela sin motivo; si se escribe, se valida igual.
                $motivo = ValidadorTorneo::motivo($request->post('motivo'), $torneo->publicado_en === null, MensajesPanel::CANCELAR_MOTIVO);
                if ($request->post('confirmar') !== '1') {
                    throw ErrorDeRegla::campo('confirmacion_requerida', MensajesPanel::CANCELAR_CONFIRMAR);
                }

                $resultado = $this->servicio->cancelar((int) $torneo->id, $yo, $motivo);

                return [
                    redirect('/admin/torneos')->with('aviso', $resultado === 'ok' ? MensajesPanel::CANCELADO : MensajesPanel::CANCELADO_REPETIDO),
                    $resultado === 'ok' ? null : 'repetida',
                    $torneo->slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos',
                $anterior,
                ['slug' => $slug, 'accion' => 'cancelar'],
                fn (array $error) => $this->vistaIndex($error, null, $anterior),
            ),
        );
    }

    /** R-PA-08 */
    public function descalificar(Request $request, string $slug, string $inscripcion): Response|RedirectResponse
    {
        $id = Ayudas::id($inscripcion);
        $anterior = ['inscripcion_id' => $id ?? 0, 'motivo' => ReglasCuenta::textoParaFormulario($request->post('motivo'), 300, 1200) ?? ''];

        return $this->ejecutar(
            $request,
            'descalificar',
            $slug,
            function (object $torneo, int $yo) use ($request, $id) {
                // El número tiene que existir y ser de este torneo: si no, 404 igual.
                if ($id === null || DB::selectOne('SELECT 1 AS x FROM inscripciones WHERE id = ? AND torneo_id = ?', [$id, $torneo->id]) === null) {
                    abort(404);
                }

                $motivo = ValidadorTorneo::motivo($request->post('motivo'), false, MensajesPanel::DESCALIFICAR_MOTIVO);
                if ($request->post('confirmar') !== '1') {
                    throw ErrorDeRegla::campo('confirmacion_requerida', MensajesPanel::DESCALIFICAR_CONFIRMAR);
                }

                $resultado = $this->servicio->descalificar((int) $torneo->id, $id, $yo, (string) $motivo);

                return [
                    redirect('/admin/torneos/'.$torneo->slug.'/inscriptos')->with('aviso', match ($resultado) {
                        'libre' => MensajesPanel::DESCALIFICADO_LIBRE,
                        'ocupado' => MensajesPanel::DESCALIFICADO_OCUPADO,
                        default => MensajesPanel::DESCALIFICADO_REPETIDO,
                    }),
                    $resultado === 'ya_descalificada' ? 'repetida' : null,
                    $torneo->slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos/'.$slug.'/inscriptos',
                $anterior,
                ['inscripcion_id' => $id ?? 0],
                fn (array $error) => $this->vistaInscriptos($torneo, $error, null, $anterior),
                $torneo,
            ),
        );
    }

    /** R-PA-10: no guarda nada y siempre responde 200 (los errores del texto van en la vista previa). */
    public function vistaPrevia(Request $request, string $slug): Response|RedirectResponse
    {
        $texto = $this->textoPegado($request);

        return $this->ejecutar(
            $request,
            'reglamento_previsualizar',
            $slug,
            function (object $torneo) use ($request, $texto) {
                $analisis = AnalizadorReglamento::analizar($texto);
                $vista = $this->vistaReglamento($torneo, null, null, $texto, $this->versionBase($request), $analisis);

                return [response($vista->render(), 200), null, $torneo->slug];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos/'.$slug.'/reglamento',
                [],
                [],
                fn (array $error) => $this->vistaReglamento($torneo, $error, null, $texto, $this->versionBase($request), null),
                $torneo,
            ),
            true,
        );
    }

    /** R-PA-11 */
    public function guardarReglamento(Request $request, string $slug): Response|RedirectResponse
    {
        $texto = $this->textoPegado($request);
        $analisis = null;

        return $this->ejecutar(
            $request,
            'reglamento_guardar',
            $slug,
            function (object $torneo) use ($request, $texto, &$analisis) {
                // El análisis es CPU local y va antes de abrir la transacción. El servidor no confía en la vista previa.
                $analisis = AnalizadorReglamento::analizar($texto);
                [$resultado, $version] = $this->servicio->guardarReglamento((int) $torneo->id, $analisis, $this->versionBase($request));

                return [
                    redirect('/admin/torneos/'.$torneo->slug.'/reglamento')->with(
                        'aviso',
                        $resultado === 'guardado' ? sprintf(MensajesPanel::REGLAMENTO_GUARDADO, $version) : MensajesPanel::SIN_CAMBIOS
                    ),
                    $resultado === 'guardado' ? null : 'sin_cambios',
                    $torneo->slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos/'.$slug.'/reglamento',
                [],
                [],
                fn (array $error) => $this->vistaReglamento(
                    $torneo,
                    $error,
                    null,
                    $texto,
                    $this->versionBase($request),
                    // Se recalcula (el closure de la operación no comparte el valor con esta función).
                    $e->codigo === 'reglamento_invalido' ? AnalizadorReglamento::analizar($texto) : null,
                ),
                $torneo,
            ),
        );
    }

    /** R-PA-12 */
    public function publicar(Request $request, string $slug): Response|RedirectResponse
    {
        return $this->ejecutar(
            $request,
            'publicar',
            $slug,
            function (object $torneo) use ($request) {
                if ($request->post('confirmar') !== '1') {
                    throw ErrorDeRegla::campo('confirmacion_requerida', MensajesPanel::PUBLICAR_CONFIRMAR);
                }

                $resultado = $this->servicio->publicar((int) $torneo->id);

                return [
                    redirect('/admin/torneos')->with('aviso', $resultado === 'publicado' ? MensajesPanel::PUBLICADO : MensajesPanel::PUBLICADO_REPETIDO),
                    $resultado === 'publicado' ? null : 'repetida',
                    $torneo->slug,
                ];
            },
            fn (?object $torneo, ErrorDeRegla $e) => $this->error(
                $e,
                '/admin/torneos',
                null,
                ['slug' => $slug, 'accion' => 'publicar'],
                fn (array $error) => $this->vistaIndex($error, null, null),
            ),
        );
    }

    // ------------------------------------------------------------------ pasos comunes

    /**
     * Orden de RN-PA-08 desde el paso 4. El CSRF, la sesión y el rol ya los resolvieron el grupo web y los
     * middleware de la ruta. La operación devuelve [respuesta, motivo para el log o null, slug para el log o null].
     * Un 404 de slug o de inscripción responde sin registrar el slug pedido (es texto del pedido).
     *
     * @param  callable(?object, int): array{0: Response|RedirectResponse, 1: ?string, 2: ?string}  $operacion
     * @param  callable(?object, ErrorDeRegla): (Response|RedirectResponse)  $fallo
     */
    private function ejecutar(Request $request, string $accion, ?string $slug, callable $operacion, callable $fallo, bool $esVistaPrevia = false): Response|RedirectResponse
    {
        $yo = (int) $request->user()->getKey();
        $torneo = null;

        // 4. Cuenta el pedido, válido o no. Las vistas previas tienen su propio contador.
        $segundos = $esVistaPrevia
            ? Ayudas::limite('limite:panel_previa:'.$yo, self::TOPE_PREVIAS_HORA)
            : Ayudas::limite('limite:panel:'.$yo, self::TOPE_POST_HORA);

        try {
            if ($segundos !== null) {
                throw ErrorDeRegla::limite($segundos);
            }

            // 5. Slug y torneo (404). 6 a 9 los hace la operación.
            if ($slug !== null) {
                $torneo = $this->torneo($slug);
            }
            [$respuesta, $motivo, $slugLog] = $operacion($torneo, $yo);
        } catch (ErrorDeRegla $e) {
            Bitacora::torneoAdmin($accion, $e->http === 503 ? 'fallido' : 'rechazado', $e->codigo, $yo, $torneo?->slug);

            if ($slug !== null && $torneo === null) {
                $torneo = DatosPanel::torneo($slug);
                if ($torneo === null) {
                    // Límite superado con un slug que no existe: página de error sin datos del torneo.
                    return response(
                        view('errors.'.($e->http === 503 ? '503' : '429'), ['mensaje' => $e->getMessage()])->render(),
                        $e->http,
                        $e->cabeceras
                    );
                }
            }

            return $fallo($torneo, $e);
        } catch (HttpException $e) {
            Bitacora::torneoAdmin($accion, 'rechazado', 'no_encontrado', $yo, null);

            throw $e;
        } catch (Throwable $e) {
            if (FallaDeBase::es($e)) {
                Bitacora::torneoAdmin($accion, 'fallido', 'base', $yo, $torneo?->slug);
            }

            throw $e;
        }

        // 9. Recién después del COMMIT: log y respuesta.
        Bitacora::torneoAdmin($accion, 'ok', $motivo, $yo, $slugLog);

        return $respuesta;
    }

    /**
     * Respuesta de un error: los de campo (302) vuelven a la página de origen con el error y lo escrito;
     * 409, 422, 429 y 503 muestran la misma página con ese estado y sus cabeceras.
     *
     * @param  array<string, mixed>|null  $anterior
     * @param  array<string, mixed>  $extra  claves extra del error (slug, accion, inscripcion_id)
     * @param  callable(array<string, mixed>): View  $vista
     */
    private function error(ErrorDeRegla $e, string $origen, ?array $anterior, array $extra, callable $vista, mixed $torneo = null): Response|RedirectResponse
    {
        $error = $e->paraPagina() + $extra;

        if ($e->redirige()) {
            return redirect($origen)->with('error', $error)->with('anterior', $anterior ?? []);
        }

        return response($vista($error)->render(), $e->http, $e->cabeceras);
    }

    /** {slug}: formato `^[a-z0-9-]{1,60}$` y existente (también en borrador); si no, 404. */
    private function torneo(string $slug): object
    {
        return DatosPanel::torneo($slug) ?? abort(404);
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

    private function textoPegado(Request $request): string
    {
        $texto = $request->post('reglamento_texto');

        return is_string($texto) ? $texto : '';
    }

    /** `version_base`: entero >= 0 en texto. Ausente o inválido da null (no coincide con ninguna versión). */
    private function versionBase(Request $request): ?int
    {
        $valor = $request->post('version_base');

        return is_string($valor) && preg_match('/\A[0-9]{1,9}\z/', $valor) === 1 ? (int) $valor : null;
    }

    // ------------------------------------------------------------------ vistas

    /**
     * admin.torneos.index: torneos (lista de arrays: slug, nombre, disciplina, fecha_inicio dd/mm/aaaa, estado,
     * ocupan, cupo, reglamento_version, puede_editar, puede_cancelar, puede_publicar), aviso, error (con
     * slug y accion en cancelar y publicar) y anterior (['slug', 'motivo']).
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>|null  $anterior
     */
    private function vistaIndex(?array $error, ?string $aviso, ?array $anterior): View
    {
        return view('admin.torneos.index', [
            'torneos' => DatosPanel::lista(),
            'aviso' => $aviso,
            'error' => $error,
            'anterior' => $anterior,
        ]);
    }

    /**
     * admin.torneos.crear: claveEnvio (UUID v4 nuevo en cada carga), anterior (lo escrito), aviso y error.
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>  $anterior
     */
    private function vistaCrear(?array $error, ?string $aviso, array $anterior): View
    {
        return view('admin.torneos.crear', [
            'claveEnvio' => Claves::nueva(),
            'anterior' => $anterior,
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }

    /**
     * admin.torneos.editar: torneo (slug, nombre, estado, cancelado_motivo, cancelado_en, tiene_inscripciones),
     * valores (lo guardado o lo escrito tras un error), aviso y error.
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>|null  $escritos
     */
    private function vistaEditar(object $torneo, ?array $error, ?string $aviso, ?array $escritos): View
    {
        $datos = DatosPanel::edicion($torneo);

        return view('admin.torneos.editar', [
            'torneo' => $datos['torneo'],
            'valores' => $escritos ?? $datos['valores'],
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }

    /**
     * admin.torneos.inscriptos: torneo, inscripciones, truncado, aviso, error (con inscripcion_id) y
     * anterior (['inscripcion_id', 'motivo']).
     *
     * @param  array<string, mixed>|null  $error
     * @param  array<string, mixed>|null  $anterior
     */
    private function vistaInscriptos(object $torneo, ?array $error, ?string $aviso, ?array $anterior): View
    {
        return view('admin.torneos.inscriptos', DatosPanel::inscriptos($torneo) + [
            'aviso' => $aviso,
            'error' => $error,
            'anterior' => $anterior,
        ]);
    }

    /**
     * admin.torneos.reglamento: torneo (slug, nombre, estado, version_vigente, solo_lectura, puede_publicar),
     * texto (lo pegado o el vigente reconstruido), versionBase, vistaPrevia (null o el análisis), aviso y error.
     *
     * @param  array<string, mixed>|null  $error
     */
    private function vistaReglamento(object $torneo, ?array $error, ?string $aviso, ?string $texto, ?int $versionBase, ?AnalisisReglamento $analisis): View
    {
        $datos = DatosPanel::reglamento($torneo);

        return view('admin.torneos.reglamento', [
            'torneo' => $datos['torneo'],
            'texto' => $texto ?? $datos['texto'],
            'versionBase' => $versionBase ?? $datos['versionBase'],
            'vistaPrevia' => $analisis?->paraVista(),
            'aviso' => $aviso,
            'error' => $error,
        ]);
    }
}
