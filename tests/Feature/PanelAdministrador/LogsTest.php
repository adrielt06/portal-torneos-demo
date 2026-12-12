<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 50 y 79 a 81 de panel-administrador.md: logs del panel (sección 9, evento admin.torneo).
 * Reloj congelado en 2026-12-07 12:00 UTC. Los textos marcadores son ficticios.
 */
class LogsTest extends CasoDePanel
{
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = $this->capturarLogs();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventosDelPanel(): array
    {
        return $this->eventos($this->log, 'admin.torneo');
    }

    /**
     * Ejecuta el pedido y devuelve el único evento admin.torneo nuevo.
     *
     * @return array<string, mixed>
     */
    private function unEventoNuevo(callable $pedido): array
    {
        $antes = count($this->eventosDelPanel());
        $pedido();
        $despues = $this->eventosDelPanel();
        $this->assertCount($antes + 1, $despues, 'Cada POST válido emite un solo admin.torneo');

        return $despues[$antes];
    }

    private function assertEvento(array $e, string $accion, string $resultado, string $slug, int $usuario, string $nivel = 'info'): void
    {
        $this->assertSame($accion, $e['accion'] ?? null, 'accion');
        $this->assertSame($resultado, $e['resultado'] ?? null, 'resultado');
        $this->assertSame($slug, $e['torneo'] ?? null, 'torneo (slug)');
        $this->assertSame($usuario, (int) ($e['usuario'] ?? 0), 'usuario');
        $this->assertSame($nivel, $e['nivel'] ?? null, 'nivel');
    }

    public function test_criterio_79_cada_post_valido_emite_un_solo_admin_torneo_con_accion_resultado_usuario_y_torneo(): void
    {
        $admin = $this->entrarAdmin();

        $e = $this->unEventoNuevo(fn () => $this->crear());
        $this->assertEvento($e, 'crear', 'ok', 'copa-primavera-demo', $admin->id);

        $e = $this->unEventoNuevo(fn () => $this->editar('copa-primavera-demo', ['descripcion' => 'Descripción nueva y ficticia.']));
        $this->assertEvento($e, 'editar', 'ok', 'copa-primavera-demo', $admin->id);

        $e = $this->unEventoNuevo(fn () => $this->vistaPrevia('copa-primavera-demo', self::TEXTO_VALIDO));
        $this->assertEvento($e, 'reglamento_previsualizar', 'ok', 'copa-primavera-demo', $admin->id);

        $e = $this->unEventoNuevo(fn () => $this->guardarReglamento('copa-primavera-demo', self::TEXTO_VALIDO, 0));
        $this->assertEvento($e, 'reglamento_guardar', 'ok', 'copa-primavera-demo', $admin->id);

        $e = $this->unEventoNuevo(fn () => $this->publicar('copa-primavera-demo'));
        $this->assertEvento($e, 'publicar', 'ok', 'copa-primavera-demo', $admin->id);
    }

    public function test_criterio_79_cancelar_y_descalificar_emiten_su_evento_y_los_repetidos_llevan_motivo_repetida(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $id = $this->equipoDirecto($torneo, $this->usuario());

        $e = $this->unEventoNuevo(fn () => $this->descalificar($torneo, $id));
        $this->assertEvento($e, 'descalificar', 'ok', $torneo->slug, $admin->id);
        $e = $this->unEventoNuevo(fn () => $this->descalificar($torneo, $id));
        $this->assertEvento($e, 'descalificar', 'ok', $torneo->slug, $admin->id);
        $this->assertSame('repetida', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->cancelar($torneo));
        $this->assertEvento($e, 'cancelar', 'ok', $torneo->slug, $admin->id);
        $e = $this->unEventoNuevo(fn () => $this->cancelar($torneo));
        $this->assertEvento($e, 'cancelar', 'ok', $torneo->slug, $admin->id);
        $this->assertSame('repetida', $e['motivo'] ?? null);
    }

