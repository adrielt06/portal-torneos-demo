<?php

namespace Tests\Feature\Amistades;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 95 a 103 y 107 a 111 de amistades-e-inscripcion.md (D-097): salida de un integrante del equipo
 * y ascenso del suplente. La simultaneidad (101 y 108) está en ConcurrenciaAmistadesTest.
 */
class SalidaTest extends CasoDeAmistades
{
    private function torneo3v3(array $opciones = []): \App\Models\Torneo
    {
        return $this->torneo($opciones + ['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
    }

    private function salir(int $inscripcion, array $datos = ['confirmar' => '1']): \Illuminate\Testing\TestResponse
    {
        return $this->accion("/inscripciones/{$inscripcion}/salir", $datos);
    }

    // ---- 95 ----

    public function test_criterio_95_el_suplente_sale_se_borra_solo_su_fila_y_el_equipo_sigue_activo_con_su_nombre_ocupado(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true, null, 'Los Que Quedan');
        $suplente = $equipo['suplente'];

        $this->como($suplente);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->assertSame(
            [$equipo['capitan']->id => 'capitan', $equipo['titulares'][0]->id => 'titular', $equipo['titulares'][1]->id => 'titular'],
            $this->rolesDe($equipo['inscripcion']),
            'Solo se borra la fila de quien salió'
        );
        $this->assertSame('activa', $this->inscripcion($equipo['inscripcion'])->estado);
        $this->assertSame(1, $this->activas($torneo), 'El cupo no cambia');
        $this->anonimo();
        $this->assertStringNotContainsString($suplente->apodo, $this->textoVisible((string) $this->pagina('/torneos/'.$torneo->slug)->getContent()), 'La ficha pública deja de mostrarlo');
        [$otro, $amigos] = $this->capitanConAmigos(2);
        $this->assertConflicto($this->inscribir($otro, $torneo, $amigos, ['nombre_equipo' => 'Los Que Quedan']), 'nombre_repetido');
    }

    // ---- 96 ----

    public function test_criterio_96_un_titular_de_un_equipo_sin_suplente_no_puede_salir(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, false);
        $antes = $this->fotoDeLasTablas();

        $this->como($equipo['titulares'][0]);
        $respuesta = $this->salir($equipo['inscripcion']);

        $this->assertConflicto($respuesta, 'equipo_incompleto');
        $this->assertStringContainsString('Si salís, el equipo quedaría incompleto. Pedile al capitán que dé de baja el equipo.', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    // ---- 97 y 111 ----

    public function test_criterio_97_el_capitan_no_puede_salir_con_o_sin_suplente(): void
    {
        $torneo = $this->torneo3v3();
        $conSuplente = $this->equipoCompleto($torneo, true);
        $sinSuplente = $this->equipoCompleto($torneo, false);
        $antes = $this->fotoDeLasTablas();

        foreach ([$conSuplente, $sinSuplente] as $equipo) {
            $this->como($equipo['capitan']);
            $respuesta = $this->salir($equipo['inscripcion']);
            $this->assertConflicto($respuesta, 'sin_permiso', 403);
            $this->assertStringContainsString('El capitán no puede salir: dá de baja al equipo.', $this->textoVisible((string) $respuesta->getContent()));
        }

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    // ---- 98 y 111 ----

    public function test_criterio_98_en_un_individual_armado_a_mano_cualquier_no_capitan_recibe_salida_no_permitida_y_solo_la_baja_funciona(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 8]);
        $capitan = $this->usuario();
        $armado = $this->usuario();
        $id = $this->equipoDirecto($torneo, $capitan, [$armado]);
        $antes = $this->fotoDeLasTablas();

        $this->como($armado);
        $this->assertConflicto($this->salir($id), 'salida_no_permitida');
        $this->assertSame($antes, $this->fotoDeLasTablas());

        $this->como($capitan);
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);
    }

    public function test_criterio_98_y_111_en_2_contra_2_incluso_con_suplente_armado_ni_titular_ni_suplente_salen_y_el_capitan_recibe_403(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);
        $antes = $this->fotoDeLasTablas();

