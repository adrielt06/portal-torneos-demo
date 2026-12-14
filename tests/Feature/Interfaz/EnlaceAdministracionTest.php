<?php

namespace Tests\Feature\Interfaz;

use App\Models\User;
use DOMDocument;
use DOMElement;
use Tests\Feature\Amistades\CasoDeAmistades;

/**
 * Enlaces de administración de la cabecera: solo los ve un administrador con sesión.
 */
class EnlaceAdministracionTest extends CasoDeAmistades
{
    /**
     * @return list<array{texto: string, ruta: string}>
     */
    private function enlaces(string $html): array
    {
        $documento = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        $lista = [];
        foreach ($documento->getElementsByTagName('a') as $a) {
            if ($a instanceof DOMElement) {
                $texto = trim((string) preg_replace('/\s+/u', ' ', $a->getAttribute('aria-label') ?: $a->textContent));
                $lista[] = ['texto' => $texto, 'ruta' => (string) parse_url($a->getAttribute('href'), PHP_URL_PATH)];
            }
        }

        return $lista;
    }

    /**
     * @param  list<array{texto: string, ruta: string}>  $enlaces
     */
    private function hayEnlace(array $enlaces, string $texto, ?string $ruta = null): bool
    {
        foreach ($enlaces as $e) {
            if ($e['texto'] === $texto && ($ruta === null || $e['ruta'] === $ruta)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{texto: string, ruta: string}>  $enlaces
     */
    private function assertSinEnlacesDeAdministracion(array $enlaces): void
    {
        foreach (['Administración', 'Administrar torneos', 'Publicaciones'] as $texto) {
            $this->assertFalse($this->hayEnlace($enlaces, $texto), "No debe verse el enlace «{$texto}»");
        }
        foreach ($enlaces as $e) {
            $this->assertStringStartsNotWith('/admin', $e['ruta'], 'Ningún enlace apunta a /admin: '.$e['texto']);
        }
    }

    public function test_una_visita_sin_sesion_no_ve_los_enlaces_de_administracion(): void
    {
        $this->anonimo();

        foreach (['/', '/torneos', '/ingreso'] as $ruta) {
            $this->assertSinEnlacesDeAdministracion($this->enlaces((string) $this->pagina($ruta)->assertOk()->getContent()));
        }
    }

    public function test_un_jugador_no_ve_los_enlaces_de_administracion(): void
    {
        $jugador = User::factory()->jugador()->create();
        $this->como($jugador);

        foreach (['/', '/torneos', '/amigos'] as $ruta) {
            $this->assertSinEnlacesDeAdministracion($this->enlaces((string) $this->pagina($ruta)->assertOk()->getContent()));
        }
    }

    public function test_un_administrador_ve_administracion_hacia_el_asistente_administrar_torneos_y_publicaciones(): void
    {
        $admin = User::factory()->administrador()->create();
        $this->como($admin);

        foreach (['/', '/torneos'] as $ruta) {
            $enlaces = $this->enlaces((string) $this->pagina($ruta)->assertOk()->getContent());

            $this->assertTrue($this->hayEnlace($enlaces, 'Administración', '/admin/asistente'), "{$ruta}: «Administración» lleva a /admin/asistente");
            $this->assertTrue($this->hayEnlace($enlaces, 'Administrar torneos'), "{$ruta}: falta «Administrar torneos»");
            $this->assertTrue($this->hayEnlace($enlaces, 'Publicaciones'), "{$ruta}: falta «Publicaciones»");
        }
    }

    public function test_el_enlace_de_administracion_lleva_a_una_pagina_que_el_administrador_puede_abrir_y_el_jugador_no(): void
    {
        $this->como(User::factory()->administrador()->create());
        $this->pagina('/admin/asistente')->assertOk();

        $this->como(User::factory()->jugador()->create());
        $respuesta = $this->pagina('/admin/asistente');
        $this->assertContains($respuesta->getStatusCode(), [302, 403, 404], 'Un jugador no entra a /admin/asistente');
    }
}