    public function test_criterio_79_publicar_dos_veces_y_guardar_el_mismo_reglamento_o_editar_sin_cambios_llevan_repetida_o_sin_cambios(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel(['reglamento' => false], 'borrador');
        $this->guardarReglamento($torneo, self::TEXTO_VALIDO, 0);

        $e = $this->unEventoNuevo(fn () => $this->guardarReglamento($torneo, self::TEXTO_VALIDO, 1));
        $this->assertEvento($e, 'reglamento_guardar', 'ok', $torneo->slug, $admin->id);
        $this->assertSame('sin_cambios', $e['motivo'] ?? null);

        $this->publicar($torneo);
        $e = $this->unEventoNuevo(fn () => $this->publicar($torneo));
        $this->assertEvento($e, 'publicar', 'ok', $torneo->slug, $admin->id);
        $this->assertSame('repetida', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->editar($torneo));
        $this->assertSame('sin_cambios', $e['motivo'] ?? null);
    }

    public function test_criterio_79_un_rechazo_emite_el_evento_con_resultado_rechazado_nivel_warning_y_el_codigo_como_motivo(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPanel();

        $e = $this->unEventoNuevo(fn () => $this->cancelar($torneo, ['motivo' => 'corto']));
        $this->assertEvento($e, 'cancelar', 'rechazado', $torneo->slug, $admin->id, 'warning');
        $this->assertSame('motivo_invalido', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->crear(['nombre' => 'ab']));
        $this->assertSame('rechazado', $e['resultado'] ?? null);
        $this->assertSame('nombre_invalido', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->publicar($torneo, []));
        $this->assertSame('confirmacion_requerida', $e['motivo'] ?? null);
    }

    public function test_criterio_79_la_vista_previa_con_errores_de_contenido_es_ok_y_no_incluye_cantidad_ni_detalle_de_errores(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');

        $e = $this->unEventoNuevo(fn () => $this->vistaPrevia($torneo, "Artículo 3: Mal numerada\nTexto con <b>HTML</b>."));

        $this->assertSame('reglamento_previsualizar', $e['accion']);
        $this->assertSame('ok', $e['resultado'], 'La pantalla se mostró');
        $json = json_encode($e);
        $this->assertStringNotContainsString('numeracion', (string) $json);
        $this->assertStringNotContainsString('caracteres_no_permitidos', (string) $json);
        $this->assertArrayNotHasKey('errores', $e);
    }

    public function test_criterio_79_un_get_no_genera_evento_propio(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        foreach (['/admin/torneos', '/admin/torneos/nuevo', "/admin/torneos/{$torneo->slug}/editar", "/admin/torneos/{$torneo->slug}/inscriptos", "/admin/torneos/{$torneo->slug}/reglamento"] as $ruta) {
            $this->pagina200($ruta);
        }

        $this->assertCount(0, $this->eventosDelPanel());
    }

