<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Amistades\CasoDeAmistades;

/**
 * Criterios 149 a 157 y 162 de amistades-e-inscripcion.md (sesión visible en la cabecera, mejora 4, RI-25 a RI-30).
 *
 * Solo se comprueba el HTML del servidor. Verificación manual (navegador): 320 y 375 px sin desplazamiento horizontal,
 * apodo de 30 caracteres recortado con puntos suspensivos, bloque arriba a la derecha, 44 px de alto, orden de Tab,
 * Enter y Espacio sobre «Cerrar sesión», y lectura con lector de pantalla.
 */
class BloqueDeSesionTest extends CasoDeAmistades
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

    private function nombre(DOMElement $elemento): string
    {
        $etiqueta = $this->normal($elemento->getAttribute('aria-label'));

        return $etiqueta !== '' ? $etiqueta : $this->normal($this->textoAccesible($elemento));
    }

    /**
     * @return list<DOMElement>
     */
    private function todos(DOMNode $ambito, string $etiqueta): array
    {
        $lista = [];
        foreach ($ambito->getElementsByTagName($etiqueta) as $nodo) {
            $lista[] = $nodo;
        }

        return $lista;
    }

    private function cabecera(DOMDocument $d): ?DOMElement
    {
        $cabeceras = $this->todos($d, 'header');

        return $cabeceras[0] ?? null;
    }

    /**
     * @return list<DOMElement>
     */
    private function formulariosDeSalida(DOMNode $ambito): array
    {
        return array_values(array_filter(
            $this->todos($ambito, 'form'),
            fn (DOMElement $f) => (string) parse_url($f->getAttribute('action'), PHP_URL_PATH) === '/salida'
        ));
    }

    /**
     * @return list<DOMElement>
     */
    private function enlacesAIngreso(DOMNode $ambito): array
    {
        return array_values(array_filter(
            $this->todos($ambito, 'a'),
            fn (DOMElement $a) => (string) parse_url($a->getAttribute('href'), PHP_URL_PATH) === '/ingreso' && $this->nombre($a) === 'Ingresar'
        ));
    }

    /**
     * Páginas con sesión (RI-25, criterio 149). La ficha del torneo y la inscripción usan un torneo abierto y ficticio.
     *
     * @return list<string>
     */
    private function paginasConBloque(): array
    {
        $torneo = $this->torneo();

        return ['/', '/torneos', '/torneos/'.$torneo->slug, '/amigos', '/mis-inscripciones', '/asistente/consentimiento', $this->rutaInscripcion($torneo)];
    }

    private function verCon(string $ruta, int $estado = 200): string
    {
        $respuesta = $this->pagina($ruta);
        $this->assertSame($estado, $respuesta->getStatusCode(), "GET {$ruta}");

        return (string) $respuesta->getContent();
    }

    private function afirmarBloqueConSesion(string $html, string $apodo, string $ruta): DOMElement
    {
        $d = $this->dom($html);
        $cabecera = $this->cabecera($d);
        $this->assertNotNull($cabecera, "{$ruta}: la página tiene una cabecera (header)");

        $this->assertMatchesRegularExpression('/Sesión iniciada como\s*'.preg_quote($apodo, '/').'/u', $this->normal($this->textoAccesible($cabecera)), "{$ruta}: la cabecera dice «Sesión iniciada como {$apodo}»");
        $salidas = $this->formulariosDeSalida($cabecera);
        $this->assertCount(1, $salidas, "{$ruta}: un único formulario POST /salida en la cabecera");
        $this->assertSame('post', strtolower($salidas[0]->getAttribute('method')), "{$ruta}: «Cerrar sesión» es un formulario POST, no un enlace GET");
        $token = false;
        foreach ($this->todos($salidas[0], 'input') as $campo) {
            $token = $token || ($campo->getAttribute('name') === '_token' && $campo->getAttribute('value') !== '');
        }
        $this->assertTrue($token, "{$ruta}: el formulario de salida lleva _token");
        $nombres = array_map(fn (DOMElement $b) => $this->nombre($b), $this->todos($salidas[0], 'button'));
        $this->assertContains('Cerrar sesión', $nombres, "{$ruta}: el botón dice «Cerrar sesión»");
        $this->assertSame([], $this->enlacesAIngreso($cabecera), "{$ruta}: con sesión no se ofrece «Ingresar»");

        return $cabecera;
    }

    // ---- 149, 25 y 162: con sesión ----

    public function test_criterio_149_ri25_con_sesion_la_cabecera_muestra_el_apodo_y_un_boton_cerrar_sesion_que_es_post(): void
    {
        $persona = $this->persona('Persona Propia');
        $rutas = $this->paginasConBloque();
        $this->como($persona);

        foreach ($rutas as $ruta) {
            $this->afirmarBloqueConSesion($this->verCon($ruta), 'Persona Propia', $ruta);
        }
    }

    public function test_criterio_162_ri25_ningun_formulario_de_salida_dice_salir_y_todos_dicen_cerrar_sesion(): void
    {
        $persona = $this->persona('Persona Propia');
        $this->como($persona);

        $d = $this->dom($this->verCon('/'));

        $formularios = $this->formulariosDeSalida($d);
        $this->assertNotEmpty($formularios, 'La portada tiene al menos un botón que hace POST /salida');
        foreach ($formularios as $formulario) {
            foreach ($this->todos($formulario, 'button') as $boton) {
                $this->assertSame('Cerrar sesión', $this->nombre($boton), 'Todo botón de salida dice «Cerrar sesión», no «Salir»');
            }
        }
        foreach ($this->todos($d, 'button') as $boton) {
            $this->assertStringStartsNotWith('Salir', $this->nombre($boton), 'Ningún botón de la portada dice «Salir»');
        }
    }

    // ---- 150: sin sesión ----

    public function test_criterio_150_ri25_sin_sesion_la_cabecera_ofrece_ingresar_y_no_muestra_apodo_ni_cerrar_sesion(): void
    {
        $this->persona('Persona Ajena');
        $torneo = $this->torneo();
        $this->anonimo();

        foreach (['/', '/torneos', '/torneos/'.$torneo->slug, '/registro', '/ingreso'] as $ruta) {
            $html = $this->verCon($ruta);
            $d = $this->dom($html);
            $cabecera = $this->cabecera($d);
            $this->assertNotNull($cabecera, "{$ruta}: la página tiene una cabecera");

            $this->assertNotEmpty($this->enlacesAIngreso($cabecera), "{$ruta}: la cabecera tiene el enlace «Ingresar» a /ingreso");
            $this->assertSame([], $this->formulariosDeSalida($d), "{$ruta}: sin sesión no hay formulario de salida");
            $this->assertStringNotContainsString('Cerrar sesión', $this->normal($d->documentElement->textContent), "{$ruta}: sin «Cerrar sesión»");
            $this->assertStringNotContainsString('Sesión iniciada como', $this->normal($d->documentElement->textContent));
            $this->assertStringNotContainsString('Persona Ajena', $html, "{$ruta}: ningún apodo ajeno");
        }
    }

    // ---- 151, 27: cerrar sesión ----

    public function test_criterio_151_ri27_cerrar_sesion_da_302_a_inicio_con_aviso_invalida_la_cookie_y_sin_token_da_419(): void
    {
        $persona = $this->persona('Persona Propia');
        $this->como($persona);
        $cookieVieja = $this->galleta;

        $this->assertSame(419, $this->sinToken('/salida')->getStatusCode(), 'Sin _token: 419');
        $this->assertSame(200, $this->pagina('/amigos')->getStatusCode(), 'Un 419 no cierra la sesión');

        $respuesta = $this->accion('/salida');
        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/', $this->rutaDe($respuesta));
        $inicio = $this->seguir($respuesta);
        $this->assertStringContainsString('Cerraste la sesión.', $this->textoVisible((string) $inicio->getContent()));

        $d = $this->dom((string) $inicio->getContent());
        $this->assertNotEmpty($this->enlacesAIngreso($this->cabecera($d) ?? $d->documentElement), 'Después de cerrar, la cabecera muestra «Ingresar»');
        $this->assertSame([], $this->formulariosDeSalida($d));

        // La cookie anterior ya no da acceso.
        $this->galleta = $cookieVieja;
        $amigos = $this->pagina('/amigos');
        $this->assertSame(302, $amigos->getStatusCode());
        $this->assertSame('/ingreso', $this->rutaDe($amigos));
    }

    // ---- 152: escapado ----

    public function test_criterio_152_ri26_un_apodo_con_html_aparece_escapado_en_la_cabecera_de_todas_las_paginas_con_sesion(): void
    {
        $malo = $this->persona('<script>alert(1)</script>');
        $rutas = $this->paginasConBloque();
        $this->como($malo);

        foreach ($rutas as $ruta) {
            $html = $this->verCon($ruta);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, "{$ruta}: el apodo no se ejecuta");
            $d = $this->dom($html);
            foreach ($this->todos($d, 'script') as $script) {
                $this->assertStringNotContainsString('alert(1)', $script->textContent, "{$ruta}: ningún script con el apodo");
            }
            $cabecera = $this->cabecera($d);
            $this->assertNotNull($cabecera);
            $this->assertStringContainsString('<script>alert(1)</script>', $this->normal($cabecera->textContent), "{$ruta}: el apodo se ve como texto literal en la cabecera");
        }
    }

    // ---- 153, 26: privacidad ----

    public function test_criterio_153_ri26_la_cabecera_no_trae_correo_codigo_ni_numero_de_usuario_y_cada_sesion_ve_solo_su_apodo(): void
    {
        $a = $this->usuario(['apodo' => 'Persona Uno', 'correo' => 'persona.uno@ejemplo.test']);
        $b = $this->usuario(['apodo' => 'Persona Dos', 'correo' => 'persona.dos@ejemplo.test']);
        $this->ponerCodigo($a, 'K7M2XQ9R');
        $this->ponerCodigo($b, 'B4B4B4B4');
        $rutas = $this->paginasConBloque();

        foreach ([[$a, 'Persona Uno', $b], [$b, 'Persona Dos', $a]] as [$propio, $apodo, $ajeno]) {
            $this->como($propio);
            foreach ($rutas as $ruta) {
                $cabecera = $this->afirmarBloqueConSesion($this->verCon($ruta), $apodo, $ruta);
                $html = (string) $cabecera->ownerDocument->saveHTML($cabecera);

                foreach ([$propio->correo, $this->codigoDe($propio), $ajeno->correo, $this->codigoDe($ajeno), $ajeno->apodo] as $secreto) {
                    $this->assertStringNotContainsString((string) $secreto, $html, "{$ruta}: la cabecera de {$apodo} contiene «{$secreto}»");
                }
                foreach ($this->todosLosAtributos($cabecera) as [$nombreAtributo, $valor]) {
                    if (str_starts_with($nombreAtributo, 'data-') || str_starts_with($nombreAtributo, 'aria-') || $nombreAtributo === 'value') {
                        $this->assertDoesNotMatchRegularExpression('/\b'.$propio->id.'\b/', $valor, "{$ruta}: el atributo {$nombreAtributo} lleva el número de usuario");
                    }
                }
            }
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function todosLosAtributos(DOMElement $raiz): array
    {
        $atributos = [];
        $elementos = array_merge([$raiz], $this->todos($raiz, '*'));
        foreach ($elementos as $elemento) {
            foreach ($elemento->attributes ?? [] as $atributo) {
                $atributos[] = [strtolower($atributo->nodeName), (string) $atributo->nodeValue];
            }
        }

        return $atributos;
    }

    // ---- 156 y 162: sin bloque en /estado, /reglas-de-uso y errores ----

    private function afirmarSinBloque(TestResponse $respuesta, int $estado, string $que, ?string $apodo = null, bool $sinCookies = true): void
    {
        $this->assertSame($estado, $respuesta->getStatusCode(), "{$que}: conserva su código");
        $html = (string) $respuesta->getContent();
        $d = $this->dom($html);
        $texto = $this->normal($d->documentElement?->textContent ?? '');

        $this->assertStringNotContainsString('Cerrar sesión', $texto, "{$que}: sin «Cerrar sesión»");
        $this->assertStringNotContainsString('Sesión iniciada como', $texto, "{$que}: sin «Sesión iniciada como»");
        $this->assertSame([], $this->formulariosDeSalida($d), "{$que}: sin formulario de salida");
        $this->assertSame([], $this->enlacesAIngreso($d), "{$que}: ni siquiera «Ingresar» (D8-1)");
        if ($apodo !== null) {
            $this->assertStringNotContainsString($apodo, $html, "{$que}: no muestra el apodo");
        }
        if ($sinCookies) {
            $this->assertSame([], $respuesta->baseResponse->headers->getCookies(), "{$que}: sin Set-Cookie");
        }
    }

    public function test_criterio_156_d8_1_estado_y_reglas_de_uso_no_muestran_el_bloque_ni_con_ni_sin_sesion_ni_usan_la_base(): void
    {
        $this->archivoDeEstado();
        $persona = $this->persona('Persona Propia');

        foreach (['/estado', '/reglas-de-uso'] as $ruta) {
            $this->anonimo();
            $consultas = 0;
            DB::listen(function () use (&$consultas): void {
                $consultas++;
            });
            $this->afirmarSinBloque($this->pagina($ruta), 200, "{$ruta} sin sesión");
            $this->assertSame(0, $consultas, "{$ruta}: sin consulta a la base (RI-29)");

            $this->como($persona);
            $this->afirmarSinBloque($this->pagina($ruta), 200, "{$ruta} con sesión", 'Persona Propia');
        }
    }

    public function test_criterio_156_las_paginas_de_error_404_y_419_no_muestran_el_bloque_con_ni_sin_sesion(): void
    {
        $persona = $this->persona('Persona Propia');

        $this->anonimo();
        $this->afirmarSinBloque($this->pagina('/ruta-que-no-existe'), 404, '404 sin sesión', null, false);
        $this->como($persona);
        $this->afirmarSinBloque($this->pagina('/ruta-que-no-existe'), 404, '404 con sesión', 'Persona Propia', false);

        $this->anonimo();
        $this->afirmarSinBloque($this->sinToken('/ingreso', ['correo' => 'nadie@ejemplo.test', 'contrasena' => 'clave-ficticia-1234']), 419, '419 sin sesión', null, false);
        $this->como($persona);
        $this->afirmarSinBloque($this->sinToken('/ingreso', ['correo' => 'nadie@ejemplo.test', 'contrasena' => 'clave-ficticia-1234']), 419, '419 con sesión', 'Persona Propia', false);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function codigosDeError(): array
    {
        $casos = [];
        foreach ([403, 404, 419, 429, 500, 503] as $codigo) {
            $casos["codigo {$codigo}"] = [$codigo];
        }

        return $casos;
    }

    #[DataProvider('codigosDeError')]
    public function test_criterio_156_162_la_vista_de_cada_pagina_de_error_no_muestra_el_bloque_aunque_la_persona_tenga_sesion(int $codigo): void
    {
        config(['app.debug' => false]);
        Route::get('/_pt/abortar/{codigo}', function (int $codigo) {
            abort($codigo);
        })->where('codigo', '[0-9]+');
        $persona = $this->persona('Persona Propia');
        $this->como($persona);
        $consultas = 0;
        DB::listen(function () use (&$consultas): void {
            $consultas++;
        });

        $respuesta = $this->pagina("/_pt/abortar/{$codigo}");

        $this->afirmarSinBloque($respuesta, $codigo, "Página de error {$codigo}", 'Persona Propia');
        $this->assertSame(0, $consultas, "Error {$codigo}: la vista no consulta la base");
    }

    // ---- 157, 30: menú ----

    public function test_criterio_157_ri30_amigos_y_mis_inscripciones_solo_con_sesion_y_administracion_solo_para_el_administrador(): void
    {
        $jugador = $this->persona('Persona Jugadora');
        $admin = User::factory()->administrador()->create(['apodo' => 'Persona Admin']);
        $enlaces = fn (string $html): array => array_map(
            fn (DOMElement $a) => $this->nombre($a),
            $this->todos($this->dom($html)->documentElement, 'a')
        );

        $this->anonimo();
        $anonimo = $enlaces($this->verCon('/'));
        foreach (['Amigos', 'Mis inscripciones', 'Administración'] as $enlace) {
            $this->assertNotContains($enlace, $anonimo, "Sin sesión no aparece «{$enlace}»");
        }

        $this->como($jugador);
        $propios = $enlaces($this->verCon('/'));
        $this->assertContains('Amigos', $propios);
        $this->assertContains('Mis inscripciones', $propios);
        $this->assertNotContains('Administración', $propios, 'Un jugador no ve «Administración»');

        $this->como($admin);
        $administrador = $enlaces($this->verCon('/'));
        $this->assertContains('Amigos', $administrador);
        $this->assertContains('Mis inscripciones', $administrador);
        $this->assertContains('Administración', $administrador);
    }
}
