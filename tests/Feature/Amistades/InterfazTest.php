<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Testing\TestResponse;

/**
 * Criterios 126 a 148 y 158 a 162 de amistades-e-inscripcion.md (mejoras de interfaz del 8/12, sección 18).
 *
 * Solo se comprueba lo que se ve en el HTML que manda el servidor (se lee como DOM, no con texto suelto):
 * nombres accesibles, íconos, paneles de confirmación, desplegable cerrado, mensajes fuera del desplegable.
 * Verificación manual (navegador, no se prueba acá): animación del panel y prefers-reduced-motion, Escape, foco que vuelve
 * al ícono, tooltip con ratón/Tab/toque, 44 px de área táctil, 320 px sin desplazamiento, lector de pantalla,
 * botón de contraseña creado por JavaScript (126, 129 a 131), pedidos a otro dominio en la red, composer.json y package.json.
 */
class InterfazTest extends CasoDeAmistades
{
    /**
     * Textos explicativos que se quitaron de los paneles (8/12): no pueden volver.
     */
    private const TEXTOS_QUITADOS = ['Dejarán de ser amigos', 'Podrán volver a enviarse', 'siguen en él', 'No se entera', 'No podrá enviarte'];

    // ---- Lectura del HTML ----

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

    /**
     * @return list<DOMElement>
     */
    private function todos(DOMNode $ambito, string $etiqueta = '*'): array
    {
        $lista = [];
        foreach ($ambito->getElementsByTagName($etiqueta) as $nodo) {
            $lista[] = $nodo;
        }

        return $lista;
    }

    /**
     * Texto que oye un lector de pantalla: lo que no está aria-hidden (los SVG y las explicaciones quedan afuera).
     */
    private function textoAccesible(DOMNode $nodo): string
    {
        $texto = '';
        foreach ($nodo->childNodes as $hijo) {
            if ($hijo instanceof DOMElement) {
                if ($hijo->getAttribute('aria-hidden') === 'true' || in_array($hijo->tagName, ['svg', 'script', 'style'], true)) {
                    continue;
                }
                $texto .= $this->textoAccesible($hijo);
            } else {
                $texto .= (string) $hijo->nodeValue;
            }
        }

        return $texto;
    }

    /**
     * Nombre accesible: aria-label o, si no hay, el texto real (nunca title).
     */
    private function nombre(DOMElement $elemento): string
    {
        $etiqueta = $this->normal($elemento->getAttribute('aria-label'));
        if ($etiqueta !== '') {
            return $etiqueta;
        }

        return $this->normal($this->textoAccesible($elemento));
    }

    /**
     * @param  list<string>  $etiquetas
     * @return list<DOMElement>
     */
    private function conNombre(DOMNode $ambito, string $nombre, array $etiquetas = ['summary', 'button', 'a']): array
    {
        $lista = [];
        foreach ($etiquetas as $etiqueta) {
            foreach ($this->todos($ambito, $etiqueta) as $elemento) {
                if ($this->nombre($elemento) === $nombre) {
                    $lista[] = $elemento;
                }
            }
        }

        return $lista;
    }

    private function hayTexto(DOMNode $ambito, string $texto): bool
    {
        foreach ($this->todos($ambito) as $elemento) {
            if ($this->normal($elemento->textContent) === $texto && $elemento->tagName !== 'summary') {
                return true;
            }
        }

        return false;
    }

    private function ancestro(DOMNode $nodo, string $etiqueta): ?DOMElement
    {
        $actual = $nodo->parentNode;
        while ($actual !== null) {
            if ($actual instanceof DOMElement && $actual->tagName === $etiqueta) {
                return $actual;
            }
            $actual = $actual->parentNode;
        }

        return null;
    }

    private function resumenDe(DOMElement $details): ?DOMElement
    {
        foreach ($details->childNodes as $hijo) {
            if ($hijo instanceof DOMElement && $hijo->tagName === 'summary') {
                return $hijo;
            }
        }

        return null;
    }

    /**
     * El desplegable "Mis amigos (N)" (details cuyo summary empieza con ese texto).
     */
    private function desplegableDeAmigos(DOMDocument $d): ?DOMElement
    {
        foreach ($this->todos($d, 'details') as $details) {
            $resumen = $this->resumenDe($details);
            if ($resumen !== null && str_starts_with($this->nombre($resumen), 'Mis amigos (')) {
                return $details;
            }
        }

        return null;
    }