        foreach ([$equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $this->como($integrante);
            $this->assertConflicto($this->salir($equipo['inscripcion']), 'salida_no_permitida');
        }
        $this->como($equipo['capitan']);
        $this->assertConflicto($this->salir($equipo['inscripcion']), 'sin_permiso', 403);

        $this->assertSame($antes, $this->fotoDeLasTablas());
        $this->assertExito($this->accion("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);
    }

    // ---- 99 ----

    public function test_criterio_99_con_el_torneo_comenzado_da_torneo_comenzado_y_gana_a_equipo_incompleto(): void
    {
        $torneo = $this->torneo3v3(['inicio' => '2026-12-07']);
        $conSuplente = $this->equipoCompleto($torneo, true);
        $sinSuplente = $this->equipoCompleto($torneo, false);
        $antes = $this->fotoDeLasTablas();

        $this->como($conSuplente['suplente']);
        $respuesta = $this->salir($conSuplente['inscripcion']);
        $this->assertConflicto($respuesta, 'torneo_comenzado');
        $this->assertStringContainsString('El torneo ya comenzó: no se puede salir del equipo.', $this->textoVisible((string) $respuesta->getContent()));
        $this->como($sinSuplente['titulares'][0]);
        $this->assertConflicto($this->salir($sinSuplente['inscripcion']), 'torneo_comenzado');

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_99_el_limite_es_la_medianoche_utc_del_dia_de_inicio_y_la_salida_se_permite_despues_del_cierre(): void
    {
        $cierre = Carbon::parse('2026-12-01 00:00:00', 'UTC');
        $torneo = $this->torneo3v3(['inicio' => '2026-12-08', 'cierre' => $cierre]);
        $primero = $this->equipoCompleto($torneo, true);
        $segundo = $this->equipoCompleto($torneo, true);

        $this->travelTo(Carbon::parse('2026-12-07 23:59:59', 'UTC'));
        $this->como($primero['suplente']);
        $this->assertExito($this->salir($primero['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->travelTo(Carbon::parse('2026-12-08 00:00:00', 'UTC'));
        $this->como($segundo['suplente']);
        $this->assertConflicto($this->salir($segundo['inscripcion']), 'torneo_comenzado');
    }

    // ---- 100 ----

    public function test_criterio_100_sin_confirmar_se_pide_la_casilla_y_no_cambia_nada(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true);
        $antes = $this->fotoDeLasTablas();

        $this->como($equipo['suplente']);
        $this->assertErrorRedirigido($this->salir($equipo['inscripcion'], []), 'confirmacion_requerida');

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_100_una_tercera_persona_quien_ya_salio_o_una_inscripcion_de_baja_dan_404_igual_que_un_numero_inexistente(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true);
        $dadaDeBaja = $this->equipoDirecto($torneo, $this->usuario(), [], null, 'Equipo De Baja', 'baja');
        $extranio = $this->usuario();
        $this->como($equipo['suplente']);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);
        $despuesDeSalir = $this->fotoDeLasTablas();

        $this->como($equipo['suplente']);
        $repetida = $this->salir($equipo['inscripcion']);
        $this->assertNoExiste($repetida);
        $this->como($extranio);
        $tercera = $this->salir($equipo['inscripcion']);
        $this->assertNoExiste($tercera);
        $this->como($equipo['titulares'][0]);
        $enBaja = $this->salir($dadaDeBaja);
        $this->assertNoExiste($enBaja);
        $inexistente = $this->salir(999999999);
        $this->assertNoExiste($inexistente);

        foreach ([$repetida, $tercera, $enBaja] as $respuesta) {
            $this->assertSame($this->textoVisible((string) $inexistente->getContent()), $this->textoVisible((string) $respuesta->getContent()), 'Mismo cuerpo que un número inexistente');
        }
        $this->assertSame($despuesDeSalir, $this->fotoDeLasTablas());
    }

    // ---- 102 ----

    public function test_criterio_102_quien_salio_puede_inscribirse_en_otro_equipo_y_su_lista_ya_no_muestra_la_inscripcion_vieja(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true, null, 'Formacion Vieja');
        $suplente = $equipo['suplente'];
        $amigos = $this->hacerAmigos($suplente, 2);

        $this->como($suplente);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);
        $this->assertExito($this->inscribir($suplente, $torneo, $amigos, ['nombre_equipo' => 'Formacion Nueva']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $texto = $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent());
        $this->assertStringContainsString('Formacion Nueva', $texto);
        $this->assertStringNotContainsString('Formacion Vieja', $texto, 'La inscripción de la que salió ya no se muestra');
        $this->assertSame(2, $this->activas($torneo));
    }

    // ---- 103 ----

    public function test_criterio_103_la_accion_21_entre_bajas_y_salidas_da_429_y_un_pedido_sin_token_no_suma(): void
    {
        $persona = $this->usuario();
        $this->como($persona);
        $this->token();

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(419, $this->sinToken('/inscripciones/999999999/salir', ['confirmar' => '1'])->getStatusCode());
        }
        for ($i = 0; $i < 20; $i++) {
            $ruta = $i % 2 === 0 ? '/inscripciones/999999999/baja' : '/inscripciones/999999999/salir';
            $this->assertNoExiste($this->accion($ruta, ['confirmar' => '1']));
        }

        $this->assertLimite($this->accion('/inscripciones/999999999/salir', ['confirmar' => '1']));
        $this->assertLimite($this->accion('/inscripciones/999999999/baja', ['confirmar' => '1']));
    }

    // ---- 107 y 110 ----

    public function test_criterio_107_al_salir_un_titular_con_suplente_el_suplente_pasa_a_titular_en_la_misma_operacion(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true);
        [$sale, $queda] = $equipo['titulares'];
        $suplente = $equipo['suplente'];

        $this->como($sale);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->assertSame(
            [$equipo['capitan']->id => 'capitan', $queda->id => 'titular', $suplente->id => 'titular'],
            $this->rolesDe($equipo['inscripcion']),
            'Se borró su fila y el suplente es titular; no queda suplente'
        );
        $this->assertSame('activa', $this->inscripcion($equipo['inscripcion'])->estado);
        $this->assertSame(1, $this->activas($torneo), 'El cupo no cambia');
    }

    public function test_criterio_110_despues_del_ascenso_no_se_suma_otro_suplente_y_las_paginas_muestran_al_ascendido_como_titular(): void
    {
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true);
        $suplente = $equipo['suplente'];
        $this->como($equipo['titulares'][0]);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        [$otroTitular, $nuevoSuplente] = $this->hacerAmigos($equipo['capitan'], 2);
        $this->assertConflicto($this->inscribir($equipo['capitan'], $torneo, [$equipo['titulares'][1], $otroTitular], ['suplente' => $nuevoSuplente->id]), 'capitan_ya_inscripto');
        $this->assertSame(3, count($this->integrantesDe($equipo['inscripcion'])));

        $this->como($suplente);
        $html = (string) $this->pagina('/mis-inscripciones')->getContent();
        $this->assertSame(1, preg_match('#<dt>Tu rol</dt>\s*<dd>(.*?)</dd>#s', $html, $rol), 'Se muestra "Tu rol"');
        $this->assertSame('Titular', trim($rol[1]), 'Mi rol ahora es titular');
        $this->assertSame(1, preg_match('#<span class="apodo">'.preg_quote(e($suplente->apodo), '#').'</span>\s*<span class="chip">(.*?)</span>#s', $html, $chip), 'Figura en la lista de integrantes');
        $this->assertSame('Titular', trim($chip[1]), 'En la lista de integrantes figura como titular');
        $this->anonimo();
        $publico = $this->textoVisible((string) $this->pagina('/torneos/'.$torneo->slug)->getContent());
        $this->assertStringContainsString($suplente->apodo, $publico, 'Sigue en la ficha pública');
    }

