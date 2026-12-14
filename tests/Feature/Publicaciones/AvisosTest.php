<?php

namespace Tests\Feature\Publicaciones;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 27 a 30 de publicaciones.md (sección 14): visibilidad de los avisos según el estado del torneo (sección 8),
 * topes de lectura y estados vacíos (secciones 4.1 y 10). Reloj congelado en 2026-12-07 12:00 UTC.
 */
class AvisosTest extends CasoDePublicaciones
{
    private const VACIO_AVISOS = 'Este torneo todavía no tiene avisos.';

    // ---- 27 ----

    public function test_criterio_27_un_aviso_de_un_torneo_borrador_no_se_ve_en_ningun_lado_publico_y_al_publicar_el_torneo_aparece(): void
    {
        $admin = $this->entrarAdmin();
        $borrador = $this->torneoPub('borrador', [], 'Torneo En Borrador');
        $this->pubAviso($borrador, ['titulo' => 'Aviso del borrador secreto']);

        $this->anonimo();
        $this->assertNoExiste($this->pagina("/torneos/{$borrador->slug}"));
        foreach (['/noticias', '/calendario', '/torneos', '/'] as $ruta) {
            $this->assertStringNotContainsString('Aviso del borrador secreto', $this->textoDe($ruta), $ruta);
        }

        // Se publica por el panel (reglamento válido y confirmación) y recién entonces el aviso aparece.
        $this->como($admin);
        $this->assertSame(302, $this->guardarReglamento($borrador, self::TEXTO_VALIDO, 0)->getStatusCode(), 'El panel guardó el reglamento');
        $this->assertSame(302, $this->publicar($borrador)->getStatusCode(), 'El panel publicó el torneo');
        $this->assertSame('activo', $this->filaTorneo($borrador)->estado);
        $this->assertStringContainsString('Aviso del borrador secreto', $this->publico("/torneos/{$borrador->slug}"));
    }

    public function test_criterio_27_un_cancelado_que_nunca_se_publico_da_404_y_sus_avisos_no_se_ven(): void
    {
        $this->entrarAdmin();
        $cancelado = $this->torneoPub('cancelado');
        DB::table('torneos')->where('id', $cancelado->id)->update(['publicado_en' => null]);
        $this->pubAviso($cancelado, ['titulo' => 'Aviso del cancelado sin publicar']);

        $this->anonimo();
        $this->assertNoExiste($this->pagina("/torneos/{$cancelado->slug}"));
        foreach (['/noticias', '/calendario', '/torneos'] as $ruta) {
            $this->assertStringNotContainsString('Aviso del cancelado sin publicar', $this->textoDe($ruta), $ruta);
        }
    }

    // ---- 28 ----

    public function test_criterio_28_un_torneo_activo_ya_comenzado_muestra_sus_avisos(): void
    {
        $torneo = $this->torneoPub('activo', ['inicio' => '2026-12-01']);
        $this->pubAviso($torneo, ['titulo' => 'Aviso de un torneo en curso']);

        $texto = $this->publico("/torneos/{$torneo->slug}");

        $this->assertStringContainsString('Avisos del torneo', $texto);
        $this->assertStringContainsString('Aviso de un torneo en curso', $texto);
        $this->assertStringNotContainsString(self::VACIO_AVISOS, $texto);
    }

    public function test_criterio_28_un_cancelado_que_estuvo_publicado_muestra_sus_avisos_con_torneo_cancelado_y_sin_el_motivo(): void
    {
        $torneo = $this->torneoPub('cancelado', ['motivo' => 'MotivoPrivadoMarcadorK9 de la cancelación.']);
        DB::table('torneos')->where('id', $torneo->id)->update(['publicado_en' => $this->ahora()->subDays(10)]);
        $this->pubAviso($torneo, ['titulo' => 'Aviso sobre la cancelación', 'texto' => 'Las devoluciones se explican por correo oficial.']);
        $this->pubAviso($torneo, ['titulo' => 'Aviso oculto del cancelado', 'oculta_en' => '2026-12-06 10:00:00+00']);

        $html = $this->publicoHtml("/torneos/{$torneo->slug}");
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString('Torneo cancelado', $texto);
        $this->assertStringContainsString('Aviso sobre la cancelación', $texto);
        $this->assertStringNotContainsString('Aviso oculto del cancelado', $texto, 'Un aviso oculto no se ve ni en un torneo cancelado');
        $this->assertStringNotContainsString('MotivoPrivadoMarcadorK9', $html, 'El motivo de la cancelación es privado');
    }

