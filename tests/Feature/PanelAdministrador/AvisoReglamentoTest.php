<?php

namespace Tests\Feature\PanelAdministrador;

use App\Models\Torneo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BaseDePruebas;

/**
 * Criterios 86 a 90 de panel-administrador.md: aviso de "reglamento actualizado" (D-120, RN-PA-12).
 * El criterio 87 con dos pedidos simultáneos está en ConcurrenciaPanelTest. Reloj congelado en 2026-12-07 12:00 UTC.
 */
class AvisoReglamentoTest extends CasoDePanel
{
    private const AVISO_2 = 'El reglamento se actualizó a la versión 2. Revisalo.';

    /**
     * Torneo de 2 titulares con suplente, un equipo inscripto con la versión 1 y la versión 2 ya guardada.
     *
     * @return array{torneo: Torneo, capitan: User, titular: User, suplente: User, inscripcion: int, v1: int, v2: int}
     */
    private function escenario(): array
    {
        $torneo = $this->torneoPanel(['titulares' => 2, 'suplente' => true, 'cupo' => 8, 'reglamento' => false]);
        $v1 = $this->versionNueva($torneo, 1);
        $equipo = $this->equipoCompleto($torneo, true);
        $v2 = $this->versionNueva($torneo, 2);

        return ['torneo' => $torneo, 'capitan' => $equipo['capitan'], 'titular' => $equipo['titulares'][0], 'suplente' => $equipo['suplente'], 'inscripcion' => $equipo['inscripcion'], 'v1' => $v1, 'v2' => $v2];
    }

    /**
     * @return list<string> las páginas donde se muestra el aviso
     */
    private function paginasConAviso(Torneo $torneo): array
    {
        return ["/torneos/{$torneo->slug}", '/mis-inscripciones', "/torneos/{$torneo->slug}/inscripcion"];
    }

    private function rutaReglamento(Torneo $torneo, int $version): string
    {
        return "/torneos/{$torneo->slug}/reglamento/{$version}";
    }

    private function lecturas(): int
    {
        return DB::table('reglamento_lecturas')->count();
    }

    // ---- 86 ----

    public function test_criterio_86_el_capitan_y_cada_integrante_ven_el_aviso_con_enlace_en_la_ficha_mis_inscripciones_y_la_vista_inscripto_sin_casilla_ni_bloqueo_ni_correo(): void
    {
        Mail::fake();
        $e = $this->escenario();
        $enlace = '/href\s*=\s*["\'][^"\']*\/torneos\/'.preg_quote($e['torneo']->slug, '/').'\/reglamento\/2["\']/';

        foreach (['capitan', 'titular', 'suplente'] as $quien) {
            $this->como($e[$quien]);
            foreach ($this->paginasConAviso($e['torneo']) as $ruta) {
                $html = $this->pagina200($ruta);
                $this->assertStringContainsString(self::AVISO_2, $this->textoVisible($html), "{$quien} en {$ruta}");
                $this->assertMatchesRegularExpression($enlace, $html, "{$quien} en {$ruta}: enlace al reglamento vigente");
                $this->assertStringNotContainsString('acepta_reglamento', $html, 'No pide aceptar otra vez');
            }
        }
        $this->assertSame('activa', $this->inscripcion($e['inscripcion'])->estado, 'Nada se bloquea');
        $this->assertSame($e['v1'], (int) $this->inscripcion($e['inscripcion'])->reglamento_id, 'Conserva la versión aceptada');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_criterio_86_el_aviso_no_bloquea_la_baja_del_equipo(): void
    {
        $e = $this->escenario();
        $this->como($e['capitan']);

        $respuesta = $this->accion("/inscripciones/{$e['inscripcion']}/baja", ['confirmar' => '1']);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('baja', $this->inscripcion($e['inscripcion'])->estado);
    }

    // ---- 87 ----

    public function test_criterio_87_al_abrir_el_reglamento_vigente_el_aviso_desaparece_solo_para_esa_persona_y_se_guarda_una_fila_usuario_version(): void
    {
        $e = $this->escenario();
        $this->como($e['capitan']);

        $this->assertSame(200, $this->pagina($this->rutaReglamento($e['torneo'], 2))->getStatusCode());

        foreach ($this->paginasConAviso($e['torneo']) as $ruta) {
            $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe($ruta), "El capitán ya no ve el aviso en {$ruta}");
        }
        foreach (['titular', 'suplente'] as $quien) {
            $this->como($e[$quien]);
            foreach ($this->paginasConAviso($e['torneo']) as $ruta) {
                $this->assertStringContainsString(self::AVISO_2, $this->textoDe($ruta), "{$quien} lo sigue viendo en {$ruta}");
            }
        }
        $filas = DB::table('reglamento_lecturas')->get();
        $this->assertCount(1, $filas);
        $this->assertSame($e['capitan']->id, (int) $filas[0]->usuario_id);
        $this->assertSame($e['v2'], (int) $filas[0]->reglamento_id);
        $this->assertSame(['usuario_id', 'reglamento_id'], BaseDePruebas::columnas($this->app, 'reglamento_lecturas'), 'Sin fecha, IP ni contador');
    }

