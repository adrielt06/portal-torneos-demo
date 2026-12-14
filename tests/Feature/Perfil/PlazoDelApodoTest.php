<?php

namespace Tests\Feature\Perfil;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\Mensajes;

/**
 * Criterios 28 a 38 de perfil-e-historial.md: bloqueo del apodo según el plazo del reglamento (reloj controlado).
 * El inicio es fecha_inicio a las 00:00 de Argentina (03:00Z). HORA_BASE es 2026-12-07 12:00 UTC (09:00 de Argentina): un torneo que empieza en 2 días con plazo 3 venció el 06/12/2026.
 */
class PlazoDelApodoTest extends CasoDePerfil
{
    public function test_criterio_28_con_plazo_3_un_segundo_antes_del_limite_se_puede_y_en_el_instante_limite_da_409_sin_cambios(): void
    {
        $torneo = $this->torneoConPlazo(3, '2027-04-12', 'Liga Plazo Tres');
        $antesDelLimite = $this->persona('Antes Limite');
        $enElLimite = $this->persona('En Limite');
        $this->equipoDirecto($torneo, $antesDelLimite);
        $this->equipoDirecto($torneo, $enElLimite);
        $foto = $this->fotoDeCuenta($enElLimite);

        // Límite: 09/04/2027 00:00 de Argentina = 03:00Z.
        $this->irA('2027-04-09 02:59:59');
        $this->assertCambiado($antesDelLimite, 'Llego A Tiempo');

        $this->irA('2027-04-09 03:00:00');
        $this->assertBloqueado($this->cambiar($enElLimite, 'Llego Tarde'), 'Liga Plazo Tres', 3, '09/04/2027');
        $this->assertSame($foto, $this->fotoDeCuenta($enElLimite));
    }

    public function test_criterio_29_con_plazo_7_el_limite_es_7_dias_antes_del_inicio_a_las_00_hora_de_argentina(): void
    {
        $torneo = $this->torneoConPlazo(7, '2027-05-10', 'Cartas Plazo Siete');
        $antesDelLimite = $this->persona('Antes Limite');
        $enElLimite = $this->persona('En Limite');
        $this->equipoDirecto($torneo, $antesDelLimite);
        $this->equipoDirecto($torneo, $enElLimite);

        // Límite: 03/05/2027 00:00 de Argentina = 03:00Z.
        $this->irA('2027-05-03 02:59:59');
        $this->assertCambiado($antesDelLimite, 'Llego A Tiempo');

        $this->irA('2027-05-03 03:00:00');
        $this->assertBloqueado($this->cambiar($enElLimite, 'Llego Tarde'), 'Cartas Plazo Siete', 7, '03/05/2027');
        $this->assertSame('En Limite', $this->apodoDe($enElLimite));
    }

    public function test_criterio_30_estando_bloqueada_la_pagina_no_muestra_el_formulario_y_explica_torneo_dias_y_fecha(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($torneo, $persona);

        $this->assertSinFormulario($this->perfilDe($persona), 'apodo_bloqueado', $this->mensajeBloqueo('Liga Plazo Tres', 3, '06/12/2026'));
    }

    public function test_criterio_31_un_torneo_sin_plazo_no_bloquea_ni_el_dia_antes_ni_despues_del_inicio(): void
    {
        $torneo = $this->torneoConPlazo(null, '2027-03-01', 'Copa Sin Plazo');
        $antes = $this->persona('Dia Antes');
        $despues = $this->persona('Dia Despues');
        $this->equipoDirecto($torneo, $antes);
        $this->equipoDirecto($torneo, $despues);

        $this->irA('2027-02-28 23:59:59');
        $this->assertConFormulario($this->perfilDe($antes));
        $this->assertCambiado($antes, 'Cambio Previo');

        $this->irA('2027-03-02 10:00:00');
        $this->assertCambiado($despues, 'Cambio Posterior');
    }

