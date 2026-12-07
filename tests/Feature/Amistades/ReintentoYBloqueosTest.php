<?php

namespace Tests\Feature\Amistades;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 80 a 93 de amistades-e-inscripcion.md (D-097): reintento tras un rechazo, bloquear, desbloquear
 * y qué no puede notar la persona bloqueada. La simultaneidad (94) está en ConcurrenciaAmistadesTest.
 */
class ReintentoYBloqueosTest extends CasoDeAmistades
{
    // ---- 80 a 83: rechazo con reintento ----

    public function test_criterio_80_pasada_una_hora_el_solicitante_reintenta_y_la_fila_vuelve_a_pendiente_en_el_mismo_sentido(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/rechazar"), '/amigos', 'Solicitud rechazada.');
        $this->assertDoesNotMatchRegularExpression('/rechaz/iu', $this->textoVisible($this->amigosDe($a)), 'A no recibió ningún aviso del rechazo');

        $this->travelTo($inicio->copy()->addSeconds(3601));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');

        $fila = DB::table('amistades')->where('id', $id)->first();
        $this->assertSame(1, $this->cantidadAmistades());
        $this->assertSame([$a->id, $b->id, 'pendiente', null], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
        $this->assertGreaterThanOrEqual($inicio->copy()->addSeconds(3601)->timestamp, Carbon::parse($fila->creada_en)->timestamp, 'creada_en pasa al momento del reintento');
        $this->assertStringContainsString('Alfa Ficticia', $this->textoVisible($this->amigosDe($b)), 'B la ve en Recibidas');
    }

    public function test_criterio_81_a_los_59_minutos_59_segundos_sigue_rechazada_y_a_los_60_minutos_exactos_pasa_a_pendiente(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());
        $antes = DB::table('amistades')->where('id', $id)->first();

        $this->travelTo($inicio->copy()->addSeconds(3599));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertEquals($antes, DB::table('amistades')->where('id', $id)->first(), 'A 59:59 sigue rechazada, sin cambios');

        $this->travelTo($inicio->copy()->addSeconds(3600));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $fila = DB::table('amistades')->where('id', $id)->first();
        $this->assertSame(['pendiente', null], [$fila->estado, $fila->respondida_en], 'A los 60:00 exactos pasa a pendiente');
    }

    public function test_criterio_82_quien_rechazo_puede_enviar_un_segundo_despues_y_la_fila_invierte_los_roles(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());

        $this->travelTo($inicio->copy()->addSecond());
        $this->assertExito($this->solicitar($b, ['apodo' => $a->apodo]), '/amigos', 'Solicitud enviada.');

