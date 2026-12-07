<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tope de 50 solicitudes pendientes recibidas por destinatario (RN-AI-31): criterios 115 a 117 de
 * docs/contratos/amistades-e-inscripcion.md. El criterio 118 (concurrencia) está en ConcurrenciaAmistadesTest.
 *
 * Las pendientes se insertan por la base (no por HTTP) para no chocar con los límites por hora.
 */
class TopeRecibidasTest extends CasoDeAmistades
{
    private const MENSAJE_TOPE = 'Esa persona tiene demasiadas solicitudes pendientes. Probá más tarde.';

    /**
     * Persona con $cantidad solicitudes pendientes recibidas de cuentas ficticias distintas.
     */
    private function conPendientesRecibidas(int $cantidad): User
    {
        $destinataria = $this->usuario();
        foreach ($this->usuarios($cantidad) as $remitente) {
            $this->amistad($remitente, $destinataria, 'pendiente');
        }
        $this->assertSame($cantidad, $this->pendientesRecibidas($destinataria), 'Preparación: pendientes recibidas');

        return $destinataria;
    }

    private function pendientesRecibidas(User $usuario): int
    {
        return DB::table('amistades')->where('destinatario_id', $usuario->id)->where('estado', 'pendiente')->count();
    }

    // ---- 115 ----