    // ---- 109 ----

    public function test_criterio_109_si_algo_falla_entre_el_borrado_y_el_ascenso_no_queda_ningun_cambio(): void
    {
        config(['app.debug' => false]);
        $torneo = $this->torneo3v3();
        $equipo = $this->equipoCompleto($torneo, true);
        $titular = $equipo['titulares'][0];
        $antes = $this->fotoDeLasTablas();
        $this->como($titular);
        $this->token();

        DB::unprepared('CREATE FUNCTION pt_falla_ascenso() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION \'falla forzada por la prueba\'; END $$');
        DB::unprepared("CREATE TRIGGER pt_falla_ascenso_actualiza BEFORE UPDATE ON integrantes FOR EACH ROW WHEN (OLD.rol = 'suplente' AND NEW.rol <> 'suplente') EXECUTE FUNCTION pt_falla_ascenso()");
        DB::unprepared('CREATE TRIGGER pt_falla_ascenso_inserta BEFORE INSERT ON integrantes FOR EACH ROW EXECUTE FUNCTION pt_falla_ascenso()');
        try {
            $respuesta = $this->salir($equipo['inscripcion']);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS pt_falla_ascenso_actualiza ON integrantes');
            DB::unprepared('DROP TRIGGER IF EXISTS pt_falla_ascenso_inserta ON integrantes');
            DB::unprepared('DROP FUNCTION IF EXISTS pt_falla_ascenso()');
        }

        $this->assertGreaterThanOrEqual(400, $respuesta->getStatusCode(), 'La salida no puede darse por buena');
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Ni borrado ni ascenso: todo o nada');
    }
}
