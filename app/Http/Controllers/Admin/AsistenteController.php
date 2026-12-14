<?php

namespace App\Http\Controllers\Admin;

use App\Asistente\Panel\PanelDeUso;
use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Puntos\EstadoAsistente;
use App\Http\Controllers\Controller;
use App\Logging\Registro;
use App\Support\HoraArgentina;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Interruptor manual del asistente (contrato asistente-proteccion.md, 3.5). Solo administrador
 * (la ruta usa "auth" y SoloAdministrador: sin sesión 302, otro rol 403; el CSRF lo exige el grupo web).
 * No llama a la IA ni guarda quién apagó o encendió. El interruptor también bloquea a esta cuenta.
 */
class AsistenteController extends Controller
{
    private const AVISO_DESPLIEGUE = 'El interruptor del despliegue sigue apagado.';

    /**
     * Variables de la vista admin.asistente:
     *  - lectura (App\Asistente\Servicio\Estado\LecturaEstado): estado, fallasSeguidas, apagadoManual,
     *    apagadoPorClave, ultimaCategoriaError, cambiadoEn (?CarbonImmutable), motivoCambio,
     *    causa() (real), motivoPublico(), segundosParaPrueba().
     *  - cambiadoEnTexto (?string): cambiadoEn como dd/mm/aaaa HH:mm (hora de Argentina), o null.
     *  - panel['ahoraAr']: hora actual en hora de Argentina.
     *  - disponible (bool): el asistente responde ahora (variable de despliegue encendida y sin causa).
     *  - habilitadoDespliegue (bool): ASISTENTE_HABILITADO.
     *  - alertaClave (bool): apagado_por_clave verdadero (alerta: reemplazar la clave y encender).
     *  - mensaje (?string): aviso flash del último interruptor, o null.
     */
    public function mostrar(EstadoAsistente $estado): View
    {
        // GET de solo lectura: el estado se lee sin crear la fila (por defecto, en memoria).
        // Si la base falla la excepción sube y la respuesta es el 503 general.
        $generador = PanelDeUso::crear();
        $lectura = $generador->leerEstado();
        $habilitado = ConfigAsistente::habilitado();
        $mensaje = session('mensaje');

        $panel = $generador->calcular((int) auth()->id(), $lectura, $habilitado);

        return view('admin.asistente', [
            'panel' => $panel,
            'lectura' => $lectura,
            'cambiadoEnTexto' => $lectura->cambiadoEn === null ? null : HoraArgentina::completa($lectura->cambiadoEn),
            'disponible' => $habilitado && $lectura->causa() === null,
            'habilitadoDespliegue' => $habilitado,
            'alertaClave' => $lectura->apagadoPorClave,
            'mensaje' => is_string($mensaje) ? $mensaje : null,
        ]);
    }

    /** POST /admin/asistente/apagar. Idempotente. */
    public function apagar(EstadoAsistente $estado): RedirectResponse
    {
        $cambio = $estado->apagarManualmente();
        Registro::asistenteInterruptor('apagar', $cambio);

        return $this->volver($cambio ? 'El asistente quedó apagado.' : 'El asistente ya estaba apagado.');
    }

    /** POST /admin/asistente/encender. Idempotente. No cambia ASISTENTE_HABILITADO ni prueba la clave. */
    public function encender(EstadoAsistente $estado): RedirectResponse
    {
        $cambio = $estado->encenderManualmente();
        Registro::asistenteInterruptor('encender', $cambio);

        $mensaje = $cambio ? 'El asistente quedó encendido.' : 'El asistente ya estaba encendido.';
        if (! ConfigAsistente::habilitado()) {
            $mensaje .= ' '.self::AVISO_DESPLIEGUE;
        }

        return $this->volver($mensaje);
    }

    private function volver(string $mensaje): RedirectResponse
    {
        return redirect()->route('admin.asistente')->with('mensaje', $mensaje);
    }
}