    public function test_criterio_87_abrir_la_pagina_otra_vez_no_duplica_ni_da_error(): void
    {
        $e = $this->escenario();
        $this->como($e['capitan']);

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->pagina($this->rutaReglamento($e['torneo'], 2))->getStatusCode());
        }

        $this->assertSame(1, $this->lecturas());
    }

    public function test_criterio_87_cuando_todos_los_integrantes_la_abren_nadie_ve_el_aviso_y_hay_una_fila_por_persona(): void
    {
        $e = $this->escenario();
        foreach (['capitan', 'titular', 'suplente'] as $quien) {
            $this->como($e[$quien]);
            $this->pagina($this->rutaReglamento($e['torneo'], 2));
            foreach ($this->paginasConAviso($e['torneo']) as $ruta) {
                $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe($ruta));
            }
        }

        $this->assertSame(3, $this->lecturas());
    }

    // ---- 88 ----

    public function test_criterio_88_un_visitante_o_alguien_que_no_participa_abre_el_reglamento_y_no_se_guarda_ninguna_fila_ni_se_muestra_aviso(): void
    {
        $e = $this->escenario();

        $this->anonimo();
        $this->assertSame(200, $this->pagina($this->rutaReglamento($e['torneo'], 2))->getStatusCode());
        $ajeno = $this->jugador();
        $this->como($ajeno);
        $html = $this->pagina200($this->rutaReglamento($e['torneo'], 2));

        $this->assertSame(0, $this->lecturas());
        $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoVisible($html));
        foreach (["/torneos/{$e['torneo']->slug}", '/mis-inscripciones'] as $ruta) {
            $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe($ruta), "Quien no participa no ve el aviso en {$ruta}");
        }
    }

    public function test_criterio_88_abrir_una_version_vieja_no_registra_la_vigente_y_el_aviso_sigue(): void
    {
        $e = $this->escenario();
        $this->como($e['capitan']);

        $this->assertSame(200, $this->pagina($this->rutaReglamento($e['torneo'], 1))->getStatusCode());

        $this->assertSame(0, $this->lecturas(), 'Abrir la versión 1 no cuenta');
        $this->assertStringContainsString(self::AVISO_2, $this->textoDe('/mis-inscripciones'));
    }

    public function test_criterio_88_el_capitan_de_un_equipo_en_baja_o_descalificado_que_abre_el_reglamento_no_guarda_ninguna_fila(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'reglamento' => false]);
        $this->versionNueva($torneo, 1);
        $baja = $this->usuario();
        $this->equipoDirecto($torneo, $baja, [], null, false, 'baja');
        $descalificado = $this->usuario();
        $this->descalificarDirecto($this->equipoDirecto($torneo, $descalificado), true);
        $this->versionNueva($torneo, 2);

        foreach ([$baja, $descalificado] as $persona) {
            $this->como($persona);
            $this->assertSame(200, $this->pagina($this->rutaReglamento($torneo, 2))->getStatusCode());
        }

        $this->assertSame(0, $this->lecturas());
    }

    // ---- 89 ----

    public function test_criterio_89_al_guardar_una_version_nueva_el_aviso_reaparece_para_todos_incluso_para_quien_habia_abierto_la_anterior(): void
    {
        $e = $this->escenario();
        $this->como($e['capitan']);
        $this->pagina($this->rutaReglamento($e['torneo'], 2));
        $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe('/mis-inscripciones'));

        $v3 = $this->versionNueva($e['torneo'], 3);

        foreach (['capitan', 'titular', 'suplente'] as $quien) {
            $this->como($e[$quien]);
            foreach ($this->paginasConAviso($e['torneo']) as $ruta) {
                $this->assertStringContainsString('El reglamento se actualizó a la versión 3. Revisalo.', $this->textoDe($ruta), "{$quien} en {$ruta}");
            }
        }
        $this->como($e['capitan']);
        $this->pagina($this->rutaReglamento($e['torneo'], 3));
        $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe('/mis-inscripciones'));
        $this->assertSame(1, DB::table('reglamento_lecturas')->where('usuario_id', $e['capitan']->id)->where('reglamento_id', $v3)->count());
    }

    public function test_criterio_89_guardar_la_version_nueva_desde_el_panel_dispara_el_aviso(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'reglamento' => false]);
        $this->versionNueva($torneo, 1, [['Inscripción', 'Cada equipo se inscribe una sola vez.'], ['Duración', 'Cada partida dura 30 minutos.']]);
        $jugador = $this->usuario();
        $this->equipoDirecto($torneo, $jugador);
        $this->entrarAdmin();

        $this->assertSame(302, $this->guardarReglamento($torneo, self::TEXTO_OTRO, 1)->getStatusCode());

        $this->como($jugador);
        $this->assertStringContainsString(self::AVISO_2, $this->textoDe('/mis-inscripciones'));
    }

    // ---- 90 ----

    public function test_criterio_90_no_ven_el_aviso_un_equipo_en_baja_uno_descalificado_ni_nadie_con_el_torneo_cancelado(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'reglamento' => false]);
        $this->versionNueva($torneo, 1);
        $baja = $this->usuario();
        $this->equipoDirecto($torneo, $baja, [], null, false, 'baja');
        $descalificado = $this->usuario();
        $this->descalificarDirecto($this->equipoDirecto($torneo, $descalificado), true);
        $cancelado = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'reglamento' => false]);
        $this->versionNueva($cancelado, 1);
        $enCancelado = $this->usuario();
        $this->equipoDirecto($cancelado, $enCancelado);
        $this->versionNueva($torneo, 2);
        $this->versionNueva($cancelado, 2);
        DB::table('torneos')->where('id', $cancelado->id)->update(['estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Se cancela por un motivo ficticio.']);

        foreach ([[$baja, $torneo], [$descalificado, $torneo], [$enCancelado, $cancelado]] as [$persona, $t]) {
            $this->como($persona);
            foreach (["/torneos/{$t->slug}", '/mis-inscripciones', '/perfil'] as $ruta) {
                $this->assertStringNotContainsString('El reglamento se actualizó', $this->textoDe($ruta), "{$ruta}: no corresponde el aviso");
            }
        }
    }

    public function test_criterio_90_la_lectura_no_aparece_en_ningun_log_ni_genera_admin_torneo(): void
    {
        $log = $this->capturarLogs();
        $e = $this->escenario();
        $this->como($e['capitan']);

        $this->pagina($this->rutaReglamento($e['torneo'], 2));
        $this->pagina($this->rutaReglamento($e['torneo'], 2));

        $this->assertSame(1, $this->lecturas());
        $this->assertCount(0, $this->eventos($log, 'admin.torneo'));
        $contenido = (string) file_get_contents($log);
        $this->assertStringNotContainsString('reglamento_lecturas', $contenido);
        $this->assertStringNotContainsString((string) $e['capitan']->apodo, $contenido);
        $this->assertStringNotContainsString((string) $e['capitan']->correo, $contenido);
    }

    public function test_criterio_90_la_lectura_no_suma_al_limite_del_panel_de_ninguna_cuenta_administradora(): void
    {
        $e = $this->escenario();
        $admin = $this->entrarAdmin();
        $this->pagina($this->rutaReglamento($e['torneo'], 2));
        $this->pagina($this->rutaReglamento($e['torneo'], 2));
        for ($i = 1; $i <= 60; $i++) {
            $this->assertNotSame(429, $this->accion("/admin/torneos/{$e['torneo']->slug}/publicar", [])->getStatusCode(), "Pedido {$i}");
        }

        $this->assertLimite($this->accion("/admin/torneos/{$e['torneo']->slug}/publicar", []));
        $this->assertNotNull($admin);
        $this->assertSame(0, $this->lecturas(), 'Un administrador que no participa no registra lectura');
    }
}
