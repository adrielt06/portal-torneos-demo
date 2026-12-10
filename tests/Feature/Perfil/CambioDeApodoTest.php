<?php

namespace Tests\Feature\Perfil;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 7 a 11 y 13 a 16 de perfil-e-historial.md.
 */
class CambioDeApodoTest extends CasoDePerfil
{
    public function test_criterio_07_un_apodo_libre_se_guarda_y_se_ve_en_el_perfil_y_en_la_cabecera(): void
    {
        $persona = $this->persona('Lucia Vieja');

        $pagina = $this->assertExito($this->cambiar($persona, 'Cometa Nueva'), '/perfil', self::OK);

        $html = (string) $pagina->getContent();
        $this->assertSame('Cometa Nueva', $this->apodoDe($persona));
        $this->assertStringContainsString('Cometa Nueva', $this->textoPrincipal($html));
        $this->assertStringContainsString('Cometa Nueva', $this->textoDeCabecera($html));
        $this->assertStringNotContainsString('Lucia Vieja', $html);
    }

    public function test_rn_ph_apodo_se_recorta_y_los_espacios_repetidos_se_reducen_antes_de_guardar(): void
    {
        $persona = $this->persona('Lucia Vieja');

        $this->assertExito($this->cambiar($persona, '  Lucia    Cometa  '), '/perfil', self::OK);

        $this->assertSame('Lucia Cometa', $this->apodoDe($persona));
    }

