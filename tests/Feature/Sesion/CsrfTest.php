<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterio 10 de sesion.md: sin _token, o con uno incorrecto, el pedido da 419 y no cambia nada.
 */
class CsrfTest extends TestCase
{
    use ConNavegador;

    public function test_sesion_10_registro_sin_token_o_con_token_incorrecto_da_419_y_no_crea_la_cuenta(): void
    {
        // Sin sesión y sin token.
        $this->post('/registro', $this->datosRegistro())->assertStatus(419);

        // Con sesión, pero sin el campo.
        $this->flushSession();
        $this->withSession(['_token' => 'correcto'])->post('/registro', $this->datosRegistro())->assertStatus(419);

        // Con un token que no es el de la sesión.
        $this->flushSession();
        $respuesta = $this->withSession(['_token' => 'correcto'])->post('/registro', $this->datosRegistro() + ['_token' => 'incorrecto']);
        $respuesta->assertStatus(419);
        $this->assertStringContainsString(Textos::CSRF, $this->textoVisible((string) $respuesta->getContent()));

        $this->assertSame(0, User::count());
    }

    public function test_sesion_10_ingreso_sin_token_o_con_token_incorrecto_da_419_y_no_inicia_sesion(): void
    {
        $usuario = $this->usuario();
        $datos = ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA];

        $this->post('/ingreso', $datos)->assertStatus(419);

        $this->flushSession();
        $respuesta = $this->withSession(['_token' => 'correcto'])->post('/ingreso', $datos + ['_token' => 'incorrecto']);
        $respuesta->assertStatus(419);
        $this->assertStringContainsString(Textos::CSRF, $this->textoVisible((string) $respuesta->getContent()));

        $this->assertGuest();
    }

    public function test_sesion_10_salida_sin_token_o_con_token_incorrecto_da_419_y_no_cierra_la_sesion(): void
    {
        $this->sesionEnBase();
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);
        $this->iniciarSesion($usuario);
        $id = $this->idDeSesion();

        $sinToken = $this->pedir('POST', '/salida');
        $conTokenMalo = $this->pedir('POST', '/salida', ['_token' => 'incorrecto']);

        $sinToken->assertStatus(419);
        $conTokenMalo->assertStatus(419);
        $this->assertStringContainsString(Textos::CSRF, $this->textoVisible((string) $conTokenMalo->getContent()));
        $this->assertTrue(DB::table('sessions')->where('id', $id)->exists(), 'La fila de la sesión sigue');
        $this->assertStringContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()), 'Sigue con la sesión iniciada');
    }

    public function test_sesion_10_el_token_de_una_sesion_no_sirve_en_otra(): void
    {
        $this->sesionEnBase();
        $tokenDeLaPrimera = $this->obtenerToken();

        $this->galleta = []; // otra persona, otra sesión
        $this->obtenerToken();
        $respuesta = $this->pedir('POST', '/registro', $this->datosRegistro() + ['_token' => $tokenDeLaPrimera]);

        $respuesta->assertStatus(419);
        $this->assertSame(0, User::count());
    }

    public function test_sesion_10_con_el_token_correcto_el_mismo_pedido_pasa(): void
    {
        $this->sesionEnBase();

        $respuesta = $this->enviarConGalleta('/registro', $this->datosRegistro());

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame(1, User::count());
    }
}
