<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 7 y 8 de panel-administrador.md: la lista de torneos (R-PA-01, sección 6.6).
 */
class ListaTest extends CasoDePanel
{
    public function test_criterio_07_la_lista_muestra_los_4_torneos_de_ejemplo_activos_con_lugares_cupo_y_reglamento(): void
    {
        $this->ejemplos();
        $this->entrarAdmin();
        $html = $this->pagina200('/admin/torneos');
        $esperado = ['copa-shooter-tactico-5v5' => '/8', 'liga-futbol-virtual-1v1' => '/16', 'torneo-cartas-digital' => 'sin cupo', 'duelo-dupla-2v2' => '/1'];

        $this->assertSame(4, DB::table('torneos')->count());
        foreach ($esperado as $slug => $cupo) {
            $nombre = (string) DB::table('torneos')->where('slug', $slug)->value('nombre');
            $fila = $this->filaDe($html, $nombre);
            $this->assertNotNull($fila, "Falta la fila de {$nombre}");
            $texto = $this->textoVisible($fila);
            $this->assertStringContainsString('Activo', $texto, "{$slug}: estado Activo");
            $this->assertStringNotContainsString('Borrador', $texto);
            $this->assertMatchesRegularExpression('/Reglamento:?\s*sí\s*\(versión\s*\d+\)/iu', $texto, "{$slug}: marca de reglamento");
            if ($cupo === 'sin cupo') {
                $this->assertStringContainsString('sin cupo', $texto, "{$slug}: sin cupo");
            } else {
                $this->assertMatchesRegularExpression('/\b\d+\s*(?:de|\/)\s*'.preg_quote(ltrim($cupo, '/'), '/').'\b/', $texto, "{$slug}: lugares ocupados de cupo");
            }
        }
    }

    public function test_criterio_07_los_lugares_ocupados_cuentan_activas_y_descalificadas_que_no_liberaron_el_lugar(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['cupo' => 9]);
        $this->equipoDirecto($torneo, $this->usuario());
        $b = $this->equipoDirecto($torneo, $this->usuario());
        $c = $this->equipoDirecto($torneo, $this->usuario());
        $this->equipoDirecto($torneo, $this->usuario(), [], null, false, 'baja');
        $this->descalificarDirecto($b, false);
        $this->descalificarDirecto($c, true);

        $fila = $this->filaDe($this->pagina200('/admin/torneos'), (string) $this->filaTorneo($torneo)->nombre);

        $this->assertMatchesRegularExpression('/\b2\s*(?:de|\/)\s*9\b/', $this->textoVisible((string) $fila), 'Activa + descalificada que no liberó = 2 de 9');
    }

    public function test_criterio_08_un_torneo_cancelado_se_ve_cancelado_sin_editar_ni_cancelar(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'cancelado');
        $fila = $this->filaDe($this->pagina200('/admin/torneos'), (string) $this->filaTorneo($torneo)->nombre);

        $this->assertNotNull($fila);
        $texto = $this->textoVisible($fila);
        $this->assertStringContainsString('Cancelado', $texto);
        $this->assertStringNotContainsString('Editar', $texto);
        $this->assertStringNotContainsString('Cancelar', $texto);
    }

    public function test_criterio_08_un_borrador_sin_reglamento_muestra_publicar_deshabilitado_con_la_explicacion(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');
        $html = $this->pagina200('/admin/torneos');
        $fila = $this->filaDe($html, (string) $this->filaTorneo($torneo)->nombre);

        $this->assertNotNull($fila);
        $this->assertStringContainsString('Borrador', $this->textoVisible($fila));
        $this->assertFalse($this->botonHabilitado($fila, 'Publicar torneo'), 'Publicar torneo debe aparecer deshabilitado');
        $this->assertMatchesRegularExpression('/reglamento/iu', $this->textoVisible($fila), 'Explica que falta el reglamento');
    }

    public function test_criterio_08_un_borrador_con_reglamento_tiene_publicar_habilitado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        $fila = $this->filaDe($this->pagina200('/admin/torneos'), (string) $this->filaTorneo($torneo)->nombre);

        $this->assertTrue($this->botonHabilitado((string) $fila, 'Publicar torneo'));
    }

    public function test_criterio_08_la_lista_ordena_por_fecha_de_inicio_la_mas_nueva_primero(): void
    {
        $this->entrarAdmin();
        $cerca = $this->torneoPanel(['inicio' => '2027-01-10']);
        $lejos = $this->torneoPanel(['inicio' => '2027-08-10']);
        $texto = $this->textoDe('/admin/torneos');

        $this->assertLessThan(strpos($texto, (string) $this->filaTorneo($cerca)->nombre), strpos($texto, (string) $this->filaTorneo($lejos)->nombre), 'La fecha más nueva va primero');
    }
}
