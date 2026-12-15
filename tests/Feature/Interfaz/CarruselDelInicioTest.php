<?php

namespace Tests\Feature\Interfaz;

use App\Models\Torneo;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\CasoDeAmistades;

/**
 * Carrusel de "Torneos destacados" del inicio (/): solo lo que manda el servidor, sin JavaScript.
 * Visibilidad según docs/contratos/panel-administrador.md (D-115): el inicio y /torneos excluyen los borradores;
 * un torneo cancelado solo es público si tiene publicado_en.
 * Verificación manual (no se prueba acá): el desplazamiento, los botones al activar JavaScript y la animación.
 */
class CarruselDelInicioTest extends CasoDeAmistades
{
    private function dom(string $html): DOMDocument
    {
        $documento = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        return $documento;
    }

    private function normal(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $texto)));
    }

    private function carrusel(string $html): DOMElement
    {
        $nodos = (new DOMXPath($this->dom($html)))->query('//*[@data-carrusel]');
        $this->assertNotFalse($nodos);
        $this->assertGreaterThanOrEqual(1, $nodos->length, 'El inicio debe traer la sección con data-carrusel');
        $this->assertSame(1, $nodos->length, 'Debe haber un solo carrusel en el inicio');
        $nodo = $nodos->item(0);
        $this->assertInstanceOf(DOMElement::class, $nodo);

        return $nodo;
    }

    /**
     * @return list<DOMElement>
     */
    private function buscar(DOMElement $ambito, string $xpath): array
    {
        $dom = $ambito->ownerDocument;
        $this->assertNotNull($dom);
        $lista = [];
        $nodos = (new DOMXPath($dom))->query($xpath, $ambito);
        $this->assertNotFalse($nodos);
        foreach ($nodos as $nodo) {
            if ($nodo instanceof DOMElement) {
                $lista[] = $nodo;
            }
        }

        return $lista;
    }

    /**
     * Las diapositivas: elementos con aria-label "k de N".
     *
     * @return list<DOMElement>
     */
    private function diapositivas(DOMElement $carrusel): array
    {
        return array_values(array_filter(
            $this->buscar($carrusel, './/*[@aria-label]'),
            fn (DOMElement $e) => preg_match('/^\d+ de \d+$/', $this->normal($e->getAttribute('aria-label'))) === 1,
        ));
    }

    /**
     * Slugs de /torneos/{slug} enlazados dentro de un elemento.
     *
     * @return list<string>
     */
    private function slugsEnlazados(DOMElement $ambito): array
    {
        $slugs = [];
        foreach ($this->buscar($ambito, './/a[@href]') as $enlace) {
            $ruta = (string) parse_url($enlace->getAttribute('href'), PHP_URL_PATH);
            if (preg_match('#^/torneos/([a-z0-9-]+)/?$#', $ruta, $m) === 1) {
                $slugs[] = $m[1];
            }
        }

        return $slugs;
    }

    private function nombreUnico(string $prefijo): string
    {
        return $prefijo.' '.bin2hex(random_bytes(3));
    }

    private function inicio(): string
    {
        $this->anonimo();

        return (string) $this->pagina('/')->assertOk()->getContent();
    }

    public function test_carrusel_con_torneos_publicados_hay_seccion_titulo_y_una_diapositiva_por_torneo_con_su_enlace(): void
    {
        $nombres = [$this->nombreUnico('Copa Alba'), $this->nombreUnico('Copa Brisa'), $this->nombreUnico('Copa Cumbre')];
        $torneos = array_map(fn ($n) => Torneo::factory()->create(['nombre' => $n]), $nombres);

        $carrusel = $this->carrusel($this->inicio());

        $titulos = array_filter(
            $this->buscar($carrusel, './/*[self::h1 or self::h2 or self::h3 or self::h4]'),
            fn (DOMElement $e) => $this->normal($e->textContent) === 'Torneos destacados',
        );
        $this->assertNotEmpty($titulos, 'El carrusel lleva el título «Torneos destacados»');

        $diapositivas = $this->diapositivas($carrusel);
        $total = count($diapositivas);
        $this->assertGreaterThanOrEqual(3, $total);
        foreach ($diapositivas as $indice => $diapositiva) {
            $this->assertSame(($indice + 1).' de '.$total, $this->normal($diapositiva->getAttribute('aria-label')), 'aria-label "k de N", en orden y con el mismo N');
            $this->assertCount(1, array_unique($this->slugsEnlazados($diapositiva)), 'Cada diapositiva enlaza a un solo torneo');
        }
        foreach ($torneos as $i => $torneo) {
            $conEnlace = array_filter($diapositivas, fn (DOMElement $d) => in_array($torneo->slug, $this->slugsEnlazados($d), true));
            $this->assertCount(1, $conEnlace, 'Una (y solo una) diapositiva enlaza a /torneos/'.$torneo->slug);
            $this->assertStringContainsString($nombres[$i], $this->normal(array_values($conEnlace)[0]->textContent));
        }
    }

    public function test_carrusel_sin_javascript_los_controles_estan_ocultos_y_la_pista_se_alcanza_con_teclado(): void
    {
        Torneo::factory()->count(2)->create();

        $carrusel = $this->carrusel($this->inicio());

        $controles = $this->buscar($carrusel, './/*[@data-controles]');
        $this->assertCount(1, $controles, 'Un contenedor data-controles');
        $this->assertTrue($controles[0]->hasAttribute('hidden'), 'Sin JavaScript, el contenedor de controles está oculto (hidden)');
        $nombres = [];
        foreach ($this->buscar($controles[0], './/button') as $boton) {
            $nombres[] = $this->normal($boton->getAttribute('aria-label') ?: $boton->textContent);
        }
        $this->assertContains('Torneo anterior', $nombres);
        $this->assertContains('Torneo siguiente', $nombres);
        // Los botones no existen fuera del contenedor oculto.
        foreach ($this->buscar($carrusel, './/button') as $boton) {
            $dentro = false;
            for ($p = $boton->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
                if ($p->hasAttribute('data-controles')) {
                    $dentro = true;
                    break;
                }
            }
            $this->assertTrue($dentro, 'Todo botón del carrusel está dentro de data-controles');
        }

        $pistas = $this->buscar($carrusel, './/*[@data-pista]');
        $this->assertCount(1, $pistas, 'Una lista data-pista');
        $this->assertContains($pistas[0]->tagName, ['ul', 'ol'], 'La pista es una lista');
        $this->assertSame('0', $pistas[0]->getAttribute('tabindex'), 'La pista se enfoca con el teclado (tabindex="0")');
        $this->assertNotSame('', $this->normal($pistas[0]->getAttribute('aria-label')), 'La pista tiene aria-label');
        foreach ($this->diapositivas($carrusel) as $diapositiva) {
            $dentro = false;
            for ($p = $diapositiva->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
                if ($p->hasAttribute('data-pista')) {
                    $dentro = true;
                    break;
                }
            }
            $this->assertTrue($dentro, 'Las diapositivas están dentro de la pista');
        }
    }

    public function test_carrusel_escapa_el_nombre_del_torneo(): void
    {
        $nombre = 'Copa <u>Marca</u> & "Cita" '.bin2hex(random_bytes(3));
        Torneo::factory()->create(['nombre' => $nombre]);

        $html = $this->inicio();

        $this->assertStringNotContainsString('<u>Marca</u>', $html, 'El nombre se escapa: no entra HTML del torneo');
        $this->assertStringContainsString($nombre, $this->normal($this->carrusel($html)->textContent));
    }

    public function test_inicio_no_muestra_un_torneo_en_borrador_ni_uno_cancelado_que_nunca_se_publico(): void
    {
        $visible = Torneo::factory()->create(['nombre' => $this->nombreUnico('Copa Visible')]);
        $borrador = Torneo::factory()->borrador()->create(['nombre' => $this->nombreUnico('Copa Borrador')]);
        $nuncaPublicado = Torneo::factory()->borrador()->create(['nombre' => $this->nombreUnico('Copa Cancelada Oculta')]);
        DB::table('torneos')->where('id', $nuncaPublicado->id)->update([
            'estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => 'Cancelado antes de publicarse (ficticio).',
        ]);

        $html = $this->inicio();
        $slugs = $this->slugsEnlazados($this->carrusel($html));

        $this->assertContains($visible->slug, $slugs);
        foreach ([$borrador, $nuncaPublicado] as $oculto) {
            $this->assertNotContains($oculto->slug, $slugs, 'No está en el carrusel');
            $this->assertStringNotContainsString($oculto->nombre, $html, 'Su nombre no aparece en el inicio');
            $this->assertStringNotContainsString('/torneos/'.$oculto->slug, $html, 'Ningún enlace del inicio lo apunta');
        }
    }

    public function test_carrusel_del_inicio_no_muestra_un_torneo_cancelado_aunque_haya_estado_publicado_y_si_el_activo_publicado(): void
    {
        $activo = Torneo::factory()->create(['nombre' => $this->nombreUnico('Copa Activa Destacada')]);
        $cancelado = Torneo::factory()->cancelado()->create(['nombre' => $this->nombreUnico('Copa Cancelada Destacada')]);
        $this->assertNotNull($cancelado->publicado_en, 'Premisa de la prueba: el cancelado estuvo publicado');

        $html = $this->inicio();
        $carrusel = $this->carrusel($html);
        $slugs = $this->slugsEnlazados($carrusel);

        $this->assertContains($activo->slug, $slugs, 'El torneo activo publicado sí aparece en el carrusel del inicio');
        $this->assertNotContains($cancelado->slug, $slugs, 'Un cancelado publicado no está en el carrusel del inicio (sección 11.2, punto 1)');
        $this->assertStringNotContainsString($cancelado->nombre, $this->normal($carrusel->textContent), 'Su nombre no aparece en el carrusel');
        $this->assertStringNotContainsString('/torneos/'.$cancelado->slug, $html, 'Ningún enlace del inicio lo apunta');
    }

    public function test_lista_publica_oculta_borradores_y_muestra_un_cancelado_publicado_con_la_marca(): void
    {
        $borrador = Torneo::factory()->borrador()->create(['nombre' => $this->nombreUnico('Copa Borrador')]);
        $cancelado = Torneo::factory()->cancelado()->create(['nombre' => $this->nombreUnico('Copa Cancelada Publica')]);

        $this->anonimo();
        $html = (string) $this->pagina('/torneos')->assertOk()->getContent();

        $this->assertStringNotContainsString($borrador->nombre, $html);
        $this->assertStringContainsString($cancelado->nombre, $html, 'Un cancelado que estuvo publicado sigue en la lista (RN-PA-06)');
        $tarjeta = $this->tarjetaDelTorneo($html, $cancelado);
        $this->assertMatchesRegularExpression('/\bCancelado\b/u', $this->normal($tarjeta->textContent), 'La tarjeta del torneo cancelado lleva la marca "Cancelado"');
    }

    /**
     * El elemento de la lista (li) que tiene el enlace a /torneos/{slug}: la tarjeta del torneo.
     */
    private function tarjetaDelTorneo(string $html, Torneo $torneo): DOMElement
    {
        foreach ((new DOMXPath($this->dom($html)))->query('//li[.//a[@href]]') ?: [] as $tarjeta) {
            foreach ($tarjeta instanceof DOMElement ? $tarjeta->getElementsByTagName('a') : [] as $enlace) {
                if (parse_url($enlace->getAttribute('href'), PHP_URL_PATH) === '/torneos/'.$torneo->slug) {
                    return $tarjeta;
                }
            }
        }

        $this->fail("Debe haber una tarjeta para «{$torneo->nombre}» con su enlace");
    }
}
