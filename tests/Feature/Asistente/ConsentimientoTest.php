<?php

namespace Tests\Feature\Asistente;

use App\Models\ConsentimientoAsistente;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios automáticos 9 a 13 de docs/contratos/reglamentos-y-asistente.md (consentimiento) y el evento
 * asistente.consentimiento del criterio 50. PostgreSQL real; la IA se simula.
 */
class ConsentimientoTest extends CasoDeAsistente
{
    private const MSG_LISTO = 'Listo. Ya podés usar el asistente.';

    private const MSG_ACEPTAR = 'Tenés que aceptar para usar el asistente.';

    /**
     * Los 7 puntos del texto aprobado v1 (sin la numeración).
     *
     * @return list<string>
     */
    private static function textoV1(): array
    {
        return [
            'Uso del asistente de reglamentos (v1)',
            'El asistente responde preguntas sobre el reglamento de un torneo usando un modelo de IA.',
            'Tu pregunta y el reglamento del torneo salen de este sitio, que funciona en Render (servidores en Estados Unidos), y pasan por Cloudflare, donde corre el modelo (Gemma 4). Cloudflare procesa los pedidos en su red global y no informa en qué país: puede ser fuera de Argentina. Los datos de tu cuenta y las respuestas que se te muestran se guardan en una base de datos de Neon, también en Estados Unidos.',
            'No enviamos tu apodo, tu correo ni ningún dato de tu cuenta al modelo.',
            'Según la documentación de Cloudflare, en las consultas comunes no conserva el texto de tu pregunta ni de la respuesta una vez procesada, y no lo usa para entrenar modelos. Sí puede conservar datos técnicos (modelo, horario, tamaño, consumo y demora), sin el contenido, y no informa por cuánto tiempo. Puede guardar contenido si una obligación legal o de seguridad lo exige.',
            'Escribí solo preguntas sobre el reglamento y no incluyas datos personales reales, tuyos ni de otras personas.',
            'Nosotros no guardamos el texto de tu pregunta. Guardamos la respuesta que se te mostró, el torneo y la versión del reglamento.',
            'El asistente puede equivocarse. Verificá siempre con los artículos que se muestran.',
        ];
    }

    private function filas(int $usuarioId): int
    {
        return ConsentimientoAsistente::query()->where('usuario_id', $usuarioId)->count();
    }

    private function rutaDeLocation(\Illuminate\Testing\TestResponse $respuesta): ?string
    {
        return $this->rutaDe($respuesta);
    }

    // ---- Criterio 9 ----

    public function test_criterio_09_sin_sesion_get_y_post_redirigen_a_ingreso_y_no_guardan_nada(): void
    {
        $get = $this->verPagina('/asistente/consentimiento');
        $post = $this->enviarFormulario('/asistente/consentimiento', null, ['acepta_asistente' => '1']);

        $this->assertSame(302, $get->getStatusCode());
        $this->assertSame('/ingreso', $this->rutaDeLocation($get));
        $this->assertSame(302, $post->getStatusCode());
        $this->assertSame('/ingreso', $this->rutaDeLocation($post));
        $this->assertSame(0, ConsentimientoAsistente::query()->count());
    }

    public function test_criterio_09_con_sesion_la_pagina_muestra_el_texto_v1_menciona_render_y_cloudflare_y_trae_la_casilla(): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->verPagina('/asistente/consentimiento', $usuario);

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $texto = $this->textoVisible($html);
        foreach (self::textoV1() as $parte) {
            $this->assertStringContainsString($parte, $texto, 'Falta una parte del texto aprobado: '.mb_substr($parte, 0, 50));
        }
        $this->assertStringContainsString('Render', $texto);
        $this->assertStringContainsString('Cloudflare', $texto);
        $this->assertStringContainsString('Entendí cómo se envía mi pregunta y acepto usar el asistente.', $texto);

