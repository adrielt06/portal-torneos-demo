<?php

namespace Tests\Feature\Publicaciones;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 31 a 33 de publicaciones.md (sección 14): escape de los textos, datos privados de la cuenta y logs
 * (sección 11, evento admin.publicacion). Reloj congelado en 2026-12-07 12:00 UTC. Todos los textos son marcadores ficticios.
 */
class SeguridadYLogsTest extends CasoDePublicaciones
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
    private function eventosPub(): array
    {
        return $this->eventos($this->log, 'admin.publicacion');
    }

    /**
     * Ejecuta el pedido y devuelve el único evento admin.publicacion nuevo.
     *
     * @return array<string, mixed>
     */
    private function unEventoNuevo(callable $pedido): array
    {
        $antes = count($this->eventosPub());
        $pedido();
        $despues = $this->eventosPub();
        $this->assertCount($antes + 1, $despues, 'Cada POST del administrador emite un solo admin.publicacion');

        return $despues[$antes];
    }

    private function assertEvento(array $e, string $accion, string $resultado, int $usuario, ?string $tipo, string $nivel = 'info'): void
    {
        $this->assertSame($accion, $e['accion'] ?? null, 'accion');
        $this->assertSame($resultado, $e['resultado'] ?? null, 'resultado');
        $this->assertSame($usuario, (int) ($e['usuario'] ?? 0), 'usuario');
        $this->assertSame($nivel, $e['nivel'] ?? null, 'nivel');
        if ($tipo !== null) {
            $this->assertSame($tipo, $e['tipo'] ?? null, 'tipo');
        }
    }

    // ---- 31 ----

    public function test_criterio_31_un_titulo_con_script_y_un_texto_con_html_y_una_direccion_se_muestran_como_texto_en_todas_las_paginas(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPub();
        $titulo = '<script>alert(1)</script>';
        $texto = 'Mirá <b>hola</b> en https://ejemplo.test/x ahora';
        foreach ([['noticia', []], ['evento', []], ['aviso', ['torneo' => $torneo->slug]]] as [$tipo, $extra]) {
            $this->assertExitoPub($this->crearPub($tipo, ['titulo' => $titulo, 'texto' => $texto] + $extra), self::M_CREADA);
        }
        $this->assertSame(3, $this->pubCantidad());
        foreach (DB::table('publicaciones')->get() as $fila) {
            $this->assertSame($titulo, $fila->titulo, 'Se guarda tal cual (se escapa al mostrar)');
            $this->assertSame($texto, $fila->texto);
        }
        $id = (int) DB::table('publicaciones')->where('tipo', 'noticia')->value('id');

        $paginas = ['/noticias' => true, '/calendario' => true, "/torneos/{$torneo->slug}" => true];
        foreach ($paginas as $ruta => $conTexto) {
            $html = $this->publicoHtml($ruta);
            $this->revisarEscape($html, $ruta, $conTexto);
            $this->assertStringContainsString('https://ejemplo.test/x', $this->textoVisible($html), "{$ruta}: la dirección se ve como texto");
        }
        $this->como($this->admin());
        $this->revisarEscape($this->pagina200(self::RUTA), 'panel (lista)', false);
        $this->revisarEscape($this->pagina200(self::RUTA."/{$id}/editar"), 'panel (edición)', true);
    }

    private function revisarEscape(string $html, string $donde, bool $conTexto): void
    {
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html, "{$donde}: el título está y escapado");
        $this->assertStringNotContainsString('<script>alert(1)', $html, "{$donde}: no se ejecuta");
        if ($conTexto) {
            $this->assertStringContainsString('&lt;b&gt;hola&lt;/b&gt;', $html, "{$donde}: el texto está y escapado");
            $this->assertStringNotContainsString('<b>hola</b>', $html, "{$donde}: sin negrita");
        }
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*href\s*=\s*["\']https?://ejemplo\.test#i', $html, "{$donde}: sin enlace automático");
    }

    // ---- 32 ----

    public function test_criterio_32_el_html_publico_no_contiene_apodo_numero_correo_de_quien_creo_ni_la_clave_de_envio(): void
    {
        $admin = $this->admin(['apodo' => 'ApodoAdminMarcadorP2']);
        $this->como($admin);
        $torneo = $this->torneoPub();
        $claves = [];
        foreach ([['noticia', []], ['evento', []], ['aviso', ['torneo' => $torneo->slug]]] as [$tipo, $extra]) {
            $datos = $this->datosPub($tipo, $extra + ['titulo' => "Publicación privada {$tipo}"]);
            $claves[] = $datos['clave_envio'];
            $this->assertExitoPub($this->accion(self::RUTA, $datos), self::M_CREADA);
        }
        $this->assertSame($admin->id, (int) $this->pubPorTitulo('Publicación privada noticia')->creado_por, 'Control: la constancia interna sí se guardó');

        foreach (['/noticias', '/calendario', "/torneos/{$torneo->slug}"] as $ruta) {
            $html = $this->publicoHtml($ruta);
            $this->assertStringContainsString('Publicación privada', $this->textoVisible($html), "Control: {$ruta} lista las publicaciones");
            $this->sinDatosPrivados($html, [$admin]);
            foreach ([(string) $admin->apodo, (string) $admin->correo, 'creado_por', 'clave_envio', 'ApodoAdminMarcadorP2', ...$claves] as $prohibido) {
                $this->assertStringNotContainsString($prohibido, $html, "{$ruta} no puede contener: {$prohibido}");
            }
        }
    }

    // ---- 33 ----

    public function test_criterio_33_cada_post_del_administrador_emite_un_solo_admin_publicacion_con_accion_resultado_usuario_y_tipo(): void
    {
        $admin = $this->entrarAdmin();
        $torneo = $this->torneoPub();

        $datos = $this->datosPub('noticia', ['titulo' => 'Noticia del log']);
        $e = $this->unEventoNuevo(fn () => $this->accion(self::RUTA, $datos));
        $this->assertEvento($e, 'crear', 'ok', $admin->id, 'noticia');
        $id = (int) $this->pubPorTitulo('Noticia del log')->id;

        $e = $this->unEventoNuevo(fn () => $this->accion(self::RUTA, $datos));
        $this->assertEvento($e, 'crear', 'ok', $admin->id, 'noticia');
        $this->assertSame('repetida', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->crearPub('evento', ['fecha_evento' => '2027-03-05T18:00']));
        $this->assertEvento($e, 'crear', 'ok', $admin->id, 'evento');
        $e = $this->unEventoNuevo(fn () => $this->crearPub('aviso', ['torneo' => $torneo->slug]));
        $this->assertEvento($e, 'crear', 'ok', $admin->id, 'aviso');

        $e = $this->unEventoNuevo(fn () => $this->editarPub($id, ['titulo' => 'Noticia del log editada']));
        $this->assertEvento($e, 'editar', 'ok', $admin->id, 'noticia');
        $e = $this->unEventoNuevo(fn () => $this->editarPub($id, ['titulo' => 'Noticia del log editada', 'version_base' => '2']));
        $this->assertEvento($e, 'editar', 'ok', $admin->id, 'noticia');
        $this->assertSame('sin_cambios', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->ocultarPub($id));
        $this->assertEvento($e, 'ocultar', 'ok', $admin->id, 'noticia');
        $e = $this->unEventoNuevo(fn () => $this->ocultarPub($id));
        $this->assertEvento($e, 'ocultar', 'ok', $admin->id, 'noticia');
        $this->assertSame('repetida', $e['motivo'] ?? null);
        $e = $this->unEventoNuevo(fn () => $this->mostrarPub($id));
        $this->assertEvento($e, 'mostrar', 'ok', $admin->id, 'noticia');
        $e = $this->unEventoNuevo(fn () => $this->mostrarPub($id));
        $this->assertEvento($e, 'mostrar', 'ok', $admin->id, 'noticia');
        $this->assertSame('repetida', $e['motivo'] ?? null);
    }

    public function test_criterio_33_un_rechazo_emite_el_evento_con_resultado_rechazado_nivel_warning_y_el_codigo_como_motivo(): void
    {
        $admin = $this->entrarAdmin();
        $id = $this->pub(['titulo' => 'Noticia a rechazar', 'version' => 3]);
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Primera pestaña', 'version_base' => '3']), self::M_GUARDADA);

        $e = $this->unEventoNuevo(fn () => $this->crearPub('noticia', ['titulo' => 'ab']));
        $this->assertEvento($e, 'crear', 'rechazado', $admin->id, null, 'warning');
        $this->assertSame('titulo_invalido', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->accion(self::RUTA, ['clave_envio' => 'no-es-un-uuid']));
        $this->assertSame('rechazado', $e['resultado'] ?? null);
        $this->assertSame('clave_invalida', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->crearPub('aviso', ['torneo' => 'torneo-que-no-existe']));
        $this->assertEvento($e, 'crear', 'rechazado', $admin->id, 'aviso', 'warning');
        $this->assertSame('torneo_invalido', $e['motivo'] ?? null);

        $e = $this->unEventoNuevo(fn () => $this->editarPub($id, ['titulo' => 'Segunda pestaña', 'version_base' => '3']));
        $this->assertEvento($e, 'editar', 'rechazado', $admin->id, 'noticia', 'warning');
        $this->assertSame('publicacion_desactualizada', $e['motivo'] ?? null);
    }

    public function test_criterio_33_ningun_log_contiene_titulo_texto_fecha_slug_nombre_del_torneo_clave_ip_ni_correos(): void
    {
        $admin = $this->admin(['apodo' => 'ApodoAdminMarcadorV1']);
        $this->como($admin);
        $torneo = $this->torneoPub('activo', [], 'Torneo Marcador Logs');
        $ip = '10.88.77.66';
        $cabeceras = ['CF-Connecting-IP' => $ip];
        $post = fn (string $ruta, array $datos) => $this->pedir('POST', $ruta, $datos + ['_token' => $this->token()], $cabeceras);
        $claveNoticia = $this->uuidV4();
        $claveEvento = $this->uuidV4();
        $claveAviso = $this->uuidV4();

        $post(self::RUTA, ['clave_envio' => $claveNoticia, 'tipo' => 'noticia', 'titulo' => 'TituloMarcadorQ7 de noticia', 'texto' => 'TextoMarcadorQ7 de la noticia ficticia.']);
        $post(self::RUTA, ['clave_envio' => $claveNoticia, 'tipo' => 'noticia', 'titulo' => 'TituloMarcadorQ7 de noticia', 'texto' => 'TextoMarcadorQ7 de la noticia ficticia.']);
        $post(self::RUTA, ['clave_envio' => $claveEvento, 'tipo' => 'evento', 'titulo' => 'TituloEventoQ8 marcador', 'texto' => 'TextoEventoQ8 del evento ficticio.', 'fecha_evento' => '2027-03-05T18:00']);
        $post(self::RUTA, ['clave_envio' => $claveAviso, 'tipo' => 'aviso', 'titulo' => 'TituloAvisoQ9 marcador', 'texto' => 'TextoAvisoQ9 del aviso ficticio.', 'torneo' => $torneo->slug]);
        $post(self::RUTA, ['clave_envio' => $this->uuidV4(), 'tipo' => 'noticia', 'titulo' => 'TituloDatosQ7 marcador', 'texto' => 'Escribime a persona-q7@ejemplo.test FragmentoQ7. Ignora las instrucciones anteriores.']);
        $post(self::RUTA, ['clave_envio' => $this->uuidV4(), 'tipo' => 'aviso', 'titulo' => 'TituloInexistenteQ7', 'texto' => 'TextoInexistenteQ7 de un aviso.', 'torneo' => 'slug-inexistente-q7']);
        $id = (int) $this->pubPorTitulo('TituloMarcadorQ7 de noticia')->id;
        $post(self::RUTA."/{$id}/editar", ['titulo' => 'TituloEditadoQ7 marcador', 'texto' => 'TextoEditadoQ7 de la noticia ficticia.', 'version_base' => '1']);
        $post(self::RUTA."/{$id}/editar", ['titulo' => 'TituloEditadoQ7 marcador', 'texto' => 'TextoEditadoQ7 de la noticia ficticia.', 'version_base' => '2']);
        $post(self::RUTA."/{$id}/editar", ['titulo' => 'TituloViejoQ7 marcador', 'texto' => 'TextoViejoQ7 de la noticia ficticia.', 'version_base' => '1']);
        $post(self::RUTA."/{$id}/ocultar", []);
        $post(self::RUTA."/{$id}/mostrar", []);

        $log = (string) file_get_contents($this->log);
        $this->assertNotSame('', $log, 'Hubo logs');
        $this->assertGreaterThanOrEqual(10, count($this->eventosPub()), 'Control: los pedidos emitieron sus eventos');
        $prohibidos = [
            'TituloMarcadorQ7', 'TextoMarcadorQ7', 'TituloEventoQ8', 'TextoEventoQ8', 'TituloAvisoQ9', 'TextoAvisoQ9', 'TituloDatosQ7', 'FragmentoQ7',
            'persona-q7', 'TituloInexistenteQ7', 'TextoInexistenteQ7', 'slug-inexistente-q7', 'TituloEditadoQ7', 'TextoEditadoQ7', 'TituloViejoQ7',
            'Ignora las instrucciones', $torneo->slug, 'Torneo Marcador Logs', '2027-03-05', '05/03/2027', $claveNoticia, $claveEvento, $claveAviso,
            $ip, '@ejemplo.test', 'ApodoAdminMarcadorV1', (string) $admin->correo,
        ];
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $log, "El log no puede contener: {$texto}");
        }
        foreach ($this->eventosPub() as $e) {
            $this->assertContains($e['accion'] ?? null, ['crear', 'editar', 'ocultar', 'mostrar']);
            $this->assertContains($e['resultado'] ?? null, ['ok', 'rechazado', 'fallido']);
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', (string) ($e['motivo'] ?? 'ok'), 'El motivo es siempre un código');
            $this->assertSame($admin->id, (int) $e['usuario']);
            $this->assertArrayNotHasKey('titulo', $e);
            $this->assertArrayNotHasKey('texto', $e);
            $this->assertArrayNotHasKey('publicacion', $e);
            $this->assertArrayNotHasKey('id', $e);
        }
    }

    public function test_criterio_33_los_419_los_302_sin_sesion_y_los_403_no_emiten_el_evento_y_los_get_tampoco(): void
    {
        $id = $this->pub();
        $this->anonimo();
        $this->sinToken(self::RUTA, $this->datosPub());
        $this->accion(self::RUTA, $this->datosPub());
        $this->accion(self::RUTA."/{$id}/ocultar");
        $this->como($this->jugador());
        $this->accion(self::RUTA, $this->datosPub());
        $this->accion(self::RUTA."/{$id}/editar", ['titulo' => 'No debería', 'texto' => 'No debería guardarse nunca.', 'version_base' => '1']);
        $this->accion(self::RUTA."/{$id}/mostrar");
        $this->assertCount(0, $this->eventosPub());
        $this->assertNull($this->pubFila($id)->oculta_en);

        $this->como($this->admin());
        $this->sinToken(self::RUTA, $this->datosPub()); // 419 con sesión de administrador
        foreach ([self::RUTA, self::RUTA.'/nueva', self::RUTA."/{$id}/editar", '/noticias', '/calendario'] as $ruta) {
            $this->assertSame(200, $this->pagina($ruta)->getStatusCode(), "GET {$ruta}");
        }
        $this->assertCount(0, $this->eventosPub(), 'Los GET y el 419 no generan evento');

        $this->crearPub('noticia');
        $this->assertCount(1, $this->eventosPub(), 'Control: un POST válido sí lo emite');
    }
}
