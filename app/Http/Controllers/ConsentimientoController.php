<?php

namespace App\Http\Controllers;

use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Ventanas;
use App\Logging\Registro;
use App\Models\Torneo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Consentimiento del asistente (contrato reglamentos-y-asistente.md, sección 3). Exige sesión
 * (la ruta usa el middleware "auth": sin sesión, 302 a /ingreso).
 */
class ConsentimientoController extends Controller
{
    private const MENSAJE_ERROR = 'Tenés que aceptar para usar el asistente.';

    private const MENSAJE_OK = 'Listo. Ya podés usar el asistente.';

    /** GET /asistente/consentimiento?torneo=slug */
    public function formulario(Request $request): View
    {
        return view('asistente.consentimiento', [
            'torneoSlug' => $this->slugExistente($request->query('torneo')),
        ]);
    }

    /** POST /asistente/consentimiento */
    public function guardar(Request $request): RedirectResponse
    {
        $version = ConfigAsistente::versionConsentimiento();
        // Solo un slug de un torneo existente sirve para volver; cualquier otro valor se ignora.
        $slug = $this->slugExistente($request->input('torneo'));
        $acepta = $request->input('acepta_asistente');

        if ($acepta !== '1' && $acepta !== 1) {
            Registro::asistenteConsentimiento('rechazado', $version);

            // Siempre a una ruta propia, nunca a una dirección que venga del pedido.
            return redirect('/asistente/consentimiento'.($slug === null ? '' : '?'.http_build_query(['torneo' => $slug])))
                ->withErrors(['acepta_asistente' => self::MENSAJE_ERROR]);
        }

        // Idempotente: aceptar dos veces la misma versión no duplica (único por usuario y versión).
        DB::table('consentimientos_asistente')->insertOrIgnore([
            'usuario_id' => $request->user()->getKey(),
            'version' => $version,
            'aceptado_en' => Ventanas::sql(now()),
        ]);

        Registro::asistenteConsentimiento('ok', $version);

        return redirect($slug === null ? '/torneos' : '/torneos/'.$slug)->with('mensaje', self::MENSAJE_OK);
    }

    private function slugExistente(mixed $valor): ?string
    {
        if (! is_string($valor) || preg_match('/\A[a-z0-9-]{1,60}\z/', $valor) !== 1) {
            return null;
        }

        // Un borrador no existe para el público: se trata como un slug inexistente.
        return Torneo::query()->where('slug', $valor)->whereNotNull('publicado_en')->exists() ? $valor : null;
    }
}
