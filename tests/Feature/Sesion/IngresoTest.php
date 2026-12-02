<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 7 y 12 de sesion.md y el recorrido del ingreso (sección 5 del contrato).
 */
class IngresoTest extends TestCase
{
    use ConNavegador;

    private function intentoFallido(string $caso): TestResponse
    {
        return match ($caso) {
            'correo inexistente' => $this->enviar('/ingreso', ['correo' => 'nadie@ejemplo.test', 'contrasena' => UserFactory::CLAVE_DE_PRUEBA]),
            'clave incorrecta' => $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => 'clave-equivocada-1']),
            'clave de 73 bytes' => $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => str_repeat('a', 73)]),
            'clave de 74 bytes (37 ñ)' => $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => str_repeat('ñ', 37)]),
        };
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function casosFallidos(): array
    {
        return [
            'correo inexistente' => ['correo inexistente'],
            'clave incorrecta' => ['clave incorrecta'],
            'clave de 73 bytes' => ['clave de 73 bytes'],
            'clave de 74 bytes (37 ñ)' => ['clave de 74 bytes (37 ñ)'],
        ];
    }

    #[DataProvider('casosFallidos')]
    public function test_sesion_12_un_ingreso_fallido_da_302_a_ingreso_con_el_mensaje_generico(string $caso): void
    {
        $this->usuario(['correo' => 'persona@ejemplo.test']);

        $this->intentoFallido($caso)
            ->assertRedirect('/ingreso')
            ->assertSessionHasErrors(['ingreso' => Textos::INGRESO_GENERICO]);

        $this->assertSame(['ingreso'], array_keys($this->erroresDe()), 'Solo el error general: no delata qué campo falló');
        $this->assertGuest();
    }

    public function test_sesion_12_y_7_todos_los_ingresos_fallidos_dan_exactamente_la_misma_respuesta(): void
    {
        $this->usuario(['correo' => 'persona@ejemplo.test']);

        $vistos = [];
        foreach (array_keys(self::casosFallidos()) as $caso) {
            $respuesta = $this->intentoFallido($caso);
            $vistos[$caso] = [$respuesta->getStatusCode(), $this->rutaDe($respuesta), $this->erroresDe()];
        }

        $this->assertCount(1, array_unique(array_map('serialize', $vistos)), 'Las cuatro respuestas deben ser idénticas: '.implode(' | ', array_keys($vistos)));
    }

    public function test_sesion_07_una_contrasena_de_mas_de_72_bytes_no_se_trunca_para_coincidir(): void
    {
        $this->usuario(['correo' => 'persona@ejemplo.test', 'password' => str_repeat('a', 72)]);

        $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => str_repeat('a', 73)])
            ->assertRedirect('/ingreso')
            ->assertSessionHasErrors(['ingreso' => Textos::INGRESO_GENERICO]);
        $this->assertGuest();

        $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => str_repeat('a', 72)])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_sesion_02_un_ingreso_correcto_redirige_al_inicio_que_muestra_el_apodo(): void
    {
        $this->sesionEnBase();
        $usuario = $this->usuario(['apodo' => 'Persona Propia']);

        $respuesta = $this->iniciarSesion($usuario);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/', $this->rutaDe($respuesta));
        $texto = $this->textoVisible((string) $this->pedir('GET', '/')->getContent());
        $this->assertStringContainsString('Persona Propia', $texto);
    }

    public function test_sesion_12_el_correo_se_normaliza_igual_que_en_el_registro(): void
    {
        $this->usuario(['correo' => 'persona@ejemplo.test']);

        $this->enviar('/ingreso', ['correo' => '  PERSONA@Ejemplo.TEST ', 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');

        $this->assertAuthenticated();
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function camposVacios(): array
    {
        return [
            'los dos vacíos' => [['correo' => '', 'contrasena' => '']],
            'sin contraseña' => [['correo' => 'persona@ejemplo.test', 'contrasena' => '']],
            'sin correo' => [['correo' => '', 'contrasena' => 'algo-1234']],
            'correo de solo espacios' => [['correo' => '   ', 'contrasena' => 'algo-1234']],
        ];
    }

    /**
     * @param  array<string, string>  $datos
     */
    #[DataProvider('camposVacios')]
    public function test_sesion_12_los_campos_vacios_redirigen_a_ingreso_con_el_aviso_de_completar(array $datos): void
    {
        $this->usuario(['correo' => 'persona@ejemplo.test']);

        $this->enviar('/ingreso', $datos)->assertRedirect('/ingreso');

        $this->assertContains(Textos::CAMPOS_VACIOS, $this->mensajesDeError());
        $this->assertGuest();
    }

    public function test_sesion_12_un_correo_de_mas_de_254_caracteres_no_rompe_el_ingreso(): void
    {
        $respuesta = $this->enviar('/ingreso', ['correo' => str_repeat('a', 250).'@ejemplo.test', 'contrasena' => 'algo-1234']);

        $respuesta->assertRedirect('/ingreso');
        $this->assertNotEmpty($this->erroresDe());
        $this->assertGuest();
    }

    public function test_sesion_12_un_ingreso_correcto_con_el_resto_de_cuentas_intactas(): void
    {
        $uno = $this->usuario(['correo' => 'uno@ejemplo.test', 'apodo' => 'Persona Uno']);
        $dos = $this->usuario(['correo' => 'dos@ejemplo.test', 'apodo' => 'Persona Dos']);

        $this->enviar('/ingreso', ['correo' => $uno->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');

        $this->assertAuthenticatedAs($uno);
        $this->assertSame(2, User::count());
        $this->assertNotSame($dos->id, auth()->id());
    }
}
