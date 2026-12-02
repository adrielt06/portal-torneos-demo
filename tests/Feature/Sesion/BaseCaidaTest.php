<?php

namespace Tests\Feature\Sesion;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterio 20 de sesion.md: con la base caída, las rutas con sesión devuelven 503 con el mensaje fijo.
 */
class BaseCaidaTest extends TestCase
{
    use ConNavegador;

    /**
     * Cosas que nunca pueden verse en la página ni en los logs cuando la base falla.
     *
     * @return list<string>
     */
    private function textosProhibidos(): array
    {
        return [
            'SQLSTATE', 'Connection refused', 'could not connect', 'PDOException', 'QueryException',
            '127.0.0.1', $this->app->make('db')->connection()->getDatabaseName(), 'Stack trace', 'Illuminate\\',
        ];
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>}>
     */
    public static function rutasConFormulario(): array
    {
        return [
            'registro' => ['/registro', [
                'apodo' => 'Jugadora Ficticia', 'correo' => 'jugadora.ficticia@ejemplo.test', 'fecha_nacimiento' => '1990-05-17',
                'contrasena' => 'clave-ficticia-1234', 'contrasena_confirmation' => 'clave-ficticia-1234', 'acepta_reglas' => '1',
            ]],
            'ingreso' => ['/ingreso', ['correo' => 'jugadora.ficticia@ejemplo.test', 'contrasena' => 'clave-ficticia-1234']],
        ];
    }

    /**
     * @param  array<string, string>  $datos
     */
    #[DataProvider('rutasConFormulario')]
    public function test_sesion_20_con_la_base_caida_el_post_da_503_con_el_mensaje_fijo_y_sin_excepcion(string $ruta, array $datos): void
    {
        config(['app.debug' => false]);
        $logs = $this->capturarLogs();
        $prohibidos = $this->textosProhibidos();
        $this->flushSession();
        $this->withSession(['_token' => 'x']);
        $this->romperBase();

        $respuesta = $this->post($ruta, $datos + ['_token' => 'x']);

        $respuesta->assertStatus(503);
        $html = (string) $respuesta->getContent();
        $this->assertStringContainsString(Textos::BASE_CAIDA, $this->textoVisible($html));
        $registro = (string) file_get_contents($logs);
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $html, "La página muestra «{$texto}»");
        }
        // En el log puede figurar el nombre de la clase (error.excepcion), pero no mensajes ni direcciones.
        foreach (array_diff($prohibidos, ['PDOException', 'QueryException', 'Illuminate\\']) as $texto) {
            $this->assertStringNotContainsString($texto, $registro, "El log contiene «{$texto}»");
        }
        $this->assertStringNotContainsString('jugadora.ficticia', $registro);
    }

    /**
     * @param  array<string, string>  $datos
     */
    #[DataProvider('rutasConFormulario')]
    public function test_sesion_20_con_la_sesion_en_la_base_y_la_base_caida_el_post_tambien_da_503(string $ruta, array $datos): void
    {
        config(['app.debug' => false]);
        $this->sesionEnBase();
        $prohibidos = $this->textosProhibidos();
        $this->romperBase();

        $respuesta = $this->post($ruta, $datos + ['_token' => 'x']);

        $respuesta->assertStatus(503);
        $html = (string) $respuesta->getContent();
        $this->assertStringContainsString(Textos::BASE_CAIDA, $this->textoVisible($html));
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $html, "La página muestra «{$texto}»");
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function paginasConSesion(): array
    {
        return ['inicio' => ['/'], 'registro' => ['/registro'], 'ingreso' => ['/ingreso']];
    }

    #[DataProvider('paginasConSesion')]
    public function test_sesion_20_las_paginas_con_sesion_en_la_base_dan_503_cuando_la_base_no_responde(string $ruta): void
    {
        config(['app.debug' => false]);
        $this->sesionEnBase();
        $prohibidos = $this->textosProhibidos();
        $this->romperBase();

        $respuesta = $this->get($ruta);

        $respuesta->assertStatus(503);
        $html = (string) $respuesta->getContent();
        $this->assertStringContainsString(Textos::BASE_CAIDA, $this->textoVisible($html));
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $html);
        }
    }

    public function test_sesion_20_una_persona_con_cookie_de_una_sesion_activa_tambien_ve_el_503(): void
    {
        config(['app.debug' => false]);
        $this->sesionEnBase();
        $this->iniciarSesion($this->usuario());
        $this->romperBase();

        $respuesta = $this->pedir('GET', '/');

        $respuesta->assertStatus(503);
        $this->assertStringContainsString(Textos::BASE_CAIDA, $this->textoVisible((string) $respuesta->getContent()));
    }
}
