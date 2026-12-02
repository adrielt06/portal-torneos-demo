<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Sesión guardada en PostgreSQL con cookies reales (criterio 13 y sección 6 de sesion.md).
 */
class SesionEnBaseTest extends TestCase
{
    use ConNavegador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sesionEnBase();
    }

    private function sesionesEnBase(): int
    {
        return DB::table('sessions')->count();
    }

    public function test_sesion_13_el_identificador_de_sesion_cambia_al_registrarse(): void
    {
        $token = $this->obtenerToken();
        $nombre = $this->nombreDeCookieDeSesion();
        $cookieAntes = $this->galleta[$nombre];
        $antes = $this->idDeSesion();
        $this->assertNotNull($antes);

        $respuesta = $this->pedir('POST', '/registro', $this->datosRegistro() + ['_token' => $token]);

        $this->assertSame('/', $this->rutaDe($respuesta));
        $despues = $this->idDeSesion();
        $this->assertNotSame($antes, $despues, 'El identificador debe regenerarse');
        $this->assertNotSame($cookieAntes, $this->galleta[$nombre]);

        $usuario = User::firstOrFail();
        $this->assertSame($usuario->id, DB::table('sessions')->where('id', $despues)->value('user_id'), 'La sesión nueva queda asociada a la cuenta');

        // Quien tenga la cookie vieja (fijación de sesión) no entra como esa cuenta.
        $nueva = $this->galleta;
        $this->galleta = [$nombre => $cookieAntes];
        $texto = $this->textoVisible((string) $this->pedir('GET', '/')->getContent());
        $this->assertStringNotContainsString('Jugadora Ficticia', $texto);

        $this->galleta = $nueva;
        $this->assertStringContainsString('Jugadora Ficticia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()));
    }

    public function test_sesion_13_el_identificador_de_sesion_cambia_al_ingresar(): void
    {
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);
        $token = $this->obtenerToken();
        $nombre = $this->nombreDeCookieDeSesion();
        $cookieAntes = $this->galleta[$nombre];
        $antes = $this->idDeSesion();

        $respuesta = $this->pedir('POST', '/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA, '_token' => $token]);

        $this->assertSame('/', $this->rutaDe($respuesta));
        $despues = $this->idDeSesion();
        $this->assertNotSame($antes, $despues);
        $this->assertSame($usuario->id, DB::table('sessions')->where('id', $despues)->value('user_id'));

        $nueva = $this->galleta;
        $this->galleta = [$nombre => $cookieAntes];
        $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()));

        $this->galleta = $nueva;
        $this->assertStringContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()));
    }

    public function test_sesion_13_despues_de_salir_la_cookie_anterior_no_da_acceso_y_se_borra_la_fila(): void
    {
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);
        $this->iniciarSesion($usuario);
        $nombre = $this->nombreDeCookieDeSesion();
        $cookieVieja = $this->galleta[$nombre];
        $idViejo = $this->idDeSesion();
        $tokenViejo = $this->obtenerToken();
        $this->assertTrue(DB::table('sessions')->where('id', $idViejo)->exists());

        $salida = $this->pedir('POST', '/salida', ['_token' => $tokenViejo]);

        $this->assertSame(302, $salida->getStatusCode());
        $this->assertSame('/', $this->rutaDe($salida));
        $this->assertFalse(DB::table('sessions')->where('id', $idViejo)->exists(), 'La fila de la sesión se borra en el servidor');

        $inicio = $this->pedir('GET', '/');
        $this->assertStringContainsString(Textos::SALIDA, $this->textoVisible((string) $inicio->getContent()));
        $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $inicio->getContent()));
        $this->assertNotSame($tokenViejo, $this->obtenerToken(), 'Después de salir, el token CSRF es otro');

        // Reutilizar la cookie anterior no da acceso: se ve como una persona sin sesión.
        $this->galleta = [$nombre => $cookieVieja];
        $this->pedir('GET', '/registro')->assertOk();
        $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()));
    }

    public function test_sesion_13_repetir_salida_responde_302_al_inicio(): void
    {
        $this->iniciarSesion($this->usuario());
        $token = $this->obtenerToken();
        $this->pedir('POST', '/salida', ['_token' => $token])->assertRedirect('/');

        $segunda = $this->enviarConGalleta('/salida');

        $this->assertSame(302, $segunda->getStatusCode());
        $this->assertSame('/', $this->rutaDe($segunda));
    }

    public function test_sesion_13_salir_sin_haber_ingresado_responde_igual(): void
    {
        $respuesta = $this->enviarConGalleta('/salida');

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/', $this->rutaDe($respuesta));
    }

    public function test_sesion_13_cada_persona_ve_solo_su_cuenta(): void
    {
        $this->iniciarSesion($this->usuario(['apodo' => 'Persona Alfa']));
        $galletaAlfa = $this->galleta;

        $this->galleta = [];
        $this->iniciarSesion($this->usuario(['apodo' => 'Persona Beta']));

        $beta = $this->textoVisible((string) $this->pedir('GET', '/')->getContent());
        $this->assertStringContainsString('Persona Beta', $beta);
        $this->assertStringNotContainsString('Persona Alfa', $beta);

        $this->galleta = $galletaAlfa;
        $alfa = $this->textoVisible((string) $this->pedir('GET', '/')->getContent());
        $this->assertStringContainsString('Persona Alfa', $alfa);
        $this->assertStringNotContainsString('Persona Beta', $alfa);
    }

    public function test_sesion_06_la_cookie_va_cifrada_y_no_lleva_el_identificador_en_claro(): void
    {
        $this->iniciarSesion($this->usuario());
        $nombre = $this->nombreDeCookieDeSesion();

        $id = $this->idDeSesion();

        $this->assertNotSame($id, $this->galleta[$nombre]);
        $this->assertStringNotContainsString($id, $this->galleta[$nombre]);
    }

    public function test_sesion_06_la_cookie_de_sesion_es_httponly_samesite_lax_y_sin_dominio(): void
    {
        config(['session.secure' => true]);

        $respuesta = $this->pedir('GET', '/registro');

        $cookies = array_values(array_filter(
            $respuesta->baseResponse->headers->getCookies(),
            fn ($c) => $c->getName() === $this->nombreDeCookieDeSesion()
        ));
        $this->assertCount(1, $cookies, 'La página con formulario debe iniciar la sesión');
        $cookie = $cookies[0];
        $this->assertTrue($cookie->isHttpOnly(), 'HttpOnly');
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()), 'SameSite=Lax');
        $this->assertNull($cookie->getDomain(), 'Sin Domain');
        $this->assertTrue($cookie->isSecure(), 'Secure cuando SESSION_SECURE_COOKIE es true');
    }

    public function test_sesion_06_la_sesion_dura_120_minutos_de_inactividad_y_se_renueva_con_el_uso(): void
    {
        $inicio = $this->congelar('2026-12-01 10:00:00');
        $this->iniciarSesion($this->usuario(['apodo' => 'Persona Propia']));

        $this->travelTo($inicio->copy()->addMinutes(119));
        $this->assertStringContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()), 'A los 119 minutos sigue');

        // El uso renovó la actividad: 119 minutos después de la última visita todavía no venció.
        $this->travelTo($inicio->copy()->addMinutes(119 + 119));
        $this->assertStringContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()), 'La actividad renueva el plazo');

        $this->travelTo($inicio->copy()->addMinutes(119 + 119 + 121));
        $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $this->pedir('GET', '/')->getContent()), 'A los 121 minutos sin uso venció');
    }

    public function test_sesion_17_la_tabla_de_sesiones_no_tiene_columnas_de_ip_ni_de_agente_de_usuario(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'payload', 'last_activity'],
            BaseDePruebas::columnas($this->app, 'sessions')
        );
    }

    public function test_sesion_06_un_pedido_con_una_cookie_inventada_no_da_acceso_ni_rompe(): void
    {
        $this->usuario(['apodo' => 'Persona Propia']);
        $this->galleta = [$this->nombreDeCookieDeSesion() => 'valor-inventado-que-no-esta-cifrado'];

        $respuesta = $this->pedir('GET', '/');

        $respuesta->assertOk();
        $this->assertStringNotContainsString('Persona Propia', $this->textoVisible((string) $respuesta->getContent()));
    }
}