    private function encabezado(DOMDocument $d, string $prefijo): ?DOMElement
    {
        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'legend'] as $etiqueta) {
            foreach ($this->todos($d, $etiqueta) as $titulo) {
                if (str_starts_with($this->normal($titulo->textContent), $prefijo)) {
                    return $titulo;
                }
            }
        }

        return null;
    }

    /**
     * El panel (details) de un ícono con ese nombre accesible. Falla si no hay exactamente uno.
     */
    private function panelDe(DOMDocument $d, string $nombreDelIcono): DOMElement
    {
        $resumenes = $this->conNombre($d, $nombreDelIcono, ['summary']);
        $this->assertCount(1, $resumenes, "Debe haber un único ícono (summary) con el nombre accesible «{$nombreDelIcono}»");
        $panel = $resumenes[0]->parentNode;
        $this->assertInstanceOf(DOMElement::class, $panel);
        $this->assertSame('details', $panel->tagName, "«{$nombreDelIcono}» debe ser el summary de su propio details (RI-12)");

        return $panel;
    }

    /**
     * Comprueba un panel de confirmación completo (RI-12 a RI-16, RI-31) y devuelve su formulario.
     * Panel: título «¿...?», botón visible «Sí» (nombre «Sí, ...») y «No» (summary) que lo cierra. Sin los textos largos viejos.
     */
    private function afirmarPanel(DOMDocument $d, string $nombreDelIcono, string $titulo, string $boton, string $rutaDelFormulario): DOMElement
    {
        $panel = $this->panelDe($d, $nombreDelIcono);

        $this->assertFalse($panel->hasAttribute('open'), "El panel «{$nombreDelIcono}» debe estar cerrado al cargar");
        $this->assertTrue($this->hayTexto($panel, $titulo), "Falta el título «{$titulo}»");
        $textoDelPanel = $this->normal($panel->textContent);
        foreach (self::TEXTOS_QUITADOS as $viejo) {
            $this->assertStringNotContainsString($viejo, $textoDelPanel, "El panel «{$titulo}» ya no lleva el texto explicativo «{$viejo}»");
        }

        $botones = $this->conNombre($panel, $boton, ['button']);
        $this->assertCount(1, $botones, "Falta el botón «{$boton}»");
        $this->assertSame('Sí', $this->normal($botones[0]->textContent), "El botón «{$boton}» se ve como «Sí»");
        $formulario = $this->ancestro($botones[0], 'form');
        $this->assertNotNull($formulario, 'El botón de confirmar está dentro de un formulario');
        $this->assertSame('post', strtolower($formulario->getAttribute('method')));
        $this->assertMatchesRegularExpression($rutaDelFormulario, (string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH));
        $this->assertTrue($this->tieneToken($formulario), 'El formulario del panel lleva _token');
        $this->assertCount(1, $this->todos($panel, 'form'), 'El panel tiene un solo formulario');

        $this->afirmarCancelar($panel, $nombreDelIcono);

        return $formulario;
    }

    /**
     * Dos controles «No» por panel, sin X:
     * (a) sin JavaScript: el <span class="texto-no"> dentro del summary del ícono (el summary cierra el panel;
     *     el CSS le pone el nombre «No, cancelar», así que no lleva aria-label ni el span lo dice como texto accesible);
     * (b) con JavaScript: un <button type="button"> dentro del panel, nombre «No, cancelar», texto visible «No».
     */
    private function afirmarCancelar(DOMElement $panel, string $que): void
    {
        $propio = $this->resumenDe($panel);
        $this->assertNotNull($propio, "El panel de «{$que}» tiene su summary");

        $spansNo = [];
        foreach ($this->todos($propio, 'span') as $span) {
            if (str_contains($span->getAttribute('class'), 'texto-no') && $this->normal($span->textContent) === 'No') {
                $spansNo[] = $span;
            }
        }
        $this->assertCount(1, $spansNo, "El summary de «{$que}» lleva el «No» sin JavaScript (span.texto-no)");
        $this->assertSame('true', $spansNo[0]->getAttribute('aria-hidden'), 'El «No» del summary es aria-hidden: el nombre «No, cancelar» lo pone el CSS');
        $this->assertSame('', $this->normal($propio->getAttribute('aria-label')), 'El summary no lleva aria-label');

        $botonesCancelar = [];
        foreach ($this->todos($panel, 'button') as $boton) {
            if ($this->nombre($boton) === 'No, cancelar') {
                $botonesCancelar[] = $boton;
            }
        }
        $this->assertCount(1, $botonesCancelar, "El panel de «{$que}» tiene un botón «No, cancelar» (con JavaScript)");
        $this->assertSame('No', $this->normal($botonesCancelar[0]->textContent), 'El botón «No, cancelar» se ve como «No»');
        $this->assertStringContainsString('No', $this->nombre($botonesCancelar[0]), 'El nombre accesible del botón contiene el texto visible «No» (WCAG 2.5.3)');
        $this->assertSame('button', strtolower($botonesCancelar[0]->getAttribute('type')), 'El «No» no es un submit (RI-16)');

        foreach (['button', 'a', 'summary'] as $etiqueta) {
            foreach ($this->todos($panel, $etiqueta) as $control) {
                $this->assertNotContains($this->nombre($control), ['Cerrar', '×', 'X', '✕', '✖'], "El panel de «{$que}» no tiene X");
            }
        }
        $this->assertStringNotContainsString('×', $this->normal($panel->textContent));
    }

    private function tieneToken(DOMElement $formulario): bool
    {
        foreach ($this->todos($formulario, 'input') as $campo) {
            if ($campo->getAttribute('name') === '_token' && $campo->getAttribute('value') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Manda el formulario tal como está en la página (campos y token reales).
     */
    private function enviarFormulario(DOMElement $formulario): TestResponse
    {
        $datos = [];
        foreach ($this->todos($formulario, 'input') as $campo) {
            $tipo = strtolower($campo->getAttribute('type'));
            if ($campo->getAttribute('name') !== '' && ! in_array($tipo, ['submit', 'button', 'image', 'checkbox', 'radio'], true)) {
                $datos[$campo->getAttribute('name')] = $campo->getAttribute('value');
            }
        }

        return $this->pedir('POST', (string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH), $datos);
    }

    private function idDeAccion(DOMElement $formulario): int
    {
        $this->assertSame(1, preg_match('#/(\d+)/(?:eliminar|bloquear)$#', (string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH), $m));

        return (int) $m[1];
    }

    // ---- Escenarios ----

    /**
     * A tiene un amigo, una solicitud recibida, una enviada y una persona bloqueada. Queda con la sesión de A.
     *
     * @return array{a: User, amigo: User, idAmistad: int, remitente: User, idSolicitud: int, destino: User, bloqueado: User}
     */
    private function escenario(): array
    {
        $a = $this->persona('Alfa Ficticia');
        $amigo = $this->persona('Jugador Ficticio');
        $remitente = $this->persona('Remitente Ficticio');
        $destino = $this->persona('Destino Ficticio');
        $bloqueado = $this->persona('Bloqueado Ficticio');
        $idAmistad = $this->amistad($a, $amigo);
        $idSolicitud = $this->amistad($remitente, $a, 'pendiente');
        $this->amistad($a, $destino, 'pendiente');
        $this->bloqueo($a, $bloqueado);
        $this->como($a);

        return ['a' => $a, 'amigo' => $amigo, 'idAmistad' => $idAmistad, 'remitente' => $remitente, 'idSolicitud' => $idSolicitud, 'destino' => $destino, 'bloqueado' => $bloqueado];
    }

    private function verAmigos(): DOMDocument
    {
        $respuesta = $this->pagina('/amigos');
        $respuesta->assertOk();

        return $this->dom((string) $respuesta->getContent());
    }

    // ---- Mejora 1: íconos con explicación (126 a 133) ----

    public function test_criterio_127_ri05_sin_javascript_los_campos_de_contrasena_son_comunes_y_no_hay_boton_de_mostrar(): void
    {
        foreach (['/ingreso' => 1, '/registro' => 2] as $ruta => $campos) {
            $html = (string) $this->pagina($ruta)->assertOk()->getContent();
            $d = $this->dom($html);

            $contrasenas = 0;
            foreach ($this->todos($d, 'input') as $campo) {
                if (strtolower($campo->getAttribute('type')) === 'password') {
                    $contrasenas++;
                }
            }
            $this->assertSame($campos, $contrasenas, "{$ruta}: campos de contraseña comunes en el HTML del servidor");
            foreach (['Mostrar contraseña', 'Ocultar contraseña', 'Mostrar la repetición de la contraseña'] as $nombre) {
                $this->assertSame([], $this->conNombre($d, $nombre), "{$ruta}: el botón «{$nombre}» lo crea JavaScript, no viene en el HTML");
            }
            $this->assertStringContainsString('<form', $html);
        }
    }

    public function test_criterio_126_ri11_el_html_no_usa_aria_pressed_en_ingreso_ni_registro(): void
    {
        foreach (['/ingreso', '/registro'] as $ruta) {
            $html = (string) $this->pagina($ruta)->assertOk()->getContent();

            $this->assertStringNotContainsString('aria-pressed', $html, "{$ruta}: el estado se informa solo con el cambio de nombre (RI-11)");
        }
    }

    public function test_criterio_128_cada_amigo_tiene_dos_controles_con_icono_y_nombre_y_no_hay_botones_de_solo_texto(): void
    {
        $e = $this->escenario();
        $otro = $this->persona('Otro Amigo Ficticio');
        $this->amistad($e['a'], $otro);
        $d = $this->verAmigos();

        foreach (['Jugador Ficticio', 'Otro Amigo Ficticio'] as $apodo) {
            foreach (["Eliminar a {$apodo} de tus amigos", "Bloquear a {$apodo}"] as $nombre) {
                $controles = $this->conNombre($d, $nombre, ['summary']);
                $this->assertCount(1, $controles, "Debe haber un control «{$nombre}»");
                $this->assertGreaterThanOrEqual(1, count($this->todos($controles[0], 'svg')), "«{$nombre}» lleva un ícono SVG");
            }
        }
        foreach (['Eliminar amistad', 'Bloquear'] as $viejo) {
            $this->assertSame([], $this->conNombre($d, $viejo), "No debe haber un control de solo texto «{$viejo}»");
        }
    }

    public function test_criterio_129_ri08_ri10_cada_icono_tiene_su_explicacion_visible_y_oculta_para_el_lector(): void
    {
        $this->escenario();
        $d = $this->verAmigos();

        $explicaciones = [];
        foreach ($this->todos($d) as $elemento) {
            if ($elemento->getAttribute('aria-hidden') === 'true' && $elemento->tagName !== 'svg') {
                $explicaciones[] = $this->normal($elemento->textContent);
            }
        }
        foreach (['Eliminar amigo', 'Bloquear amigo', 'Bloquear', 'Enviar solicitud'] as $texto) {
            $this->assertContains($texto, $explicaciones, "Falta la explicación «{$texto}» como elemento aria-hidden (RI-08, RI-10)");
        }
        // El lector no repite el nombre: si la explicación no fuera aria-hidden, el nombre sería «Eliminar a ... Eliminar amigo» y no coincidiría.
        $this->assertCount(1, $this->conNombre($d, 'Eliminar a Jugador Ficticio de tus amigos', ['summary']));
        $this->assertCount(1, $this->conNombre($d, 'Bloquear a Jugador Ficticio', ['summary']));
        $this->assertCount(1, $this->conNombre($d, 'Bloquear a Remitente Ficticio', ['summary']));
        $this->assertCount(1, $this->conNombre($d, 'Enviar solicitud', ['button']));
    }

    public function test_criterio_132_ri02_todo_svg_es_decorativo_y_no_enfocable_y_el_nombre_es_texto_real(): void
    {
        $this->escenario();
        $paginas = ['/amigos' => (string) $this->pagina('/amigos')->assertOk()->getContent()];
        $htmlDeAmigos = $paginas['/amigos'];
        $this->anonimo();
        foreach (['/', '/ingreso', '/registro'] as $ruta) {
            $paginas[$ruta] = (string) $this->pagina($ruta)->assertOk()->getContent();
        }

        $total = 0;
        foreach ($paginas as $ruta => $html) {
            foreach ($this->todos($this->dom($html), 'svg') as $svg) {
                $total++;
                $this->assertSame('true', $svg->getAttribute('aria-hidden'), "{$ruta}: todo svg lleva aria-hidden=\"true\" (RI-02)");
                $this->assertNotContains($svg->getAttribute('tabindex'), ['0', '1'], "{$ruta}: un svg no es enfocable");
            }
        }
        $this->assertGreaterThan(0, $total, 'Hay íconos SVG dentro de la página (RI-01)');

        $resumenes = $this->todos($this->dom($htmlDeAmigos), 'summary');
        $this->assertNotEmpty($resumenes);
        foreach ($resumenes as $resumen) {
            $this->assertNotSame('', $this->nombre($resumen), 'Todo summary tiene nombre de texto real, no solo title');
        }
    }

    public function test_criterio_133_ri01_las_paginas_con_iconos_no_cargan_nada_de_otro_dominio(): void
    {
        $this->escenario();
        $paginas = ['/amigos' => (string) $this->pagina('/amigos')->assertOk()->getContent()];
        $this->anonimo();
        foreach (['/', '/ingreso', '/registro'] as $ruta) {
            $paginas[$ruta] = (string) $this->pagina($ruta)->assertOk()->getContent();
        }

        foreach ($paginas as $ruta => $html) {
            $d = $this->dom($html);
            foreach ([['link', 'href'], ['script', 'src'], ['img', 'src'], ['source', 'src'], ['iframe', 'src'], ['object', 'data'], ['embed', 'src']] as [$etiqueta, $atributo]) {
                foreach ($this->todos($d, $etiqueta) as $elemento) {
                    $valor = trim($elemento->getAttribute($atributo));
                    if (preg_match('#^(?:https?:)?//([^/:?\#]+)#i', $valor, $m) === 1) {
                        $propios = array_map('strtolower', array_filter([
                            parse_url((string) config('app.url'), PHP_URL_HOST),
                            parse_url((string) url('/'), PHP_URL_HOST),
                            'localhost',
                        ]));
                        $this->assertContains(strtolower($m[1]), $propios, "{$ruta}: <{$etiqueta}> carga un recurso de otro dominio: {$valor}");
                    }
                }
            }
            $this->assertDoesNotMatchRegularExpression('#@import|url\(\s*[\'"]?(?:https?:)?//#i', $html, "{$ruta}: ningún CSS en la página pide recursos externos");
        }
    }

    // ---- Mejora 2: confirmación (134 a 141) ----

    public function test_criterio_134_ri14_el_icono_de_eliminar_abre_un_panel_cerrado_con_titulo_texto_y_boton_y_get_no_cambia_nada(): void
    {
        $e = $this->escenario();
        $antes = $this->fotoDeLasTablas();

        $d = $this->verAmigos();
        $formulario = $this->afirmarPanel(
            $d,
            'Eliminar a Jugador Ficticio de tus amigos',
            '¿Eliminar a Jugador Ficticio?',
            'Sí, eliminar a Jugador Ficticio',
            '#^/amigos/\d+/eliminar$#'
        );

        $this->assertSame($e['idAmistad'], $this->idDeAccion($formulario));
        $this->assertSame($antes, $this->fotoDeLasTablas(), 'Abrir la página no envía ni cambia nada');
        $this->assertNotNull($this->filaAmistad($e['a'], $e['amigo']));
    }

    public function test_criterio_135_ri14_confirmar_eliminar_con_el_formulario_del_panel_da_302_amistad_eliminada(): void
    {
        $e = $this->escenario();
        $d = $this->verAmigos();
        $formulario = $this->afirmarPanel($d, 'Eliminar a Jugador Ficticio de tus amigos', '¿Eliminar a Jugador Ficticio?', 'Sí, eliminar a Jugador Ficticio', '#^/amigos/\d+/eliminar$#');

        $this->assertExito($this->enviarFormulario($formulario), '/amigos', Mensajes::ELIMINADA);

        $this->assertNull($this->filaAmistad($e['a'], $e['amigo']), 'La amistad se borró');
        $this->assertSame(1, $this->cantidadBloqueos(), 'Eliminar no bloquea a nadie');
    }

    public function test_criterio_135_ri15_confirmar_bloquear_a_un_amigo_da_302_usuario_bloqueado_y_aparece_en_personas_bloqueadas(): void
    {
        $e = $this->escenario();
        $d = $this->verAmigos();
        $formulario = $this->afirmarPanel($d, 'Bloquear a Jugador Ficticio', '¿Bloquear a Jugador Ficticio?', 'Sí, bloquear a Jugador Ficticio', '#^/amigos/\d+/bloquear$#');
        $this->assertSame($e['idAmistad'], $this->idDeAccion($formulario));

        $pagina = $this->assertExito($this->enviarFormulario($formulario), '/amigos', Mensajes::BLOQUEADO);

        $dNueva = $this->dom((string) $pagina->getContent());
        $titulo = $this->encabezado($dNueva, 'Personas bloqueadas');
        $this->assertNotNull($titulo, 'Existe «Personas bloqueadas»');
        $this->assertNull($this->filaAmistad($e['a'], $e['amigo']));
        $this->assertSame(2, $this->cantidadBloqueos());
        $this->assertStringContainsString('Jugador Ficticio', $this->textoVisible($this->textoDeSeccion($dNueva, 'Personas bloqueadas')));
    }

    /**
     * HTML del tramo que va desde un encabezado hasta el siguiente de su mismo nivel.
     */
    private function textoDeSeccion(DOMDocument $d, string $prefijo): string
    {
        $titulo = $this->encabezado($d, $prefijo);
        $this->assertNotNull($titulo, "Falta la sección «{$prefijo}»");
        $html = '';
        $nodo = $titulo->nextSibling;
        while ($nodo !== null && ! ($nodo instanceof DOMElement && $nodo->tagName === $titulo->tagName)) {
            $html .= $d->saveHTML($nodo);
            $nodo = $nodo->nextSibling;
        }
        if (trim(strip_tags($html)) === '' && $titulo->parentNode instanceof DOMElement) {
            $html = (string) $d->saveHTML($titulo->parentNode);
        }

        return $html;
    }

    public function test_criterio_136_ri16_los_tres_paneles_tienen_un_no_summary_sin_x_y_cerrar_no_cambia_nada(): void
    {
        $this->escenario();
        $antes = $this->fotoDeLasTablas();
        $d = $this->verAmigos();

        $this->afirmarPanel($d, 'Eliminar a Jugador Ficticio de tus amigos', '¿Eliminar a Jugador Ficticio?', 'Sí, eliminar a Jugador Ficticio', '#^/amigos/\d+/eliminar$#');
        $this->afirmarPanel($d, 'Bloquear a Jugador Ficticio', '¿Bloquear a Jugador Ficticio?', 'Sí, bloquear a Jugador Ficticio', '#^/amigos/\d+/bloquear$#');
        $this->afirmarPanel($d, 'Bloquear a Remitente Ficticio', '¿Bloquear a Remitente Ficticio?', 'Sí, bloquear a Remitente Ficticio', '#^/amigos/solicitudes/\d+/bloquear$#');

        // Cerrar un panel es abrir otra vez la misma página: ninguna escritura.
        $this->verAmigos();
        $this->assertSame($antes, $this->fotoDeLasTablas());
    }

    public function test_criterio_137_ri04_ri13_el_html_no_trae_onclick_ni_confirm_y_los_formularios_de_eliminar_y_bloquear_solo_estan_dentro_de_un_panel(): void
    {
        $this->escenario();
        $html = (string) $this->pagina('/amigos')->assertOk()->getContent();
        $d = $this->dom($html);

        $this->assertDoesNotMatchRegularExpression('/onclick|confirm\s*\(/i', $html);
        foreach ($this->todos($d) as $elemento) {
            foreach ($elemento->attributes ?? [] as $atributo) {
                $this->assertStringStartsNotWith('on', strtolower($atributo->nodeName), "<{$elemento->tagName}> tiene el atributo {$atributo->nodeName}");
            }
        }

        $peligrosos = 0;
        foreach ($this->todos($d, 'form') as $formulario) {
            $ruta = (string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH);
            if (preg_match('#^/amigos/(?:solicitudes/)?\d+/(?:eliminar|bloquear)$#', $ruta) !== 1) {
                continue;
            }
            $peligrosos++;
            $panel = $this->ancestro($formulario, 'details');
            $this->assertNotNull($panel, "El formulario {$ruta} está fuera de un panel de confirmación");
            $resumen = $this->resumenDe($panel);
            $this->assertNotNull($resumen);
            $this->assertMatchesRegularExpression('/^(?:Eliminar|Bloquear) a /u', $this->nombre($resumen), "{$ruta}: su panel es el de un ícono de eliminar o bloquear");
            $this->assertFalse($panel->hasAttribute('open'), 'El panel no viene abierto');
        }
        $this->assertSame(3, $peligrosos, 'Eliminar y bloquear al amigo, y bloquear la solicitud recibida');
    }

    public function test_criterio_138_ri04_los_apodos_con_html_comillas_y_ampersand_salen_escapados_en_titulo_nombre_y_boton(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $guion = $this->persona('<script>alert(1)</script>');
        $comillas = $this->persona('Beto\'s & "Co"');
        $atributo = $this->persona('Ana" onfocus="x');
        $this->amistad($a, $guion);
        $this->amistad($comillas, $a);
        $this->amistad($atributo, $a, 'pendiente');
        $this->como($a);

        $html = (string) $this->pagina('/amigos')->assertOk()->getContent();
        $d = $this->dom($html);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        foreach ($this->todos($d, 'script') as $script) {
            $this->assertStringNotContainsString('alert(1)', $script->textContent, 'No se ejecuta nada del apodo');
        }
        foreach ($this->todos($d) as $elemento) {
            foreach ($elemento->attributes ?? [] as $a2) {
                $this->assertStringStartsNotWith('on', strtolower($a2->nodeName), "Un apodo rompió un atributo: {$a2->nodeName}");
            }
        }
        foreach (['<script>alert(1)</script>', 'Beto\'s & "Co"'] as $apodo) {
            $this->afirmarPanel($d, "Eliminar a {$apodo} de tus amigos", "¿Eliminar a {$apodo}?", "Sí, eliminar a {$apodo}", '#^/amigos/\d+/eliminar$#');
            $this->afirmarPanel($d, "Bloquear a {$apodo}", "¿Bloquear a {$apodo}?", "Sí, bloquear a {$apodo}", '#^/amigos/\d+/bloquear$#');
        }
        $this->afirmarPanel($d, 'Bloquear a Ana" onfocus="x', '¿Bloquear a Ana" onfocus="x?', 'Sí, bloquear a Ana" onfocus="x', '#^/amigos/solicitudes/\d+/bloquear$#');
    }

    public function test_criterio_139_ri17_el_panel_de_cada_fila_nombra_solo_a_esa_persona_y_confirmar_uno_no_toca_al_otro(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $b1 = $this->persona('Primero Ficticio');
        $b2 = $this->persona('Segundo Ficticio');
        $id1 = $this->amistad($a, $b1);
        $id2 = $this->amistad($a, $b2);
        $this->como($a);
        $d = $this->verAmigos();

        foreach ([['Primero Ficticio', 'Segundo Ficticio', $id1], ['Segundo Ficticio', 'Primero Ficticio', $id2]] as [$propio, $ajeno, $id]) {
            $formulario = $this->afirmarPanel($d, "Eliminar a {$propio} de tus amigos", "¿Eliminar a {$propio}?", "Sí, eliminar a {$propio}", '#^/amigos/\d+/eliminar$#');
            $this->assertSame($id, $this->idDeAccion($formulario), "El formulario de {$propio} apunta a su amistad");
            $this->assertStringNotContainsString($ajeno, $this->normal($this->panelDe($d, "Eliminar a {$propio} de tus amigos")->textContent));
            $formularioBloquear = $this->afirmarPanel($d, "Bloquear a {$propio}", "¿Bloquear a {$propio}?", "Sí, bloquear a {$propio}", '#^/amigos/\d+/bloquear$#');
            $this->assertSame($id, $this->idDeAccion($formularioBloquear));
            $this->assertStringNotContainsString($ajeno, $this->normal($this->panelDe($d, "Bloquear a {$propio}")->textContent));
        }

        $formulario = $this->afirmarPanel($d, 'Eliminar a Primero Ficticio de tus amigos', '¿Eliminar a Primero Ficticio?', 'Sí, eliminar a Primero Ficticio', '#^/amigos/\d+/eliminar$#');
        $this->assertExito($this->enviarFormulario($formulario), '/amigos', Mensajes::ELIMINADA);
        $this->assertNull($this->filaAmistad($a, $b1));
        $this->assertNotNull($this->filaAmistad($a, $b2), 'La amistad con el otro sigue');
    }

    public function test_criterio_140_ri18_doble_envio_no_da_500_no_duplica_y_un_tercero_o_sin_token_siguen_igual(): void
    {
        $e = $this->escenario();
        $d = $this->verAmigos();
        $formulario = $this->afirmarPanel($d, 'Eliminar a Jugador Ficticio de tus amigos', '¿Eliminar a Jugador Ficticio?', 'Sí, eliminar a Jugador Ficticio', '#^/amigos/\d+/eliminar$#');

        $primero = $this->enviarFormulario($formulario);
        $segundo = $this->enviarFormulario($formulario);

        $this->assertSame(302, $primero->getStatusCode());
        $this->assertNotSame(500, $segundo->getStatusCode(), 'El segundo envío (doble clic) no da 500');
        $this->assertContains($segundo->getStatusCode(), [302, 404, 409]);
        $this->assertNull($this->filaAmistad($e['a'], $e['amigo']));
        $this->assertSame(1, $this->cantidadBloqueos(), 'No se creó nada más');

        // Un tercero: 404; sin _token: 419.
        $otraAmistad = $this->amistad($this->persona('Pareja Uno'), $this->persona('Pareja Dos'));
        $this->assertNoExiste($this->accion("/amigos/{$otraAmistad}/eliminar"));
        $this->assertSame(419, $this->sinToken("/amigos/{$e['idSolicitud']}/bloquear")->getStatusCode());
    }

    // ---- Mejora 3: lista desplegable (142 a 148) ----

    public function test_criterio_142_ri19_ri20_el_formulario_de_envio_esta_visible_y_mis_amigos_n_es_un_details_cerrado(): void
    {
        $e = $this->escenario();
        $this->amistad($e['a'], $this->persona('Otro Amigo Ficticio'));
        $d = $this->verAmigos();

        $envio = null;
        foreach ($this->todos($d, 'form') as $formulario) {
            if ((string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH) === '/amigos/solicitudes') {
                $envio = $formulario;
            }
        }
        $this->assertNotNull($envio, 'Existe el formulario de envío de solicitudes');
        $this->assertNull($this->ancestro($envio, 'details'), 'El formulario está visible sin abrir nada');
        $campos = array_map(fn (DOMElement $campo) => $campo->getAttribute('name'), $this->todos($envio, 'input'));
        $this->assertContains('apodo', $campos);
        $this->assertContains('codigo', $campos);

        $amigos = $this->desplegableDeAmigos($d);
        $this->assertNotNull($amigos, 'Existe el desplegable «Mis amigos (N)»');
        $this->assertFalse($amigos->hasAttribute('open'), 'Cerrado por defecto (RI-20)');
        $resumen = $this->resumenDe($amigos);
        $this->assertNotNull($resumen);
        $this->assertSame('Mis amigos (2)', $this->nombre($resumen));
    }

    public function test_criterio_143_144_ri22_las_filas_de_amigos_viajan_dentro_del_desplegable_en_el_mismo_html(): void
    {
        $this->escenario();
        $d = $this->verAmigos();

        $amigos = $this->desplegableDeAmigos($d);
        $this->assertNotNull($amigos);
        $this->assertStringContainsString('Jugador Ficticio', $this->normal($amigos->textContent), 'La fila del amigo está en el HTML de la respuesta, aunque esté cerrado');
        $this->assertCount(1, $this->conNombre($amigos, 'Eliminar a Jugador Ficticio de tus amigos', ['summary']));
        $this->assertCount(1, $this->conNombre($amigos, 'Bloquear a Jugador Ficticio', ['summary']));
        $this->assertStringNotContainsString('Remitente Ficticio', $this->normal($amigos->textContent), 'Las solicitudes no van dentro del desplegable de amigos');
        $this->assertStringNotContainsString('Bloqueado Ficticio', $this->normal($amigos->textContent));
    }

    public function test_criterio_145_ri21_con_cero_amigos_el_desplegable_existe_cerrado_y_dice_que_no_hay(): void
    {
        $a = $this->persona('Alfa Ficticia');
        $this->como($a);
        $d = $this->verAmigos();

        $amigos = $this->desplegableDeAmigos($d);
        $this->assertNotNull($amigos, 'El desplegable existe aunque no haya amigos');
        $this->assertFalse($amigos->hasAttribute('open'));
        $resumen = $this->resumenDe($amigos);
        $this->assertNotNull($resumen);
        $this->assertSame('Mis amigos (0)', $this->nombre($resumen));
        $this->assertStringContainsString('Todavía no tenés amigos agregados.', $this->normal($amigos->textContent));
    }

    public function test_criterio_146_ri19_ri23_solicitudes_y_bloqueados_siguen_visibles_con_contador_y_en_el_orden_del_contrato(): void
    {
        $this->escenario();
        $html = (string) $this->pagina('/amigos')->assertOk()->getContent();
        $d = $this->dom($html);

        foreach (['Solicitudes recibidas', 'Solicitudes enviadas', 'Personas bloqueadas'] as $seccion) {
            $titulo = $this->encabezado($d, $seccion);
            $this->assertNotNull($titulo, "Falta la sección «{$seccion}»");
            $this->assertNull($this->ancestro($titulo, 'details'), "«{$seccion}» está visible sin abrir ningún desplegable");
            $this->assertMatchesRegularExpression('/\b1\b/', $this->normal($titulo->textContent), "«{$seccion}» muestra su contador");
        }

        // Orden: formulario, recibidas, enviadas, Mis amigos, bloqueadas.
        // Orden en el documento de los encabezados de sección (no del texto suelto, que también aparece en los paneles).
        $envio = null;
        foreach ($this->todos($d, 'form') as $formulario) {
            if ((string) parse_url($formulario->getAttribute('action'), PHP_URL_PATH) === '/amigos/solicitudes') {
                $envio = $formulario;
            }
        }
        $elementos = [
            'envío' => $envio,
            'recibidas' => $this->encabezado($d, 'Solicitudes recibidas'),
            'enviadas' => $this->encabezado($d, 'Solicitudes enviadas'),
            'amigos' => $this->desplegableDeAmigos($d),
            'bloqueadas' => $this->encabezado($d, 'Personas bloqueadas'),
        ];
        $enOrden = $this->todos($d);
        $posiciones = [];
        foreach ($elementos as $que => $elemento) {
            $this->assertNotNull($elemento, "No se encontró {$que}");
            $posicion = array_search($elemento, $enOrden, true);
            $this->assertNotFalse($posicion, "No se pudo ubicar {$que}");
            $posiciones[$que] = $posicion;
        }
        $this->assertSame(array_keys($posiciones), array_keys($this->ordenado($posiciones)), 'Orden de /amigos (RI-19)');

        // Botones que no cambian.
        $this->assertNotEmpty($this->conNombre($d, 'Aceptar', ['button']), 'Aceptar sigue como botón de texto');
        $this->assertNotEmpty($this->conNombre($d, 'Rechazar', ['button']), 'Rechazar sigue como botón de texto');
        $this->assertNotEmpty($this->conNombre($d, 'Cancelar', ['button']), 'Cancelar de solicitudes enviadas sigue');
        $this->assertNotEmpty($this->conNombre($d, 'Desbloquear', ['button']), 'Desbloquear sigue');
    }

    /**
     * @param  array<string, int>  $posiciones
     * @return array<string, int>
     */
    private function ordenado(array $posiciones): array
    {
        asort($posiciones);

        return $posiciones;
    }

    public function test_criterio_147_ri24_tras_un_302_o_un_409_la_pagina_carga_con_el_desplegable_cerrado_y_el_mensaje_fuera_de_el(): void
    {
        $e = $this->escenario();
        $d = $this->verAmigos();
        $formulario = $this->afirmarPanel($d, 'Eliminar a Jugador Ficticio de tus amigos', '¿Eliminar a Jugador Ficticio?', 'Sí, eliminar a Jugador Ficticio', '#^/amigos/\d+/eliminar$#');

        // Éxito (302).
        $pagina = $this->assertExito($this->enviarFormulario($formulario), '/amigos', Mensajes::ELIMINADA);
        $dExito = $this->dom((string) $pagina->getContent());
        $avisos = $dExito->getElementsByTagName('*');
        $encontrado = false;
        foreach ($avisos as $elemento) {
            if ($elemento->hasAttribute('data-aviso')) {
                $encontrado = true;
                $this->assertNull($this->ancestro($elemento, 'details'), 'El aviso de éxito está fuera del desplegable');
            }
        }
        $this->assertTrue($encontrado, 'Hay un aviso (data-aviso)');
        $this->assertFalse($this->desplegableDeAmigos($dExito)?->hasAttribute('open') ?? true, 'Cerrado tras el 302');

        // Error (409): eliminar una solicitud pendiente.
        $pendiente = $this->amistad($e['a'], $this->persona('Pendiente Ficticia'), 'pendiente');
        $respuesta = $this->accion("/amigos/{$pendiente}/eliminar");
        $this->assertConflicto($respuesta, 'solicitud_no_pendiente');
        $dError = $this->dom((string) $respuesta->getContent());
        $hayError = false;
        foreach ($dError->getElementsByTagName('*') as $elemento) {
            if ($elemento->hasAttribute('data-error')) {
                $hayError = true;
                $this->assertNull($this->ancestro($elemento, 'details'), 'El error está fuera del desplegable');
            }
        }
        $this->assertTrue($hayError);
        $desplegable = $this->desplegableDeAmigos($dError);
        $this->assertNotNull($desplegable);
        $this->assertFalse($desplegable->hasAttribute('open'), 'Cerrado tras el 409');
    }

    public function test_criterio_148_ri21_el_summary_de_mis_amigos_tiene_nombre_de_texto_y_un_icono_decorativo(): void
    {
        $this->escenario();
        $d = $this->verAmigos();

        $amigos = $this->desplegableDeAmigos($d);
        $this->assertNotNull($amigos);
        $resumen = $this->resumenDe($amigos);
        $this->assertNotNull($resumen);
        $this->assertSame('Mis amigos (1)', $this->nombre($resumen));
        $iconos = $this->todos($resumen, 'svg');
        $this->assertNotEmpty($iconos, 'El summary lleva un ícono SVG');
        foreach ($iconos as $icono) {
            $this->assertSame('true', $icono->getAttribute('aria-hidden'));
        }
    }

    // ---- Ampliación (158, 159) ----

    public function test_criterio_158_ri31_bloquear_en_recibidas_es_un_icono_con_panel_y_aceptar_y_rechazar_no_cambian(): void
    {
        $e = $this->escenario();
        $d = $this->verAmigos();

        $formulario = $this->afirmarPanel($d, 'Bloquear a Remitente Ficticio', '¿Bloquear a Remitente Ficticio?', 'Sí, bloquear a Remitente Ficticio', '#^/amigos/solicitudes/\d+/bloquear$#');
        $this->assertSame($e['idSolicitud'], $this->idDeAccion($formulario));
        $this->assertGreaterThanOrEqual(1, count($this->todos($this->panelDe($d, 'Bloquear a Remitente Ficticio')->getElementsByTagName('summary')->item(0), 'svg')));
        $this->assertNotEmpty($this->conNombre($d, 'Aceptar', ['button']));
        $this->assertNotEmpty($this->conNombre($d, 'Rechazar', ['button']));
        $this->assertSame([], $this->conNombre($d, 'Bloquear', ['button']), 'Ya no hay un botón «Bloquear» de solo texto');

        $pagina = $this->assertExito($this->enviarFormulario($formulario), '/amigos', Mensajes::BLOQUEADO);

        $this->assertSame(2, $this->cantidadBloqueos());
        $this->assertStringContainsString('Remitente Ficticio', $this->textoVisible($this->textoDeSeccion($this->dom((string) $pagina->getContent()), 'Personas bloqueadas')));
        $this->assertNotNull($this->filaAmistad($e['a'], $e['amigo']), 'La amistad existente no se toca');
    }

    public function test_criterio_159_ri32_enviar_solicitud_es_un_icono_con_nombre_sin_panel_y_el_formulario_sigue_enviando(): void
    {
        $e = $this->escenario();
        $nueva = $this->persona('Persona Nueva Ficticia');
        $d = $this->verAmigos();

        $botones = $this->conNombre($d, 'Enviar solicitud', ['button']);
        $this->assertCount(1, $botones, 'Un único botón «Enviar solicitud»');
        $this->assertNotContains(strtolower($botones[0]->getAttribute('type')), ['button', 'reset'], 'Sigue siendo el submit del formulario');
        $this->assertNotEmpty($this->todos($botones[0], 'svg'), 'Lleva un ícono');
        $formulario = $this->ancestro($botones[0], 'form');
        $this->assertNotNull($formulario);
        $this->assertSame('/amigos/solicitudes', parse_url($formulario->getAttribute('action'), PHP_URL_PATH));
        $this->assertNull($this->ancestro($botones[0], 'details'), 'Sin panel de confirmación');

        $datos = ['apodo' => $nueva->apodo];
        foreach ($this->todos($formulario, 'input') as $campo) {
            if ($campo->getAttribute('name') === '_token') {
                $datos['_token'] = $campo->getAttribute('value');
            }
        }
        $this->assertExito($this->pedir('POST', '/amigos/solicitudes', $datos), '/amigos', 'Solicitud enviada.');
        $this->assertSame('pendiente', $this->filaAmistad($e['a'], $nueva)->estado);
    }
}
