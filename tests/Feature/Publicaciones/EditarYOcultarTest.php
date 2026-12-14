<?php

namespace Tests\Feature\Publicaciones;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 15 a 20 de publicaciones.md (sección 14): editar, ocultar y mostrar (RN-PU-03 y RN-PU-04), más la lista del
 * administrador (R-PU-04, sección 10). Reloj congelado en 2026-12-07 12:00 UTC.
 */
class EditarYOcultarTest extends CasoDePublicaciones
{
    /**
     * Siembra una publicación del tipo pedido y devuelve [id, ruta pública donde se ve].
     *
     * @return array{0: int, 1: string}
     */
    private function sembrada(string $tipo, array $cambios = []): array
    {
        if ($tipo === 'evento') {
            return [$this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Título original'] + $cambios), '/calendario'];
        }
        if ($tipo === 'aviso') {
            $torneo = $this->torneoPub();

            return [$this->pubAviso($torneo, ['titulo' => 'Título original'] + $cambios), "/torneos/{$torneo->slug}"];
        }

        return [$this->pub(['titulo' => 'Título original'] + $cambios), '/noticias'];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tipos(): array
    {
        return ['noticia' => ['noticia'], 'evento' => ['evento'], 'aviso' => ['aviso']];
    }

    // ---- 15 ----

    #[DataProvider('tipos')]
    public function test_criterio_15_cambiar_el_titulo_guarda_sube_la_version_de_1_a_2_y_la_pagina_publica_lo_refleja(string $tipo): void
    {
        $this->entrarAdmin();
        [$id, $ruta] = $this->sembrada($tipo);

        $respuesta = $this->editarPub($id, ['titulo' => 'Título nuevo y distinto']);

        $this->assertExitoPub($respuesta, self::M_GUARDADA);
        $this->assertSame(2, (int) $this->pubFila($id)->version);
        $this->assertSame('Título nuevo y distinto', $this->pubFila($id)->titulo);
        $texto = $this->publico($ruta);
        $this->assertStringContainsString('Título nuevo y distinto', $texto);
        $this->assertStringNotContainsString('Título original', $texto);
    }

    public function test_criterio_15_el_tipo_el_torneo_y_los_campos_de_estado_enviados_en_la_edicion_se_ignoran(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPub();
        $otro = $this->torneoPub();
        $id = $this->pubAviso($torneo, ['titulo' => 'Aviso original']);

        $respuesta = $this->editarPub($id, ['titulo' => 'Aviso editado', 'tipo' => 'noticia', 'torneo' => $otro->slug, 'fecha_evento' => '2027-03-05T18:00', 'version' => '9', 'oculta_en' => '2026-01-01 00:00:00', 'creado_por' => '424242', 'id' => '5']);

        $this->assertExitoPub($respuesta, self::M_GUARDADA);
        $f = $this->pubFila($id);
        $this->assertSame('aviso', $f->tipo);
        $this->assertSame((int) $torneo->id, (int) $f->torneo_id);
        $this->assertNull($f->fecha_evento);
        $this->assertNull($f->oculta_en);
        $this->assertSame(2, (int) $f->version, 'Sube 1, no al valor enviado');
        $this->assertNull($f->creado_por);
        $this->assertSame($id, (int) $f->id);
        $this->assertStringContainsString('Aviso editado', $this->publico("/torneos/{$torneo->slug}"));
    }

    public function test_criterio_15_editar_un_evento_interpreta_la_fecha_en_hora_de_argentina_y_el_formulario_la_muestra_igual(): void
    {
        $this->entrarAdmin();
        $id = $this->pubEvento('2027-02-21T01:30:00Z', ['titulo' => 'Evento de noche']);

        $form = $this->pagina200(self::RUTA."/{$id}/editar");
        $this->assertStringContainsString('2027-02-20T22:30', $form, 'El formulario muestra la hora de Argentina');
        $this->assertSame(1, preg_match('/<input\b(?=[^>]*\bname\s*=\s*["\']version_base["\'])[^>]*\bvalue\s*=\s*["\']([^"\']+)["\']/i', $form, $m), 'Falta el campo oculto version_base');
        $this->assertSame('1', $m[1]);

        $this->assertExitoPub($this->editarPub($id, ['fecha_evento' => '2027-02-22T22:30']), self::M_GUARDADA);

        $this->assertSame('2027-02-23T01:30:00Z', $this->pubFechaUtc($id));
        $this->assertSame(2, (int) $this->pubFila($id)->version);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function edicionesInvalidas(): array
    {
        return [
            'título corto' => [['titulo' => 'ab'], 'titulo_invalido', self::M_TITULO],
            'texto corto' => [['texto' => 'corto'], 'texto_invalido', self::M_TEXTO],
            'fecha ausente' => [['fecha_evento' => null], 'fecha_invalida', self::M_FECHA],
            'fecha irreal' => [['fecha_evento' => '2027-02-30T10:00'], 'fecha_invalida', self::M_FECHA],
            'datos personales' => [['texto' => 'Escribime a persona@ejemplo.test por favor'], 'publicacion_con_datos_personales', self::M_DATOS],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('edicionesInvalidas')]
    public function test_criterio_15_una_edicion_invalida_da_su_error_y_no_cambia_nada(array $cambios, string $codigo, string $mensaje): void
    {
        $this->entrarAdmin();
        $id = $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Evento a editar']);
        $antes = $this->fotoPub();

        $this->assertErrorCon($this->editarPub($id, $cambios), $codigo, $mensaje);

        $this->assertSame($antes, $this->fotoPub());
    }

    /**
     * Valor del campo fecha_evento del formulario de una página (null si no hay campo).
     */
    private function valorDeFechaEvento(string $html): ?string
    {
        if (preg_match_all('/<input\b[^>]*>/i', $html, $etiquetas) === 0) {
            return null;
        }
        foreach ($etiquetas[0] as $etiqueta) {
            if (preg_match('/\bname\s*=\s*["\']fecha_evento["\']/i', $etiqueta) === 1) {
                return preg_match('/\bvalue\s*=\s*["\']([^"\']*)["\']/i', $etiqueta, $m) === 1 ? html_entity_decode($m[1]) : '';
            }
        }

        return null;
    }

    public function test_criterio_15_al_rechazar_la_edicion_de_un_evento_por_titulo_corto_el_formulario_conserva_fecha_evento_y_sigue_mostrando_el_tipo(): void
    {
        $this->entrarAdmin();
        $id = $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Evento a editar']);
        $antes = $this->fotoPub();

        $pagina = $this->assertErrorCon($this->editarPub($id, ['titulo' => 'a', 'fecha_evento' => '2027-04-01T10:15']), 'titulo_invalido', self::M_TITULO);

        $html = (string) $pagina->getContent();
        $this->assertSame('2027-04-01T10:15', $this->valorDeFechaEvento($html), 'El campo fecha_evento conserva lo escrito, no la fecha guardada (2027-03-05T18:00)');
        $this->assertMatchesRegularExpression('/\bEvento\b/u', $this->textoVisible($html), 'El formulario sigue mostrando el tipo');
        $this->assertSame($antes, $this->fotoPub(), 'No se guardó nada');
    }

    public function test_criterio_17_al_rechazar_la_edicion_de_un_evento_con_409_por_version_vieja_el_formulario_conserva_fecha_evento_y_sigue_mostrando_el_tipo(): void
    {
        $this->entrarAdmin();
        $id = $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Evento a editar']);
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Cambio de la primera pestaña', 'version_base' => '1']), self::M_GUARDADA);
        $antes = $this->fotoPub();

        $respuesta = $this->editarPub($id, ['titulo' => 'Cambio de la segunda pestaña', 'fecha_evento' => '2027-04-01T10:15', 'version_base' => '1']);

        $this->assertConflictoCon($respuesta, 'publicacion_desactualizada', self::M_DESACTUALIZADA);
        $html = (string) $respuesta->getContent();
        $this->assertSame('2027-04-01T10:15', $this->valorDeFechaEvento($html), 'El campo fecha_evento conserva lo escrito');
        $this->assertMatchesRegularExpression('/\bEvento\b/u', $this->textoVisible($html), 'El formulario sigue mostrando el tipo');
        $this->assertSame($antes, $this->fotoPub(), 'Nada se escribe');
    }

    // ---- 16 ----

    public function test_criterio_16_reenviar_el_mismo_contenido_dice_no_hay_cambios_y_no_sube_la_version_aunque_version_base_sea_viejo(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia');
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Título editado una vez']), self::M_GUARDADA);
        $this->assertSame(2, (int) $this->pubFila($id)->version);
        $antes = $this->fotoPub();

        // El doble clic: mismo contenido, version_base viejo (1) y también el vigente (2).
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Título editado una vez', 'version_base' => '1']), self::M_SIN_CAMBIOS);
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Título editado una vez', 'version_base' => '2']), self::M_SIN_CAMBIOS);
        $this->assertExitoPub($this->editarPub($id, ['titulo' => '  Título editado una vez  ', 'version_base' => '2']), self::M_SIN_CAMBIOS);

        $this->assertSame(2, (int) $this->pubFila($id)->version, 'La versión no sube');
        $this->assertSame($antes, $this->fotoPub(), 'Nada se reescribe');
    }

    // ---- 17 ----

    public function test_criterio_17_con_version_base_viejo_y_contenido_distinto_da_409_publicacion_desactualizada_y_no_cambia_nada(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia', ['version' => 3]);
        // Dos pestañas abren la versión 3; la primera guarda (versión 4).
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Cambio de la primera pestaña', 'version_base' => '3']), self::M_GUARDADA);
        $this->assertSame(4, (int) $this->pubFila($id)->version);
        $antes = $this->fotoPub();

        $respuesta = $this->editarPub($id, ['titulo' => 'Cambio de la segunda pestaña', 'version_base' => '3']);

        $this->assertConflictoCon($respuesta, 'publicacion_desactualizada', self::M_DESACTUALIZADA);
        $this->assertSame($antes, $this->fotoPub(), 'Nada se escribe');
        $this->assertSame('Cambio de la primera pestaña', $this->pubFila($id)->titulo);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function versionesInvalidas(): array
    {
        return ['ausente' => [null], 'x' => ['x'], 'vacía' => [''], 'cero' => ['0'], 'negativa' => ['-1']];
    }

    #[DataProvider('versionesInvalidas')]
    public function test_criterio_17_version_base_ausente_o_invalido_da_version_invalida_y_se_mira_antes_que_el_contenido(?string $version): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia');
        $antes = $this->fotoPub();

        $this->assertErrorCon($this->editarPub($id, ['titulo' => 'Título nuevo', 'version_base' => $version]), 'version_invalida', self::M_CLAVE);
        $this->assertErrorCon($this->editarPub($id, ['titulo' => 'ab', 'version_base' => $version]), 'version_invalida', self::M_CLAVE);

        $this->assertSame($antes, $this->fotoPub());
    }

    // ---- 18 ----

    #[DataProvider('tipos')]
    public function test_criterio_18_una_publicacion_oculta_desaparece_de_la_pagina_publica_y_el_administrador_la_sigue_viendo_como_oculta(string $tipo): void
    {
        $this->entrarAdmin();
        [$id, $ruta] = $this->sembrada($tipo);
        $this->assertStringContainsString('Título original', $this->publico($ruta), 'Control: visible antes de ocultar');
        $this->como($this->admin());

        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);

        $this->assertStringNotContainsString('Título original', $this->publico($ruta));
        $this->assertNotNull($this->pubFila($id)->oculta_en);
        $this->como($this->admin());
        $lista = $this->textoDe(self::RUTA);
        $this->assertStringContainsString('Título original', $lista, 'El administrador la sigue viendo');
        $this->assertMatchesRegularExpression('/\bOculta\b/u', $lista, 'Etiqueta "Oculta" (no solo el botón "Ocultar")');
    }

    public function test_criterio_18_una_noticia_oculta_no_aparece_en_noticias_ni_en_calendario_ni_en_ninguna_ficha(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPub();
        $id = $this->pub(['titulo' => 'Noticia a esconder']);
        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);

        foreach (['/noticias', '/calendario', "/torneos/{$torneo->slug}", '/torneos', '/'] as $ruta) {
            $this->assertStringNotContainsString('Noticia a esconder', $this->publico($ruta), $ruta);
        }
    }

    // ---- 19 ----

    public function test_criterio_19_ocultar_dos_veces_dice_ya_estaba_oculta_y_no_cambia_oculta_en(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia');
        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);
        $primera = $this->pubOcultaEn($id);
        $this->assertNotNull($primera);

        $this->travelTo($this->ahora()->addMinutes(5));
        $this->assertExitoPub($this->ocultarPub($id), self::M_YA_OCULTA);

        $this->assertSame($primera, $this->pubOcultaEn($id), 'oculta_en no se reescribe');
    }

    public function test_criterio_19_mostrar_una_oculta_la_deja_visible_y_mostrar_una_visible_dice_ya_estaba_visible(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia');
        $this->assertExitoPub($this->mostrarPub($id), self::M_YA_VISIBLE);
        $this->assertNull($this->pubFila($id)->oculta_en);
        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);

        $this->assertExitoPub($this->mostrarPub($id), self::M_VISIBLE);

        $this->assertNull($this->pubFila($id)->oculta_en);
        $this->assertStringContainsString('Título original', $this->publico('/noticias'));
        $this->como($this->admin());
        $this->assertExitoPub($this->mostrarPub($id), self::M_YA_VISIBLE);
    }

