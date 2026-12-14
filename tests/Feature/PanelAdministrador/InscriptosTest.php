<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 75 a 78 de panel-administrador.md: pantalla de inscriptos y privacidad (R-PA-06, sección 8, D-118).
 * Reloj congelado en 2026-12-07 12:00 UTC.
 */
class InscriptosTest extends CasoDePanel
{
    private function ruta(string $slug): string
    {
        return "/admin/torneos/{$slug}/inscriptos";
    }

    public function test_criterio_75_muestra_por_equipo_nombre_estado_fecha_version_y_apodos_con_rol(): void
    {
        $admin = $this->admin(['apodo' => 'AdminVeTodoK4']);
        $this->como($admin);
        $torneo = $this->torneoPanel(['titulares' => 2, 'suplente' => true, 'cupo' => 9]);
        $capitan = $this->persona('CapitanUno');
        $titular = $this->persona('TitularUno');
        $suplente = $this->persona('SuplenteUno');
        $this->amistad($capitan, $titular);
        $this->amistad($capitan, $suplente);
        $this->equipoDirecto($torneo, $capitan, [$titular], $suplente, 'Los Ficticios');

        $texto = $this->textoDe($this->ruta($torneo->slug));

        $this->assertStringContainsString('Los Ficticios', $texto);
        $this->assertStringContainsString('Activa', $texto);
        $this->assertStringContainsString('07/12/2026 09:00 (hora de Argentina)', $texto, 'Fecha y hora de la inscripción en hora de Argentina');
        foreach ([['CapitanUno', 'capit[aá]n'], ['TitularUno', 'titular'], ['SuplenteUno', 'suplente']] as [$apodo, $rol]) {
            $this->assertMatchesRegularExpression("/({$apodo}\\W{1,6}{$rol}|{$rol}\\W{1,6}{$apodo})/iu", $texto, "Apodo y rol de {$apodo}");
        }
        $this->assertMatchesRegularExpression('/\b1\s*(?:de|\/)\s*9\b/', $texto, 'Equipos que ocupan lugar / cupo');
    }

