<?php

namespace Tests\Feature\Asistente;

/**
 * Criterios 54, 55, 56, 57 y 58 de docs/contratos/reglamentos-y-asistente.md (sección 5: lo que ve la persona).
 * Esta parte NO ejecuta JavaScript: comprueba lo que el servidor entrega (estados de la caja, selector, aviso, clave
 * incrustada) y, con revisiones de texto sobre el código del navegador, las reglas que se pueden verificar sin
 * navegador. El comportamiento real (doble clic, corte a los 30 s, reemplazo de la clave, recuadros de citas)
 * necesita un navegador: queda sin cubrir y se informa.
 */
class InterfazTest extends CasoDeAsistente
{
    private const AVISO = 'Respuesta generada por IA. Puede equivocarse: verificá con los artículos';

    private function pagina(?\App\Models\User $usuario, string $slug = self::COPA): string
    {
        $respuesta = $this->verPagina('/torneos/'.$slug, $usuario);
        $respuesta->assertOk();

        return (string) $respuesta->getContent();
    }

    /**
     * El código del navegador que entrega la página: los scripts incrustados y los archivos propios que enlaza.
     */
    private function codigoDelNavegador(string $html): string
    {
        $codigo = '';
        if (preg_match_all('#<script\b([^>]*)>(.*?)</script>#is', $html, $scripts, PREG_SET_ORDER) > 0) {
            foreach ($scripts as $s) {
                $codigo .= "\n".$s[2];
                if (preg_match('#src=["\']([^"\']+)["\']#i', $s[1], $m) === 1) {
                    $ruta = parse_url(html_entity_decode($m[1]), PHP_URL_PATH);
                    if (is_string($ruta) && $ruta !== '' && is_file(public_path($ruta))) {
                        $codigo .= "\n".file_get_contents(public_path($ruta));
                    }
                }
            }
        }

        return $codigo;
    }

    private function sinCodigoDelNavegador(): never
    {
        $this->markTestSkipped('No se encontró código JavaScript propio en la página ni en archivos públicos enlazados (puede ser un archivo compilado con otro nombre o sin compilar): las revisiones de texto del criterio 55/56/58 no se pudieron hacer. Falta el nombre público del archivo.');
    }

    // ---- Decisión 15/12: torneo cancelado ----

    public function test_decision_15_12_la_ficha_de_un_torneo_cancelado_no_muestra_la_caja_del_asistente_y_dice_que_no_esta_disponible(): void
    {
        $usuario = $this->jugadorConsentido();
        $cancelado = \App\Models\Torneo::factory()->create(['slug' => 'torneo-cancelado-ficha']);
        \App\Models\Reglamento::factory()->create(['torneo_id' => $cancelado->id, 'version' => 1, 'vigente' => true]);
        \Illuminate\Support\Facades\DB::table('torneos')->where('id', $cancelado->id)->update(['estado' => 'cancelado', 'publicado_en' => now()->subDay(), 'cancelado_en' => now(), 'cancelado_motivo' => 'Cancelado por la organización (ficticio).']);

        $html = $this->pagina($usuario, 'torneo-cancelado-ficha');

        $this->assertDoesNotMatchRegularExpression('#<(textarea|input)\b[^>]*maxlength=["\']500["\']#i', $html, 'Sin campo de pregunta en un torneo cancelado');
        $this->assertStringContainsString('no está disponible', $this->textoVisible($html));
    }

    public function test_decision_15_12_control_la_ficha_de_un_torneo_activo_publicado_con_reglamento_muestra_la_caja_del_asistente(): void
    {
        $usuario = $this->jugadorConsentido();
        $activo = \App\Models\Torneo::factory()->create(['slug' => 'torneo-activo-ficha']);
        \App\Models\Reglamento::factory()->create(['torneo_id' => $activo->id, 'version' => 1, 'vigente' => true]);
        \Illuminate\Support\Facades\DB::table('torneos')->where('id', $activo->id)->update(['estado' => 'activo']);

        $html = $this->pagina($usuario, 'torneo-activo-ficha');

        $this->assertMatchesRegularExpression('#<(textarea|input)\b[^>]*maxlength=["\']500["\']#i', $html, 'La caja aparece en un torneo activo');
    }

