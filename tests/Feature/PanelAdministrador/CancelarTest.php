<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\Mensajes;

/**
 * Criterios 54 a 62 de panel-administrador.md: cancelar un torneo (R-PA-07, RN-PA-06 y RN-PA-10).
 * El 57 simultáneo está en ConcurrenciaPanelTest. Reloj congelado en 2026-12-07 12:00 UTC.
 */
class CancelarTest extends CasoDePanel
{
    private const AVISO = 'Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.';

    private const MOTIVO = 'Se suspende por falta de equipos suficientes.';

    // ---- 54 ----

    public function test_criterio_54_sin_confirmar_da_confirmacion_requerida_y_no_cambia_nada(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();

        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => self::MOTIVO]), 'confirmacion_requerida');
        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => self::MOTIVO, 'confirmar' => '0']), 'confirmacion_requerida');

        $this->assertSame($antes, $this->fotoDelPanel());
    }

    public function test_criterio_54_en_un_torneo_publicado_el_motivo_ausente_de_9_o_de_301_o_con_saltos_que_dejan_menos_de_10_da_motivo_invalido(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();
        $malos = [null, '', '         ', str_repeat('m', 9), str_repeat('m', 301), "abcd\nefg", "abcd\n\n\tefg", "Motivo\x07 con control válido"];

        foreach ($malos as $motivo) {
            $datos = ['confirmar' => '1'] + ($motivo === null ? [] : ['motivo' => $motivo]);
            $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", $datos), 'motivo_invalido');
        }
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    public function test_criterio_54_un_motivo_de_10_y_de_300_caracteres_es_correcto(): void
    {
        $this->entrarAdmin();
        foreach ([str_repeat('m', 10), str_repeat('m', 300)] as $motivo) {
            $torneo = $this->torneoPanel();
            $this->assertExito($this->cancelar($torneo, ['motivo' => $motivo]), '/admin/torneos', self::AVISO);
            $this->assertSame($motivo, $this->filaTorneo($torneo)->cancelado_motivo);
        }
    }

    public function test_criterio_54_los_saltos_de_linea_y_tabulaciones_del_motivo_se_guardan_como_un_solo_espacio(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();

        $this->cancelar($torneo, ['motivo' => "Se suspende\npor falta\t\tde  equipos."]);

        $this->assertSame('Se suspende por falta de equipos.', $this->filaTorneo($torneo)->cancelado_motivo);
    }

    public function test_criterio_54_el_orden_de_los_errores_es_motivo_invalido_antes_que_confirmacion_requerida(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();

        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'corto']), 'motivo_invalido');
        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Escribime a persona@ejemplo.test']), 'motivo_con_datos_personales');
    }

    public function test_criterio_54_un_borrador_se_cancela_sin_motivo_y_se_guardan_la_cuenta_y_la_fecha(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');

        $respuesta = $this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => '', 'confirmar' => '1']);

        $this->assertExito($respuesta, '/admin/torneos', self::AVISO);
        $f = $this->filaTorneo($torneo);
        $this->assertSame('cancelado', $f->estado);
        $this->assertNull($f->cancelado_motivo);
        $this->assertSame($admin->id, (int) $f->cancelado_por);
        $this->assertSame(Carbon::parse('2026-12-07 12:00:00', 'UTC')->getTimestamp(), Carbon::parse($f->cancelado_en)->getTimestamp());
    }

    public function test_criterio_54_un_borrador_sin_confirmar_da_confirmacion_requerida_y_con_motivo_de_9_da_motivo_invalido(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');

        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => '']), 'confirmacion_requerida');
        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => str_repeat('m', 9), 'confirmar' => '1']), 'motivo_invalido');
        $this->assertSame('borrador', $this->filaTorneo($torneo)->estado);
    }

    public function test_criterio_54_un_borrador_con_un_motivo_valido_lo_guarda(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');

        $this->cancelar($torneo, ['motivo' => 'Se cancela antes de publicar.']);

        $this->assertSame('Se cancela antes de publicar.', $this->filaTorneo($torneo)->cancelado_motivo);
    }

    // ---- 55 ----

    public function test_criterio_55_un_motivo_con_correo_8_digitos_o_dni_da_motivo_con_datos_personales_sin_cambios(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();
        foreach (['Escribime a persona@ejemplo.test por favor', 'Llamar al 12345678 para avisar', 'Presentar DNI 12345678 en mesa'] as $motivo) {
            $respuesta = $this->cancelar($torneo, ['motivo' => $motivo]);
            $pagina = $this->assertErrorRedirigido($respuesta, 'motivo_con_datos_personales');
            $this->assertStringContainsString('El motivo parece incluir datos personales', $this->textoDeError((string) $pagina->getContent()));
        }
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    public function test_criterio_55_las_cifras_normales_en_el_motivo_no_se_rechazan(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();

        $this->assertSame(302, $this->cancelar($torneo, ['motivo' => 'Se suspenden las 13 rondas de 60 segundos del sábado.'])->getStatusCode());
        $this->assertSame('cancelado', $this->filaTorneo($torneo)->estado);
    }

    // ---- 56 ----

    public function test_criterio_56_con_motivo_valido_y_confirmar_cancela_guarda_cuenta_fecha_y_motivo_y_no_toca_las_inscripciones(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);
        $otro = $this->equipoCompleto($torneo, true);
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->cancelar($torneo);

        $this->assertExito($respuesta, '/admin/torneos', self::AVISO);
        $f = $this->filaTorneo($torneo);
        $this->assertSame('cancelado', $f->estado);
        $this->assertSame(self::MOTIVO, $f->cancelado_motivo);
        $this->assertSame($admin->id, (int) $f->cancelado_por);
        $this->assertNotNull($f->cancelado_en);
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'No se borra ni modifica ninguna inscripción ni integrante');
        $this->assertSame('activa', $this->inscripcion($equipo['inscripcion'])->estado);
        $this->assertCount(3, $this->integrantesDe($otro['inscripcion']));
    }

    // ---- 57 ----

    public function test_criterio_57_repetir_con_otro_motivo_dice_ya_estaba_cancelado_y_no_cambia_fecha_cuenta_ni_motivo(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $this->cancelar($torneo, ['motivo' => 'Primer motivo ficticio válido.']);
        $primero = $this->filaTorneo($torneo);
        $this->travelTo($this->ahora()->addHours(2));
        $this->olvidarSesiones();
        $otra = $this->admin();
        $this->como($otra);

        $respuesta = $this->cancelar($torneo, ['motivo' => 'Segundo motivo distinto y ficticio.']);

        $this->assertExito($respuesta, '/admin/torneos', 'El torneo ya estaba cancelado.');
        $this->assertEquals($primero, $this->filaTorneo($torneo), 'La fecha, la cuenta y el motivo originales no cambian');
        $this->assertSame($admin->id, (int) $this->filaTorneo($torneo)->cancelado_por);
    }

    public function test_criterio_57_un_pedido_repetido_con_motivo_invalido_da_igual_el_error_de_campo(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'cancelado');

        $this->assertErrorRedirigido($this->cancelar($torneo, ['motivo' => 'corto']), 'motivo_invalido');
    }

    // ---- 58 ----

    public function test_criterio_58_con_el_torneo_cancelado_la_inscripcion_nueva_la_baja_y_la_salida_dan_409_torneo_cancelado(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 2, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, false);
        $this->entrarAdmin();
        $this->cancelar($torneo);

        // La preparación (la amistad) va antes de la foto: lo que se compara es solo lo que hacen los pedidos.
        $nuevo = $this->usuario();
        $amigo = $this->hacerAmigos($nuevo, 1);
        $antes = $this->fotoDeLasTablas();
        $this->assertConflicto($this->inscribir($nuevo, $torneo, $amigo), 'torneo_cancelado');

        $this->como($equipo['titulares'][0]);
        $this->assertConflicto($this->accion("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1']), 'torneo_cancelado');
        $this->como($equipo['capitan']);
        $this->assertConflicto($this->accion("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1']), 'torneo_cancelado');

        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Nada cambió');
    }

    public function test_criterio_58_la_ficha_de_un_torneo_cancelado_dice_torneo_cancelado_y_no_ofrece_inscribirme(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8]);
        $this->entrarAdmin();
        $this->cancelar($torneo);

        foreach ([null, $this->jugador()] as $quien) {
            $quien === null ? $this->anonimo() : $this->como($quien);
            $texto = $this->textoDe('/torneos/'.$torneo->slug);
            $this->assertStringContainsString('Torneo cancelado', $texto);
            $this->assertStringNotContainsString('Inscribirme', $texto);
            $this->assertStringNotContainsString(self::MOTIVO, $texto, 'Sin inscripción no se ve el motivo');
        }
        $this->anonimo();
        $this->assertStringContainsString('Cancelado', $this->textoDe('/torneos'), 'La lista pública lo marca');
    }

    // ---- 59 ----

    public function test_criterio_59_un_activo_comenzado_se_puede_cancelar(): void
    {
        $torneo = $this->torneoPanel(['inicio' => '2026-12-17']);
        $this->travelTo(Carbon::parse('2026-12-17 08:00:00', 'UTC'));
        $this->olvidarSesiones();
        $this->entrarAdmin();

        $this->assertExito($this->cancelar($torneo), '/admin/torneos', self::AVISO);
        $this->assertSame('cancelado', $this->filaTorneo($torneo)->estado);
    }

    public function test_criterio_59_un_borrador_cancelado_sigue_sin_aparecer_en_ninguna_ruta_publica(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        $nombre = (string) $this->filaTorneo($torneo)->nombre;
        $this->cancelar($torneo, ['motivo' => '']);

        foreach ([$admin, $this->jugador(), null] as $quien) {
            $quien === null ? $this->anonimo() : $this->como($quien);
            $this->assertNoExiste($this->pagina("/torneos/{$torneo->slug}"));
            $this->assertNoExisteParaEsta($this->pagina("/torneos/{$torneo->slug}/inscripcion"), $quien !== null);
            $this->assertStringNotContainsString($nombre, $this->textoDe('/torneos'));
        }
    }

    // ---- 60 ----

    /**
     * @return array{torneo: \App\Models\Torneo, capitan: \App\Models\User, titular: \App\Models\User, baja: \App\Models\User, ajeno: \App\Models\User, admin: \App\Models\User}
     */
    private function torneoCanceladoConInscriptos(string $motivo): array
    {
        $torneo = $this->torneoPanel(['titulares' => 2, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, false);
        $capitanBaja = $this->usuario();
        $this->equipoDirecto($torneo, $capitanBaja, [], null, false, 'baja');
        $ajeno = $this->usuario();
        $otro = $this->torneoPanel(['titulares' => 1]);
        $this->equipoDirecto($otro, $ajeno);
        $admin = $this->admin(['apodo' => 'AdminCancelaZ9']);
        $this->como($admin);
        $this->assertSame(302, $this->cancelar($torneo, ['motivo' => $motivo])->getStatusCode());

        return ['torneo' => $torneo, 'capitan' => $equipo['capitan'], 'titular' => $equipo['titulares'][0], 'baja' => $capitanBaja, 'ajeno' => $ajeno, 'admin' => $admin];
    }

    public function test_criterio_60_el_motivo_lo_ven_el_administrador_el_capitan_los_integrantes_y_el_capitan_de_una_baja(): void
    {
        $motivo = 'Motivo marcador de la cancelación Z1.';
        $d = $this->torneoCanceladoConInscriptos($motivo);
        $slug = $d['torneo']->slug;

        $this->como($d['admin']);
        $this->assertStringContainsString($motivo, $this->textoDe("/admin/torneos/{$slug}/editar"), 'El panel muestra el motivo');
        $this->assertStringContainsString($motivo, $this->textoDe("/admin/torneos/{$slug}/inscriptos"));
        foreach (['capitan', 'titular', 'baja'] as $quien) {
            $this->como($d[$quien]);
            $this->assertStringContainsString($motivo, $this->textoDe("/torneos/{$slug}"), "Ficha de {$quien}");
            $this->assertStringContainsString($motivo, $this->textoDe('/mis-inscripciones'), "/mis-inscripciones de {$quien}");
            $this->assertStringContainsString($motivo, $this->textoDe('/perfil'), "Historial de {$quien}");
        }
    }

    public function test_criterio_60_un_visitante_y_un_jugador_sin_inscripcion_en_ese_torneo_ven_solo_torneo_cancelado(): void
    {
        $motivo = 'Motivo marcador de la cancelación Z2.';
        $d = $this->torneoCanceladoConInscriptos($motivo);
        $slug = $d['torneo']->slug;

        $this->anonimo();
        $texto = $this->textoDe("/torneos/{$slug}");
        $this->assertStringContainsString('Torneo cancelado', $texto);
        $this->assertStringNotContainsString($motivo, $texto);
        $this->assertStringNotContainsString($motivo, $this->textoDe('/torneos'));

        $this->como($d['ajeno']);
        foreach (["/torneos/{$slug}", '/mis-inscripciones', '/perfil', '/torneos'] as $ruta) {
            $this->assertStringNotContainsString($motivo, $this->textoDe($ruta), "{$ruta} no muestra el motivo a quien no participa");
        }
        $this->assertStringContainsString('Torneo cancelado', $this->textoDe("/torneos/{$slug}"));
    }

    public function test_criterio_60_ningun_inscripto_ve_que_cuenta_administradora_cancelo(): void
    {
        $d = $this->torneoCanceladoConInscriptos('Motivo marcador de la cancelación Z3.');
        $slug = $d['torneo']->slug;

        foreach (['capitan', 'titular', 'baja'] as $quien) {
            $this->como($d[$quien]);
            foreach (["/torneos/{$slug}", '/mis-inscripciones', '/perfil'] as $ruta) {
                $this->assertStringNotContainsString('AdminCancelaZ9', $this->pagina200($ruta), "{$ruta} de {$quien}");
            }
        }
        $this->como($d['admin']);
        $this->assertStringContainsString('AdminCancelaZ9', $this->textoDe("/admin/torneos/{$slug}/inscriptos"), 'El administrador sí ve la cuenta');
    }

    // ---- 61 ----

    public function test_criterio_61_un_motivo_con_html_y_una_direccion_web_se_muestra_escapado_y_sin_enlace(): void
    {
        $motivo = '<script>alert(1)</script> visitar http://ejemplo.test/aviso';
        $d = $this->torneoCanceladoConInscriptos($motivo);
        $slug = $d['torneo']->slug;
        $paginas = [['admin', "/admin/torneos/{$slug}/editar"], ['admin', "/admin/torneos/{$slug}/inscriptos"], ['admin', '/admin/torneos'], ['capitan', "/torneos/{$slug}"], ['capitan', '/mis-inscripciones'], ['capitan', '/perfil']];

        foreach ($paginas as [$quien, $ruta]) {
            $this->como($d[$quien]);
            $html = $this->pagina200($ruta);
            $this->assertStringNotContainsString('<script>alert(1)', $html, "{$ruta}: sin HTML sin escapar");
            $this->assertDoesNotMatchRegularExpression('/<a\b[^>]*href\s*=\s*["\']http:\/\/ejemplo\.test\/aviso/i', $html, "{$ruta}: la dirección no es un enlace");
        }
        $this->como($d['capitan']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $this->pagina200("/torneos/{$slug}"));
    }

    // ---- 62 ----

    public function test_criterio_62_el_administrador_sigue_viendo_los_inscriptos_de_un_torneo_cancelado(): void
    {
        $d = $this->torneoCanceladoConInscriptos('Motivo marcador de la cancelación Z4.');
        $this->como($d['admin']);

        $texto = $this->textoDe("/admin/torneos/{$d['torneo']->slug}/inscriptos");

        $this->assertStringContainsString((string) $d['capitan']->apodo, $texto);
        $this->assertStringContainsString((string) $d['titular']->apodo, $texto);
    }

    public function test_criterio_56_un_torneo_cancelado_no_admite_otra_edicion_ni_reglamento_ni_descalificacion(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $id = $this->equipoDirecto($torneo, $this->usuario());
        $this->entrarAdmin();
        $this->cancelar($torneo);
        $antes = $this->fotoDelPanel();

        $this->assertConflicto($this->editar($torneo, ['descripcion' => 'Descripción nueva ficticia.']), 'torneo_cancelado');
        $this->assertConflicto($this->guardarReglamento($torneo, self::TEXTO_VALIDO, 1), 'torneo_cancelado');
        $this->assertConflicto($this->descalificar($torneo, $id), 'torneo_cancelado');
        $this->assertSame($antes, $this->fotoDelPanel());
    }
}