    public function test_los_avisos_de_un_torneo_no_aparecen_en_la_ficha_de_otro_ni_los_ocultos_en_la_propia(): void
    {
        $uno = $this->torneoPub();
        $dos = $this->torneoPub();
        $this->pubAviso($uno, ['titulo' => 'Aviso del torneo uno']);
        $this->pubAviso($uno, ['titulo' => 'Aviso oculto del uno', 'oculta_en' => '2026-12-06 10:00:00+00']);
        $this->pubAviso($dos, ['titulo' => 'Aviso del torneo dos']);

        $textoUno = $this->publico("/torneos/{$uno->slug}");
        $textoDos = $this->publico("/torneos/{$dos->slug}");

        $this->assertStringContainsString('Aviso del torneo uno', $textoUno);
        $this->assertStringNotContainsString('Aviso del torneo dos', $textoUno);
        $this->assertStringNotContainsString('Aviso oculto del uno', $textoUno);
        $this->assertStringContainsString('Aviso del torneo dos', $textoDos);
        $this->assertStringNotContainsString('Aviso del torneo uno', $textoDos);
    }

    // ---- 29 ----

    public function test_criterio_29_con_11_avisos_visibles_se_muestran_los_10_mas_nuevos_del_mas_nuevo_al_mas_viejo(): void
    {
        $torneo = $this->torneoPub();
        for ($i = 1; $i <= 11; $i++) {
            $this->pubAviso($torneo, ['titulo' => 'Aviso numerado '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'creado_en' => $this->ahora()->subDays(30 - $i)->format('Y-m-d H:i:sP')]);
        }
        $this->pubAviso($torneo, ['titulo' => 'Aviso numerado oculto 12', 'oculta_en' => '2026-12-06 10:00:00+00']);

        $texto = $this->publico("/torneos/{$torneo->slug}");

        $this->assertSame(10, $this->contar('/Aviso numerado \d{2}\b/u', $texto), 'Hasta 10 avisos, sin contar el oculto');
        $this->assertStringContainsString('Aviso numerado 11', $texto);
        $this->assertStringContainsString('Aviso numerado 02', $texto);
        $this->assertStringNotContainsString('Aviso numerado 01', $texto, 'Falta el más viejo');
        $this->assertAntes($texto, 'Aviso numerado 11', 'Aviso numerado 10');
        $this->assertAntes($texto, 'Aviso numerado 03', 'Aviso numerado 02');
    }

    public function test_criterio_29_con_la_misma_hora_de_creacion_el_aviso_de_mayor_id_va_primero(): void
    {
        $torneo = $this->torneoPub();
        $mismo = $this->ahora()->subDay()->format('Y-m-d H:i:sP');
        $this->pubAviso($torneo, ['titulo' => 'Aviso empate primero', 'creado_en' => $mismo]);
        $this->pubAviso($torneo, ['titulo' => 'Aviso empate segundo', 'creado_en' => $mismo]);

        $texto = $this->publico("/torneos/{$torneo->slug}");

        $this->assertAntes($texto, 'Aviso empate segundo', 'Aviso empate primero', '(id descendente en un empate)');
    }

    // ---- 30 ----

    public function test_criterio_30_noticias_muestra_como_maximo_20_y_con_21_visibles_falta_la_mas_vieja(): void
    {
        for ($i = 1; $i <= 21; $i++) {
            $this->pub(['titulo' => 'Noticia numerada '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'creado_en' => $this->ahora()->subDays(60 - $i)->format('Y-m-d H:i:sP')]);
        }
        $this->pub(['titulo' => 'Noticia numerada oculta 22', 'creado_en' => $this->ahora()->format('Y-m-d H:i:sP'), 'oculta_en' => '2026-12-06 10:00:00+00']);

        $texto = $this->publico('/noticias');

        $this->assertSame(20, $this->contar('/Noticia numerada \d{2}\b/u', $texto), 'Hasta 20 visibles; la oculta no ocupa un lugar');
        $this->assertStringContainsString('Noticia numerada 21', $texto);
        $this->assertStringContainsString('Noticia numerada 02', $texto);
        $this->assertStringNotContainsString('Noticia numerada 01', $texto, 'Falta la más vieja');
        $this->assertAntes($texto, 'Noticia numerada 21', 'Noticia numerada 20');
    }

    public function test_criterio_30_los_estados_vacios_de_noticias_y_de_avisos_y_desaparecen_con_un_elemento(): void
    {
        $torneo = $this->torneoPub();

        $this->assertStringContainsString('Todavía no hay noticias.', $this->publico('/noticias'));
        $this->assertStringContainsString(self::VACIO_AVISOS, $this->publico("/torneos/{$torneo->slug}"));

        $this->pub(['titulo' => 'Ahora sí hay una noticia']);
        $this->pubAviso($torneo, ['titulo' => 'Ahora sí hay un aviso']);
        $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Un evento no es una noticia']);

        $noticias = $this->publico('/noticias');
        $this->assertStringNotContainsString('Todavía no hay noticias.', $noticias);
        $this->assertStringContainsString('Ahora sí hay una noticia', $noticias);
        $this->assertStringNotContainsString('Un evento no es una noticia', $noticias, 'Solo las noticias van en /noticias');
        $this->assertStringNotContainsString('Ahora sí hay un aviso', $noticias);
        $ficha = $this->publico("/torneos/{$torneo->slug}");
        $this->assertStringNotContainsString(self::VACIO_AVISOS, $ficha);
        $this->assertStringContainsString('Ahora sí hay un aviso', $ficha);
    }
}
