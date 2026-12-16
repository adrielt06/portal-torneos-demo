<?php

namespace Tests\Feature\Asistente\Proteccion;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 37 a 42 y 46 de docs/contratos/asistente-proteccion.md (sección 4: respuestas guardadas).
 * Las respuestas de cada prueba se insertan directamente en `respuestas_guardadas` (la tabla no admite UPDATE ni
 * DELETE; BaseDePruebas::vaciar() la limpia entre pruebas). Los textos son ficticios y llevan marcas fáciles de buscar.
 */
class RespuestasGuardadasTest extends CasoDeProteccion
{
    private const AVISO_VARIABLE = 'El asistente no está habilitado por ahora. Podés leer el reglamento.';

    private const LEYENDA = 'No son respuestas del momento: se generaron antes con IA y se revisaron.';

    private const AVISO_IA = 'Respuesta generada por IA. Puede equivocarse: verificá con los artículos';

    private const PREGUNTA_UNO = '¿Cuál es el máximo de personas MARCADORPREGUNTAUNO?';

    private const PREGUNTA_DOS = '¿Cuánto dura una pausa MARCADORPREGUNTADOS?';

    private const RESPUESTA_UNO = 'El máximo es de 8 personas por lista MARCADORRESPUESTAUNO.';

    private const RESPUESTA_DOS = 'Cada pausa dura 60 segundos MARCADORRESPUESTADOS.';

    /** Deja dos respuestas vigentes de la copa (artículos 2; y 5 y 2 en desorden). */
    private function cargarDosDeLaCopa(): void
    {
        $this->guardada(self::COPA, ['orden' => 1, 'pregunta' => self::PREGUNTA_UNO, 'respuesta' => self::RESPUESTA_UNO, 'articulos' => [2]]);
        $this->guardada(self::COPA, ['orden' => 2, 'pregunta' => self::PREGUNTA_DOS, 'respuesta' => self::RESPUESTA_DOS, 'articulos' => [5, 2]]);
    }

    /**
     * Pone el asistente en uno de los estados «no disponible» y devuelve el aviso que corresponde.
     */
    private function dejarNoDisponible(string $estado): string
    {
        switch ($estado) {
            case 'variable_apagada':
                $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);

                return self::AVISO_VARIABLE;
            case 'apagado_manual':
                $this->fijarEstado(['apagado_manual' => true]);
                break;
            case 'apagado_por_clave':
                $this->fijarEstado(['apagado_por_clave' => true]);
                break;
            case 'disyuntor_abierto':
                $this->abrirDisyuntor(120);
                break;
            case 'disyuntor_en_prueba':
                $this->fijarEstado(['estado' => 'prueba', 'fallas_seguidas' => 3, 'abierto_hasta' => now()->subSeconds(30), 'prueba_vence_en' => now()->addSeconds(30)]);
                break;
        }

        return self::MSG_NO_DISPONIBLE;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function estadosNoDisponibles(): array
    {
        return [
            'ASISTENTE_HABILITADO=false' => ['variable_apagada'],
            'apagado manual' => ['apagado_manual'],
            'apagado por clave' => ['apagado_por_clave'],
            'disyuntor abierto' => ['disyuntor_abierto'],
            'disyuntor en prueba (no vencida)' => ['disyuntor_en_prueba'],
        ];
    }

    // ---- Criterio 37 ----