    public function test_criterio_115_con_50_pendientes_recibidas_el_envio_por_apodo_da_409_tope_recibidas_otra_persona_sin_crear_filas(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $a = $this->usuario();
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertConflicto($respuesta, 'tope_recibidas_otra_persona');
        $this->assertStringContainsString(self::MENSAJE_TOPE, $this->textoDeError((string) $respuesta->getContent()));
        $this->assertNull($this->filaAmistad($a, $b), 'No se crea fila');
        $this->assertSame(50, $this->pendientesRecibidas($b));
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'No cambia ninguna otra fila');
    }

    public function test_criterio_115_con_50_pendientes_recibidas_el_envio_por_codigo_da_409_tope_recibidas_otra_persona_sin_crear_filas(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $this->ponerCodigo($b, 'ABCD2345');
        $a = $this->usuario();
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->solicitar($a, ['codigo' => 'ABCD2345']);

        $this->assertConflicto($respuesta, 'tope_recibidas_otra_persona');
        $this->assertStringContainsString(self::MENSAJE_TOPE, $this->textoDeError((string) $respuesta->getContent()));
        $this->assertNull($this->filaAmistad($a, $b));
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_115_repetir_el_envio_rechazado_no_cambia_la_base(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $a = $this->usuario();

        $this->assertConflicto($this->solicitar($a, ['apodo' => $b->apodo]), 'tope_recibidas_otra_persona');
        $despues = $this->fotoDeLasTablas();
        $this->assertConflicto($this->solicitar($a, ['apodo' => $b->apodo]), 'tope_recibidas_otra_persona');

        $this->assertSame($despues, $this->fotoDeLasTablas());
    }

    public function test_criterio_115_con_49_pendientes_recibidas_el_envio_pasa_y_llega_a_50_justo_en_el_limite(): void
    {
        $b = $this->conPendientesRecibidas(49);
        $a = $this->usuario();

        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertExito($respuesta, '/amigos', Mensajes::ENVIADA);
        $this->assertSame('pendiente', $this->filaAmistad($a, $b)->estado);
        $this->assertSame(50, $this->pendientesRecibidas($b));
    }

    public function test_criterio_115_el_tope_solo_cuenta_pendientes_las_aceptadas_y_rechazadas_de_b_no_lo_ocupan(): void
    {
        $b = $this->conPendientesRecibidas(49);
        foreach ($this->usuarios(3) as $otra) {
            $this->amistad($otra, $b, 'aceptada');
        }
        foreach ($this->usuarios(3) as $otra) {
            $this->amistad($otra, $b, 'rechazada');
        }
        $a = $this->usuario();

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', Mensajes::ENVIADA);

        $this->assertSame(50, $this->pendientesRecibidas($b));
    }

    public function test_criterio_115_las_pendientes_enviadas_por_b_no_cuentan_como_recibidas(): void
    {
        $b = $this->usuario();
        foreach ($this->usuarios(20) as $destino) {
            $this->amistad($b, $destino, 'pendiente');
        }
        $a = $this->usuario();

        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', Mensajes::ENVIADA);
    }

    public function test_criterio_115_el_rechazo_por_tope_registra_amistad_enviar_rechazado_con_motivo_y_sin_el_numero_de_b(): void
    {
        $logs = $this->capturarLogs();
        $b = $this->conPendientesRecibidas(50);
        $a = $this->persona('Alfa Tope');

        $this->assertConflicto($this->solicitar($a, ['apodo' => $b->apodo]), 'tope_recibidas_otra_persona');

        $lineas = $this->lineasDeLog($logs);
        $registrado = array_values(array_filter($lineas, fn ($l) => ($l['evento'] ?? '') === 'amistad.enviar' && ($l['motivo'] ?? '') === 'tope_recibidas_otra_persona'));
        $this->assertCount(1, $registrado, 'Un evento amistad.enviar con ese motivo');
        $this->assertSame(['rechazado', $a->id], [$registrado[0]['resultado'], $registrado[0]['usuario']]);
        foreach ($registrado[0] as $campo => $valor) {
            if ($campo !== 'ts') {
                $this->assertNotSame((int) $b->id, is_numeric($valor) ? (int) $valor : null, "El campo {$campo} no puede traer el número de B");
            }
        }
        $crudo = (string) file_get_contents($logs);
        foreach ([(string) $b->apodo, (string) $b->correo, (string) $a->correo, 'Alfa Tope'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $crudo, 'El log no trae datos de las cuentas');
        }
        $this->assertStringNotContainsString(self::MENSAJE_TOPE, $crudo, 'El log no trae el texto del mensaje');
    }

    // ---- 116 ----

    public function test_criterio_116_con_50_pendientes_si_b_acepta_una_el_envio_de_c_pasa_y_crea_la_pendiente(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $c = $this->usuario();
        $id = (int) DB::table('amistades')->where('destinatario_id', $b->id)->orderBy('id')->value('id');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/aceptar"), '/amigos', Mensajes::ACEPTADA);
        $this->assertSame(49, $this->pendientesRecibidas($b));

        $this->assertExito($this->solicitar($c, ['apodo' => $b->apodo]), '/amigos', Mensajes::ENVIADA);
        $this->assertSame('pendiente', $this->filaAmistad($c, $b)->estado);
        $this->assertSame(50, $this->pendientesRecibidas($b));
    }

    public function test_criterio_116_con_50_pendientes_si_b_rechaza_una_el_envio_de_c_pasa_y_crea_la_pendiente(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $c = $this->usuario();
        $id = (int) DB::table('amistades')->where('destinatario_id', $b->id)->orderBy('id')->value('id');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/rechazar"), '/amigos', Mensajes::RECHAZADA);
        $this->assertSame(49, $this->pendientesRecibidas($b));

        $this->assertExito($this->solicitar($c, ['apodo' => $b->apodo]), '/amigos', Mensajes::ENVIADA);
        $this->assertSame('pendiente', $this->filaAmistad($c, $b)->estado);
        $this->assertSame(50, $this->pendientesRecibidas($b));
    }

    public function test_criterio_116_con_50_pendientes_si_el_remitente_cancela_una_el_envio_de_c_pasa(): void
    {
        $b = $this->usuario();
        $remitentes = $this->usuarios(50);
        $ids = [];
        foreach ($remitentes as $remitente) {
            $ids[] = $this->amistad($remitente, $b, 'pendiente');
        }
        $c = $this->usuario();

        $this->como($remitentes[0]);
        $this->assertExito($this->accion("/amigos/solicitudes/{$ids[0]}/cancelar"), '/amigos', Mensajes::CANCELADA);
        $this->assertSame(49, $this->pendientesRecibidas($b));

        $this->assertExito($this->solicitar($c, ['apodo' => $b->apodo]), '/amigos', Mensajes::ENVIADA);
        $this->assertSame(50, $this->pendientesRecibidas($b));
    }

    // ---- 117 ----

    public function test_criterio_117_con_50_pendientes_y_b_bloqueo_a_a_el_envio_da_el_mismo_exito_aparente_sin_crear_fila(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $a = $this->usuario();
        $this->bloqueo($b, $a);
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertExito($respuesta, '/amigos', Mensajes::ENVIADA);
        $this->assertNull($this->filaAmistad($a, $b), 'No se crea fila');
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'No cambia nada');
    }

    public function test_criterio_117_con_50_pendientes_y_sin_bloqueo_entre_ambas_el_envio_da_409_tope(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $a = $this->usuario();
        $c = $this->usuario();
        $this->bloqueo($b, $c); // un bloqueo ajeno a A no cambia nada

        $this->assertConflicto($this->solicitar($a, ['apodo' => $b->apodo]), 'tope_recibidas_otra_persona');
        $this->assertNull($this->filaAmistad($a, $b));
    }

    public function test_criterio_117_con_50_pendientes_y_a_bloqueo_a_b_responde_bloqueaste_a_esa_persona_y_no_el_tope(): void
    {
        $b = $this->conPendientesRecibidas(50);
        $a = $this->usuario();
        $this->bloqueo($a, $b);
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertConflicto($respuesta, 'bloqueaste_a_esa_persona');
        $this->assertStringNotContainsString(self::MENSAJE_TOPE, (string) $respuesta->getContent());
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_117_el_exito_aparente_por_bloqueo_es_identico_con_b_en_49_y_en_50_pendientes(): void
    {
        $lleno = $this->conPendientesRecibidas(50);
        $casi = $this->conPendientesRecibidas(49);
        $a = $this->usuario();
        $this->bloqueo($lleno, $a);
        $this->bloqueo($casi, $a);

        // Cada redirección se sigue justo después de su envío: el aviso es un flash de sesión
        // y el envío siguiente lo pisaría si se siguiera tarde.
        $conTope = $this->solicitar($a, ['apodo' => $lleno->apodo]);
        $rutaConTope = $this->rutaDe($conTope);
        $avisoConTope = $this->avisoDe((string) $this->seguir($conTope)->getContent());

        $sinTope = $this->solicitar($a, ['apodo' => $casi->apodo]);
        $rutaSinTope = $this->rutaDe($sinTope);
        $avisoSinTope = $this->avisoDe((string) $this->seguir($sinTope)->getContent());

        $this->assertSame($rutaSinTope, $rutaConTope);
        $this->assertSame(
            $avisoSinTope,
            $avisoConTope,
            'El envío a quien bloqueó es indistinguible, con o sin tope'
        );
    }
}
