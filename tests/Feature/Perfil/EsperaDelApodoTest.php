<?php

namespace Tests\Feature\Perfil;

use App\Models\User;

/**
 * Criterios 40 a 46 y 48 de perfil-e-historial.md: espera de 7 días entre cambios (reloj controlado).
 * El 47 (simultaneidad) está en SimultaneidadTest.
 */
class EsperaDelApodoTest extends CasoDePerfil
{
    /** Cuenta que cambió su apodo hace 2 días: puede volver a cambiar el 12/12/2026 a las 09:00 de Argentina (12:00Z). */
    private function enEspera(string $apodo = 'Lucia Prueba'): User
    {
        return $this->usuario(['apodo' => $apodo, 'apodo_cambiado_en' => '2026-12-05 12:00:00+00']);
    }

    public function test_criterio_40_una_cuenta_que_nunca_cambio_puede_hacerlo_y_queda_guardada_la_fecha(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $this->assertNull($this->cambiadoEn($persona));

        $this->assertCambiado($persona, 'Primer Cambio');

        $this->assertSame(self::HORA_BASE, $this->cambiadoEn($persona));
    }

    public function test_criterio_40_el_registro_no_completa_la_fecha_y_el_primer_cambio_de_una_cuenta_nueva_es_libre(): void
    {
        // El registro deja la sesión iniciada en este navegador.
        $this->enviarConGalleta('/registro', $this->datosRegistro())->assertRedirect('/');
        $persona = User::query()->where('correo', 'jugadora.ficticia@ejemplo.test')->firstOrFail();
        $this->assertNull($this->cambiadoEn($persona));

        $respuesta = $this->enviarConGalleta(self::RUTA_APODO, ['apodo' => 'Primer Cambio']);

        $this->assertExito($respuesta, '/perfil', self::OK);
        $this->assertSame('Primer Cambio', $this->apodoDe($persona));
        $this->assertSame(self::HORA_BASE, $this->cambiadoEn($persona));
    }

    public function test_criterio_41_un_segundo_antes_de_los_7_dias_da_409_y_en_el_instante_exacto_funciona_y_reinicia_la_espera(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $this->irA('2026-12-10 15:30:00');
        $this->assertCambiado($persona, 'Primer Cambio');

        $this->irA('2026-12-17 15:29:59');
        // 15:30Z = 12:30 de Argentina.
        $this->assertEnEspera($this->cambiar($persona, 'Segundo Cambio'), '17/12/2026', '12:30');
        $this->assertSame('Primer Cambio', $this->apodoDe($persona));
        $this->assertSame('2026-12-10 15:30:00', $this->cambiadoEn($persona));

        $this->irA('2026-12-17 15:30:00');
        $this->assertCambiado($persona, 'Segundo Cambio');
        $this->assertSame('2026-12-17 15:30:00', $this->cambiadoEn($persona));
        $this->assertEnEspera($this->cambiar($persona, 'Tercer Cambio'), '24/12/2026', '12:30');
    }

    public function test_seccion_04_si_hay_segundos_la_hora_informada_se_redondea_al_minuto_siguiente(): void
    {
        $persona = $this->usuario(['apodo' => 'Lucia Prueba', 'apodo_cambiado_en' => '2026-12-05 10:00:01+00']);

        $this->assertEnEspera($this->cambiar($persona, 'Otro Apodo'), '12/12/2026', '07:01'); // 10:00:01Z = 07:00:01 de Argentina
    }

    public function test_criterio_42_en_espera_la_pagina_no_muestra_el_formulario_muestra_el_mensaje_y_el_historial_se_ve(): void
    {
        $persona = $this->enEspera();
        $torneo = $this->torneo();
        $this->equipoDirecto($torneo, $persona);

        $html = $this->perfilDe($persona);

        $this->assertSinFormulario($html, 'apodo_espera', $this->mensajeEspera('12/12/2026', '09:00'));
        $this->assertStringContainsString('Por jugarse', $this->filaDe($html, $torneo));
    }