        $fila = DB::table('amistades')->where('id', $id)->first();
        $this->assertSame([$b->id, $a->id, 'pendiente', null], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado, $fila->respondida_en]);
        $this->assertSame(1, $this->cantidadAmistades());
    }

    public function test_criterio_83_el_reintento_cuenta_en_el_tope_de_20_pendientes_y_la_fila_sigue_rechazada(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());
        foreach ($this->usuarios(20) as $destino) {
            $this->amistad($a, $destino, 'pendiente');
        }
        $antes = DB::table('amistades')->where('id', $id)->first();

        $this->travelTo($inicio->copy()->addSeconds(3601));
        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertConflicto($respuesta, 'tope_solicitudes');
        $this->assertEquals($antes, DB::table('amistades')->where('id', $id)->first());
    }

    public function test_criterio_83_el_reintento_cuenta_en_el_limite_de_10_envios_por_hora(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());
        $antes = DB::table('amistades')->where('id', $id)->first();

        $this->travelTo($inicio->copy()->addSeconds(3601));
        for ($i = 0; $i < 10; $i++) {
            $this->solicitar($a, ['apodo' => 'Ab']);
        }
        $respuesta = $this->solicitar($a, ['apodo' => $b->apodo]);

        $this->assertLimite($respuesta);
        $this->assertEquals($antes, DB::table('amistades')->where('id', $id)->first(), 'El pedido 11 no reabre la solicitud');
    }

    public function test_criterio_83_si_b_rechaza_de_nuevo_el_ciclo_se_repite_desde_el_nuevo_respondida_en(): void
    {
        $inicio = $this->congelar(self::HORA_BASE);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'rechazada', $inicio->copy());

        $segundo = $inicio->copy()->addSeconds(3600);
        $this->travelTo($segundo);
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertSame('pendiente', DB::table('amistades')->where('id', $id)->value('estado'));
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/rechazar"), '/amigos', 'Solicitud rechazada.');
        $rechazada = DB::table('amistades')->where('id', $id)->first();
        $this->assertEqualsWithDelta($segundo->timestamp, Carbon::parse($rechazada->respondida_en)->timestamp, 2, 'respondida_en es la del nuevo rechazo');

        $this->travelTo($segundo->copy()->addMinutes(30));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertSame('rechazada', DB::table('amistades')->where('id', $id)->value('estado'), 'A los 30 minutos del nuevo rechazo no pasa nada');

        $this->travelTo($segundo->copy()->addMinutes(60));
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertSame('pendiente', DB::table('amistades')->where('id', $id)->value('estado'), 'A la hora del nuevo rechazo vuelve a pendiente');
    }

    // ---- 84 a 86: bloquear ----

    public function test_criterio_84_el_destinatario_bloquea_una_solicitud_pendiente_y_la_ve_en_su_lista_de_bloqueados(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->amistad($a, $b, 'pendiente');

        $this->como($b);
        $pagina = $this->assertExito($this->accion("/amigos/solicitudes/{$id}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');

        $this->assertSame(1, $this->cantidadBloqueos());
        $bloqueo = DB::table('bloqueos')->first();
        $this->assertSame([$b->id, $a->id], [$bloqueo->bloqueador_id, $bloqueo->bloqueado_id]);
        $this->assertSame(0, $this->cantidadAmistades(), 'No queda ninguna fila de amistad');
        $texto = $this->textoVisible((string) $pagina->getContent());
        $this->assertStringContainsString('Alfa Ficticia', $texto, 'B ve a A en Bloqueados');
        $this->assertStringContainsString('Desbloquear', $texto);
        $this->assertStringNotContainsString($a->correo, (string) $pagina->getContent());
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function quienBloquea(): array
    {
        return ['bloquea quien envió' => [true], 'bloquea quien recibió' => [false]];
    }

    #[DataProvider('quienBloquea')]
    public function test_criterio_85_bloquear_a_un_amigo_borra_la_amistad_deja_un_bloqueo_y_no_toca_el_equipo(bool $bloqueaElSolicitante): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $amistad = $this->amistad($a, $b);
        $inscripcion = $this->equipoDirecto($torneo, $a, [$b]);
        $rolesAntes = $this->rolesDe($inscripcion);
        [$quien, $otro] = $bloqueaElSolicitante ? [$a, $b] : [$b, $a];

        $this->como($quien);
        $this->assertExito($this->accion("/amigos/{$amistad}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');

        $this->assertSame(0, $this->cantidadAmistades());
        $this->assertSame(1, $this->cantidadBloqueos());
        $bloqueo = DB::table('bloqueos')->first();
        $this->assertSame([$quien->id, $otro->id], [$bloqueo->bloqueador_id, $bloqueo->bloqueado_id], 'Un bloqueo, en una sola dirección');
        $this->assertSame($rolesAntes, $this->rolesDe($inscripcion), 'Siguen en el mismo equipo');
        $this->assertSame('activa', $this->inscripcion($inscripcion)->estado);
    }

    public function test_criterio_86_al_bloquear_se_borra_la_fila_entre_las_dos_cuentas_y_no_las_ajenas(): void
    {
        [$x1, $y1, $x2, $y2, $x3, $y3, $z, $w] = $this->usuarios(8);
        $pendiente = $this->amistad($x1, $y1, 'pendiente');
        $aceptada = $this->amistad($x2, $y2);
        $otraAceptada = $this->amistad($x3, $y3);
        $ajena = $this->amistad($z, $w);

        $this->como($y1);
        $this->assertExito($this->accion("/amigos/solicitudes/{$pendiente}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');
        $this->como($x2);
        $this->assertExito($this->accion("/amigos/{$aceptada}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');
        $this->como($y3);
        $this->assertExito($this->accion("/amigos/{$otraAceptada}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');

        $this->assertNull($this->filaAmistad($x1, $y1));
        $this->assertNull($this->filaAmistad($x2, $y2));
        $this->assertNull($this->filaAmistad($x3, $y3));
        $this->assertNotNull($this->filaAmistad($z, $w), 'Las amistades de otras personas no se tocan');
        $this->assertSame(1, $this->cantidadAmistades());
        $this->assertSame(3, $this->cantidadBloqueos());
        $this->assertSame($ajena, (int) DB::table('amistades')->value('id'));
    }

    // ---- 87 y 88: lo que la bloqueada no puede notar ----

    public function test_criterio_87_la_persona_bloqueada_recibe_la_misma_respuesta_que_en_un_envio_normal_y_no_se_crea_nada(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $e = $this->persona('Normal Ficticia');
        $f = $this->persona('Rechazo Reciente');
        $this->ponerCodigo($b, 'K7M2XQ9R');
        $this->bloqueo($b, $a);
        $this->amistad($a, $f, 'rechazada', Carbon::now('UTC'));

        $porApodo = $this->solicitar($a, ['apodo' => 'Jugador Ficticio']);
        $avisoApodo = $this->avisoDe((string) $this->seguir($porApodo)->getContent());
        $porCodigo = $this->solicitar($a, ['codigo' => 'K7M2XQ9R']);
        $avisoCodigo = $this->avisoDe((string) $this->seguir($porCodigo)->getContent());
        $filasConB = DB::table('amistades')->where(fn ($q) => $q->where('solicitante_id', $b->id)->orWhere('destinatario_id', $b->id))->count();
        $paginaDeA = $this->textoVisible($this->amigosDe($a));
        $normal = $this->solicitar($a, ['apodo' => 'Normal Ficticia']);
        $avisoNormal = $this->avisoDe((string) $this->seguir($normal)->getContent());
        $rechazoReciente = $this->solicitar($a, ['apodo' => 'Rechazo Reciente']);
        $avisoRechazo = $this->avisoDe((string) $this->seguir($rechazoReciente)->getContent());

        $this->assertSame(0, $filasConB, 'No se crea ninguna fila con la persona que bloqueó');
        $this->assertStringNotContainsString('Jugador Ficticio', $paginaDeA, 'Nada en "Enviadas"');
        $this->assertSame(1, $this->cantidadBloqueos());
        foreach ([$porApodo, $porCodigo, $normal, $rechazoReciente] as $respuesta) {
            $this->assertSame(302, $respuesta->getStatusCode());
            $this->assertSame('/amigos', $this->rutaDe($respuesta));
        }
        $this->assertStringContainsString('Solicitud enviada.', $avisoNormal);
        foreach ([$avisoApodo, $avisoCodigo, $avisoRechazo] as $aviso) {
            $this->assertSame($avisoNormal, $aviso, 'El mismo aviso que cualquier envío');
        }
        $this->assertSame((string) $normal->getContent(), (string) $porApodo->getContent(), 'Mismo cuerpo de respuesta que un envío normal');
        $this->assertSame((string) $normal->getContent(), (string) $porCodigo->getContent());
        $this->assertSame((string) $normal->getContent(), (string) $rechazoReciente->getContent(), 'Indistinguible de un rechazo reciente');
    }

    public function test_criterio_88_quien_bloqueo_no_puede_enviar_y_ve_el_aviso_de_que_bloqueo_a_esa_persona(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $this->bloqueo($b, $a);

        $respuesta = $this->solicitar($b, ['apodo' => $a->apodo]);

        $this->assertConflicto($respuesta, 'bloqueaste_a_esa_persona');
        $this->assertStringContainsString(Mensajes::BLOQUEASTE, $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame(0, $this->cantidadAmistades());
        $this->assertSame(1, $this->cantidadBloqueos());
    }

    // ---- 89 ----

    /**
     * @return array<string, array{0: bool}>
     */
    public static function direccionDelBloqueo(): array
    {
        return ['el capitán bloqueó al elegido' => [true], 'el elegido bloqueó al capitán' => [false]];
    }

    #[DataProvider('direccionDelBloqueo')]
    public function test_criterio_89_un_bloqueo_en_cualquier_sentido_da_no_es_amigo_aunque_haya_una_amistad_aceptada(bool $bloqueoElCapitan): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);
        $elegido = $amigos[0];
        $noAmigo = $this->usuario();
        $bloqueoElCapitan ? $this->bloqueo($capitan, $elegido) : $this->bloqueo($elegido, $capitan);
        $this->assertNotNull($this->filaAmistad($capitan, $elegido), 'La amistad aceptada se insertó directo, junto con el bloqueo');

        $conBloqueo = $this->inscribir($capitan, $torneo, [$elegido]);
        $conNoAmigo = $this->inscribir($capitan, $torneo, [$noAmigo]);

        $this->assertConflicto($conBloqueo, 'no_es_amigo');
        $this->assertConflicto($conNoAmigo, 'no_es_amigo');
        $this->assertSame($this->textoDeError((string) $conNoAmigo->getContent()), $this->textoDeError((string) $conBloqueo->getContent()), 'El mismo texto que para un no amigo');
        $this->assertSame(0, DB::table('inscripciones')->count());
        $this->assertSame(0, DB::table('integrantes')->count());
    }

    // ---- 90 y 91 ----

    public function test_criterio_90_desbloquear_borra_el_bloqueo_no_restaura_nada_y_permite_volver_a_enviar(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $id = $this->bloqueo($b, $a);

        $this->como($b);
        $this->assertExito($this->accion("/amigos/bloqueos/{$id}/desbloquear"), '/amigos', 'Usuario desbloqueado.');

        $this->assertSame(0, $this->cantidadBloqueos());
        $this->assertSame(0, $this->cantidadAmistades(), 'No vuelve la amistad ni ninguna solicitud');
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $fila = $this->filaAmistad($a, $b);
        $this->assertSame([$a->id, $b->id, 'pendiente'], [$fila->solicitante_id, $fila->destinatario_id, $fila->estado]);
    }

    public function test_criterio_90_desbloquear_dos_veces_o_un_bloqueo_ajeno_da_404_y_no_cambia_nada(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $c = $this->persona('Tercera Ficticia');
        $id = $this->bloqueo($b, $a);
        $antes = $this->fotoDeLasTablas();

        $this->como($a);
        $this->assertNoExiste($this->accion("/amigos/bloqueos/{$id}/desbloquear"));
        $this->como($c);
        $this->assertNoExiste($this->accion("/amigos/bloqueos/{$id}/desbloquear"));
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Un bloqueo ajeno no se puede deshacer');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/bloqueos/{$id}/desbloquear"), '/amigos', 'Usuario desbloqueado.');
        $this->assertNoExiste($this->accion("/amigos/bloqueos/{$id}/desbloquear"));
    }

    public function test_criterio_91_permisos_de_bloquear_solicitante_tercero_y_estados_que_no_corresponden(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $c = $this->persona('Tercera Ficticia');
        [$d, $e] = $this->usuarios(2);
        $pendiente = $this->amistad($a, $b, 'pendiente');
        $rechazada = $this->amistad($d, $e, 'rechazada');
        $otraPendiente = $this->amistad($c, $e, 'pendiente');
        $antes = $this->fotoDeLasTablas();

        $this->como($a);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$pendiente}/bloquear"), 'sin_permiso', 403);
        $this->como($c);
        $ajenaSolicitud = $this->accion("/amigos/solicitudes/{$pendiente}/bloquear");
        $ajenaAmistad = $this->accion("/amigos/{$pendiente}/bloquear");
        $inexistente = $this->accion('/amigos/solicitudes/999999999/bloquear');
        $this->assertNoExiste($ajenaSolicitud);
        $this->assertNoExiste($ajenaAmistad);
        $this->assertSame($this->textoVisible((string) $inexistente->getContent()), $this->textoVisible((string) $ajenaSolicitud->getContent()));
        $this->como($e);
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$rechazada}/bloquear"), 'solicitud_no_pendiente');
        $this->assertConflicto($this->accion("/amigos/{$otraPendiente}/bloquear"), 'solicitud_no_pendiente');

        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Nada cambió');
    }

    // ---- 92 ----

    public function test_criterio_92_con_100_bloqueados_el_101_da_tope_bloqueos_y_con_99_el_100_entra(): void
    {
        $x = $this->persona('Alfa Ficticia');
        [$p1, $p2] = $this->usuarios(2);
        foreach ($this->usuarios(99) as $bloqueado) {
            $this->bloqueo($x, $bloqueado);
        }
        $primera = $this->amistad($p1, $x, 'pendiente');
        $segunda = $this->amistad($p2, $x, 'pendiente');

        $this->como($x);
        $this->assertExito($this->accion("/amigos/solicitudes/{$primera}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');
        $this->assertSame(100, $this->cantidadBloqueos());

        $antes = $this->fotoDeLasTablas();
        $this->assertConflicto($this->accion("/amigos/solicitudes/{$segunda}/bloquear"), 'tope_bloqueos');
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'El 101 no cambia nada');
    }

    // ---- 93 ----

    public function test_criterio_93_la_persona_bloqueada_no_ve_ninguna_diferencia_en_su_pagina_y_el_bloqueador_ve_solo_apodos(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b = $this->persona('Jugador Ficticio');
        $antes = $this->textoVisible($this->amigosDe($a));
        $id = $this->amistad($a, $b, 'pendiente');

        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');

        $despues = $this->textoVisible($this->amigosDe($a));
        $this->assertSame($antes, $despues, 'La página de la persona bloqueada queda igual que sin ninguna relación');
        $this->assertStringNotContainsString('Jugador Ficticio', $despues);
        $paginaDeB = $this->amigosDe($b);
        $this->assertStringContainsString('Alfa Ficticia', $this->textoVisible($paginaDeB));
        $this->assertStringNotContainsString($a->correo, $paginaDeB);
        $codigoA = $this->codigoDe($a);
        $this->assertNotNull($codigoA);
        $this->assertStringNotContainsString($codigoA, $paginaDeB, 'Nunca el código ajeno');
    }
}