    // ---- Criterio 54 ----

    public function test_criterio_54_sin_sesion_la_caja_dice_que_hay_que_ingresar_con_enlace_a_ingreso_y_no_ofrece_el_formulario(): void
    {
        $html = $this->pagina(null);

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Ingresá para preguntarle al asistente', $texto);
        $this->assertMatchesRegularExpression('#<a\b[^>]*href=["\'][^"\']*/ingreso["\']#i', $html);
        $this->assertDoesNotMatchRegularExpression('#maxlength=["\']500["\']#i', $html, 'Sin sesión no hay campo de pregunta');
        $this->assertStringNotContainsString('Modo (solo administrador)', $texto);
        $this->assertStringNotContainsString('Te quedan', $texto);
    }

    public function test_criterio_54_con_sesion_y_sin_consentimiento_la_caja_muestra_el_aviso_y_el_enlace_al_consentimiento_sin_formulario(): void
    {
        $html = $this->pagina($this->jugador());

        $texto = $this->textoVisible($html);
        $this->assertStringContainsString('Para preguntarle al asistente primero tenés que leer y aceptar cómo se envía tu pregunta.', $texto);
        $this->assertMatchesRegularExpression('#<a\b[^>]*href=["\'][^"\']*/asistente/consentimiento(\?[^"\']*)?["\']#i', $html);
        $this->assertDoesNotMatchRegularExpression('#maxlength=["\']500["\']#i', $html, 'Sin consentimiento no hay campo de pregunta');
        $this->assertStringNotContainsString('Ingresá para preguntarle al asistente', $texto);
    }

    public function test_criterio_54_con_sesion_y_consentimiento_la_caja_tiene_el_campo_de_500_caracteres_el_boton_y_el_aviso_de_que_se_necesita_javascript(): void
    {
        $html = $this->pagina($this->jugadorConsentido());

        $texto = $this->textoVisible($html);
        $this->assertMatchesRegularExpression('#<(textarea|input)\b[^>]*maxlength=["\']500["\']#i', $html, 'Campo de pregunta de hasta 500 caracteres');
        $this->assertMatchesRegularExpression('#<button\b[^>]*>\s*Preguntar\s*</button>#iu', $html);
        $this->assertMatchesRegularExpression('#<noscript\b[^>]*>.*?JavaScript.*?</noscript>#is', $html, 'Sin JavaScript no hay formulario del asistente: la página lo avisa');
        $this->assertStringNotContainsString('Modo (solo administrador)', $texto, 'El selector es solo del administrador');
        $this->assertStringNotContainsString('Ingresá para preguntarle al asistente', $texto);
        $this->assertStringNotContainsString('Para preguntarle al asistente primero tenés', $texto);
    }

    public function test_criterio_54_la_cuenta_administrador_ve_el_selector_de_modo_con_las_cuatro_opciones(): void
    {
        $html = $this->pagina($this->administradorConsentido());

        $this->assertStringContainsString('Modo (solo administrador)', $this->textoVisible($html));
        $this->assertMatchesRegularExpression('#<select\b.*?</select>#is', $html);
        preg_match('#<select\b.*?</select>#is', $html, $select);
        preg_match_all('#<option\b[^>]*>(.*?)</option>#is', $select[0], $opciones);
        $this->assertSame(['Predeterminado', 'A', 'B', 'C'], array_map(fn ($o) => trim(html_entity_decode(strip_tags($o))), $opciones[1]));
        $this->assertMatchesRegularExpression('#<option\b[^>]*value=["\']["\']#i', $select[0], 'Predeterminado tiene valor vacío: no envía el campo modo');
    }

    public function test_criterio_54_el_administrador_sin_consentimiento_no_ve_el_selector_hasta_aceptar(): void
    {
        $html = $this->pagina($this->administrador());

        $this->assertStringNotContainsString('Modo (solo administrador)', $this->textoVisible($html));
        $this->assertStringContainsString('Para preguntarle al asistente primero tenés', $this->textoVisible($html));
    }