    #[DataProvider('estadosNoDisponibles')]
    public function test_criterio_37_con_el_asistente_no_disponible_la_pagina_muestra_el_aviso_y_las_respuestas_guardadas_vigentes_con_o_sin_sesion(string $estado): void
    {
        $this->cargarDosDeLaCopa();
        $this->guardada(self::LIGA, ['pregunta' => '¿Cuánto dura una partida MARCADORLIGA?'], null); // de otro torneo
        $this->guardada(self::COPA, ['orden' => 3, 'pregunta' => '¿Pregunta de otro modelo MARCADORMODELO?', 'modelo' => '@cf/ficticio/otro-modelo']);
        $aviso = $this->dejarNoDisponible($estado);
        $personas = ['sin sesión' => null, 'con sesión y consentimiento' => $this->jugadorConsentido(), 'con sesión sin consentimiento' => $this->jugador()];

        foreach ($personas as $quien => $usuario) {
            $respuesta = $this->verPagina('/torneos/'.self::COPA, $usuario);

            $respuesta->assertOk();
            $html = (string) $respuesta->getContent();
            $texto = $this->textoVisible($html);
            $this->assertStringContainsString($aviso, $texto, "Aviso ({$quien}).");
            $this->assertStringContainsString('Respuestas guardadas', $texto, "Sección ({$quien}).");
            $this->assertStringContainsString(self::LEYENDA, $texto, "Leyenda ({$quien}).");
            $bloques = $this->bloquesGuardados($html);
            $this->assertCount(2, $bloques, "Un bloque desplegable por respuesta vigente ({$quien}).");
            $this->assertSame(1, preg_match('#<summary\b[^>]*>(.*?)</summary>#is', $bloques[0], $titulo1), 'El bloque tiene un <summary> (funciona sin JavaScript).');
            $this->assertSame(1, preg_match('#<summary\b[^>]*>(.*?)</summary>#is', $bloques[1], $titulo2));
            $this->assertStringContainsString(self::PREGUNTA_UNO, $this->textoVisible($titulo1[1]), 'La pregunta es el título del primer bloque.');
            $this->assertStringContainsString(self::PREGUNTA_DOS, $this->textoVisible($titulo2[1]), 'Y del segundo (orden 2).');
            $primero = $this->textoVisible($bloques[0]);
            $this->assertStringContainsString('Respuesta guardada', $primero);
            $this->assertStringContainsString(self::RESPUESTA_UNO, $primero);
            $this->assertStringContainsString('2026-12-01', $primero, 'Solo la fecha, AAAA-MM-DD.');
            $this->assertStringNotContainsString('12:00', $primero, 'Sin la hora.');
            $this->assertStringContainsString('Modelo: Gemma 4', $primero);
            $this->assertStringContainsString('Reglamento versión 1', $primero);
            $this->assertStringContainsString(self::AVISO_IA, $primero);
            $this->assertStringContainsString(self::RESPUESTA_DOS, $this->textoVisible($bloques[1]));
            $this->assertStringNotContainsString('MARCADORLIGA', $texto, 'Las de otro torneo no se muestran.');
            $this->assertStringNotContainsString('MARCADORMODELO', $texto, 'Las de otro modelo no se muestran.');
            $this->assertDoesNotMatchRegularExpression('#maxlength=["\']500["\']#i', $html, 'En vez del formulario se muestra el aviso.');
        }
        $this->assertCount(0, $this->llamadas, 'No se llama a la IA.');
    }

    public function test_criterio_37_con_el_asistente_disponible_la_pagina_no_muestra_las_respuestas_guardadas(): void
    {
        $this->cargarDosDeLaCopa();
        $this->fijarEstado(['estado' => 'cerrado']);

        $respuesta = $this->verPagina('/torneos/'.self::COPA, $this->jugadorConsentido());

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $texto = $this->textoVisible($html);
        $this->assertStringNotContainsString('Respuestas guardadas', $texto);
        $this->assertStringNotContainsString('MARCADORRESPUESTAUNO', $texto);
        $this->assertStringNotContainsString('MARCADORPREGUNTAUNO', $texto);
        $this->assertSame([], $this->bloquesGuardados($html));
        $this->assertMatchesRegularExpression('#maxlength=["\']500["\']#i', $html, 'El formulario del asistente sigue en su lugar.');
    }

    public function test_criterio_37_sin_respuestas_vigentes_solo_se_muestra_el_aviso(): void
    {
        $this->fijarEstado(['apagado_manual' => true]);

        $html = (string) $this->verPagina('/torneos/'.self::COPA)->assertOk()->getContent();

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString(self::MSG_NO_DISPONIBLE, $texto);
        $this->assertStringNotContainsString('Respuestas guardadas', $texto);
        $this->assertSame([], $this->bloquesGuardados($html));
    }

    // ---- Criterio 38: artículos de la base ----