    public function test_criterio_08_el_apodo_de_otra_cuenta_con_otras_mayusculas_o_espacios_da_apodo_tomado_y_conserva_lo_escrito(): void
    {
        $this->persona('Mateo Prueba');
        $persona = $this->persona('Lucia Prueba');
        $antes = $this->fotoDeCuenta($persona);

        foreach (['Mateo Prueba', 'MATEO PRUEBA', '  mateo    prueba  '] as $escrito) {
            $pagina = $this->assertErrorEn($this->cambiar($persona, $escrito), '/perfil', 'apodo_tomado');
            $html = (string) $pagina->getContent();
            $this->assertStringContainsString(self::TOMADO, $this->textoVisible($html));
            $this->assertSame(
                mb_strtolower('mateo prueba'),
                mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $this->valorDelCampoApodo($html)))),
                'Lo escrito queda en el campo'
            );
            $this->assertSame($antes, $this->fotoDeCuenta($persona));
        }
    }

    public function test_rn_ph_las_tildes_cuentan_un_apodo_que_difiere_en_una_tilde_esta_libre(): void
    {
        $this->persona('Mateo Prueba');
        $persona = $this->persona('Lucia Prueba');

        $this->assertCambiado($persona, 'Máteo Prueba');
    }

    public function test_criterio_09_cambiar_solo_las_mayusculas_del_propio_apodo_funciona(): void
    {
        $persona = $this->persona('lucia');

        $this->assertCambiado($persona, 'Lucia');
    }

    public function test_criterio_10_enviar_el_apodo_actual_dos_veces_informa_que_no_hubo_cambios_y_no_escribe_nada(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $antes = $this->fotoDeCuenta($persona);

        $this->assertExito($this->cambiar($persona, 'Lucia Prueba'), '/perfil', self::SIN_CAMBIOS);
        $this->assertExito($this->cambiar($persona, '  Lucia    Prueba  '), '/perfil', self::SIN_CAMBIOS);

        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_seccion_04_repetir_un_cambio_por_doble_clic_no_da_error_ni_reinicia_la_espera(): void
    {
        $persona = $this->persona('Lucia Vieja');
        $this->assertCambiado($persona, 'Lucia Cometa');
        $fecha = $this->cambiadoEn($persona);
        $this->irA('2026-12-08 12:00:00');

        $this->assertExito($this->cambiar($persona, 'Lucia Cometa'), '/perfil', self::SIN_CAMBIOS);

        $this->assertSame($fecha, $this->cambiadoEn($persona));
    }

    public function test_criterio_11_apodos_de_formato_invalido_dan_apodo_invalido_sin_cambios_ni_500(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $antes = $this->fotoDeCuenta($persona);

        foreach (['ab', str_repeat('a', 31), '', '    ', '<b>x</b>', ['x']] as $invalido) {
            $pagina = $this->assertErrorEn($this->cambiar($persona, $invalido), '/perfil', 'apodo_invalido');
            $this->assertSame(200, $pagina->getStatusCode());
            $this->assertStringContainsString(self::INVALIDO, $this->textoVisible((string) $pagina->getContent()));
            $this->assertSame($antes, $this->fotoDeCuenta($persona));
        }
        // Sin el campo.
        $this->como($persona);
        $this->assertErrorEn($this->accion(self::RUTA_APODO), '/perfil', 'apodo_invalido');
        $this->assertSame($antes, $this->fotoDeCuenta($persona));
    }

    public function test_criterio_11_el_apodo_invalido_escrito_queda_en_el_campo(): void
    {
        $persona = $this->persona('Lucia Prueba');

        $pagina = $this->assertErrorEn($this->cambiar($persona, 'ab'), '/perfil', 'apodo_invalido');

        $this->assertSame('ab', $this->valorDelCampoApodo((string) $pagina->getContent()));
    }

    public function test_criterio_11_se_aceptan_exactamente_3_y_30_caracteres(): void
    {
        $this->assertCambiado($this->persona('Primera Cuenta'), 'Ñu7');
        $this->assertCambiado($this->persona('Segunda Cuenta'), 'ñ_-. '.str_repeat('a', 25));
    }

    public function test_perfil_apodo_acepta_los_simbolos_nuevos_y_los_guarda_tal_cual(): void
    {
        $this->assertCambiado($this->persona('Simbolos Nuevos'), 'Ana!?*+$&~^');
    }

    public function test_perfil_apodo_con_tag_html_o_arroba_se_rechaza_sin_cambios(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $antes = $this->fotoDeCuenta($persona);

        foreach (['<b>Ana', 'Ana@x'] as $invalido) {
            $pagina = $this->assertErrorEn($this->cambiar($persona, $invalido), '/perfil', 'apodo_invalido');
            $this->assertStringContainsString(self::INVALIDO, $this->textoVisible((string) $pagina->getContent()));
            $this->assertSame($antes, $this->fotoDeCuenta($persona));
        }
    }

    public function test_criterio_13_al_cambiar_el_apodo_el_anterior_queda_libre_para_otra_cuenta(): void
    {
        $a = $this->persona('Apodo Liberado');
        $b = $this->persona('Otra Cuenta');
        $this->assertCambiado($a, 'Apodo Distinto');

        $this->assertCambiado($b, 'Apodo Liberado');
    }

    public function test_criterio_14_el_apodo_nuevo_se_ve_en_la_ficha_del_torneo_y_en_amigos_y_se_conservan_amistad_e_inscripcion(): void
    {
        $capitan = $this->persona('Capitana Vieja');
        $amigo = $this->persona('Amigo Fiel');
        $amistad = $this->amistad($capitan, $amigo);
        $torneo = $this->torneo(['titulares' => 2]);
        $inscripcion = $this->equipoDirecto($torneo, $capitan, [$amigo]);
        $roles = $this->rolesDe($inscripcion);

        $this->assertCambiado($capitan, 'Capitana Nueva');

        $this->anonimo();
        $ficha = (string) $this->pagina('/torneos/'.$torneo->slug)->getContent();
        $this->assertStringContainsString('Capitana Nueva', $ficha);
        $this->assertStringNotContainsString('Capitana Vieja', $ficha);
        $amigos = $this->amigosDe($amigo);
        $this->assertStringContainsString('Capitana Nueva', $amigos);
        $this->assertStringNotContainsString('Capitana Vieja', $amigos);
        $this->assertSame('aceptada', DB::table('amistades')->where('id', $amistad)->value('estado'));
        $this->assertSame('activa', $this->inscripcion($inscripcion)->estado);
        $this->assertSame($roles, $this->rolesDe($inscripcion));
    }

    public function test_criterio_15_una_solicitud_de_amistad_enviada_con_el_apodo_nuevo_llega_a_la_cuenta(): void
    {
        $destino = $this->persona('Destino Viejo');
        $origen = $this->persona('Quien Invita');
        $this->assertCambiado($destino, 'Destino Nuevo');

        $this->assertExito($this->solicitar($origen, ['apodo' => 'Destino Nuevo']), '/amigos', 'Solicitud enviada.');

        $fila = $this->filaAmistad($origen, $destino);
        $this->assertNotNull($fila);
        $this->assertSame([$destino->id, 'pendiente'], [(int) $fila->destinatario_id, $fila->estado]);
    }

    public function test_criterio_16_diez_pedidos_por_hora_se_procesan_y_el_undecimo_da_429_sin_cambiar_nada_ni_afectar_a_otra_cuenta(): void
    {
        $a = $this->persona('Lucia Prueba');
        $b = $this->persona('Otra Cuenta');
        $antes = $this->fotoDeCuenta($a);
        $this->como($a);
        for ($i = 1; $i <= 9; $i++) {
            $this->assertSame(302, $this->cambiar($a, 'ab')->getStatusCode(), "Pedido {$i}");
        }
        // El décimo, aceptado ("sin cambios"), también se procesa.
        $this->assertExito($this->cambiar($a, 'Lucia Prueba'), '/perfil', self::SIN_CAMBIOS);

        $undecimo = $this->cambiar($a, 'Apodo Tardio');

        $this->assertLimite($undecimo);
        $this->assertMatchesRegularExpression('/Hiciste demasiados intentos\. Probá de nuevo en \d+ minutos?\./u', $this->textoVisible((string) $undecimo->getContent()));
        $this->assertSame($antes, $this->fotoDeCuenta($a));
        $this->assertCambiado($b, 'Otra Nueva');
    }

    public function test_seccion_04_los_419_y_los_pedidos_sin_sesion_no_cuentan_en_el_tope(): void
    {
        $persona = $this->persona('Lucia Prueba');
        $this->anonimo();
        for ($i = 0; $i < 3; $i++) {
            $this->assertSinSesion($this->accion(self::RUTA_APODO, ['apodo' => 'ab']));
        }
        $this->como($persona);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(419, $this->sinToken(self::RUTA_APODO, ['apodo' => 'ab'])->getStatusCode());
        }
        for ($i = 1; $i <= 9; $i++) {
            $this->assertErrorEn($this->cambiar($persona, 'ab'), '/perfil', 'apodo_invalido');
        }

        $this->assertCambiado($persona, 'Decimo Pedido');
    }
}
