<?php

namespace Tests\Feature\PanelAdministrador;

use Tests\Feature\Amistades\Mensajes;

/**
 * Criterios 51 a 53 de panel-administrador.md: publicar un torneo (R-PA-12, RN-PA-11). El 53 simultáneo está en ConcurrenciaPanelTest.
 */
class PublicarTest extends CasoDePanel
{
    public function test_criterio_51_un_borrador_sin_reglamento_tiene_publicar_deshabilitado_y_un_post_a_mano_da_409_sin_reglamento(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');

        $lista = $this->pagina200('/admin/torneos');
        $this->assertFalse($this->botonHabilitado((string) $this->filaDe($lista, (string) $this->filaTorneo($torneo)->nombre), 'Publicar torneo'), 'Deshabilitado en la lista');
        $pagina = $this->pagina200("/admin/torneos/{$torneo->slug}/reglamento");
        $this->assertNotTrue($this->botonHabilitado($pagina, 'Publicar torneo'), 'Deshabilitado (o ausente) en la página del reglamento');

        $this->assertConflicto($this->publicar($torneo), 'sin_reglamento');
        $this->assertSame('borrador', $this->filaTorneo($torneo)->estado);
        $this->assertNull($this->filaTorneo($torneo)->publicado_en);
    }

    public function test_criterio_52_sin_confirmar_da_confirmacion_requerida_y_no_publica(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');

        $this->assertErrorRedirigido($this->publicar($torneo, []), 'confirmacion_requerida');
        $this->assertErrorRedirigido($this->publicar($torneo, ['confirmar' => '0']), 'confirmacion_requerida');

        $this->assertSame('borrador', $this->filaTorneo($torneo)->estado);
    }

    public function test_criterio_52_con_reglamento_valido_y_confirmar_publica_y_el_torneo_pasa_a_ser_visible_y_admite_inscripciones(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 4, 'reglamento' => true], 'borrador');
        $nombre = (string) $this->filaTorneo($torneo)->nombre;
        $this->anonimo();
        $this->assertNoExiste($this->pagina("/torneos/{$torneo->slug}"));
        $this->como($this->admin());

        $respuesta = $this->publicar($torneo);

        $this->assertExito($respuesta, '/admin/torneos', 'Torneo publicado. Ya es visible en el sitio.');
        $f = $this->filaTorneo($torneo);
        $this->assertSame('activo', $f->estado);
        $this->assertNotNull($f->publicado_en);
        $this->anonimo();
        $this->assertStringContainsString($nombre, $this->textoDe('/torneos'));
        $this->assertSame(200, $this->pagina("/torneos/{$torneo->slug}")->getStatusCode());
        $jugador = $this->usuario();
        $this->assertExito($this->inscribir($jugador, $torneo), "/torneos/{$torneo->slug}/inscripcion", Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneo));
    }

    public function test_criterio_53_publicar_un_torneo_ya_publicado_dice_ya_estaba_publicado_y_no_reescribe_publicado_en(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        $this->assertSame(302, $this->publicar($torneo)->getStatusCode());
        $publicado = (string) $this->filaTorneo($torneo)->publicado_en;
        $this->travelTo($this->ahora()->addHour());
        $this->olvidarSesiones();
        $this->como($admin);

        $respuesta = $this->publicar($torneo);

        $this->assertExito($respuesta, '/admin/torneos', 'El torneo ya estaba publicado.');
        $this->assertSame($publicado, (string) $this->filaTorneo($torneo)->publicado_en, 'publicado_en no cambia');
    }

    public function test_criterio_53_publicar_un_torneo_cancelado_da_409_torneo_cancelado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        $this->cancelar($torneo, ['motivo' => '']);

        $this->assertConflicto($this->publicar($torneo), 'torneo_cancelado');
        $this->assertSame('cancelado', $this->filaTorneo($torneo)->estado);
    }

    public function test_criterio_53_un_borrador_con_la_fecha_de_inicio_vencida_da_409_fecha_invalida(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        \Illuminate\Support\Facades\DB::table('torneos')->where('id', $torneo->id)->update(['fecha_inicio' => '2026-12-01', 'cierre_inscripcion' => null]);

        $this->assertConflicto($this->publicar($torneo), 'fecha_invalida');
        $this->assertSame('borrador', $this->filaTorneo($torneo)->estado);
    }

    public function test_criterio_53_un_borrador_cuyo_inicio_es_hoy_tampoco_se_publica(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        \Illuminate\Support\Facades\DB::table('torneos')->where('id', $torneo->id)->update(['fecha_inicio' => '2026-12-07', 'cierre_inscripcion' => null]);

        $this->assertConflicto($this->publicar($torneo), 'fecha_invalida');
    }

    public function test_criterio_52_publicar_desde_la_pagina_del_reglamento_con_reglamento_guardado_por_el_panel(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => false], 'borrador');
        $this->assertSame(302, $this->guardarReglamento($torneo, self::TEXTO_VALIDO, 0)->getStatusCode());

        $html = $this->pagina200("/admin/torneos/{$torneo->slug}/reglamento");
        $this->assertTrue($this->botonHabilitado($html, 'Publicar torneo'), 'Con reglamento vigente el botón queda habilitado');

        $this->assertExito($this->publicar($torneo), '/admin/torneos', 'Torneo publicado. Ya es visible en el sitio.');
    }
}