    // ---- Datos que el servidor entrega al navegador (criterios 55 y 58, parte del servidor) ----

    public function test_criterio_58_la_pagina_trae_el_token_csrf_en_un_meta_y_una_clave_uuid_v4_nueva_en_cada_carga(): void
    {
        $usuario = $this->jugadorConsentido();

        $primera = $this->pagina($usuario);
        $segunda = $this->pagina($usuario);

        $this->assertMatchesRegularExpression('#(data-csrf=["\'][^"\']{10,}["\']|<meta\b[^>]*name=["\']csrf-token["\'][^>]*content=["\'][^"\']{10,}["\'])#i', $primera, 'La página entrega el token CSRF al JavaScript (atributo data-csrf o meta)');
        $uuids = [];
        foreach ([$primera, $segunda] as $html) {
            preg_match_all('/\b[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\b/i', $html, $m);
            $this->assertNotEmpty($m[0], 'La clave de idempotencia nace en el servidor: un UUID v4 incrustado en la página');
            $uuids[] = $m[0][0];
        }
        $this->assertNotSame($uuids[0], $uuids[1], 'Cada carga de la página trae una clave nueva');
    }

    public function test_criterio_58_la_clave_incrustada_sirve_para_consultar_y_una_segunda_pagina_trae_otra(): void
    {
        $usuario = $this->jugadorConsentido();
        $html = $this->pagina($usuario);
        preg_match('/\b[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\b/i', $html, $m);
        $this->assertNotEmpty($m, 'Hay un UUID v4 en la página');

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $m[0]]));

        $respuesta->assertOk();
    }

    // ---- Criterio 57 ----

    public function test_criterio_57_el_aviso_de_respuesta_generada_por_ia_esta_en_la_caja_o_en_el_codigo_que_muestra_la_respuesta(): void
    {
        $html = $this->pagina($this->jugadorConsentido());

        $conjunto = $this->textoVisible($html)."\n".$html."\n".$this->codigoDelNavegador($html);

        $this->assertStringContainsString(self::AVISO, html_entity_decode($conjunto));
    }

    // ---- Criterios 55, 56 y 58: revisiones de texto del código del navegador ----

    public function test_criterios_55_56_58_el_codigo_del_navegador_usa_textcontent_nunca_innerhtml_y_no_interpreta_markdown(): void
    {
        $codigo = $this->codigoDelNavegador($this->pagina($this->administradorConsentido()));
        if (trim($codigo) === '') {
            $this->sinCodigoDelNavegador();
        }

        $this->assertStringContainsString('textContent', $codigo, 'Los textos se muestran con textContent');
        foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'marked(', 'markdown'] as $prohibido) {
            $this->assertStringNotContainsStringIgnoringCase($prohibido, $codigo, "El código del navegador no puede usar {$prohibido}");
        }
    }

    public function test_criterios_55_58_el_codigo_del_navegador_desactiva_el_boton_muestra_consultando_corta_a_los_30_s_y_maneja_la_clave_siguiente(): void
    {
        $codigo = $this->codigoDelNavegador($this->pagina($this->jugadorConsentido()));
        if (trim($codigo) === '') {
            $this->sinCodigoDelNavegador();
        }

        $this->assertMatchesRegularExpression('/disabled/', $codigo, 'El botón se desactiva mientras espera');
        $this->assertStringContainsString('Consultando…', $codigo);
        $this->assertMatchesRegularExpression('/30000|30_000|30\s*\*\s*1000/', $codigo, 'Corta la espera a los 30 s');
        $this->assertStringContainsString('No llegó la respuesta. Si volvés a preguntar con el mismo texto, se te muestra el resultado de la consulta anterior si ya terminó.', $codigo);
        $this->assertStringContainsString('clave_siguiente', $codigo);
        $this->assertStringContainsString('clave_idempotencia', $codigo);
        $this->assertMatchesRegularExpression('/X-CSRF-TOKEN/i', $codigo);
        $this->assertStringContainsString('#articulo-', $codigo, 'El recuadro de cada cita enlaza al artículo de la página');
    }
}