    public function test_criterio_32_con_varios_torneos_bloquea_y_nombra_solo_el_que_esta_en_su_periodo(): void
    {
        $sinVencer = $this->torneoConPlazo(3, $this->dentroDe(30), 'Torneo Sin Vencer');
        $comenzado = $this->torneoConPlazo(7, $this->dentroDe(-1), 'Torneo Comenzado');
        $enPeriodo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Torneo En Periodo');
        $persona = $this->persona('Lucia Prueba');
        foreach ([$sinVencer, $comenzado, $enPeriodo] as $torneo) {
            $this->equipoDirecto($torneo, $persona);
        }

        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Torneo En Periodo', 3, '06/12/2026');
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));
    }

    public function test_criterio_32_con_dos_torneos_en_periodo_nombra_el_que_vencio_primero(): void
    {
        // El de número menor venció después (06/12); el segundo venció antes (04/12).
        $despues = $this->torneoConPlazo(3, $this->dentroDe(2), 'Vencio Despues');
        $primero = $this->torneoConPlazo(7, $this->dentroDe(4), 'Vencio Primero');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($despues, $persona);
        $this->equipoDirecto($primero, $persona);

        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Vencio Primero', 7, '04/12/2026');
    }

    public function test_seccion_04_1_a_igual_momento_limite_nombra_el_torneo_de_numero_menor(): void
    {
        $menor = $this->torneoConPlazo(7, $this->dentroDe(6), 'Numero Menor');
        $mayor = $this->torneoConPlazo(3, $this->dentroDe(2), 'Numero Mayor');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($mayor, $persona);
        $this->equipoDirecto($menor, $persona);

        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Numero Menor', 7, '06/12/2026');
    }

    public function test_criterio_33_tras_dar_de_baja_la_inscripcion_antes_del_inicio_se_puede_cambiar(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres');
        $persona = $this->persona('Lucia Prueba');
        $id = $this->equipoDirecto($torneo, $persona);
        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Liga Plazo Tres', 3, '06/12/2026');

        $this->assertExito($this->accion("/inscripciones/{$id}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);

        $this->assertCambiado($persona, 'Otro Apodo');
    }

    public function test_criterio_33_quien_salio_del_equipo_no_queda_bloqueado(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres', ['titulares' => 2, 'suplente' => true]);
        $equipo = $this->equipoCompleto($torneo);
        $suplente = $equipo['suplente'];
        $this->como($suplente);
        $this->assertExito($this->accion("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::SALIO);

        $this->assertCambiado($suplente, 'Ya Me Fui');
    }

    public function test_criterio_34_capitan_titular_y_suplente_quedan_bloqueados_por_igual(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres', ['titulares' => 2, 'suplente' => true]);
        $equipo = $this->equipoCompleto($torneo);

        foreach ([$equipo['capitan'], $equipo['titulares'][0], $equipo['suplente']] as $indice => $persona) {
            $apodo = $this->apodoDe($persona);
            $this->assertBloqueado($this->cambiar($persona, "Intento {$indice}"), 'Liga Plazo Tres', 3, '06/12/2026');
            $this->assertSame($apodo, $this->apodoDe($persona));
        }
    }

    public function test_criterio_35_inscribirse_despues_del_limite_bloquea_de_inmediato(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres');
        $persona = $this->persona('Lucia Prueba');
        $this->assertConFormulario($this->perfilDe($persona));

        $this->assertExito($this->inscribir($persona, $torneo), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);

        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Liga Plazo Tres', 3, '06/12/2026');
    }

    public function test_criterio_36_el_bloqueo_dura_hasta_un_segundo_antes_del_inicio_y_en_el_inicio_se_destraba(): void
    {
        $torneo = $this->torneoConPlazo(3, '2027-04-12', 'Liga Plazo Tres');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($torneo, $persona);

        // Inicio: 12/04/2027 00:00 de Argentina = 03:00Z.
        $this->irA('2027-04-12 02:59:59');
        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Liga Plazo Tres', 3, '09/04/2027');
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));

        $this->irA('2027-04-12 03:00:00');
        $this->assertConFormulario($this->perfilDe($persona));
        $this->assertCambiado($persona, 'Otro Apodo');

        $tardia = $this->persona('Cuenta Tardia');
        $this->equipoDirecto($torneo, $tardia);
        $this->irA('2027-04-20 10:00:00');
        $this->assertCambiado($tardia, 'Mucho Despues');
    }

    public function test_criterio_36_con_espera_pendiente_desde_el_inicio_responde_apodo_espera(): void
    {
        $torneo = $this->torneoConPlazo(3, '2027-04-12', 'Liga Plazo Tres');
        $persona = $this->usuario(['apodo' => 'Lucia Prueba', 'apodo_cambiado_en' => '2027-04-10 08:00:00+00']);
        $this->equipoDirecto($torneo, $persona);

        $this->irA('2027-04-12 03:00:00');

        // Cambió el 10/04 a las 08:00Z (05:00 de Argentina): puede volver el 17/04 a las 05:00.
        $this->assertEnEspera($this->cambiar($persona, 'Otro Apodo'), '17/04/2027', '05:00');
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));
    }

    public function test_criterio_37_bloqueada_solo_mayusculas_da_409_identico_informa_sin_cambios_y_apodo_ajeno_da_apodo_bloqueado(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres');
        $this->persona('Mateo Prueba');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($torneo, $persona);
        $antes = $this->fotoDeCuenta($persona);

        $this->assertBloqueado($this->cambiar($persona, 'LUCIA PRUEBA'), 'Liga Plazo Tres', 3, '06/12/2026');
        $this->assertExito($this->cambiar($persona, 'Lucia Prueba'), '/perfil', self::SIN_CAMBIOS);
        $ajeno = $this->cambiar($persona, 'Mateo Prueba');
        $this->assertBloqueado($ajeno, 'Liga Plazo Tres', 3, '06/12/2026');
        $this->assertStringNotContainsString(self::TOMADO, (string) $ajeno->getContent());
        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_49_un_torneo_cancelado_no_bloquea_el_apodo_y_otro_activo_dentro_de_su_plazo_si(): void
    {
        $aCancelar = $this->torneoConPlazo(3, $this->dentroDe(2), 'Torneo Que Se Cancela');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($aCancelar, $persona);
        $this->assertBloqueado($this->cambiar($persona, 'Primer Intento'), 'Torneo Que Se Cancela', 3, '06/12/2026');
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));

        DB::table('torneos')->where('id', $aCancelar->id)->update(['estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Se cancela por un motivo ficticio.']);

        $this->assertConFormulario($this->perfilDe($persona));
        $this->assertCambiado($persona, 'Ya Puedo Cambiar');
    }

    public function test_criterio_49_con_un_torneo_cancelado_y_otro_activo_dentro_de_su_plazo_el_cambio_sigue_bloqueado_por_el_activo(): void
    {
        $cancelado = $this->torneoConPlazo(3, $this->dentroDe(2), 'Torneo Cancelado');
        $activo = $this->torneoConPlazo(7, $this->dentroDe(5), 'Torneo Activo En Plazo');
        $persona = $this->persona('Lucia Prueba');
        $this->equipoDirecto($cancelado, $persona);
        $this->equipoDirecto($activo, $persona);
        DB::table('torneos')->where('id', $cancelado->id)->update(['estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Se cancela por un motivo ficticio.']);
        $antes = $this->fotoDeCuenta($persona);

        // El cancelado no cuenta: el mensaje nombra al activo (inicio 12/12 menos 7 días = 05/12).
        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Torneo Activo En Plazo', 7, '05/12/2026');
        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_38_el_bloqueo_no_afecta_a_otra_cuenta_y_los_pedidos_bloqueados_cuentan_en_el_tope(): void
    {
        $torneo = $this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres');
        $bloqueada = $this->persona('Lucia Prueba');
        $libre = $this->persona('Cuenta Libre');
        $this->equipoDirecto($torneo, $bloqueada);

        for ($i = 1; $i <= 10; $i++) {
            $this->assertConflicto($this->cambiar($bloqueada, "Intento {$i}"), 'apodo_bloqueado');
        }
        $this->assertLimite($this->cambiar($bloqueada, 'Intento Once'));
        $this->assertCambiado($libre, 'Libre Nueva');
    }
}
