<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 53 a 58 de amistades-e-inscripcion.md: baja del capitán y /mis-inscripciones.
 * La baja contra un alta simultánea está en ConcurrenciaAmistadesTest.
 */
class BajaYConsultaTest extends CasoDeAmistades
{
    public function test_criterio_53_el_capitan_da_de_baja_borra_los_integrantes_conserva_la_fila_y_libera_el_cupo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        $capitan = $this->persona('Capitana Ficticia');
        $titular = $this->persona('Titular Ficticio');
        $this->amistad($capitan, $titular);
        $id = $this->equipoDirecto($torneo, $capitan, [$titular], null, 'Los Que Se Van');
        $antes = $this->inscripcion($id);

        $this->como($capitan);
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $fila = $this->inscripcion($id);
        $this->assertSame('baja', $fila->estado);
        $this->assertNotNull($fila->baja_en);
        $this->assertSame([$antes->torneo_id, $antes->capitan_id, $antes->nombre_equipo, $antes->reglamento_id], [$fila->torneo_id, $fila->capitan_id, $fila->nombre_equipo, $fila->reglamento_id], 'Se conservan torneo, capitán, nombre y reglamento');
        $this->assertSame([], $this->integrantesDe($id), 'No quedan integrantes');
        $this->assertSame(0, $this->activas($torneo));
        $this->assertMatchesRegularExpression('/baja/iu', $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent()), 'Se muestra como baja');

        [$otro, $amigos] = $this->capitanConAmigos(1);
        $this->assertExito($this->inscribir($otro, $torneo, $amigos), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneo), 'El lugar quedó libre para otro equipo');
    }

    public function test_criterio_53_despues_de_la_baja_los_integrantes_pueden_inscribirse_en_otro_equipo_del_torneo(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 4]);
        $capitan = $this->usuario();
        $titular = $this->usuario();
        $this->amistad($capitan, $titular);
        $id = $this->equipoDirecto($torneo, $capitan, [$titular]);
        $amigoDelTitular = $this->hacerAmigos($titular, 1)[0];

        $this->como($capitan);
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $this->assertExito($this->inscribir($titular, $torneo, [$amigoDelTitular]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $this->assertSame(1, $this->activas($torneo));
    }

    public function test_criterio_54_la_baja_repetida_responde_ya_estaba_dada_de_baja_sin_cambios_y_sin_confirmar_se_pide_la_casilla(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 4]);
        $capitan = $this->usuario();
        $id = $this->equipoDirecto($torneo, $capitan);
        $this->como($capitan);

        $this->assertErrorRedirigido($this->accion("/inscripciones/{$id}/baja"), 'confirmacion_requerida');
        $this->assertSame('activa', $this->inscripcion($id)->estado, 'Sin confirmar no cambia nada');

        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);
        $despues = $this->inscripcion($id);

        $this->travelTo(Carbon::now('UTC')->addMinutes(5));
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_REPETIDA);
        $this->assertEquals($despues, $this->inscripcion($id), 'La baja repetida no cambia baja_en');
    }

    public function test_criterio_55_un_titular_o_el_suplente_reciben_403_y_una_tercera_persona_o_el_admin_reciben_404(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);
        $tercera = $this->usuario();
        $admin = User::factory()->administrador()->create();
        $id = $equipo['inscripcion'];
        $antes = $this->fotoDeLasTablas();

        foreach ([$equipo['titulares'][0], $equipo['suplente']] as $integrante) {
            $this->como($integrante);
            $respuesta = $this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']);
            $this->assertConflicto($respuesta, 'sin_permiso', 403);
            $this->assertStringContainsString('Solo el capitán puede dar de baja al equipo.', $this->textoVisible((string) $respuesta->getContent()));
        }
        foreach ([$tercera, $admin] as $ajeno) {
            $this->como($ajeno);
            $ajena = $this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']);
            $inexistente = $this->accion('/inscripciones/999999999/baja', ['confirmar' => '1']);
            $this->assertNoExiste($ajena);
            $this->assertSame($this->textoVisible((string) $inexistente->getContent()), $this->textoVisible((string) $ajena->getContent()), 'Igual que un número inexistente');
        }

        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_56_con_fecha_inicio_alcanzada_la_baja_da_torneo_comenzado_y_el_limite_es_a_las_00_00_de_argentina(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 4, 'inicio' => '2026-12-08', 'cierre' => Carbon::parse('2026-12-01 00:00:00', 'UTC')]);
        $primera = $this->usuario();
        $segunda = $this->usuario();
        $antes = $this->equipoDirecto($torneo, $primera);
        $despues = $this->equipoDirecto($torneo, $segunda);

        // Inicio: 08/12/2026 00:00 de Argentina = 03:00Z.
        $this->travelTo(Carbon::parse('2026-12-08 02:59:59', 'UTC'));
        $this->como($primera);
        $this->assertExito($this->accion("/inscripciones/{$antes}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $this->travelTo(Carbon::parse('2026-12-08 03:00:00', 'UTC'));
        $this->como($segunda);
        $respuesta = $this->accion("/inscripciones/{$despues}/baja", ['confirmar' => '1']);

        $this->assertConflicto($respuesta, 'torneo_comenzado');
        $this->assertStringContainsString('El torneo ya comenzó: no se puede dar de baja la inscripción.', $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame('activa', $this->inscripcion($despues)->estado);
    }

    public function test_criterio_57_la_baja_despues_del_cierre_se_permite_pero_el_lugar_no_puede_ser_ocupado(): void
    {
        $cierre = Carbon::now('UTC')->addMinutes(30);
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1, 'cierre' => $cierre]);
        $capitan = $this->usuario();
        $id = $this->equipoDirecto($torneo, $capitan);
        $nuevo = $this->usuario();

        $this->travelTo($cierre->copy()->addMinute());
        $this->como($capitan);
        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $this->assertConflicto($this->inscribir($nuevo, $torneo), 'inscripciones_cerradas');
        $this->assertSame(0, $this->activas($torneo), 'El lugar queda libre pero cerrado');
    }

    public function test_criterio_58_mis_inscripciones_lista_solo_las_propias_la_mas_reciente_primero_incluida_la_baja(): void
    {
        $viejo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $nuevo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        DB::table('torneos')->where('id', $viejo->id)->update(['nombre' => 'Torneo Viejo Ficticio']);
        DB::table('torneos')->where('id', $nuevo->id)->update(['nombre' => 'Torneo Nuevo Ficticio']);
        $yo = $this->persona('Yo Ficticia');
        $amigo = $this->persona('Mi Amigo');
        $ajeno = $this->persona('Persona Ajena');
        $otroAmigo = $this->persona('Amigo Ajeno');
        $this->equipoDirecto($viejo, $yo, [$amigo], null, 'Mi Equipo Viejo', 'baja', ['creada_en' => Carbon::now('UTC')->subDays(2)]);
        $this->equipoDirecto($nuevo, $amigo, [$yo], null, 'Mi Equipo Nuevo', 'activa', ['creada_en' => Carbon::now('UTC')->subDay()]);
        $this->equipoDirecto($nuevo, $ajeno, [$otroAmigo], null, 'Equipo Ajeno Ficticio');

        $this->como($yo);
        $texto = $this->textoVisible((string) $this->pagina('/mis-inscripciones')->getContent());

        $this->assertStringContainsString('Mi Equipo Viejo', $texto, 'Incluye las dadas de baja');
        $this->assertStringContainsString('Mi Equipo Nuevo', $texto, 'Incluye las que tiene como integrante');
        $this->assertLessThan(strpos($texto, 'Mi Equipo Viejo'), strpos($texto, 'Mi Equipo Nuevo'), 'La más reciente primero');
        foreach (['Equipo Ajeno Ficticio', 'Persona Ajena', 'Amigo Ajeno'] as $ajena) {
            $this->assertStringNotContainsString($ajena, $texto, 'Nada de otros equipos');
        }
        $this->assertMatchesRegularExpression('/baja/iu', $texto);
        $this->assertMatchesRegularExpression('/activa/iu', $texto);
    }
}
