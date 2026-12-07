<?php

namespace App\Http\Controllers;

use App\Amistades\ConPaginaDeAmigos;
use App\Amistades\Mensajes;
use App\Amistades\ServicioAmistades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Bloqueos (D-097, contrato amistades-e-inscripcion.md, 8.1). Comparten con las demás acciones de amistad
 * el límite de 60 por hora y por cuenta. Nunca se registra a quién se bloqueó.
 */
class BloqueosController extends Controller
{
    use ConPaginaDeAmigos;

    public function __construct(private readonly ServicioAmistades $servicio) {}

    /** POST /amigos/solicitudes/{amistad}/bloquear (R-AI-12): solo el destinatario de una solicitud pendiente. */
    public function desdeSolicitud(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'bloquear', $amistad, function (int $id, int $yo) {
            $this->servicio->bloquear($id, $yo, true);

            return [Mensajes::USUARIO_BLOQUEADO, null];
        });
    }

    /** POST /amigos/{amistad}/bloquear (R-AI-13): cualquiera de las dos personas de una amistad aceptada. */
    public function desdeAmistad(Request $request, string $amistad): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'bloquear', $amistad, function (int $id, int $yo) {
            $this->servicio->bloquear($id, $yo, false);

            return [Mensajes::USUARIO_BLOQUEADO, null];
        });
    }

    /** POST /amigos/bloqueos/{bloqueo}/desbloquear (R-AI-14): solo quien bloqueó. */
    public function desbloquear(Request $request, string $bloqueo): Response|RedirectResponse
    {
        return $this->accionSobreFila($request, 'desbloquear', $bloqueo, function (int $id, int $yo) {
            $this->servicio->desbloquear($id, $yo);

            return [Mensajes::USUARIO_DESBLOQUEADO, null];
        });
    }
}
