<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 22 a 30 de panel-administrador.md: editar un torneo (R-PA-04 y R-PA-05, RN-PA-05 y sección 6.3).
 * El criterio 31 (edición del cupo contra inscripciones simultáneas) está en ConcurrenciaPanelTest.
 * Reloj congelado en 2026-12-07 12:00 UTC.
 */
class EditarTest extends CasoDePanel
{
    private function rutaEditar(string $slug): string
    {
        return "/admin/torneos/{$slug}/editar";
    }

    public function test_criterio_22_cambiar_la_descripcion_de_un_torneo_sin_inscripciones_guarda_se_ve_en_la_ficha_y_no_cambia_el_slug(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $nueva = 'Descripción nueva y ficticia del torneo.';

        $respuesta = $this->editar($torneo, ['descripcion' => $nueva]);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $f = $this->filaTorneo($torneo);
        $this->assertSame($nueva, $f->descripcion);
        $this->assertSame($torneo->slug, $f->slug);
        $this->assertSame(1, DB::table('torneos')->count());
        $this->assertStringContainsString($nueva, $this->textoDe('/torneos/'.$torneo->slug), 'La ficha pública lo refleja');
    }

    public function test_criterio_22_los_campos_del_pedido_que_no_se_editan_se_ignoran(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel();

        $this->editar($torneo, ['descripcion' => 'Otra descripción ficticia.', 'slug' => 'otro-slug', 'estado' => 'cancelado', 'publicado_en' => '2020-01-01 00:00:00', 'cancelado_en' => '2020-01-01 00:00:00', 'cancelado_por' => (string) $admin->id, 'creado_en' => '2001-01-01 00:00:00']);

        $f = $this->filaTorneo($torneo);
        $this->assertNotNull($f, 'El slug no cambia');
        $this->assertSame('activo', $f->estado);
        $this->assertNull($f->cancelado_en);
        $this->assertNull($f->cancelado_por);
        $this->assertStringStartsNotWith('2020-', (string) $f->publicado_en);
        $this->assertStringStartsNotWith('2001-', (string) $f->creado_en);
    }

    public function test_criterio_22_los_errores_de_campo_de_la_edicion_son_los_de_la_creacion(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $ruta = $this->rutaEditar($torneo->slug);
        $casos = [
            'nombre_invalido' => ['nombre' => 'ab'],
            'disciplina_invalida' => ['disciplina' => str_repeat('d', 61)],
            'descripcion_invalida' => ['descripcion' => 'corta'],
            'fecha_invalida' => ['fecha_inicio' => '2026-12-07'],
            'titulares_invalido' => ['titulares_por_equipo' => '11'],
            'cupo_invalido' => ['cupo_equipos' => '257'],
            'cierre_invalido' => ['cierre_inscripcion' => '10/09/2027'],
        ];
        $antes = $this->fotoDelPanel();

        foreach ($casos as $codigo => $cambios) {
            $this->assertErrorRedirigido($this->editar($torneo, $cambios), $codigo);
        }
        $this->assertErrorRedirigido($this->editar($torneo, ['titulares_por_equipo' => '1', 'permite_suplente' => '1']), 'suplente_no_permitido');
        $this->assertSame($antes, $this->fotoDelPanel(), 'Ningún error de campo cambia nada');
        $this->assertNotNull($ruta);
    }

