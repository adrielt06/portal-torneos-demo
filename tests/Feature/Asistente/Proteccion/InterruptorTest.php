<?php

namespace Tests\Feature\Asistente\Proteccion;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 31 a 36 de docs/contratos/asistente-proteccion.md (3.5: interruptor manual del administrador).
 * Formularios Blade con CSRF: POST /admin/asistente/apagar y /admin/asistente/encender; GET /admin/asistente.
 */
class InterruptorTest extends CasoDeProteccion
{
    private const APAGAR = '/admin/asistente/apagar';

    private const ENCENDER = '/admin/asistente/encender';

    private const PANEL = '/admin/asistente';

    private function formulario(string $ruta, ?User $usuario, array $datos = [], ?string $token = self::TOKEN_CSRF): TestResponse
    {
        return $this->enviarFormulario($ruta, $usuario, $datos, $token);
    }

    private function apagadoManual(): bool
    {
        $fila = DB::table('estado_asistente')->where('id', 1)->first();

        return $fila !== null && (bool) $fila->apagado_manual;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rutasDelInterruptor(): array
    {
        return ['apagar' => [self::APAGAR], 'encender' => [self::ENCENDER]];
    }

    // ---- Criterio 31: acceso ----

    #[DataProvider('rutasDelInterruptor')]
    public function test_criterio_31_sin_sesion_el_post_redirige_a_ingreso_y_no_cambia_nada(string $ruta): void
    {
        $this->fijarEstado(['apagado_manual' => $ruta === self::ENCENDER]);
        $antes = $this->estado();

        $respuesta = $this->formulario($ruta, null);

        $respuesta->assertStatus(302);
        $this->assertSame('/ingreso', $this->rutaDe($respuesta));
        $this->assertSame((bool) $antes['apagado_manual'], $this->apagadoManual());
    }

    #[DataProvider('rutasDelInterruptor')]
    public function test_criterio_31_un_jugador_recibe_403_y_no_cambia_nada(string $ruta): void
    {
        $this->fijarEstado(['apagado_manual' => $ruta === self::ENCENDER]);

        $respuesta = $this->formulario($ruta, $this->jugador());

        $respuesta->assertForbidden();
        $this->assertStringContainsString(self::MSG_SIN_PERMISO, $this->textoVisible((string) $respuesta->getContent()));
        $this->assertSame($ruta === self::ENCENDER, $this->apagadoManual(), 'El estado quedó como estaba.');
    }

    #[DataProvider('rutasDelInterruptor')]
    public function test_criterio_31_un_post_sin_token_o_con_otro_token_recibe_419_y_no_cambia_nada(string $ruta): void
    {
        $this->fijarEstado(['apagado_manual' => $ruta === self::ENCENDER]);
        $admin = $this->administrador();

        foreach ([null, 'token-que-no-es-el-de-la-sesion'] as $token) {
            $respuesta = $this->formulario($ruta, $admin, [], $token);

            $respuesta->assertStatus(419);
            $this->assertStringContainsString('La página caducó. Volvé a cargar el formulario e intentá de nuevo.', $this->textoVisible((string) $respuesta->getContent()));
            $this->assertSame($ruta === self::ENCENDER, $this->apagadoManual(), 'El estado quedó como estaba.');
        }
    }

    public function test_criterio_31_el_administrador_apaga_y_recibe_302_a_la_pagina_del_interruptor_con_el_aviso(): void
    {
        $admin = $this->administrador();

        $respuesta = $this->formulario(self::APAGAR, $admin);

        $respuesta->assertStatus(302);
        $this->assertSame(self::PANEL, $this->rutaDe($respuesta));
        $this->assertTrue($this->apagadoManual());
        $this->assertStringContainsString('El asistente quedó apagado.', $this->textoTras($respuesta));
    }

    public function test_criterio_31_el_administrador_enciende_y_recibe_302_a_la_pagina_del_interruptor_con_el_aviso(): void
    {
        $this->fijarEstado(['apagado_manual' => true]);
        $admin = $this->administrador();

        $respuesta = $this->formulario(self::ENCENDER, $admin);

        $respuesta->assertStatus(302);
        $this->assertSame(self::PANEL, $this->rutaDe($respuesta));
        $this->assertFalse($this->apagadoManual());
        $this->assertStringContainsString('El asistente quedó encendido.', $this->textoTras($respuesta));
    }

    public function test_criterio_31_cualquier_otro_campo_del_formulario_se_ignora(): void
    {
        $admin = $this->administrador();

        $this->formulario(self::APAGAR, $admin, ['apagado_por_clave' => '1', 'estado' => 'abierto', 'fallas_seguidas' => '9', 'apagado_manual' => '0'])->assertStatus(302);

        $estado = $this->estado();
        $this->assertTrue((bool) $estado['apagado_manual'], 'Apagar apaga, diga lo que diga el formulario.');
        $this->assertFalse((bool) $estado['apagado_por_clave']);
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
    }

    // ---- Criterio 32: el interruptor bloquea a todos ----

    public function test_criterio_32_con_el_interruptor_apagado_el_administrador_y_los_jugadores_reciben_503_sin_fila_ni_llamada_ni_conteo(): void
    {
        $this->formulario(self::APAGAR, $this->administrador())->assertStatus(302);
        $personas = ['administrador' => $this->administradorConsentido(), 'jugador' => $this->jugadorConsentido(), 'otro jugador' => $this->jugadorConsentido()];

        foreach ($personas as $quien => $usuario) {
            $this->simular();
            $antes = $this->conteo();

            $respuesta = $this->consultar($usuario);

            $this->afirmarNoDisponible($respuesta, 'apagado_manual');
            $this->afirmarNadaReservado($antes, "Con el interruptor apagado ({$quien}).");
        }
        $this->assertSame(0, DB::table('consultas_asistente')->count());
    }

    public function test_criterio_32_con_el_interruptor_apagado_los_reglamentos_y_el_sitio_se_leen_igual(): void
    {
        $this->formulario(self::APAGAR, $this->administrador())->assertStatus(302);

        foreach (['/torneos', '/torneos/'.self::COPA, '/torneos/'.self::LIGA.'/reglamento/1', '/torneos/'.self::LIGA.'/reglamento/2', '/ingreso', '/registro'] as $ruta) {
            $this->verPagina($ruta)->assertOk();
        }
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 33: idempotencia ----

    public function test_criterio_33_apagar_dos_veces_deja_el_mismo_estado_y_la_segunda_avisa_que_ya_estaba_apagado(): void
    {
        $logs = $this->capturarLogs();
        $admin = $this->administrador();

        $primera = $this->formulario(self::APAGAR, $admin);
        $textoPrimera = $this->textoTras($primera);
        $estadoTrasPrimera = $this->estado();
        $segunda = $this->formulario(self::APAGAR, $admin);
        $textoSegunda = $this->textoTras($segunda);

        $primera->assertStatus(302);
        $segunda->assertStatus(302);
        $this->assertSame(self::PANEL, $this->rutaDe($segunda), 'Ya estaba apagado: igual redirige, no es un error.');
        $this->assertStringContainsString('El asistente quedó apagado.', $textoPrimera);
        $this->assertStringContainsString('El asistente ya estaba apagado.', $textoSegunda);
        $this->assertTrue($this->apagadoManual());
        $this->assertSame($estadoTrasPrimera['apagado_manual'], $this->estado()['apagado_manual']);
        $cambios = array_column($this->eventos($logs, 'asistente.interruptor'), 'cambio');
        $this->assertSame([true, false], $cambios, 'El evento dice si hubo cambio.');
    }

    public function test_criterio_33_encender_dos_veces_deja_el_mismo_estado_y_la_segunda_avisa_que_ya_estaba_encendido(): void
    {
        $this->fijarEstado(['apagado_manual' => true]);
        $logs = $this->capturarLogs();
        $admin = $this->administrador();

        $primera = $this->formulario(self::ENCENDER, $admin);
        $textoPrimera = $this->textoTras($primera);
        $segunda = $this->formulario(self::ENCENDER, $admin);
        $textoSegunda = $this->textoTras($segunda);

        $segunda->assertStatus(302);
        $this->assertSame(self::PANEL, $this->rutaDe($segunda));
        $this->assertStringContainsString('El asistente quedó encendido.', $textoPrimera);
        $this->assertStringContainsString('El asistente ya estaba encendido.', $textoSegunda);
        $this->assertFalse($this->apagadoManual());
        $this->assertSame([true, false], array_column($this->eventos($logs, 'asistente.interruptor'), 'cambio'));
    }

    public function test_criterio_33_encender_un_asistente_que_nunca_se_apago_dice_que_ya_estaba_encendido_sin_cambio(): void
    {
        $this->assertSame(0, $this->filasDeEstado());
        $admin = $this->administrador();

        $respuesta = $this->formulario(self::ENCENDER, $admin);

        $respuesta->assertStatus(302);
        $this->assertStringContainsString('El asistente ya estaba encendido.', $this->textoTras($respuesta));
        $this->consulta()->assertOk();
    }

    // ---- Criterio 34: encender ----

    public function test_criterio_34_encender_pone_los_dos_apagados_en_falso_el_disyuntor_en_cerrado_y_la_racha_en_cero(): void
    {
        $this->fijarEstado([
            'apagado_manual' => true, 'apagado_por_clave' => true, 'estado' => 'abierto', 'fallas_seguidas' => 3,
            'primera_falla_en' => now()->subMinutes(5), 'abierto_hasta' => now()->addSeconds(120),
        ]);
        $admin = $this->administrador();

        $this->formulario(self::ENCENDER, $admin)->assertStatus(302);

        $estado = $this->estado();
        $this->assertFalse((bool) $estado['apagado_manual']);
        $this->assertFalse((bool) $estado['apagado_por_clave']);
        $this->assertSame('cerrado', $estado['estado']);
        $this->assertSame(0, (int) $estado['fallas_seguidas']);
        $this->consulta()->assertOk();
        $this->assertCount(1, $this->llamadas, 'Después de encender, el asistente responde.');
    }

    public function test_criterio_34_con_la_variable_de_despliegue_apagada_encender_avisa_y_el_asistente_sigue_en_503_asistente_apagado(): void
    {
        $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
        $this->fijarEstado(['apagado_manual' => true]);
        $admin = $this->administrador();

        $respuesta = $this->formulario(self::ENCENDER, $admin);

        $texto = $this->textoTras($respuesta);
        $this->assertFalse($this->apagadoManual());
        $this->assertStringContainsString('El asistente quedó encendido.', $texto);
        $this->assertStringContainsString('El interruptor del despliegue sigue apagado.', $texto);
        $usuario = $this->jugadorConsentido();
        $this->simular();
        $this->afirmarError($this->consultar($usuario), 503, 'asistente_apagado', self::MSG_APAGADO);
        $this->assertCount(0, $this->llamadas);
    }

    public function test_criterio_34_encender_tras_el_apagado_por_clave_no_prueba_la_clave_y_si_la_proxima_consulta_falla_con_clave_se_apaga_otra_vez_y_cuenta(): void
    {
        $this->fijarEstado(['apagado_por_clave' => true, 'ultima_categoria_error' => 'clave']);
        $admin = $this->administrador();

        $this->formulario(self::ENCENDER, $admin)->assertStatus(302);

        $this->assertFalse((bool) $this->estado()['apagado_por_clave']);
        $this->assertCount(0, $this->llamadas, 'Encender no llama a la IA ni prueba la clave.');
        $this->consulta(null, 'http401')->assertStatus(502);
        $this->assertFalse((bool) $this->estado()['apagado_por_clave'], 'D-092: un solo rechazo no apaga.');
        $this->consulta(null, 'http401')->assertStatus(502);
        $this->assertTrue((bool) $this->estado()['apagado_por_clave'], 'La clave sigue mal: dos rechazos seguidos la apagan otra vez.');
        $this->assertSame(2, DB::table('consultas_asistente')->count(), 'Las dos consultas contaron en los topes.');
        $this->assertSame(2, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'));
    }

    // ---- Criterio 35: la página del panel ----

    public function test_criterio_35_sin_sesion_la_pagina_redirige_a_ingreso_y_con_un_jugador_da_403(): void
    {
        $sinSesion = $this->verPagina(self::PANEL);
        $jugador = $this->verPagina(self::PANEL, $this->jugador());

        $sinSesion->assertStatus(302);
        $this->assertSame('/ingreso', $this->rutaDe($sinSesion));
        $jugador->assertForbidden();
        $this->assertStringContainsString(self::MSG_SIN_PERMISO, $this->textoVisible((string) $jugador->getContent()));
    }

    public function test_criterio_35_el_administrador_ve_el_estado_la_alerta_de_clave_y_los_dos_botones_sin_llamar_al_simulado_ni_cambiar_nada(): void
    {
        $this->fijarEstado([
            'estado' => 'abierto', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(5),
            'abierto_hasta' => now()->addSeconds(180), 'apagado_por_clave' => true, 'ultima_categoria_error' => 'clave',
            'motivo_cambio' => 'fallas_seguidas', 'cambiado_en' => now()->subMinutes(1),
        ]);
        $antes = $this->estado();
        $this->simular();

        $respuesta = $this->verPagina(self::PANEL, $this->administrador());

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $texto = mb_strtolower($this->textoVisible($html));
        // El contrato no fija las palabras del estado: se comprueban los datos guardados que la página tiene que mostrar.
        $this->assertStringContainsString('estado', $texto, 'Hay una sección con el estado actual.');
        $this->assertMatchesRegularExpression('/fallas[^0-9]{0,30}3\b/u', $texto, 'Muestra las 3 fallas seguidas.');
        // 15:29 UTC del 3 de diciembre = 12:29 de Argentina. Se compara el texto con mayúsculas originales.
        $this->assertStringContainsString('03/12/2026 12:29 (hora de Argentina)', $this->textoVisible($html), 'Muestra la hora del último cambio.');
        $this->assertStringContainsString('clave', $texto, 'Muestra la alerta de apagado por clave.');
        $this->assertMatchesRegularExpression('#<form\b[^>]*action=["\'][^"\']*/admin/asistente/apagar["\']#i', $html, 'Botón de apagar');
        $this->assertMatchesRegularExpression('#<form\b[^>]*action=["\'][^"\']*/admin/asistente/encender["\']#i', $html, 'Botón de encender');
        $this->assertGreaterThanOrEqual(2, preg_match_all('#name=["\']_token["\']#i', $html), 'Los dos formularios llevan el token CSRF.');
        $this->assertCount(0, $this->llamadas, 'Abrir el panel no llama a la IA.');
        $this->assertSame($antes, $this->estado(), 'Abrir el panel no cambia nada.');
        $this->assertSame(0, DB::table('consultas_asistente')->count());
    }

    public function test_criterio_35_con_el_disyuntor_vencido_abrir_el_panel_no_toma_la_prueba(): void
    {
        $this->disyuntorVencido();

        $this->verPagina(self::PANEL, $this->administrador())->assertOk();

        $estado = $this->estado();
        $this->assertSame('abierto', $estado['estado']);
        $this->assertNull($estado['prueba_vence_en']);
    }

    // ---- Criterio 36: el log no lleva usuario ----

    public function test_criterio_36_el_evento_del_interruptor_no_lleva_usuario_ni_datos_de_la_cuenta(): void
    {
        $logs = $this->capturarLogs();
        $admin = $this->administrador(['apodo' => 'ApodoMarcadorInterruptor', 'correo' => 'marcador.interruptor@ejemplo.test']);

        $this->formulario(self::APAGAR, $admin);
        $this->formulario(self::ENCENDER, $admin);

        $interruptor = $this->eventos($logs, 'asistente.interruptor');
        $this->assertCount(2, $interruptor, 'Un evento por cada POST aceptado.');
        foreach ($interruptor as $evento) {
            $this->assertEqualsCanonicalizing(['ts', 'nivel', 'evento', 'solicitud', 'accion', 'cambio'], array_keys($evento));
            $this->assertIsBool($evento['cambio']);
        }
        $this->assertSame(['apagar', 'encender'], array_column($interruptor, 'accion'));
        $apagado = $this->eventos($logs, 'asistente.apagado');
        $encendido = $this->eventos($logs, 'asistente.encendido');
        $this->assertCount(1, $apagado);
        $this->assertSame('manual', $apagado[0]['motivo']);
        $this->assertSame('warning', $apagado[0]['nivel']);
        $this->assertCount(1, $encendido);
        $this->assertSame('manual', $encendido[0]['motivo']);
        $registro = (string) file_get_contents($logs);
        foreach (['ApodoMarcadorInterruptor', 'marcador.interruptor@ejemplo.test', self::TOKEN_CSRF] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $registro);
        }
        $this->assertDoesNotMatchRegularExpression('/"usuario(_id)?"\s*:/', $registro, 'Ni siquiera el número de usuario.');
        $this->assertDoesNotMatchRegularExpression('/"(ip|user_agent|cookie)"\s*:/i', $registro);
        foreach ([...$interruptor, ...$apagado, ...$encendido] as $evento) {
            foreach (['usuario', 'usuario_id', 'user_id', 'admin', 'por'] as $clave) {
                $this->assertArrayNotHasKey($clave, $evento);
            }
        }
    }
}
