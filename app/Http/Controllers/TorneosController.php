<?php

namespace App\Http\Controllers;

use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Contadores;
use App\Asistente\Servicio\Claves;
use App\Asistente\Servicio\Puntos\EstadoAsistente;
use App\Asistente\Servicio\RespuestaAsistente;
use App\Asistente\Servicio\Ventanas;
use App\Inscripciones\FichaPublica;
use App\Inscripciones\Participacion;
use App\Models\ConsentimientoAsistente;
use App\Models\Reglamento;
use App\Models\Torneo;
use App\Models\User;
use App\Publicaciones\LecturaPublica;
use App\RespuestasGuardadas\Respaldo;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Páginas de torneos y reglamentos (contrato reglamentos-y-asistente.md, 2.3). Se leen sin sesión.
 * Ninguna llama a la IA. Solo leen: no modifican ni borran torneos, reglamentos ni artículos.
 */
class TorneosController extends Controller
{
    /** GET /torneos */
    public function index(): View
    {
        return view('torneos.index', [
            // Un borrador (y un borrador cancelado: nunca se publicó) no existe para el público (RN-PA-03).
            // Un torneo cancelado que estuvo publicado sigue en la lista; la vista usa $torneo->estado.
            'torneos' => Torneo::query()->whereNotNull('publicado_en')->with('reglamentoVigente')->orderBy('nombre')->get(),
        ]);
    }

    /** GET /torneos/{slug}: reglamento vigente. */
    public function mostrar(string $slug): View
    {
        $torneo = $this->torneo($slug);
        $reglamento = $torneo->reglamentos()->where('vigente', true)->with('articulos')->first();

        // R-AI-11 (contrato amistades-e-inscripcion.md, 8.3): bloque público de inscripciones, con o sin sesión.
        $usuario = Auth::user();
        $usuarioId = $usuario instanceof User ? (int) $usuario->getKey() : null;

        return $this->vista($torneo, $reglamento)
            ->with('inscripcionPublica', FichaPublica::para($torneo, $usuarioId))
            // RN-PA-12: null o ['version', 'url']; solo para quien participa en una inscripción activa.
            ->with('avisoReglamento', $usuarioId === null ? null : Participacion::avisoEnTorneo($usuarioId, (int) $torneo->getKey()));
    }

    /** GET /torneos/{slug}/reglamento/{version}: una versión publicada (vigente o anterior). */
    public function reglamento(string $slug, string $version): View
    {
        $torneo = $this->torneo($slug);

        // Inexistente, no numérica, 0, negativa o demasiado larga: 404.
        if (preg_match('/\A[0-9]{1,9}\z/', $version) !== 1 || (int) $version < 1) {
            abort(404);
        }

        $reglamento = $torneo->reglamentos()->where('version', (int) $version)->with('articulos')->first();
        if ($reglamento === null) {
            abort(404);
        }

        // RN-PA-12: abrir la versión vigente registra la lectura (solo si participa en una inscripción activa).
        $usuario = Auth::user();
        if ($usuario instanceof User) {
            Participacion::registrarLectura((int) $usuario->getKey(), (int) $torneo->getKey(), (int) $reglamento->getKey(), $reglamento->vigente === true);
        }

        return $this->vista($torneo, $reglamento);
    }

    private function torneo(string $slug): Torneo
    {
        if (preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) !== 1) {
            abort(404);
        }

        // Sin fecha de publicación (borrador): 404 para todos, también para el administrador.
        return Torneo::query()->where('slug', $slug)->whereNotNull('publicado_en')->firstOr(fn () => abort(404));
    }

    /**
     * Variables de la vista torneos.mostrar: torneo, reglamento (con articulos, o null), esVigente,
     * haySesion, consentimientoVigente, esAdministrador, claveIdempotencia (UUID v4 nuevo por carga)
     * y restantesHoy (int; null solo cuando no se usa; también para el administrador, D-079). Además:
     * asistenteDisponible (bool; true también en versiones anteriores), asistenteAviso (?string: el
     * texto del 503 cuando no está disponible) y respuestasGuardadas (lista con la forma de
     * App\RespuestasGuardadas\Respaldo; vacía si el asistente está disponible o no hay vigentes).
     */
    private function vista(Torneo $torneo, ?Reglamento $reglamento): View
    {
        $usuario = Auth::user();
        $haySesion = $usuario instanceof User;
        $esAdministrador = $haySesion && $usuario->rol === 'administrador';
        $esVigente = $reglamento !== null && $reglamento->vigente === true;

        $consentimientoVigente = false;
        $restantesHoy = null;

        // Solo la caja del asistente (reglamento vigente) usa estos datos.
        if ($haySesion && $esVigente) {
            $consentimientoVigente = ConsentimientoAsistente::query()
                ->where('usuario_id', $usuario->getKey())
                ->where('version', ConfigAsistente::versionConsentimiento())
                ->exists();

            if ($consentimientoVigente) {
                $usadas = Contadores::cuentaDia((int) $usuario->getKey(), Ventanas::ahora());
                $restantesHoy = max(0, ConfigAsistente::topeCuentaDia($esAdministrador) - $usadas);
            }
        }

        // Estado del asistente (contrato asistente-proteccion, 4.3 y 3.6): solo se LEE, nunca se
        // reserva la prueba de reapertura ni se llama a la IA. Con o sin sesión y con o sin consentimiento.
        $asistenteDisponible = true;
        $asistenteAviso = null;
        $respuestasGuardadas = [];

        if ($esVigente) {
            if (! ConfigAsistente::habilitado()) {
                $asistenteDisponible = false;
                $asistenteAviso = RespuestaAsistente::MENSAJE_APAGADO;
            } elseif (app(EstadoAsistente::class)->leer()->causa() !== null) {
                $asistenteDisponible = false;
                $asistenteAviso = RespuestaAsistente::MENSAJE_NO_DISPONIBLE;
            }

            if (! $asistenteDisponible) {
                $respuestasGuardadas = Respaldo::paraTorneo($torneo);
            }
        }

        return view('torneos.mostrar', [
            'torneo' => $torneo,
            'reglamento' => $reglamento,
            'esVigente' => $esVigente,
            'haySesion' => $haySesion,
            'consentimientoVigente' => $consentimientoVigente,
            'esAdministrador' => $esAdministrador,
            'claveIdempotencia' => Claves::nueva(),
            'restantesHoy' => $restantesHoy,
            'asistenteDisponible' => $asistenteDisponible,
            'asistenteAviso' => $asistenteAviso,
            'respuestasGuardadas' => $respuestasGuardadas,
            // Contrato publicaciones.md, R-PU-03: hasta 10 avisos visibles, también en versiones anteriores.
            'avisos' => LecturaPublica::avisos((int) $torneo->getKey()),
        ]);
    }
}