    public function test_criterio_23_repetir_el_mismo_envio_dice_no_hay_cambios_y_el_log_lleva_sin_cambios(): void
    {
        $log = $this->capturarLogs();
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $datos = $this->datosEdicion($torneo, ['descripcion' => 'Descripción distinta y ficticia.']);

        $this->assertExito($this->accion($this->rutaEditar($torneo->slug), $datos), $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $antes = $this->fotoDelPanel();
        $this->assertExito($this->accion($this->rutaEditar($torneo->slug), $datos), $this->rutaEditar($torneo->slug), 'No hay cambios para guardar.');

        $this->assertSame($antes, $this->fotoDelPanel(), 'El segundo envío no escribe nada');
        $eventos = array_values(array_filter($this->eventos($log, 'admin.torneo'), fn ($e) => ($e['accion'] ?? null) === 'editar'));
        $this->assertCount(2, $eventos);
        $this->assertSame('ok', $eventos[0]['resultado']);
        $this->assertSame('ok', $eventos[1]['resultado']);
        $this->assertSame('sin_cambios', $eventos[1]['motivo'] ?? null);
        $this->assertSame($admin->id, (int) $eventos[1]['usuario']);
        $this->assertSame($torneo->slug, $eventos[1]['torneo']);
    }

    public function test_criterio_24_cambiar_titulares_o_suplente_con_una_inscripcion_en_cualquier_estado_da_409_estructura_bloqueada(): void
    {
        $this->entrarAdmin();
        foreach (['activa', 'baja', 'descalificada'] as $estado) {
            $torneo = $this->torneoPanel(['titulares' => 1]);
            $id = $this->equipoDirecto($torneo, $this->usuario(), [], null, false, $estado === 'baja' ? 'baja' : 'activa');
            if ($estado === 'descalificada') {
                $this->descalificarDirecto($id, true);
            }
            $antes = $this->fotoDelPanel();

            $this->assertConflicto($this->editar($torneo, ['titulares_por_equipo' => '2']), 'estructura_bloqueada');
            $this->assertConflicto($this->editar($torneo, ['titulares_por_equipo' => '2', 'permite_suplente' => '1']), 'estructura_bloqueada');
            $this->assertSame($antes, $this->fotoDelPanel(), "Con una inscripción {$estado} no cambia nada");
        }
    }

    public function test_criterio_24_con_inscripciones_se_puede_editar_lo_demas_si_la_estructura_no_cambia(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $this->equipoDirecto($torneo, $this->usuario());

        $respuesta = $this->editar($torneo, ['descripcion' => 'Descripción nueva con inscriptos.']);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $this->assertSame(1, (int) $this->filaTorneo($torneo)->titulares_por_equipo);
    }

    public function test_criterio_24_sin_inscripciones_cambiar_titulares_y_suplente_es_correcto(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);

        $respuesta = $this->editar($torneo, ['titulares_por_equipo' => '3', 'permite_suplente' => '1']);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $f = $this->filaTorneo($torneo);
        $this->assertSame(3, (int) $f->titulares_por_equipo);
        $this->assertTrue((bool) $f->permite_suplente);
    }