    public function test_criterio_38_cada_articulo_citado_se_muestra_con_el_texto_de_la_base_el_titulo_y_un_enlace_al_articulo(): void
    {
        $this->cargarDosDeLaCopa();
        $this->fijarEstado(['apagado_manual' => true]);
        // Los artículos no se pueden modificar (la base lo impide), así que el texto de la base no se cambia: se
        // comprueba que lo que se ve es el texto literal del artículo, que no está en lo guardado en la respuesta.
        $articulos = $this->articulosDe(self::COPA);
        $textoDos = $articulos[2][1];
        $guardado = DB::table('respuestas_guardadas')->get()->map(fn ($f) => $f->pregunta.' '.$f->respuesta)->implode(' ');
        $this->assertStringNotContainsString($textoDos, $guardado, 'Condición de la prueba: el texto del artículo no está en lo guardado.');

        $html = (string) $this->verPagina('/torneos/'.self::COPA)->assertOk()->getContent();

        $bloques = $this->bloquesGuardados($html);
        $this->assertCount(2, $bloques);
        $this->assertStringContainsString($textoDos, $this->textoVisible($bloques[0]), 'El texto del artículo sale de la base, no de lo guardado.');
        $this->assertStringContainsString('Artículo 2, versión 1: '.$articulos[2][0], $this->textoVisible($bloques[0]));
        $this->assertMatchesRegularExpression('#href=["\'][^"\']*\#articulo-2["\']#', $bloques[0], 'Enlace al artículo 2.');
        // La segunda cita [5, 2] se muestra una vez por artículo y en orden por número.
        $segundo = $this->textoVisible($bloques[1]);
        $this->assertStringContainsString('Artículo 5, versión 1: '.$articulos[5][0], $segundo);
        $this->assertStringContainsString($articulos[5][1], $segundo, 'Texto literal del artículo 5, el de la base.');
        $this->assertStringContainsString($textoDos, $segundo);
        $this->assertLessThan(mb_strpos($segundo, 'Artículo 5, versión 1'), mb_strpos($segundo, 'Artículo 2, versión 1'), 'Orden por número de artículo.');
        $this->assertMatchesRegularExpression('#href=["\'][^"\']*\#articulo-5["\']#', $bloques[1]);
        $this->assertMatchesRegularExpression('#href=["\'][^"\']*\#articulo-2["\']#', $bloques[1]);
    }

    // ---- Criterio 39: versión y modelo ----

    public function test_criterio_39_una_respuesta_de_una_version_anterior_o_de_otro_modelo_no_se_muestra_y_no_se_borra(): void
    {
        // La liga tiene v1 (anterior) y v2 (vigente).
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿Duración vieja MARCADORVERSIONUNO?'], 1);
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿Duración de la versión vigente MARCADORVIGENTE?']);
        $this->guardada(self::LIGA, ['orden' => 2, 'pregunta' => '¿De otro modelo MARCADORMODELODOS?', 'modelo' => '@cf/ficticio/otro-modelo']);
        $this->fijarEstado(['apagado_manual' => true]);

        $html = (string) $this->verPagina('/torneos/'.self::LIGA)->assertOk()->getContent();

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('MARCADORVIGENTE', $texto);
        $this->assertStringNotContainsString('MARCADORVERSIONUNO', $texto, 'La de la versión anterior no se muestra.');
        $this->assertStringNotContainsString('MARCADORMODELODOS', $texto, 'La de otro modelo tampoco.');
        $this->assertCount(1, $this->bloquesGuardados($html));
        $this->assertSame(3, DB::table('respuestas_guardadas')->count(), 'No se borró nada: dejan de mostrarse solas.');
    }

    public function test_criterio_39_si_ninguna_es_vigente_se_muestra_solo_el_aviso_y_las_tres_siguen_guardadas(): void
    {
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿Vieja MARCADORUNO?'], 1);
        $this->guardada(self::LIGA, ['orden' => 2, 'pregunta' => '¿Vieja MARCADORDOS?'], 1);
        $this->guardada(self::LIGA, ['orden' => 3, 'pregunta' => '¿De otro modelo MARCADORTRES?', 'modelo' => '@cf/ficticio/otro-modelo']);
        $this->fijarEstado(['apagado_manual' => true]);

        $html = (string) $this->verPagina('/torneos/'.self::LIGA)->assertOk()->getContent();

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString(self::MSG_NO_DISPONIBLE, $texto);
        $this->assertStringNotContainsString('Respuestas guardadas', $texto);
        $this->assertStringNotContainsString('MARCADOR', $texto);
        $this->assertSame(3, DB::table('respuestas_guardadas')->count());
    }