    // ---- 20 ----

    public function test_criterio_20_ocultar_y_mostrar_no_cambian_la_version_y_no_provocan_desactualizada(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia', ['version' => 3]);

        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);
        $this->assertSame(3, (int) $this->pubFila($id)->version);
        $this->assertExitoPub($this->mostrarPub($id), self::M_VISIBLE);
        $this->assertSame(3, (int) $this->pubFila($id)->version);

        // Una pestaña abierta antes de ocultar y mostrar sigue pudiendo guardar con version_base 3.
        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Editada tras ocultar y mostrar', 'version_base' => '3']), self::M_GUARDADA);
        $this->assertSame(4, (int) $this->pubFila($id)->version);
    }

    public function test_criterio_20_editar_una_publicacion_oculta_la_deja_oculta_y_no_la_publica(): void
    {
        $this->entrarAdmin();
        [$id] = $this->sembrada('noticia');
        $this->assertExitoPub($this->ocultarPub($id), self::M_OCULTA);
        $oculta = $this->pubOcultaEn($id);

        $this->assertExitoPub($this->editarPub($id, ['titulo' => 'Editada y todavía oculta']), self::M_GUARDADA);

        $this->assertSame($oculta, $this->pubOcultaEn($id), 'Sigue oculta, con la misma marca');
        $this->assertSame(2, (int) $this->pubFila($id)->version);
        $this->assertStringNotContainsString('Editada y todavía oculta', $this->publico('/noticias'));
    }

    // ---- Lista del administrador (R-PU-04, sección 10) ----

    public function test_lista_vacia_muestra_su_texto_y_el_boton_crear_publicacion(): void
    {
        $this->entrarAdmin();

        $texto = $this->textoDe(self::RUTA);

        $this->assertStringContainsString('Todavía no hay publicaciones.', $texto);
        $this->assertStringContainsString('Crear publicación', $texto);
        $this->pub(['titulo' => 'Ya hay una']);
        $this->assertStringNotContainsString('Todavía no hay publicaciones.', $this->textoDe(self::RUTA), 'Control: con una publicación el texto vacío desaparece');
    }

    public function test_lista_muestra_todas_de_la_mas_nueva_a_la_mas_vieja_con_tipo_torneo_o_fecha_y_estado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPub('activo', [], 'Torneo De La Lista');
        $this->pub(['titulo' => 'Lista noticia vieja', 'creado_en' => '2026-12-01 10:00:00+00']);
        $this->pubEvento('2027-02-21T01:30:00Z', ['titulo' => 'Lista evento medio', 'creado_en' => '2026-12-03 10:00:00+00']);
        $this->pubAviso($torneo, ['titulo' => 'Lista aviso oculto', 'creado_en' => '2026-12-05 10:00:00+00', 'oculta_en' => '2026-12-06 10:00:00+00']);

        $texto = $this->textoDe(self::RUTA);

        $this->assertAntes($texto, 'Lista aviso oculto', 'Lista evento medio');
        $this->assertAntes($texto, 'Lista evento medio', 'Lista noticia vieja');
        $this->assertStringContainsString('Torneo De La Lista', $texto, 'El aviso muestra su torneo');
        $this->assertStringContainsString('20/02/2027 22:30', $texto, 'El evento muestra su fecha en hora de Argentina');
        $this->assertMatchesRegularExpression('/\bVisible\b/u', $texto);
        $this->assertMatchesRegularExpression('/\bOculta\b/u', $texto, 'Etiqueta "Oculta" (no solo el botón "Ocultar")');
        $this->assertStringContainsString('Editar', $texto);
        $this->assertStringContainsString('Ocultar', $texto);
        $this->assertStringContainsString('Mostrar', $texto, 'La oculta ofrece Mostrar');
        $this->assertSame(1, DB::table('publicaciones')->whereNotNull('oculta_en')->count());
    }
}