    public function test_criterio_25_con_3_equipos_ocupando_lugar_un_cupo_de_2_da_409_con_el_numero_3_y_3_o_vacio_es_correcto(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8]);
        for ($i = 0; $i < 3; $i++) {
            $this->equipoDirecto($torneo, $this->usuario());
        }
        $antes = $this->fotoDelPanel();

        $respuesta = $this->editar($torneo, ['cupo_equipos' => '2']);

        $this->assertConflicto($respuesta, 'cupo_menor_a_inscriptos');
        $this->assertStringContainsString('Hay 3 equipos ocupando lugar: el cupo no puede ser menor que ese número.', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($antes, $this->fotoDelPanel());
        $this->assertSame(302, $this->editar($torneo, ['cupo_equipos' => '3'])->getStatusCode());
        $this->assertSame(3, (int) $this->filaTorneo($torneo)->cupo_equipos);
        $this->assertSame(302, $this->editar($torneo, ['cupo_equipos' => ''])->getStatusCode());
        $this->assertNull($this->filaTorneo($torneo)->cupo_equipos, 'Vacío = sin cupo');
    }

    public function test_criterio_25_un_equipo_descalificado_despues_del_cierre_cuenta_en_el_numero_y_uno_descalificado_antes_no(): void
    {
        $this->entrarAdmin();
        // Antes del cierre: libera el lugar, no cuenta.
        $antes = $this->torneoPanel(['titulares' => 1, 'cupo' => 8]);
        $this->equipoDirecto($antes, $this->usuario());
        $this->descalificarDirecto($this->equipoDirecto($antes, $this->usuario()), true);
        $this->assertSame(1, $this->ocupados($antes));
        $this->assertSame(302, $this->editar($antes, ['cupo_equipos' => '1'])->getStatusCode(), 'La descalificada que liberó el lugar no cuenta');

        // Después del cierre: el lugar sigue ocupado, cuenta.
        $despues = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'cierre' => $this->ahora()->subHour()]);
        $this->equipoDirecto($despues, $this->usuario());
        $this->descalificarDirecto($this->equipoDirecto($despues, $this->usuario()), false);
        $this->assertSame(2, $this->ocupados($despues));
        $respuesta = $this->editar($despues, ['cupo_equipos' => '1']);
        $this->assertConflicto($respuesta, 'cupo_menor_a_inscriptos');
        $this->assertStringContainsString('Hay 2 equipos ocupando lugar', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame(302, $this->editar($despues, ['cupo_equipos' => '2'])->getStatusCode());
    }

    public function test_criterio_26_subir_el_cupo_con_el_cupo_lleno_y_el_plazo_abierto_reabre_la_ficha_y_deja_entrar_una_inscripcion(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 1]);
        $this->equipoDirecto($torneo, $this->usuario());
        $this->assertStringContainsString('Cupo completo', $this->textoDe('/torneos/'.$torneo->slug));

        $this->assertSame(302, $this->editar($torneo, ['cupo_equipos' => '2'])->getStatusCode());

        $this->assertStringContainsString('Inscripciones abiertas', $this->textoDe('/torneos/'.$torneo->slug));
        $nuevo = $this->usuario();
        $this->assertExito($this->inscribir($nuevo, $torneo), "/torneos/{$torneo->slug}/inscripcion", \Tests\Feature\Amistades\Mensajes::INSCRIPCION_OK);
        $this->assertSame(2, $this->activas($torneo));
    }

    public function test_criterio_26_vaciar_el_cupo_tambien_reabre_los_lugares(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 1]);
        $this->equipoDirecto($torneo, $this->usuario());

        $this->assertSame(302, $this->editar($torneo, ['cupo_equipos' => ''])->getStatusCode());

        $this->assertStringContainsString('Inscripciones abiertas', $this->textoDe('/torneos/'.$torneo->slug));
    }

    public function test_criterio_27_bajar_el_cupo_hasta_los_lugares_ocupados_no_cambia_ninguna_inscripcion_ni_integrante(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 2, 'cupo' => 6]);
        for ($i = 0; $i < 3; $i++) {
            $this->equipoCompleto($torneo, false);
        }
        $antes = $this->fotoDeLasTablas();

        $respuesta = $this->editar($torneo, ['cupo_equipos' => '3']);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Ninguna inscripción ni integrante cambia');
        $this->assertStringContainsString('Cupo completo', $this->textoDe('/torneos/'.$torneo->slug), 'Bajarlo hasta igualar deja el cupo completo');
    }

    public function test_criterio_28_editar_un_torneo_cancelado_da_409_torneo_cancelado_sin_cambios(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'cancelado');
        $antes = $this->fotoDelPanel();

        $respuesta = $this->editar($torneo, ['descripcion' => 'Descripción que no se debe guardar.', 'fecha_inicio' => '2027-03-01', 'cierre_inscripcion' => '']);

        $this->assertConflicto($respuesta, 'torneo_cancelado');
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    public function test_criterio_28_editar_un_activo_con_la_fecha_de_inicio_alcanzada_da_409_torneo_comenzado_un_segundo_antes_es_correcto(): void
    {
        $torneo = $this->torneoPanel(['inicio' => '2026-12-17']);
        // El inicio es 00:00 de Argentina del 17 (03:00 UTC), no 00:00 UTC.
        $inicio = Carbon::parse('2026-12-17 00:00:00', 'America/Argentina/Buenos_Aires');
        $this->travelTo($inicio->copy()->subSecond());
        $this->olvidarSesiones();
        $this->entrarAdmin();
        $cambios = ['descripcion' => 'Descripción dentro de la fecha.', 'fecha_inicio' => '2027-01-20', 'cierre_inscripcion' => ''];

        $this->assertSame(302, $this->editar($torneo, $cambios)->getStatusCode(), 'Un segundo antes del inicio todavía se edita');

        $otro = $this->torneoPanel(['inicio' => '2026-12-17']);
        $this->travelTo($inicio);
        $antes = $this->fotoDelPanel();
        $this->assertConflicto($this->editar($otro, $cambios), 'torneo_comenzado');
        $this->assertSame($antes, $this->fotoDelPanel());
    }

    public function test_criterio_28_un_borrador_con_fecha_vencida_se_corrige_poniendo_una_fecha_futura(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');
        DB::table('torneos')->where('id', $torneo->id)->update(['fecha_inicio' => '2026-12-01', 'cierre_inscripcion' => null]);

        $respuesta = $this->editar($torneo, ['fecha_inicio' => '2027-01-10', 'cierre_inscripcion' => '']);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $this->assertSame('2027-01-10', substr((string) $this->filaTorneo($torneo)->fecha_inicio, 0, 10));
    }

    public function test_criterio_29_mover_la_fecha_de_inicio_antes_del_cierre_guardado_da_cierre_posterior_al_inicio(): void
    {
        $this->entrarAdmin();
        // Cierre a las 00:00 de Argentina del 20 (03:00 UTC), igual al inicio del 20 a las 00:00 de Argentina.
        $torneo = $this->torneoPanel(['inicio' => '2027-02-20', 'cierre' => Carbon::parse('2027-01-20 00:00:00', 'America/Argentina/Buenos_Aires')]);
        $antes = $this->fotoDelPanel();

        $this->assertErrorRedirigido($this->editar($torneo, ['fecha_inicio' => '2027-01-10']), 'cierre_posterior_al_inicio');
        $this->assertErrorRedirigido($this->editar($torneo, ['cierre_inscripcion' => '2027-02-21T10:00']), 'cierre_posterior_al_inicio');
        $this->assertSame($antes, $this->fotoDelPanel());
        $this->assertSame(302, $this->editar($torneo, ['fecha_inicio' => '2027-01-20'])->getStatusCode(), 'Justo en el cierre es correcto');
    }

    public function test_criterio_30_poner_el_cierre_en_el_pasado_es_correcto_y_la_ficha_pasa_a_cerradas(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8]);
        $this->assertStringContainsString('Inscripciones abiertas', $this->textoDe('/torneos/'.$torneo->slug));

        $respuesta = $this->editar($torneo, ['cierre_inscripcion' => '2026-12-06T10:00']);

        $this->assertExito($respuesta, $this->rutaEditar($torneo->slug), 'Cambios guardados.');
        $this->assertStringContainsString('Inscripciones cerradas', $this->textoDe('/torneos/'.$torneo->slug));
    }

    public function test_criterio_30_vaciar_el_cierre_deja_las_inscripciones_no_habilitadas_y_no_toca_las_existentes(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8]);
        $this->equipoDirecto($torneo, $this->usuario());
        $antes = $this->fotoDeLasTablas();

        $this->assertSame(302, $this->editar($torneo, ['cierre_inscripcion' => ''])->getStatusCode());

        $this->assertNull($this->filaTorneo($torneo)->cierre_inscripcion);
        $this->assertStringContainsString('Inscripciones no habilitadas', $this->textoDe('/torneos/'.$torneo->slug));
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_28_la_pantalla_de_edicion_de_un_torneo_cancelado_es_de_solo_lectura_con_el_motivo(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['motivo' => 'Motivo marcador de la cancelación 4471.'], 'cancelado');

        $html = $this->pagina200($this->rutaEditar($torneo->slug));

        $this->assertStringContainsString('Motivo marcador de la cancelación 4471.', $this->textoVisible($html));
        $this->assertNull($this->botonHabilitado($html, 'Guardar cambios'), 'Sin botón de guardar');
        $this->assertNull($this->botonHabilitado($html, 'Guardar'), 'Sin botón de guardar');
    }
}
