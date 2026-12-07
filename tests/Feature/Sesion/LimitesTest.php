<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 14, 15 y 16 de sesion.md, sin simultaneidad (esa está en SimultaneidadTest).
 * El reloj se controla con el viaje en el tiempo de Laravel.
 */
class LimitesTest extends TestCase
{
    use ConNavegador;

    private function ingresoFallido(string $correo, string $clave = 'clave-equivocada-1'): TestResponse
    {
        return $this->enviar('/ingreso', ['correo' => $correo, 'contrasena' => $clave]);
    }

    private function assertBloqueo429(TestResponse $respuesta, string $patron, int $segundosEsperados): void
    {
        $respuesta->assertStatus(429);
        $this->assertEqualsWithDelta($segundosEsperados, $this->reintentoEn($respuesta), 5, 'Retry-After es lo que falta para cerrar la ventana');
        $this->assertSame(1, preg_match($patron, $this->textoVisible((string) $respuesta->getContent()), $m), 'Falta el mensaje del contrato');
        $this->assertEqualsWithDelta($segundosEsperados / 60, (int) $m[1], 1, 'N minutos del mensaje');
    }

    public function test_sesion_14_el_pedido_31_de_registro_en_una_hora_recibe_429_con_retry_after(): void
    {
        $inicio = $this->congelar();

        // 15 pedidos inválidos y 15 válidos: todos cuentan, el resultado no importa.
        for ($i = 1; $i <= 15; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']))->assertRedirect('/registro');
        }
        for ($i = 1; $i <= 15; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['correo' => "persona{$i}@ejemplo.test", 'apodo' => "Persona {$i}"]))->assertRedirect('/');
        }
        $this->assertSame(15, User::count());

        $this->travelTo($inicio->copy()->addMinutes(10));
        $bloqueado = $this->enviar('/registro', $this->datosRegistro(['correo' => 'persona99@ejemplo.test']));

        $this->assertBloqueo429($bloqueado, Textos::LIMITE_REGISTRO, 3000);
        $this->assertSame(15, User::count(), 'El pedido bloqueado no crea cuenta');
    }

    public function test_sesion_14_un_pedido_invalido_tambien_recibe_429_cuando_se_pasa_el_tope(): void
    {
        $this->congelar();
        for ($i = 1; $i <= 30; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']))->assertStatus(302);
        }

        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']))->assertStatus(429);
    }

    public function test_sesion_14_la_ventana_de_registro_es_fija_y_se_reinicia_a_la_hora(): void
    {
        $inicio = $this->congelar();
        for ($i = 1; $i <= 30; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']))->assertStatus(302);
        }

        $this->travelTo($inicio->copy()->addMinutes(59)->addSeconds(30));
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']))->assertStatus(429);

        $this->travelTo($inicio->copy()->addMinutes(61));
        $this->enviar('/registro', $this->datosRegistro())->assertRedirect('/');
        $this->assertSame(1, User::count());
    }

    public function test_sesion_15_el_pedido_101_de_ingreso_en_15_minutos_recibe_429(): void
    {
        $inicio = $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        // Cada pedido usa un correo distinto: el tope por correo no interviene.
        for ($i = 1; $i <= 100; $i++) {
            $this->ingresoFallido("nadie{$i}@ejemplo.test")->assertRedirect('/ingreso');
        }

        $this->travelTo($inicio->copy()->addMinutes(5));
        // Aunque las credenciales sean correctas, el tope global gana.
        $bloqueado = $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA]);

        $this->assertBloqueo429($bloqueado, Textos::LIMITE_INGRESO, 600);
        $this->assertGuest();

        $this->travelTo($inicio->copy()->addMinutes(16));
        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');
    }

    public function test_sesion_15_los_pedidos_con_campos_vacios_tambien_cuentan_en_el_tope_global(): void
    {
        $this->congelar();
        for ($i = 1; $i <= 40; $i++) {
            $this->enviar('/ingreso', ['correo' => '', 'contrasena' => ''])->assertRedirect('/ingreso');
        }
        for ($i = 1; $i <= 60; $i++) {
            $this->ingresoFallido("nadie{$i}@ejemplo.test")->assertRedirect('/ingreso');
        }

        $this->enviar('/ingreso', ['correo' => '', 'contrasena' => ''])->assertStatus(429);
    }

    public function test_sesion_16_el_undecimo_intento_seguido_recibe_429_aunque_la_contrasena_sea_correcta(): void
    {
        $inicio = $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 1; $i <= 10; $i++) {
            $this->ingresoFallido($usuario->correo)
                ->assertRedirect('/ingreso')
                ->assertSessionHasErrors(['ingreso' => Textos::INGRESO_GENERICO]);
        }

        $this->travelTo($inicio->copy()->addMinutes(5));
        $bloqueado = $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA]);

        $this->assertBloqueo429($bloqueado, Textos::LIMITE_INGRESO, 600);
        // La contraseña correcta no se verifica cuando el correo está bloqueado.
        $this->assertGuest();
    }

    public function test_sesion_16_con_un_correo_inexistente_el_undecimo_intento_tambien_recibe_429(): void
    {
        $inicio = $this->congelar();

        for ($i = 1; $i <= 10; $i++) {
            $this->ingresoFallido('fantasma@ejemplo.test')->assertRedirect('/ingreso');
        }

        $this->travelTo($inicio->copy()->addMinutes(5));
        $this->assertBloqueo429($this->ingresoFallido('fantasma@ejemplo.test'), Textos::LIMITE_INGRESO, 600);
    }

    public function test_sesion_16_el_contador_por_correo_usa_el_correo_normalizado(): void
    {
        $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 1; $i <= 5; $i++) {
            $this->ingresoFallido('PERSONA@EJEMPLO.TEST')->assertRedirect('/ingreso');
            $this->ingresoFallido('  persona@ejemplo.test ')->assertRedirect('/ingreso');
        }

        $this->ingresoFallido($usuario->correo)->assertStatus(429);
    }

    public function test_sesion_16_la_ventana_por_correo_se_reinicia_a_los_15_minutos(): void
    {
        $inicio = $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);
        for ($i = 1; $i <= 10; $i++) {
            $this->ingresoFallido($usuario->correo);
        }
        $this->ingresoFallido($usuario->correo)->assertStatus(429);

        $this->travelTo($inicio->copy()->addMinutes(16));

        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');
    }

    public function test_sesion_16_un_ingreso_correcto_antes_del_limite_reinicia_solo_ese_correo(): void
    {
        $this->congelar();
        $ana = $this->usuario(['correo' => 'ana@ejemplo.test']);
        $beto = $this->usuario(['correo' => 'beto@ejemplo.test']);

        for ($i = 1; $i <= 5; $i++) {
            $this->ingresoFallido($beto->correo)->assertRedirect('/ingreso');
        }
        for ($i = 1; $i <= 9; $i++) {
            $this->ingresoFallido($ana->correo)->assertRedirect('/ingreso');
        }
        $this->enviar('/ingreso', ['correo' => $ana->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');

        // Ana empieza de cero: 10 intentos más, y el undécimo se bloquea.
        for ($i = 1; $i <= 10; $i++) {
            $this->ingresoFallido($ana->correo)->assertRedirect('/ingreso');
        }
        $this->ingresoFallido($ana->correo)->assertStatus(429);

        // Beto no se reinició: llevaba 5, le quedan 5.
        for ($i = 1; $i <= 5; $i++) {
            $this->ingresoFallido($beto->correo)->assertRedirect('/ingreso');
        }
        $this->ingresoFallido($beto->correo)->assertStatus(429);
    }

    public function test_sesion_16_los_pedidos_con_campos_vacios_no_cuentan_contra_el_correo(): void
    {
        $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 1; $i <= 12; $i++) {
            $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => ''])->assertRedirect('/ingreso');
        }

        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');
    }
}