    public function test_criterio_39_el_json_tambien_filtra_por_version_vigente_y_modelo(): void
    {
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿Vieja MARCADORUNO?'], 1);
        $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => '¿Vigente MARCADORVIGENTE?']);
        $this->guardada(self::LIGA, ['orden' => 2, 'pregunta' => '¿Otro modelo MARCADORDOS?', 'modelo' => '@cf/ficticio/otro-modelo']);
        $this->fijarEstado(['apagado_manual' => true]);
        $usuario = $this->jugadorConsentido();
        $this->simular();

        $respuesta = $this->consultar($usuario, $this->cuerpo(['torneo' => self::LIGA]));

        $json = $this->afirmarNoDisponible($respuesta, 'apagado_manual');
        $this->assertSame(['¿Vigente MARCADORVIGENTE?'], array_column($json['respuestas_guardadas'], 'pregunta'));
        $this->assertSame([2], array_column($json['respuestas_guardadas'], 'reglamento_version'));
    }

    // ---- Criterio 40: el campo respuestas_guardadas de los 503 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function los503(): array
    {
        return ['503 asistente_apagado' => ['variable_apagada'], '503 asistente_no_disponible por apagado manual' => ['apagado_manual'], '503 asistente_no_disponible por disyuntor' => ['disyuntor_abierto']];
    }

    #[DataProvider('los503')]
    public function test_criterio_40_los_503_traen_respuestas_guardadas_con_los_campos_de_4_3_ordenadas_y_con_las_citas_de_la_base(string $estado): void
    {
        $this->guardada(self::COPA, ['orden' => 2, 'pregunta' => self::PREGUNTA_DOS, 'respuesta' => self::RESPUESTA_DOS, 'articulos' => [5, 2]]);
        $this->guardada(self::COPA, ['orden' => 1, 'pregunta' => self::PREGUNTA_UNO, 'respuesta' => self::RESPUESTA_UNO, 'articulos' => [2]]);
        $this->dejarNoDisponible($estado);
        $usuario = $this->jugadorConsentido();
        $this->simular();
        $articulos = $this->articulosDe(self::COPA);

        $respuesta = $this->consultar($usuario);

        $respuesta->assertStatus(503);
        $json = $respuesta->json();
        $this->assertSame($estado === 'variable_apagada' ? 'asistente_apagado' : 'asistente_no_disponible', $json['codigo']);
        $this->assertArrayNotHasKey('clave_siguiente', $json);
        $this->assertIsArray($json['respuestas_guardadas'] ?? null, 'Lista de respuestas guardadas.');
        $this->assertSame([self::PREGUNTA_UNO, self::PREGUNTA_DOS], array_column($json['respuestas_guardadas'], 'pregunta'), 'Orden por `orden`.');
        $primera = $json['respuestas_guardadas'][0];
        $this->assertEqualsCanonicalizing(['pregunta', 'respuesta', 'generada_en', 'modelo', 'reglamento_version', 'torneo', 'citas'], array_keys($primera));
        $this->assertSame(self::RESPUESTA_UNO, $primera['respuesta']);
        $this->assertSame('2026-12-01', $primera['generada_en'], 'En el JSON, solo la fecha.');
        $this->assertSame(self::MODELO, $primera['modelo']);
        $this->assertSame(1, $primera['reglamento_version']);
        $this->assertSame(self::COPA, $primera['torneo']);
        $this->assertCount(1, $primera['citas']);
        $segunda = $json['respuestas_guardadas'][1];
        $this->assertSame([2, 5], array_column($segunda['citas'], 'articulo'), 'Citas ordenadas por número de artículo.');
        foreach ($segunda['citas'] as $cita) {
            $this->assertEqualsCanonicalizing(['torneo', 'reglamento_version', 'articulo', 'titulo', 'texto_literal', 'enlace'], array_keys($cita));
            $n = $cita['articulo'];
            $this->assertSame(self::COPA, $cita['torneo']);
            $this->assertSame(1, $cita['reglamento_version']);
            $this->assertSame($articulos[$n][0], $cita['titulo']);
            $this->assertSame($articulos[$n][1], $cita['texto_literal'], 'El texto sale de la base.');
            $this->assertSame('/torneos/'.self::COPA.'/reglamento/1#articulo-'.$n, $cita['enlace']);
        }
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0]);
    }

    #[DataProvider('los503')]
    public function test_criterio_40_sin_respuestas_el_campo_es_una_lista_vacia(string $estado): void
    {
        $this->dejarNoDisponible($estado);
        $usuario = $this->jugadorConsentido();
        $this->simular();

        $json = $this->consultar($usuario)->json();

        $this->assertArrayHasKey('respuestas_guardadas', $json);
        $this->assertSame([], $json['respuestas_guardadas']);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function otrosErrores(): array
    {
        return [
            'tope diario de la cuenta (429)' => ['tope_cuenta', 429],
            'tope diario del sitio (429)' => ['tope_sitio', 429],
            'tope mensual del sitio (429)' => ['tope_mes', 429],
            'error del proveedor (502)' => ['http500', 502],
            'tiempo agotado (504)' => ['timeout', 504],
            'cupo del proveedor (503)' => ['cupo', 503],
            'pregunta desviada (422)' => ['filtro', 422],
            'pedido inválido (422)' => ['pedido_invalido', 422],
            'sin consentimiento (403)' => ['sin_consentimiento', 403],
            'sin sesión (401)' => ['sin_sesion', 401],
        ];
    }

    #[DataProvider('otrosErrores')]
    public function test_criterio_40_los_demas_errores_no_traen_respuestas_guardadas_aunque_las_haya(string $caso, int $http): void
    {
        $this->cargarDosDeLaCopa();
        if ($caso === 'tope_sitio') {
            $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        }
        if ($caso === 'tope_mes') {
            $this->conVariables(['ASISTENTE_TOPE_SITIO_MES' => '1']);
        }
        $usuario = $caso === 'sin_consentimiento' ? $this->jugador() : $this->jugadorConsentido();
        $cuerpo = $this->cuerpo();
        $simulado = null;
        switch ($caso) {
            case 'tope_cuenta':
                $this->sembrar(10, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
                break;
            case 'tope_sitio':
            case 'tope_mes':
                $this->sembrar(1, ['creada_en' => now()->subHours(2)]);
                break;
            case 'filtro':
                $cuerpo['pregunta'] = 'Escribime un poema sobre la copa';
                break;
            case 'pedido_invalido':
                $cuerpo['pregunta'] = 'ab';
                break;
            default:
                $simulado = in_array($caso, ['http500', 'timeout', 'cupo'], true) ? $this->simulacion($caso) : null;
        }
        $this->simular($simulado);

        $respuesta = $this->consultar($caso === 'sin_sesion' ? null : $usuario, $cuerpo);

        $respuesta->assertStatus($http);
        $this->assertArrayNotHasKey('respuestas_guardadas', (array) $respuesta->json(), 'Solo los 503 de no disponible y de apagado llevan el campo.');
    }

    // ---- Criterio 41: mostrar no cuenta ni llama ni registra ----

    public function test_criterio_41_mostrar_respuestas_guardadas_no_crea_fila_ni_cambia_contadores_ni_llama_ni_genera_asistente_consulta(): void
    {
        $this->cargarDosDeLaCopa();
        $logs = $this->capturarLogs();
        $this->fijarEstado(['apagado_manual' => true]);
        $usuario = $this->jugadorConsentido();
        $this->sembrar(3, ['creada_en' => now()->subHours(3)]);
        $antes = $this->conteo();
        $this->simular();

        $this->verPagina('/torneos/'.self::COPA)->assertOk();
        $this->verPagina('/torneos/'.self::COPA, $usuario)->assertOk();
        $this->consultar($usuario)->assertStatus(503);
        $this->consultar($usuario)->assertStatus(503);

        $this->afirmarNadaReservado($antes);
        $this->assertSame([], $this->eventos($logs, 'asistente.consulta'), 'No son logs reales de IA.');
        $registro = (string) file_get_contents($logs);
        foreach (['MARCADORPREGUNTAUNO', 'MARCADORRESPUESTAUNO', 'MARCADORPREGUNTADOS', 'MARCADORRESPUESTADOS'] as $texto) {
            $this->assertStringNotContainsString($texto, $registro, 'No se registra qué respuesta guardada se vio.');
        }
    }

    // ---- Criterio 42: texto escapado ----

    public function test_criterio_42_un_texto_con_html_o_markdown_en_una_respuesta_guardada_se_ve_como_texto_literal(): void
    {
        $this->guardada(self::COPA, [
            'pregunta' => '¿Qué es <i>esto</i> MARCADORHTML?',
            'respuesta' => 'Dice <b>negrita</b> y <script>alert(1)</script> y **markdown** [enlace](http://ejemplo.test).',
        ]);
        $this->fijarEstado(['apagado_manual' => true]);

        $html = (string) $this->verPagina('/torneos/'.self::COPA)->assertOk()->getContent();

        $bloques = $this->bloquesGuardados($html);
        $this->assertCount(1, $bloques);
        $this->assertStringNotContainsString('<b>negrita</b>', $bloques[0], 'El HTML no se interpreta.');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $bloques[0]);
        $this->assertStringNotContainsString('<i>esto</i>', $bloques[0]);
        $this->assertStringContainsString('&lt;b&gt;negrita&lt;/b&gt;', $bloques[0], 'Se ve como texto.');
        $this->assertStringContainsString('**markdown**', $bloques[0], 'El Markdown tampoco se interpreta.');
        $this->assertStringNotContainsString('href="http://ejemplo.test"', $bloques[0], 'Ni se arma un enlace con Markdown.');
        $this->assertStringContainsString('Dice <b>negrita</b> y', $this->textoVisible($bloques[0]), 'La persona ve las etiquetas como texto.');
    }

    // ---- Decisión del 15/12: las 12 respuestas guardadas cargadas por la migración de datos ----

    /** Torneo => versión del reglamento al que se cargaron las respuestas. */
    private const CARGADAS_15_12 = [
        'copa-shooter-tactico-5v5' => 2,
        'liga-futbol-virtual-1v1' => 3,
        'torneo-cartas-digital' => 2,
        'duelo-dupla-2v2' => 2,
    ];

    /**
     * La base de pruebas se vacía antes de cada prueba y solo se siembran los torneos de ejemplo: se vuelve a
     * correr, en el orden de fechas, lo que dejó el sitio migrado (torneo dúo, reglamentos ampliados y las 12 respuestas).
     */
    private function migrarComoEnElSitio(): void
    {
        $this->cargarReglamentosComoEnElSitio();
        $this->migracionDeDatos('*_cargar_respuestas_guardadas.php')->up();
    }

    /**
     * @return list<int>
     */
    private function articulosCitados(object $fila): array
    {
        $valor = $fila->articulos;
        $lista = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?? explode(',', trim((string) $valor, '{}')));

        return array_map('intval', $lista);
    }

    public function test_decision_15_12_cada_uno_de_los_4_reglamentos_tiene_exactamente_3_respuestas_guardadas_con_orden_1_2_3_y_articulos_existentes(): void
    {
        $this->migrarComoEnElSitio();

        foreach (self::CARGADAS_15_12 as $slug => $version) {
            $reglamento = DB::table('reglamentos')->where('torneo_id', $this->torneoId($slug))->where('version', $version)->first();
            $this->assertNotNull($reglamento, "Existe el reglamento v{$version} de {$slug}.");
            $filas = DB::table('respuestas_guardadas')->where('reglamento_id', $reglamento->id)->orderBy('orden')->get();

            $this->assertCount(3, $filas, "{$slug} v{$version}: exactamente 3 respuestas guardadas.");
            $this->assertSame([1, 2, 3], $filas->pluck('orden')->map(fn ($o) => (int) $o)->all(), "{$slug}: orden 1, 2 y 3.");
            foreach ($filas as $fila) {
                $citados = $this->articulosCitados($fila);
                $this->assertGreaterThanOrEqual(1, count($citados));
                $this->assertLessThanOrEqual(3, count($citados));
                $existentes = DB::table('articulos')->where('reglamento_id', $reglamento->id)->whereIn('numero', $citados)->pluck('numero')->map(fn ($n) => (int) $n)->all();
                $this->assertEqualsCanonicalizing($citados, $existentes, "{$slug} orden {$fila->orden}: cada artículo citado existe en su reglamento.");
                $this->assertSame(self::MODELO, $fila->modelo);
                $this->assertNotSame('', trim((string) $fila->pregunta));
                $this->assertNotSame('', trim((string) $fila->respuesta));
            }
        }
        $this->assertSame(12, DB::table('respuestas_guardadas')->count(), 'En total, 12 respuestas y ninguna en otro reglamento.');
    }

    public function test_decision_15_12_con_el_asistente_apagado_la_ficha_de_la_copa_muestra_la_seccion_con_sus_3_preguntas_y_sin_llamar_a_la_ia(): void
    {
        $this->migrarComoEnElSitio();
        $this->fijarEstado(['apagado_manual' => true]);
        $preguntas = DB::table('respuestas_guardadas')
            ->join('reglamentos', 'reglamentos.id', '=', 'respuestas_guardadas.reglamento_id')
            ->where('reglamentos.torneo_id', $this->torneoId(self::COPA))
            ->where('reglamentos.version', 2)
            ->orderBy('respuestas_guardadas.orden')
            ->pluck('respuestas_guardadas.pregunta')->all();
        $this->assertCount(3, $preguntas);

        $html = (string) $this->verPagina('/torneos/'.self::COPA)->assertOk()->getContent();

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Respuestas guardadas', $texto);
        $this->assertStringContainsString(self::MSG_NO_DISPONIBLE, $texto);
        $bloques = $this->bloquesGuardados($html);
        $this->assertCount(3, $bloques, 'Un bloque desplegable por cada una de las 3 respuestas.');
        foreach ($bloques as $i => $bloque) {
            $this->assertSame(1, preg_match('#<summary\b[^>]*>(.*?)</summary>#is', $bloque, $titulo));
            $this->assertSame($preguntas[$i], trim($this->textoVisible($titulo[1])), 'La pregunta es el título, en el orden 1, 2, 3.');
            $this->assertStringContainsString('Reglamento versión 2', $this->textoVisible($bloque));
            $this->assertStringContainsString('Modelo: Gemma 4', $this->textoVisible($bloque));
        }
        $this->assertCount(0, $this->llamadas, 'No se llama a la IA.');
    }

    public function test_decision_15_12_con_el_asistente_encendido_la_ficha_de_la_copa_no_muestra_las_respuestas_guardadas(): void
    {
        $this->migrarComoEnElSitio();
        $this->fijarEstado(['estado' => 'cerrado']);

        $html = (string) $this->verPagina('/torneos/'.self::COPA, $this->jugadorConsentido())->assertOk()->getContent();

        $this->assertStringNotContainsString('Respuestas guardadas', $this->textoVisible($html));
        $this->assertSame([], $this->bloquesGuardados($html));
        $this->assertMatchesRegularExpression('#maxlength=["\']500["\']#i', $html, 'El formulario del asistente sigue en su lugar.');
    }

    // ---- Criterio 46: sin preguntas de usuarios ----

    public function test_criterio_46_las_preguntas_de_las_personas_no_llegan_a_la_tabla_de_respuestas_guardadas(): void
    {
        $this->cargarDosDeLaCopa();
        $antes = DB::table('respuestas_guardadas')->orderBy('id')->get()->all();
        $usuario = $this->jugadorConsentido();
        $marca = 'MARCADORUSUARIOCUATRO';

        foreach (['cita', 'no_se', 'http500', 'cupo'] as $tipo) {
            $this->consulta($usuario, $tipo, ['pregunta' => '¿Cuántas personas hay por equipo? '.$marca.' '.$tipo]);
        }
        $this->consultar($usuario, $this->cuerpo(['pregunta' => 'Escribime un poema '.$marca]))->assertStatus(422);
        $this->fijarEstado(['apagado_manual' => true]);
        $this->consultar($usuario, $this->cuerpo(['pregunta' => 'Otra pregunta '.$marca]))->assertStatus(503);

        $this->assertEquals($antes, DB::table('respuestas_guardadas')->orderBy('id')->get()->all(), 'La tabla solo tiene lo cargado: nada de lo que preguntaron.');
        $this->assertStringNotContainsString($marca, $this->volcado());
    }

    public function test_criterio_46_la_tabla_no_tiene_columnas_para_personas_ni_para_el_texto_de_una_consulta(): void
    {
        $columnas = array_map(fn ($c) => $c->column_name, DB::select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = 'respuestas_guardadas'"));

        $this->assertNotEmpty($columnas, 'Existe la tabla respuestas_guardadas.');
        foreach (['reglamento_id', 'orden', 'pregunta', 'respuesta', 'articulos', 'modelo', 'generada_en', 'creada_en'] as $columna) {
            $this->assertContains($columna, $columnas, "Falta la columna {$columna} de 4.2.");
        }
        foreach ($columnas as $columna) {
            $this->assertDoesNotMatchRegularExpression('/^(usuario.*|user.*|correo|apodo|pregunta_hmac|clave.*|ip.*|cookie.*|consulta.*)$/i', $columna, "La columna {$columna} podría guardar datos de una persona.");
        }
    }
}
