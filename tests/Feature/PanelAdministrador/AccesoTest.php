<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 1 a 6 de panel-administrador.md (sección 15): acceso. Permisos de la sección 3.
 */
class AccesoTest extends CasoDePanel
{
    /**
     * @return list<string>
     */
    private function rutasGet(string $slug): array
    {
        return ['/admin/torneos', '/admin/torneos/nuevo', "/admin/torneos/{$slug}/editar", "/admin/torneos/{$slug}/inscriptos", "/admin/torneos/{$slug}/reglamento"];
    }

    /**
     * @return list<string>
     */
    private function rutasPost(string $slug): array
    {
        return [
            '/admin/torneos',
            "/admin/torneos/{$slug}/editar",
            "/admin/torneos/{$slug}/cancelar",
            "/admin/torneos/{$slug}/inscripciones/1/descalificar",
            "/admin/torneos/{$slug}/reglamento/vista-previa",
            "/admin/torneos/{$slug}/reglamento",
            "/admin/torneos/{$slug}/publicar",
        ];
    }

    public function test_criterio_01_sin_sesion_cada_get_del_panel_redirige_a_ingreso(): void
    {
        $torneo = $this->torneoPanel();
        $this->anonimo();
        foreach ($this->rutasGet($torneo->slug) as $ruta) {
            $this->assertSinSesion($this->pagina($ruta));
        }
    }

    public function test_criterio_02_sin_sesion_cada_post_sin_token_da_419_y_con_token_redirige_a_ingreso_sin_cambios(): void
    {
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();
        $this->anonimo();
        foreach ($this->rutasPost($torneo->slug) as $ruta) {
            $this->assertSame(419, $this->sinToken($ruta, ['motivo' => 'Un motivo cualquiera', 'confirmar' => '1'])->getStatusCode(), "Sin token: {$ruta}");
            $this->assertSinSesion($this->accion($ruta, ['motivo' => 'Un motivo cualquiera', 'confirmar' => '1']));
        }
        $this->assertSame($antes, $this->fotoDelPanel(), 'Nada cambió');
    }

    public function test_criterio_03_un_jugador_recibe_403_en_cada_get_y_cada_post_con_token_sin_cambios(): void
    {
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();
        $this->como($this->jugador());
        foreach ($this->rutasGet($torneo->slug) as $ruta) {
            $this->assertSame(403, $this->pagina($ruta)->getStatusCode(), "GET {$ruta}");
        }
        foreach ($this->rutasPost($torneo->slug) as $ruta) {
            $this->assertSame(403, $this->accion($ruta, ['motivo' => 'Un motivo cualquiera', 'confirmar' => '1'])->getStatusCode(), "POST {$ruta}");
        }
        $this->assertSame($antes, $this->fotoDelPanel(), 'Un 403 no cambia nada');
    }

    public function test_criterio_03_los_403_de_un_jugador_no_suman_al_limite_y_no_miran_si_el_torneo_existe(): void
    {
        $this->como($this->jugador());
        for ($i = 0; $i < 70; $i++) {
            $this->assertSame(403, $this->accion('/admin/torneos/no-existe/cancelar', ['confirmar' => '1'])->getStatusCode(), "Pedido {$i}: siempre 403, nunca 429 ni 404");
        }
    }

    public function test_criterio_04_el_administrador_ve_200_en_los_get_incluido_un_borrador_y_un_cancelado(): void
    {
        $this->entrarAdmin();
        foreach (['borrador', 'activo', 'cancelado'] as $estado) {
            $torneo = $this->torneoPanel([], $estado);
            foreach ($this->rutasGet($torneo->slug) as $ruta) {
                $this->assertSame(200, $this->pagina($ruta)->getStatusCode(), "GET {$ruta} ({$estado})");
            }
        }
    }

    public function test_criterio_05_un_slug_inexistente_con_mayusculas_o_de_mas_de_60_caracteres_da_404(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $malos = ['NO_EXISTE', 'no-existe', 'Copa-Mayuscula', str_repeat('a', 61), 'con espacio'];
        foreach ($malos as $slug) {
            foreach (['editar', 'inscriptos', 'reglamento'] as $parte) {
                $this->assertNoExiste($this->pagina('/admin/torneos/'.rawurlencode($slug)."/{$parte}"));
            }
            $this->assertNoExiste($this->accion('/admin/torneos/'.rawurlencode($slug).'/cancelar', ['motivo' => 'Motivo de prueba válido.', 'confirmar' => '1']));
            $this->assertNoExiste($this->accion('/admin/torneos/'.rawurlencode($slug).'/publicar', ['confirmar' => '1']));
            $this->assertNoExiste($this->vistaPrevia(rawurlencode($slug), self::TEXTO_VALIDO));
        }
        $this->assertNoExiste($this->pagina('/admin/torneos/NO_EXISTE/editar'));
        $this->assertSame('activo', $this->filaTorneo($torneo)->estado, 'Nada cambió');
    }

    public function test_criterio_05_una_inscripcion_invalida_inexistente_o_de_otro_torneo_da_404_al_descalificar(): void
    {
        $this->entrarAdmin();
        $uno = $this->torneoPanel();
        $otro = $this->torneoPanel();
        $deOtro = $this->equipoDirecto($otro, $this->usuario());
        foreach (['abc', '0', '-1', '999999', (string) $deOtro] as $numero) {
            $this->assertNoExiste($this->accion("/admin/torneos/{$uno->slug}/inscripciones/{$numero}/descalificar", ['motivo' => 'Motivo de prueba válido.', 'confirmar' => '1']));
        }
        $this->assertSame('activa', $this->inscripcion($deOtro)->estado, 'La inscripción ajena no cambió');
    }

    public function test_criterio_06_un_administrador_que_da_de_baja_un_equipo_ajeno_sigue_recibiendo_404(): void
    {
        $torneo = $this->torneoPanel();
        $id = $this->equipoDirecto($torneo, $this->usuario());
        $this->entrarAdmin();
        $this->assertNoExiste($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']));
        $this->assertSame('activa', $this->inscripcion($id)->estado);
        $this->assertSame(1, DB::table('integrantes')->where('inscripcion_id', $id)->count());
    }
}