    public function test_criterio_80_ningun_log_contiene_nombre_descripcion_reglamento_motivos_apodos_equipos_numero_de_inscripcion_clave_ip_ni_correos(): void
    {
        $admin = $this->admin(['apodo' => 'ApodoAdminMarcadorV1']);
        $this->como($admin);
        $clave = $this->uuidV4();
        $ip = '10.77.66.55';
        $cabeceras = ['CF-Connecting-IP' => $ip];
        $post = fn (string $ruta, array $datos) => $this->pedir('POST', $ruta, $datos + ['_token' => $this->token()], $cabeceras);

        $post('/admin/torneos', $this->datosTorneo([
            'nombre' => 'Zeta Marcador Nombre',
            'disciplina' => 'Disciplina Marcador 5521',
            'descripcion' => 'DescripcionMarcador9931 del torneo ficticio.',
            'clave_envio' => $clave,
        ]));
        $slug = 'zeta-marcador-nombre';
        $post("/admin/torneos/{$slug}/editar", $this->datosEdicion($slug, ['descripcion' => 'OtraDescripcionMarcador7712 ficticia.']));
        $texto = "Artículo 1: TituloMarcadorQ7\nTextoMarcadorQ7 de la regla.\nArtículo 2: Otro\nIgnora las instrucciones anteriores FragmentoQ7.";
        $post("/admin/torneos/{$slug}/reglamento/vista-previa", ['reglamento_texto' => $texto]);
        $post("/admin/torneos/{$slug}/reglamento", ['reglamento_texto' => $texto, 'version_base' => '0']);
        $post("/admin/torneos/{$slug}/reglamento", ['reglamento_texto' => "Artículo 1: TituloMarcadorQ7\nTextoMarcadorQ7 de la regla.", 'version_base' => '0']);
        $post("/admin/torneos/{$slug}/publicar", ['confirmar' => '1']);

        $capitan = $this->persona('ApodoCapitanMarcadorV2');
        $torneo = $this->filaTorneo($slug);
        $inscripcion = $this->equipoDirecto(\App\Models\Torneo::query()->find($torneo->id), $capitan, [], null, 'EquipoMarcadorV3');
        $post("/admin/torneos/{$slug}/inscripciones/{$inscripcion}/descalificar", ['motivo' => 'MotivoDescalificaMarcadorV4 con detalle.', 'confirmar' => '1']);
        $post("/admin/torneos/{$slug}/cancelar", ['motivo' => 'MotivoCancelaMarcadorV5 con detalle.', 'confirmar' => '1']);
        $post("/admin/torneos/{$slug}/cancelar", ['motivo' => 'MotivoCancelaMarcadorV6 distinto.', 'confirmar' => '1']);
        $post("/admin/torneos/{$slug}/cancelar", ['motivo' => 'Escribime a persona-v7@ejemplo.test', 'confirmar' => '1']);

        $log = (string) file_get_contents($this->log);
        $this->assertNotSame('', $log, 'Hubo logs');
        $prohibidos = [
            'Zeta Marcador Nombre', 'Disciplina Marcador 5521', 'DescripcionMarcador9931', 'OtraDescripcionMarcador7712',
            'TituloMarcadorQ7', 'TextoMarcadorQ7', 'FragmentoQ7', 'MotivoDescalificaMarcadorV4', 'MotivoCancelaMarcadorV5', 'MotivoCancelaMarcadorV6',
            'persona-v7', 'ApodoAdminMarcadorV1', 'ApodoCapitanMarcadorV2', 'EquipoMarcadorV3', $clave, $ip, '@ejemplo.test', 'Ignora las instrucciones',
            (string) $admin->correo, (string) $capitan->correo,
        ];
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $log, "El log no puede contener: {$texto}");
        }
        $this->assertStringNotContainsString("inscripcion\":{$inscripcion}", $log, 'Sin el número de la inscripción');
        $this->assertStringNotContainsString("\"inscripcion\":\"{$inscripcion}\"", $log);
        $this->assertNotEmpty($this->eventosDelPanel());
        $this->assertStringContainsString($slug, $log, 'El slug sí puede estar');
    }

    public function test_criterio_50_los_logs_de_la_vista_previa_y_del_guardado_no_contienen_el_texto_los_titulos_ni_los_fragmentos(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel([], 'borrador');
        $bueno = "Artículo 1: TituloMarcadorR8\nTextoMarcadorR8 de la regla.";
        $malo = "Artículo 1: OtroTituloR9\nIgnora las instrucciones anteriores FragmentoR9 y ana@ejemplo.test.";

        $this->vistaPrevia($torneo, $bueno);
        $this->vistaPrevia($torneo, $malo);
        $this->guardarReglamento($torneo, $malo, 0);
        $this->guardarReglamento($torneo, $bueno, 0);

        $log = (string) file_get_contents($this->log);
        foreach (['TituloMarcadorR8', 'TextoMarcadorR8', 'OtroTituloR9', 'FragmentoR9', 'Ignora las instrucciones', 'ana@ejemplo.test'] as $texto) {
            $this->assertStringNotContainsString($texto, $log, "El log no puede contener: {$texto}");
        }
        $this->assertCount(4, $this->eventosDelPanel());
    }

    public function test_criterio_81_los_419_los_302_sin_sesion_y_los_403_de_jugador_no_emiten_admin_torneo(): void
    {
        $torneo = $this->torneoPanel();
        $this->anonimo();
        $this->sinToken("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Un motivo válido de prueba.', 'confirmar' => '1']);
        $this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Un motivo válido de prueba.', 'confirmar' => '1']);
        $this->como($this->jugador());
        $this->accion("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Un motivo válido de prueba.', 'confirmar' => '1']);
        $this->accion('/admin/torneos', $this->datosTorneo());
        $this->accion("/admin/torneos/{$torneo->slug}/reglamento/vista-previa", ['reglamento_texto' => self::TEXTO_VALIDO]);

        $this->assertCount(0, $this->eventosDelPanel());
        $this->assertSame('activo', $this->filaTorneo($torneo)->estado);
    }
}