    public function test_criterio_43_identico_invalido_tomado_y_bloqueado_no_guardan_ni_mueven_la_fecha(): void
    {
        $this->persona('Mateo Prueba');
        $nunca = $this->persona('Nunca Cambio');
        $vieja = $this->usuario(['apodo' => 'Cambio Viejo', 'apodo_cambiado_en' => '2026-11-01 09:00:00+00']);

        foreach ([[$nunca, null], [$vieja, '2026-11-01 09:00:00']] as [$persona, $fecha]) {
            $this->assertExito($this->cambiar($persona, $this->apodoDe($persona)), '/perfil', self::SIN_CAMBIOS);
            $this->assertSame($fecha, $this->cambiadoEn($persona));
            $this->assertErrorEn($this->cambiar($persona, 'ab'), '/perfil', 'apodo_invalido');
            $this->assertSame($fecha, $this->cambiadoEn($persona));
            $this->assertErrorEn($this->cambiar($persona, 'Mateo Prueba'), '/perfil', 'apodo_tomado');
            $this->assertSame($fecha, $this->cambiadoEn($persona));
            $this->equipoDirecto($this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres'), $persona);
            $this->assertConflicto($this->cambiar($persona, 'Otro Apodo'), 'apodo_bloqueado');
            $this->assertSame($fecha, $this->cambiadoEn($persona));
        }
    }

    public function test_criterio_43_un_pedido_frenado_por_el_limite_no_guarda_la_fecha(): void
    {
        $persona = $this->persona('Lucia Prueba');
        for ($i = 1; $i <= 10; $i++) {
            $this->assertSame(302, $this->cambiar($persona, 'ab')->getStatusCode());
        }

        $this->assertLimite($this->cambiar($persona, 'Apodo Valido'));

        $this->assertNull($this->cambiadoEn($persona));
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));
    }

    public function test_criterio_44_un_cambio_de_solo_mayusculas_inicia_la_espera(): void
    {
        $persona = $this->persona('lucia');

        $this->assertCambiado($persona, 'Lucia');

        $this->assertSame(self::HORA_BASE, $this->cambiadoEn($persona));
        $this->assertEnEspera($this->cambiar($persona, 'Otro Apodo'), '14/12/2026', '09:00');
        $this->assertSame('Lucia',$this->apodoDe($persona));
    }

    public function test_criterio_45_en_espera_pedir_el_apodo_de_otra_cuenta_da_apodo_espera_y_no_apodo_tomado(): void
    {
        $this->persona('Mateo Prueba');
        $persona = $this->enEspera();

        $respuesta = $this->cambiar($persona, 'Mateo Prueba');

        $this->assertEnEspera($respuesta, '12/12/2026', '09:00');
        $this->assertStringNotContainsString(self::TOMADO, (string) $respuesta->getContent());
    }

    public function test_criterio_46_con_espera_y_plazo_vencido_se_informa_apodo_bloqueado_tambien_con_la_espera_cumplida(): void
    {
        $torneo = $this->torneoConPlazo(7, '2026-12-14', 'Cartas Plazo Siete');
        $persona = $this->enEspera();
        $this->equipoDirecto($torneo, $persona);

        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Cartas Plazo Siete', 7, '07/12/2026');

        $this->irA('2026-12-13 12:00:00');
        $this->assertBloqueado($this->cambiar($persona, 'Otro Apodo'), 'Cartas Plazo Siete', 7, '07/12/2026');
        $this->assertSame('Lucia Prueba', $this->apodoDe($persona));
        $this->assertSame('2026-12-05 12:00:00', $this->cambiadoEn($persona));
    }

    public function test_criterio_48_la_espera_no_afecta_a_otra_cuenta_y_otra_puede_tomar_el_apodo_liberado(): void
    {
        $a = $this->persona('Apodo Liberado');
        $b = $this->persona('Otra Cuenta');
        $this->assertCambiado($a, 'Apodo Distinto');

        $this->assertCambiado($b, 'Apodo Liberado');
        $this->assertEnEspera($this->cambiar($a, 'Apodo Tercero'), '14/12/2026', '09:00');
    }
}