        $documento = new \DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);
        $xpath = new \DOMXPath($documento);
        $casilla = $xpath->query("//input[@name='acepta_asistente']")->item(0);
        $this->assertNotNull($casilla, 'Falta la casilla acepta_asistente');
        $this->assertSame('checkbox', $casilla->getAttribute('type'));
        $this->assertSame('1', $casilla->getAttribute('value'), 'La casilla marcada envía 1');
        $this->assertFalse($casilla->hasAttribute('checked'), 'La casilla viene sin marcar');
        $this->assertNotNull($xpath->query("//input[@name='_token']")->item(0), 'El formulario lleva _token');
        $formulario = $xpath->query("//form[.//input[@name='acepta_asistente']]")->item(0);
        $this->assertNotNull($formulario);
        $this->assertSame('post', strtolower($formulario->getAttribute('method')));
        $this->assertSame('/asistente/consentimiento', parse_url($formulario->getAttribute('action'), PHP_URL_PATH) ?: '/asistente/consentimiento');
    }

    public function test_criterio_09_ver_la_pagina_no_registra_el_consentimiento(): void
    {
        $usuario = $this->jugador();

        $this->verPagina('/asistente/consentimiento', $usuario)->assertOk();

        $this->assertSame(0, $this->filas($usuario->id));
    }

    // ---- Criterio 10 ----

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function casillasSinMarcar(): array
    {
        return [
            'sin el campo' => [[]],
            'cero' => [['acepta_asistente' => '0']],
            'vacio' => [['acepta_asistente' => '']],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    #[DataProvider('casillasSinMarcar')]
    public function test_criterio_10_sin_la_casilla_marcada_vuelve_a_la_pagina_con_el_mensaje_y_sin_fila(array $datos): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, $datos);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/asistente/consentimiento', $this->rutaDeLocation($respuesta));
        $this->assertStringContainsString(self::MSG_ACEPTAR, $this->textoTras($respuesta));
        $this->assertSame(0, $this->filas($usuario->id), 'Sin casilla no hay fila');
    }

    public function test_criterio_10_con_la_casilla_marcada_redirige_y_guarda_usuario_version_v1_y_hora(): void
    {
        $usuario = $this->jugador();
        $otra = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/torneos', $this->rutaDeLocation($respuesta));
        $this->assertStringContainsString(self::MSG_LISTO, $this->textoTras($respuesta));
        $filas = ConsentimientoAsistente::query()->where('usuario_id', $usuario->id)->get();
        $this->assertCount(1, $filas);
        $this->assertSame('v1', $filas[0]->version);
        $this->assertNotNull($filas[0]->aceptado_en, 'La fila guarda la hora de aceptación');
        $this->assertSame(0, $this->filas($otra->id), 'Solo la cuenta que aceptó');
    }

    public function test_criterio_10_repetirlo_no_crea_otra_fila_y_sigue_funcionando(): void
    {
        $usuario = $this->jugador();

        $primera = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);
        $this->travelTo(now()->addMinutes(5));
        $segunda = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);

        $this->assertSame(302, $primera->getStatusCode());
        $this->assertSame(302, $segunda->getStatusCode());
        $this->assertSame('/torneos', $this->rutaDeLocation($segunda));
        $this->assertStringContainsString(self::MSG_LISTO, $this->textoTras($segunda));
        $this->assertSame(1, $this->filas($usuario->id), 'Aceptar dos veces la misma versión no duplica');
    }

    public function test_criterio_10_sin_token_responde_419_y_no_cambia_nada(): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1'], null);
        $incorrecto = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1'], 'token-que-no-es');

        $this->assertSame(419, $respuesta->getStatusCode());
        $this->assertSame(419, $incorrecto->getStatusCode());
        $this->assertSame(0, ConsentimientoAsistente::query()->count());
    }

    public function test_criterio_10_la_casilla_marcada_sin_sesion_pero_con_token_no_guarda_nada(): void
    {
        $this->enviarFormulario('/asistente/consentimiento', null, ['acepta_asistente' => '1'])->assertRedirect();

        $this->assertSame(0, ConsentimientoAsistente::query()->count());
    }

    // ---- Criterio 11 ----

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function torneosQueNoSirvenParaVolver(): array
    {
        return [
            'otro sitio' => ['https://otro.ejemplo.test'],
            'otro sitio con ruta' => ['https://otro.ejemplo.test/torneos/copa-shooter-tactico-5v5'],
            'sin esquema' => ['//otro.ejemplo.test/x'],
            'barra invertida' => ['/\\otro.ejemplo.test'],
            'inexistente' => ['no-existe'],
            'vacio' => [''],
            'una ruta propia no es un slug' => ['/torneos/copa-shooter-tactico-5v5'],
            'mayusculas' => ['COPA-SHOOTER-TACTICO-5V5'],
            'con salto de linea' => ["copa-shooter-tactico-5v5\nhttps://otro.ejemplo.test"],
            'una lista' => [['https://otro.ejemplo.test']],
        ];
    }

    #[DataProvider('torneosQueNoSirvenParaVolver')]
    public function test_criterio_11_con_un_torneo_de_otro_sitio_o_inexistente_la_redireccion_va_a_torneos(mixed $valor): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1', 'torneo' => $valor]);

        $this->assertSame(302, $respuesta->getStatusCode());
        $ubicacion = (string) $respuesta->headers->get('Location');
        $this->assertStringNotContainsString('otro.ejemplo.test', $ubicacion, 'Nunca a la dirección recibida');
        $host = parse_url($ubicacion, PHP_URL_HOST);
        $this->assertContains($host, [null, 'localhost'], 'Solo rutas propias');
        $this->assertSame('/torneos', $this->rutaDeLocation($respuesta));
        $this->assertSame(1, $this->filas($usuario->id), 'El consentimiento se guarda igual');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function torneosValidos(): array
    {
        return ['copa' => [self::COPA], 'liga' => [self::LIGA], 'cartas' => [self::CARTAS]];
    }

    #[DataProvider('torneosValidos')]
    public function test_criterio_11_con_el_slug_de_un_torneo_existente_vuelve_a_su_pagina(string $slug): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1', 'torneo' => $slug]);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame("/torneos/{$slug}", $this->rutaDeLocation($respuesta));
        $this->assertStringContainsString(self::MSG_LISTO, $this->textoTras($respuesta));
    }

    public function test_criterio_11_sin_la_casilla_la_redireccion_tampoco_sale_del_sitio(): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->enviarFormulario('/asistente/consentimiento', $usuario, ['torneo' => 'https://otro.ejemplo.test']);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertStringNotContainsString('otro.ejemplo.test', (string) $respuesta->headers->get('Location'));
        $this->assertSame('/asistente/consentimiento', $this->rutaDeLocation($respuesta));
    }

    // ---- Criterio 12 ----

    public function test_criterio_12_si_la_version_vigente_pasa_a_v2_la_cuenta_con_v1_vuelve_a_recibir_403_y_puede_aceptar_v2(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->preguntar($usuario)->assertOk();
        $this->assertCount(1, $this->llamadas, 'Con v1 vigente y consentimiento v1, la consulta llega al simulado');

        $this->conVariables(['ASISTENTE_CONSENTIMIENTO_VERSION' => 'v2']);
        $antes = $this->conteo();
        $sinPermiso = $this->consultar($usuario);
        $json = $this->afirmarError($sinPermiso, 403, 'consentimiento_requerido', self::MSG_SIN_CONSENTIMIENTO);
        $this->afirmarSinClaveSiguiente($json);
        $this->afirmarNadaReservado($antes, 'Con v2 vigente, el consentimiento v1 no vale.');

        $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1'])->assertRedirect();
        $versiones = ConsentimientoAsistente::query()->where('usuario_id', $usuario->id)->orderBy('version')->pluck('version')->all();
        $this->assertSame(['v1', 'v2'], $versiones, 'La fila v1 se conserva y se agrega la v2');

        $this->simular();
        $this->consultar($usuario)->assertOk();
        $this->assertCount(1, $this->llamadas, 'Con v2 aceptada vuelve a poder preguntar');
    }

    public function test_criterio_12_aceptar_v2_dos_veces_no_duplica_y_no_toca_la_v1(): void
    {
        $this->conVariables(['ASISTENTE_CONSENTIMIENTO_VERSION' => 'v2']);
        $usuario = $this->jugadorConsentido(); // consentimiento v1
        $hora = ConsentimientoAsistente::query()->where('usuario_id', $usuario->id)->value('aceptado_en');

        $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);
        $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);

        $this->assertSame(2, $this->filas($usuario->id));
        $this->assertSame(
            (string) $hora,
            (string) ConsentimientoAsistente::query()->where('usuario_id', $usuario->id)->where('version', 'v1')->value('aceptado_en'),
            'La fila v1 queda como estaba'
        );
    }

    // ---- Criterio 13 ----

    public function test_criterio_13_sin_consentimiento_la_consulta_devuelve_403_sin_fila_sin_llamada_y_sin_cambiar_contadores(): void
    {
        $usuario = $this->jugador();
        $this->sembrar(3, ['usuario_id' => $usuario->id]);
        $antes = $this->conteo();

        $respuesta = $this->consultar($usuario);

        $json = $this->afirmarError($respuesta, 403, 'consentimiento_requerido', self::MSG_SIN_CONSENTIMIENTO);
        $this->afirmarSinClaveSiguiente($json);
        $this->assertArrayNotHasKey('tipo', $json);
        $this->afirmarNadaReservado($antes);
    }

    public function test_criterio_13_con_el_consentimiento_de_otra_cuenta_no_alcanza(): void
    {
        $this->jugadorConsentido();
        $sin = $this->jugador();

        $respuesta = $this->consultar($sin);

        $this->afirmarError($respuesta, 403, 'consentimiento_requerido');
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(0, $this->conteo()['filas']);
    }

    public function test_criterio_13_sin_consentimiento_el_reglamento_se_lee_igual_y_la_caja_invita_a_aceptar(): void
    {
        $usuario = $this->jugador();

        $respuesta = $this->verPagina('/torneos/'.self::COPA, $usuario);

        $respuesta->assertOk();
        $texto = $this->textoVisible((string) $respuesta->getContent());
        $this->assertStringContainsString('Cada equipo puede anotar hasta 8 personas en su lista', $texto, 'El reglamento se lee igual');
        $this->assertStringContainsString('Para preguntarle al asistente primero tenés que leer y aceptar cómo se envía tu pregunta.', $texto);
        $this->assertMatchesRegularExpression('#href=["\'][^"\']*/asistente/consentimiento(\?[^"\']*)?["\']#', (string) $respuesta->getContent());
        $this->assertStringNotContainsString('<textarea', (string) $respuesta->getContent(), 'Sin consentimiento no hay formulario de preguntas');
    }

    // ---- Criterio 50: asistente.consentimiento ----

    public function test_criterio_50_el_consentimiento_genera_asistente_consentimiento_sin_usuario(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugador(['apodo' => 'Apodo Privado Kappa', 'correo' => 'kappa.privado@ejemplo.test']);

        $this->enviarFormulario('/asistente/consentimiento', $usuario, ['acepta_asistente' => '1']);
        $this->enviarFormulario('/asistente/consentimiento', $usuario, []);

        $eventos = $this->eventos($logs, 'asistente.consentimiento');
        $this->assertCount(2, $eventos, 'Un evento por intento');
        $this->assertSame('ok', $eventos[0]['resultado']);
        $this->assertSame('rechazado', $eventos[1]['resultado']);
        foreach ($eventos as $evento) {
            $this->assertSame('v1', $evento['version']);
            $this->assertNotSame('', (string) ($evento['solicitud'] ?? ''));
            $this->assertSame([], array_values(array_diff(array_keys($evento), ['ts', 'nivel', 'evento', 'solicitud', 'resultado', 'version'])), 'Sin usuario ni otros datos');
        }
        $crudo = (string) file_get_contents($logs);
        foreach (['Apodo Privado Kappa', 'kappa.privado@ejemplo.test', self::TOKEN_CSRF] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $crudo);
        }
    }
}