    public function test_criterio_75_un_torneo_individual_muestra_individual_en_lugar_del_nombre_del_equipo(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 9]);
        $this->equipoDirecto($torneo, $this->persona('JugadorSolo'));

        $texto = $this->textoDe($this->ruta($torneo->slug));

        $this->assertStringContainsString('Individual', $texto);
        $this->assertStringContainsString('JugadorSolo', $texto);
    }

    public function test_criterio_75_muestra_la_version_aceptada_y_si_no_es_la_vigente_dice_vigente_m(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'reglamento' => false]);
        $this->versionNueva($torneo, 1);
        $this->equipoDirecto($torneo, $this->persona('AceptoUno'));
        $this->versionNueva($torneo, 2);

        $texto = $this->textoDe($this->ruta($torneo->slug));

        $this->assertMatchesRegularExpression('/versi[oó]n\s*1/iu', $texto);
        $this->assertMatchesRegularExpression('/vigente:?\s*2/iu', $texto);
    }

    public function test_criterio_75_en_un_equipo_descalificado_muestra_fecha_administrador_motivo_y_si_el_lugar_quedo_libre_u_ocupado(): void
    {
        $this->entrarAdmin();
        $otroAdmin = $this->admin(['apodo' => 'AdminQueDescalificaP3']);
        $torneoLibre = $this->torneoPanel(['titulares' => 1, 'cupo' => 5]);
        $torneoOcupado = $this->torneoPanel(['titulares' => 1, 'cupo' => 5]);
        $libre = $this->equipoDirecto($torneoLibre, $this->persona('PersonaLibre'));
        $ocupado = $this->equipoDirecto($torneoOcupado, $this->persona('PersonaOcupada'));
        $this->descalificarDirecto($libre, true, $otroAdmin, 'Motivo marcador libre R1.');
        $this->descalificarDirecto($ocupado, false, $otroAdmin, 'Motivo marcador ocupado R2.');

        $filaLibre = $this->textoDe($this->ruta($torneoLibre->slug));
        $filaOcupada = $this->textoDe($this->ruta($torneoOcupado->slug));
        $this->assertStringContainsString('Descalificada', $filaLibre);
        $this->assertStringContainsString('Motivo marcador libre R1.', $filaLibre);
        $this->assertStringContainsString('AdminQueDescalificaP3', $filaLibre, 'Otro administrador sí ve la cuenta que descalificó');
        $this->assertStringContainsString('07/12/2026 09:00 (hora de Argentina)', $filaLibre, 'Fecha de la descalificación en hora de Argentina');
        $this->assertMatchesRegularExpression('/libre/iu', $filaLibre);
        $this->assertStringContainsString('Motivo marcador ocupado R2.', $filaOcupada);
        $this->assertMatchesRegularExpression('/ocupado/iu', $filaOcupada);
    }

    public function test_criterio_75_los_equipos_dados_de_baja_no_se_listan_solo_se_cuentan(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 5]);
        $this->equipoDirecto($torneo, $this->persona('PersonaActivaA'));
        $this->equipoDirecto($torneo, $this->persona('PersonaDeBajaB'), [], null, false, 'baja');

        $texto = $this->textoDe($this->ruta($torneo->slug));

        $this->assertStringContainsString('PersonaActivaA', $texto);
        $this->assertStringNotContainsString('PersonaDeBajaB', $texto, 'Un equipo en baja no se lista');
        $this->assertMatchesRegularExpression('/baja/iu', $texto, 'Se indica la cantidad de equipos dados de baja');
    }

    public function test_criterio_75_la_fila_de_una_inscripcion_activa_lleva_el_formulario_de_descalificar_y_un_cancelado_no(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $id = $this->equipoDirecto($torneo, $this->persona('PersonaFormulario'));

        $html = $this->pagina200($this->ruta($torneo->slug));
        $this->assertStringContainsString("/admin/torneos/{$torneo->slug}/inscripciones/{$id}/descalificar", $html);
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']confirmar["\']/', $html);
        $this->assertMatchesRegularExpression('/name\s*=\s*["\']motivo["\']/', $html);

        $this->cancelar($torneo);
        $this->assertStringNotContainsString('/descalificar', $this->pagina200($this->ruta($torneo->slug)), 'Con el torneo cancelado no hay formulario');
    }

    public function test_criterio_75_un_torneo_cancelado_muestra_en_el_encabezado_la_fecha_la_cuenta_y_el_motivo(): void
    {
        $admin = $this->admin(['apodo' => 'AdminCancelaK8']);
        $this->como($admin);
        $torneo = $this->torneoPanel(['titulares' => 1], 'cancelado');
        DB::table('torneos')->where('id', $torneo->id)->update(['cancelado_por' => $admin->id, 'cancelado_motivo' => 'Motivo marcador de cancelación R3.']);

        $texto = $this->textoDe($this->ruta($torneo->slug));

        $this->assertStringContainsString('AdminCancelaK8', $texto);
        $this->assertStringContainsString('Motivo marcador de cancelación R3.', $texto);
        $this->assertStringContainsString('07/12/2026', $texto);
    }

    public function test_criterio_76_ni_la_pantalla_de_inscriptos_ni_la_lista_muestran_correos_nacimiento_codigos_ni_numeros_de_usuario(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 2, 'suplente' => true, 'cupo' => 9]);
        $equipo = $this->equipoCompleto($torneo, true);
        $personas = array_merge([$equipo['capitan'], $admin, $equipo['suplente']], $equipo['titulares']);
        foreach ($personas as $i => $persona) {
            $this->ponerCodigo($persona, 'ZQXW'.str_pad((string) ($i + 2), 4, '7', STR_PAD_LEFT));
        }
        $this->descalificarDirecto($this->equipoDirecto($torneo, $this->usuario()), true, $admin);

        foreach (['/admin/torneos', $this->ruta($torneo->slug)] as $ruta) {
            $html = $this->pagina200($ruta);
            $this->sinDatosPrivados($html, $personas);
            $this->assertDoesNotMatchRegularExpression('/data-(usuario|user|cuenta|capitan|integrante)[-_a-z]*\s*=\s*["\']?\d+/i', $html, 'Sin números de usuario');
            foreach ($personas as $persona) {
                $this->assertStringNotContainsString('"usuario_id":'.$persona->id, $html);
            }
        }
    }

    public function test_criterio_77_un_apodo_con_script_se_muestra_escapado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $capitan = $this->usuario();
        DB::table('users')->where('id', $capitan->id)->update(['apodo' => '<script>alert(7)</script>']);
        $this->equipoDirecto($torneo, $capitan);

        $html = $this->pagina200($this->ruta($torneo->slug));

        $this->assertStringNotContainsString('<script>alert(7)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(7)&lt;/script&gt;', $html);
    }

    public function test_criterio_78_con_mas_de_300_inscripciones_se_muestran_las_300_mas_antiguas_y_el_aviso(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => null]);
        for ($i = 1; $i <= 301; $i++) {
            $this->equipoDirecto($torneo, $this->persona(sprintf('Jug%03d', $i)));
        }

        $texto = $this->textoDe($this->ruta($torneo->slug));

        preg_match_all('/\bJug\d{3}\b/', $texto, $m);
        $this->assertCount(300, array_unique($m[0]), 'Se muestran exactamente 300');
        $this->assertStringContainsString('Jug001', $texto, 'Las más antiguas primero');
        $this->assertStringContainsString('Jug300', $texto);
        $this->assertStringNotContainsString('Jug301', $texto);
        $this->assertStringContainsString('Se muestran los primeros 300', $texto);
    }

    public function test_criterio_78_con_300_o_menos_no_aparece_el_aviso(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => null]);
        for ($i = 1; $i <= 5; $i++) {
            $this->equipoDirecto($torneo, $this->persona(sprintf('Jug%03d', $i)));
        }

        $this->assertStringNotContainsString('Se muestran los primeros 300', $this->textoDe($this->ruta($torneo->slug)));
    }
}
