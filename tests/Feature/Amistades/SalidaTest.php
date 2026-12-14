<?php

namespace Tests\Feature\Amistades;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 95 a 103 y 107 a 114 de amistades-e-inscripcion.md (D-097): salida de un integrante del equipo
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

    private const AVISO_BAJA = 'Saliste del equipo. Como quedó incompleto, la inscripción del equipo se dio de baja y el lugar quedó libre.';

    public function test_criterio_96_un_titular_de_un_equipo_3v3_sin_suplente_sale_y_la_inscripcion_pasa_a_baja_con_aviso_y_log(): void
    {
        $logs = $this->capturarLogs();
        $torneo = $this->torneo3v3(['cupo' => 1]);
        $equipo = $this->equipoCompleto($torneo, false, null, 'Equipo Que Cae');
        [$sale, $queda] = $equipo['titulares'];

        $this->como($sale);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', self::AVISO_BAJA);

        $fila = $this->inscripcion($equipo['inscripcion']);
        $this->assertSame('baja', $fila->estado);
        $this->assertNotNull($fila->baja_en, 'Queda con baja_en');
        $this->assertSame([], $this->integrantesDe($equipo['inscripcion']), 'Se borran todas las filas de integrantes');
        $this->assertSame(0, $this->activas($torneo), 'El cupo se libera');

        $salidas = array_values(array_filter($this->lineasDeLog($logs), fn ($l) => ($l['evento'] ?? '') === 'inscripcion.salir'));
        $this->assertCount(1, $salidas);
        $this->assertSame(['ok', 'equipo_dado_de_baja', $sale->id], [$salidas[0]['resultado'], $salidas[0]['motivo'] ?? null, $salidas[0]['usuario']]);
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

    public function test_criterio_98_en_2_contra_2_cualquier_no_capitan_puede_salir_y_solo_el_capitan_recibe_403_sin_salida_no_permitida(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $conSuplente = $this->equipoCompleto($torneo, true);
        $sinSuplente = $this->equipoCompleto($torneo, false);

        // El suplente sale: 302 normal, el equipo sigue activo.
        $this->como($conSuplente['suplente']);
        $this->assertExito($this->salir($conSuplente['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);
        $this->assertSame('activa', $this->inscripcion($conSuplente['inscripcion'])->estado);

        // Un titular sin suplente sale: aviso de baja.
        $this->como($sinSuplente['titulares'][0]);
        $this->assertExito($this->salir($sinSuplente['inscripcion']), '/mis-inscripciones', self::AVISO_BAJA);
        $this->assertSame('baja', $this->inscripcion($sinSuplente['inscripcion'])->estado);

        // El capitán sigue sin poder salir.
        $antes = $this->fotoDeLasTablas();
        $this->como($conSuplente['capitan']);
        $respuesta = $this->salir($conSuplente['inscripcion']);
        $this->assertConflicto($respuesta, 'sin_permiso', 403);
        $this->assertSame($antes, $this->fotoDeLasTablas());
        $this->assertStringNotContainsString('salida_no_permitida', (string) $respuesta->getContent());
    }

    public function test_criterio_98_en_un_individual_armado_a_mano_la_salida_del_no_capitan_no_da_salida_no_permitida(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 8]);
        $capitan = $this->usuario();
        $armado = $this->usuario();
        $id = $this->equipoDirecto($torneo, $capitan, [$armado]);

        $this->como($armado);
        $respuesta = $this->salir($id);

        $this->assertStringNotContainsString('salida_no_permitida', (string) $respuesta->getContent());
        $this->assertNotSame(409, $respuesta->getStatusCode(), 'Ya no existe el 409 de salida_no_permitida');
        $this->assertLessThan(500, $respuesta->getStatusCode());
    }

    // ---- 99 ----

    public function test_criterio_99_con_el_torneo_comenzado_da_torneo_comenzado_tambien_para_un_titular_sin_suplente(): void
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

    public function test_criterio_99_el_limite_es_la_medianoche_de_argentina_del_dia_de_inicio_y_la_salida_se_permite_despues_del_cierre(): void
    {
        $cierre = Carbon::parse('2026-12-01 00:00:00', 'UTC');
        $torneo = $this->torneo3v3(['inicio' => '2026-12-08', 'cierre' => $cierre]);
        $primero = $this->equipoCompleto($torneo, true);
        $segundo = $this->equipoCompleto($torneo, true);

        // Inicio: 08/12/2026 00:00 de Argentina = 03:00Z.
        $this->travelTo(Carbon::parse('2026-12-08 02:59:59', 'UTC'));
        $this->como($primero['suplente']);
        $this->assertExito($this->salir($primero['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->travelTo(Carbon::parse('2026-12-08 03:00:00', 'UTC'));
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

    // ---- 111 ----

    public function test_criterio_111_el_capitan_no_sale_aunque_haya_suplente_y_un_titular_de_2v2_con_suplente_sale_y_el_suplente_asciende(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);

        $this->como($equipo['capitan']);
        $respuesta = $this->salir($equipo['inscripcion']);
        $this->assertConflicto($respuesta, 'sin_permiso', 403);
        $this->assertStringContainsString('El capitán no puede salir: dá de baja al equipo.', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertCount(3, $this->integrantesDe($equipo['inscripcion']));

        $this->como($equipo['titulares'][0]);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->assertSame(
            [$equipo['capitan']->id => 'capitan', $equipo['suplente']->id => 'titular'],
            $this->rolesDe($equipo['inscripcion'])
        );
        $this->assertSame('activa', $this->inscripcion($equipo['inscripcion'])->estado);
    }

    // ---- 112 a 114 ----

    public function test_criterio_112_un_titular_de_2v2_sin_suplente_sale_la_inscripcion_pasa_a_baja_y_solo_el_capitan_la_ve(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        $equipo = $this->equipoCompleto($torneo, false, null, 'Dupla Que Cae');
        $sale = $equipo['titulares'][0];

        $this->como($sale);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', self::AVISO_BAJA);

        $fila = $this->inscripcion($equipo['inscripcion']);
        $this->assertSame('baja', $fila->estado);
        $this->assertNotNull($fila->baja_en);
        $this->assertSame([], $this->integrantesDe($equipo['inscripcion']), 'Sin filas de integrantes');
        $this->assertSame(0, $this->activas($torneo), 'El cupo se libera');

        $this->como($equipo['capitan']);
        $textoCapitan = $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent());
        $this->assertStringContainsString('Dupla Que Cae', $textoCapitan, 'El capitán ve su equipo');
        $this->assertMatchesRegularExpression('/baja/iu', $textoCapitan, 'En estado baja');

        $this->como($sale);
        $this->assertStringNotContainsString('Dupla Que Cae', $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent()), 'Quien salió no lo ve');

        $this->como($equipo['capitan']);
        $this->assertNoExiste($this->salir($equipo['inscripcion']));
    }

    public function test_criterio_112_con_el_cupo_liberado_otro_equipo_se_inscribe_y_quien_salio_y_el_titular_que_quedo_pueden_inscribirse_en_otro(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        $equipo = $this->equipoCompleto($torneo, false, null, 'Dupla Que Cae');
        [$sale] = $equipo['titulares'];

        $this->como($sale);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', self::AVISO_BAJA);

        [$otroCapitan, $amigos] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($otroCapitan, $torneo, $amigos, ['nombre_equipo' => 'Dupla Nueva']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneo), 'El lugar liberado se ocupó con el otro equipo (cupo 1)');
        $this->assertSame('baja', $this->inscripcion($equipo['inscripcion'])->estado);

        // Con cupo suficiente, quien salió arma otro equipo.
        $torneoB = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $equipoB = $this->equipoCompleto($torneoB, false);
        $amigoB = $this->hacerAmigos($equipoB['titulares'][0], 1);
        $this->como($equipoB['titulares'][0]);
        $this->assertExito($this->salir($equipoB['inscripcion']), '/mis-inscripciones', self::AVISO_BAJA);
        $this->assertExito($this->inscribir($equipoB['titulares'][0], $torneoB, $amigoB, ['nombre_equipo' => 'Dupla Otra']), $this->rutaInscripcion($torneoB), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneoB));
    }

    public function test_criterio_113_en_2v2_con_suplente_armado_sale_el_suplente_se_borra_su_fila_y_el_equipo_sigue_activo_con_el_mismo_cupo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);

        $this->como($equipo['suplente']);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);

        $this->assertSame(
            [$equipo['capitan']->id => 'capitan', $equipo['titulares'][0]->id => 'titular'],
            $this->rolesDe($equipo['inscripcion'])
        );
        $this->assertSame('activa', $this->inscripcion($equipo['inscripcion'])->estado);
        $this->assertNull($this->inscripcion($equipo['inscripcion'])->baja_en);
        $this->assertSame(1, $this->activas($torneo), 'El cupo no cambia');
    }

    public function test_criterio_114_quien_salio_se_inscribe_en_otro_equipo_y_mis_inscripciones_muestra_la_nueva_y_no_la_que_dejo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true, null, 'Dupla Dejada');
        $sale = $equipo['titulares'][0];
        $amigos = $this->hacerAmigos($sale, 1);

        $this->como($sale);
        $this->assertExito($this->salir($equipo['inscripcion']), '/mis-inscripciones', Mensajes::SALIO);
        $this->assertSame([], array_filter($this->integrantesDe($equipo['inscripcion']), fn ($i) => (int) $i->cuenta_id === (int) $sale->id), 'Su fila se borró');
        $this->assertExito($this->inscribir($sale, $torneo, $amigos, ['nombre_equipo' => 'Dupla Recien Armada']), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $texto = $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent());
        $this->assertStringContainsString('Dupla Recien Armada', $texto);
        $this->assertStringNotContainsString('Dupla Dejada', $texto);
        $this->assertSame(2, $this->activas($torneo));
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
