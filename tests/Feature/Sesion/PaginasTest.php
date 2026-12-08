<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterio 1 de sesion.md: páginas públicas, aviso y reglas de uso. Más las rutas del contrato.
 */
class PaginasTest extends TestCase
{
    use ConNavegador;

    public function test_sesion_01_las_paginas_publicas_devuelven_200_y_muestran_el_aviso_antes_del_formulario(): void
    {
        foreach (['/', '/registro', '/ingreso'] as $ruta) {
            $respuesta = $this->get($ruta);
            $respuesta->assertOk();

            $html = (string) $respuesta->getContent();
            $this->assertStringContainsString(Textos::AVISO, $this->textoVisible($html), "Falta el aviso exacto en {$ruta}");

            if ($ruta !== '/') {
                $this->assertStringContainsString('<form', $html, "{$ruta} debe traer un formulario");
                $antes = explode('<form', $html, 2)[0];
                $this->assertStringContainsString(Textos::AVISO, $this->textoVisible($antes), "El aviso de {$ruta} va antes del formulario");
            }
        }
    }

    public function test_sesion_01_reglas_de_uso_muestra_el_texto_y_la_version_v1(): void
    {
        $respuesta = $this->get('/reglas-de-uso');
        $respuesta->assertOk();
        $texto = $this->textoVisible((string) $respuesta->getContent());

        $this->assertStringContainsString('Reglas de uso de la demo (v1)', $texto);
        foreach ([
            'Esta demo es un proyecto académico. Usá solo datos ficticios.',
            'Es para personas de 18 años o más.',
            'No escribas datos personales reales ni información de otras personas.',
            'Las cuentas y los datos pueden borrarse en cualquier momento, sin aviso.',
            'El servicio es gratuito y tiene topes de uso; puede no estar disponible.',
            'No intentes entrar a cuentas ajenas, saturar el sitio ni evitar los límites.',
        ] as $regla) {
            $this->assertStringContainsString($regla, $texto);
        }
    }

    public function test_sesion_01_la_version_de_las_reglas_sale_de_la_configuracion(): void
    {
        config(['demo.reglas_uso_version' => 'v7']);

        $texto = $this->textoVisible((string) $this->get('/reglas-de-uso')->getContent());

        $this->assertStringContainsString('(v7)', $texto);
        $this->assertStringNotContainsString('(v1)', $texto);
    }

    public function test_sesion_01_el_formulario_de_registro_enlaza_a_las_reglas_de_uso(): void
    {
        $html = (string) $this->get('/registro')->getContent();

        $this->assertMatchesRegularExpression('#href="[^"]*/reglas-de-uso"#', $html);
    }

    public function test_sesion_01_los_formularios_traen_los_campos_y_el_token_del_contrato(): void
    {
        $registro = (string) $this->get('/registro')->getContent();
        foreach (['_token', 'apodo', 'correo', 'fecha_nacimiento', 'contrasena', 'contrasena_confirmation', 'acepta_reglas'] as $campo) {
            $this->assertMatchesRegularExpression('/name=["\']'.$campo.'["\']/', $registro, "Registro sin el campo {$campo}");
        }

        $ingreso = (string) $this->get('/ingreso')->getContent();
        foreach (['_token', 'correo', 'contrasena'] as $campo) {
            $this->assertMatchesRegularExpression('/name=["\']'.$campo.'["\']/', $ingreso, "Ingreso sin el campo {$campo}");
        }

        $this->assertMatchesRegularExpression('/type=["\']password["\']/', $registro);
    }

    public function test_sesion_01_las_rutas_nombradas_apuntan_a_las_rutas_del_contrato(): void
    {
        $esperadas = [
            'inicio' => '/',
            'reglas' => '/reglas-de-uso',
            'registro' => '/registro',
            'registro.guardar' => '/registro',
            'ingreso' => '/ingreso',
            'ingreso.guardar' => '/ingreso',
            'salida' => '/salida',
            'estado' => '/estado',
            'salud' => '/salud',
        ];

        foreach ($esperadas as $nombre => $ruta) {
            $this->assertSame($ruta, route($nombre, [], false), "La ruta {$nombre}");
        }
    }

    public function test_sesion_01_sin_sesion_el_inicio_no_muestra_apodo_ni_boton_cerrar_sesion(): void
    {
        $this->usuario(['apodo' => 'Persona Ajena']);

        $texto = $this->textoVisible((string) $this->get('/')->getContent());

        $this->assertStringNotContainsString('Persona Ajena', $texto);
        $this->assertStringNotContainsString('Cerrar sesión', $texto);
        $this->assertStringNotContainsString('Salir', $texto);
    }

    public function test_sesion_01_con_sesion_el_inicio_muestra_el_apodo_y_el_boton_cerrar_sesion(): void
    {
        $this->sesionEnBase();
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);
        $this->iniciarSesion($usuario)->assertRedirect('/');

        $inicio = $this->pedir('GET', '/');
        $inicio->assertOk();
        $texto = $this->textoVisible((string) $inicio->getContent());

        $this->assertStringContainsString('Persona Propia', $texto);
        $this->assertStringContainsString('Cerrar sesión', $texto);
        $this->assertStringNotContainsString('Salir', $texto);
        $this->assertMatchesRegularExpression('#<form[^>]*action="[^"]*/salida"#', (string) $inicio->getContent());
        $this->assertStringNotContainsString($usuario->correo, (string) $inicio->getContent());
    }

    public function test_sesion_01_con_sesion_el_formulario_de_registro_redirige_al_inicio(): void
    {
        $this->sesionEnBase();
        $this->iniciarSesion($this->usuario())->assertRedirect('/');

        $respuesta = $this->pedir('GET', '/registro');

        $respuesta->assertRedirect('/');
    }

    public function test_sesion_01_con_sesion_un_registro_o_un_ingreso_redirige_al_inicio_sin_crear_cuentas(): void
    {
        $this->sesionEnBase();
        $usuario = $this->usuario();
        $this->iniciarSesion($usuario)->assertRedirect('/');

        $registro = $this->enviarConGalleta('/registro', $this->datosRegistro(['correo' => 'otra.persona@ejemplo.test']));
        $this->assertSame('/', $this->rutaDe($registro));
        $this->assertSame(1, User::count(), 'No debe crear una segunda cuenta con la sesión iniciada');

        $ingreso = $this->enviarConGalleta('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA]);
        $this->assertSame('/', $this->rutaDe($ingreso));
    }
}
