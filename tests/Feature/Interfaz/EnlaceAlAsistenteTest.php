<?php

namespace Tests\Feature\Interfaz;

use Tests\Feature\Asistente\CasoDeAsistente;

/**
 * Enlace "Preguntale al asistente" en la ficha del torneo (versión vigente).
 * Datos ficticios; no se llama a ningún servicio externo.
 */
class EnlaceAlAsistenteTest extends CasoDeAsistente
{
    private const PATRON_ENLACE = '#<a\b[^>]*\bhref=(["\'])\#asistente-titulo\1[^>]*>\s*Preguntale al asistente\s*</a>#u';

    protected function setUp(): void
    {
        parent::setUp();
        $this->sembrarEjemplos();
    }

    private function htmlDeLaFicha(?\App\Models\User $usuario = null): string
    {
        $respuesta = $this->verPagina('/torneos/'.self::LIGA, $usuario);
        $respuesta->assertOk();

        return (string) $respuesta->getContent();
    }

    public function test_la_ficha_vigente_tiene_el_enlace_con_el_texto_y_el_href_exactos_sin_sesion(): void
    {
        $html = $this->htmlDeLaFicha();

        $this->assertSame(1, preg_match_all(self::PATRON_ENLACE, $html), 'Un solo enlace "Preguntale al asistente" con href="#asistente-titulo"');
    }

    public function test_la_ficha_vigente_tiene_el_enlace_con_sesion_iniciada(): void
    {
        $html = $this->htmlDeLaFicha($this->jugadorConsentido());

        $this->assertSame(1, preg_match_all(self::PATRON_ENLACE, $html), 'El enlace también aparece con sesión');
    }

    public function test_el_destino_del_enlace_existe_como_id_asistente_titulo_en_la_misma_pagina(): void
    {
        foreach ([null, $this->jugadorConsentido()] as $usuario) {
            $html = $this->htmlDeLaFicha($usuario);

            $this->assertSame(1, preg_match_all('/\bid=["\']asistente-titulo["\']/', $html), 'Un único elemento con id="asistente-titulo"');
        }
    }

    public function test_el_enlace_aparece_antes_del_primer_articulo_del_reglamento(): void
    {
        foreach ([null, $this->jugadorConsentido()] as $usuario) {
            $html = $this->htmlDeLaFicha($usuario);

            $this->assertSame(1, preg_match(self::PATRON_ENLACE, $html, $enlace, PREG_OFFSET_CAPTURE));
            $this->assertSame(1, preg_match('/\bid=["\']articulo-1["\']/', $html, $articulo, PREG_OFFSET_CAPTURE), 'Existe el artículo 1');
            $this->assertLessThan($articulo[0][1], $enlace[0][1], 'El enlace va antes del primer artículo');
        }
    }

    public function test_la_version_anterior_del_reglamento_no_muestra_el_enlace_al_asistente(): void
    {
        foreach ([null, $this->jugadorConsentido()] as $usuario) {
            $respuesta = $this->verPagina('/torneos/'.self::LIGA.'/reglamento/1', $usuario);

            $respuesta->assertOk();
            $html = (string) $respuesta->getContent();
            $this->assertStringNotContainsString('Preguntale al asistente', $html);
            $this->assertStringNotContainsString('#asistente-titulo', $html);
            $this->assertStringNotContainsString('id="asistente-titulo"', $html);
        }
    }
}
