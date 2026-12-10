<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 2 a 9 de sesion.md: el recorrido del registro y sus límites exactos.
 */
class RegistroTest extends TestCase
{
    use ConNavegador;

    public function test_sesion_02_un_registro_valido_redirige_al_inicio_y_el_inicio_muestra_el_apodo(): void
    {
        $this->sesionEnBase();

        $respuesta = $this->enviarConGalleta('/registro', $this->datosRegistro(['apodo' => '  Jugadora Ficticia  ']));

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/', $this->rutaDe($respuesta));

        $usuario = User::where('correo', 'jugadora.ficticia@ejemplo.test')->first();
        $this->assertNotNull($usuario, 'La cuenta debe existir');
        $this->assertSame('Jugadora Ficticia', $usuario->apodo, 'El apodo se recorta');
        $this->assertSame('jugador', $usuario->rol);
        $this->assertNotSame(Textos::CLAVE_USUARIO, $usuario->password);
        $this->assertTrue(Hash::check(Textos::CLAVE_USUARIO, $usuario->password));
        $this->assertStringStartsWith('$2y$', $usuario->password, 'Hash bcrypt');

        $inicio = $this->pedir('GET', '/');
        $inicio->assertOk();
        $texto = $this->textoVisible((string) $inicio->getContent());
        $this->assertStringContainsString('Jugadora Ficticia', $texto);
        $this->assertStringContainsString(Textos::REGISTRO_OK, $texto);
    }

    public function test_sesion_02_los_campos_extra_se_ignoran_y_no_dan_rol_de_administrador(): void
    {
        $this->enviar('/registro', $this->datosRegistro(['rol' => 'administrador', 'id' => 999, 'password' => 'otra-cosa-1234']))
            ->assertRedirect('/');

        $usuario = User::where('correo', 'jugadora.ficticia@ejemplo.test')->firstOrFail();
        $this->assertSame('jugador', $usuario->rol);
        $this->assertNotSame(999, $usuario->id);
        $this->assertTrue(Hash::check(Textos::CLAVE_USUARIO, $usuario->password), 'La contraseña sale de "contrasena", no de otro campo');
    }

    public function test_sesion_02_un_registro_valido_deja_el_aviso_de_cuenta_creada_en_la_sesion(): void
    {
        $this->enviar('/registro', $this->datosRegistro())
            ->assertRedirect('/')
            ->assertSessionHas('mensaje', Textos::REGISTRO_OK);
        $this->assertAuthenticated();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function apodosInvalidos(): array
    {
        return [
            'dos caracteres' => ['ab'],
            'treinta y un caracteres' => [str_repeat('a', 31)],
            'vacío' => [''],
            'solo espacios' => ['     '],
            'con símbolos de HTML' => ['ab<script>'],
            'con arroba y signos' => ['a@b<'],
        ];
    }

    #[DataProvider('apodosInvalidos')]
    public function test_sesion_02_un_apodo_invalido_se_rechaza_con_el_mensaje_del_contrato(string $apodo): void
    {
        $this->enviar('/registro', $this->datosRegistro(['apodo' => $apodo]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['apodo' => Textos::APODO]);

        $this->assertSame(0, User::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function apodosValidos(): array
    {
        return [
            'tres caracteres' => ['Ab1', 'Ab1'],
            'treinta caracteres' => [str_repeat('a', 30), str_repeat('a', 30)],
            'con los signos permitidos' => ['a_b-c.d e', 'a_b-c.d e'],
            'con espacios alrededor' => ['  Trim  ', 'Trim'],
            // D-095: un apodo repetido ya no se acepta; ese caso está en ApodoUnicoTest (criterios 32 a 33a).
        ];
    }

    #[DataProvider('apodosValidos')]
    public function test_sesion_02_un_apodo_valido_se_acepta_y_se_guarda_recortado(string $apodo, string $guardado): void
    {
        $this->usuario(['apodo' => 'Jugadora Ficticia']);

        $this->enviar('/registro', $this->datosRegistro(['apodo' => $apodo]))->assertRedirect('/');

        $this->assertDatabaseHas('users', ['correo' => 'jugadora.ficticia@ejemplo.test', 'apodo' => $guardado]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function correosRechazados(): array
    {
        return [
            'otro dominio' => ['alguien@example.com'],
            'subdominio' => ['x@mail.ejemplo.test'],
            'sufijo después del dominio' => ['x@ejemplo.test.com'],
            'prefijo antes del dominio' => ['x@miejemplo.test'],
            'otra terminación' => ['x@ejemplo.tes'],
            'sin parte local' => ['@ejemplo.test'],
            'sin arroba' => ['xejemplo.test'],
            'dos arrobas' => ['a@b@ejemplo.test'],
            'espacio adentro' => ['a b@ejemplo.test'],
            'parte local de 65 caracteres' => [str_repeat('a', 65).'@ejemplo.test'],
            'carácter no permitido' => ['a!b@ejemplo.test'],
            'letra con tilde' => ['ñ@ejemplo.test'],
            'más de 254 caracteres' => [str_repeat('a', 250).'@ejemplo.test'],
            'vacío' => [''],
        ];
    }

    #[DataProvider('correosRechazados')]
    public function test_sesion_03_un_correo_fuera_de_ejemplo_test_se_rechaza(string $correo): void
    {
        $this->enviar('/registro', $this->datosRegistro(['correo' => $correo]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['correo' => Textos::CORREO]);

        $this->assertSame(0, User::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function correosAceptados(): array
    {
        return [
            'en mayúsculas' => ['A@EJEMPLO.TEST', 'a@ejemplo.test'],
            'con espacios alrededor' => ['  b@ejemplo.test  ', 'b@ejemplo.test'],
            'parte local de 64 caracteres' => [str_repeat('a', 64).'@ejemplo.test', str_repeat('a', 64).'@ejemplo.test'],
            'con los símbolos permitidos' => ['a.b_c+d-e@ejemplo.test', 'a.b_c+d-e@ejemplo.test'],
            'mayúsculas mezcladas' => ['Jugadora.Ficticia@Ejemplo.Test', 'jugadora.ficticia@ejemplo.test'],
        ];
    }

    #[DataProvider('correosAceptados')]
    public function test_sesion_03_un_correo_de_ejemplo_test_se_acepta_y_se_guarda_en_minusculas(string $correo, string $guardado): void
    {
        $this->enviar('/registro', $this->datosRegistro(['correo' => $correo]))->assertRedirect('/');

        $this->assertSame([$guardado], User::pluck('correo')->all());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function fechasRechazadas(): array
    {
        // Hora fijada en la prueba: 2026-12-01 12:00 UTC.
        return [
            '17 años y 364 días' => ['2008-12-02', 'menor', '2026-12-01 12:00:00'],
            'nacida hoy' => ['2026-12-01', 'menor', '2026-12-01 12:00:00'],
            'contrato: 2015-01-01' => ['2015-01-01', 'menor', '2026-12-01 12:00:00'],
            'mañana (futura)' => ['2026-12-02', 'invalida', '2026-12-01 12:00:00'],
            'inexistente 31 de febrero' => ['2000-02-31', 'invalida', '2026-12-01 12:00:00'],
            'mes 13' => ['2000-13-01', 'invalida', '2026-12-01 12:00:00'],
            'antes de 1900' => ['1899-12-31', 'invalida', '2026-12-01 12:00:00'],
            'con barras' => ['17/05/1990', 'invalida', '2026-12-01 12:00:00'],
            'sin ceros' => ['1990-5-7', 'invalida', '2026-12-01 12:00:00'],
            'texto' => ['no-es-una-fecha', 'invalida', '2026-12-01 12:00:00'],
            'la edad se mide en UTC: 00:00 UTC' => ['2008-12-02', 'menor', '2026-12-01 00:00:00'],
            'la edad se mide en UTC: 23:59 UTC' => ['2008-12-02', 'menor', '2026-12-01 23:59:59'],
        ];
    }

    #[DataProvider('fechasRechazadas')]
    public function test_sesion_04_una_fecha_que_no_da_18_anos_o_no_es_valida_se_rechaza(string $fecha, string $motivo, string $ahora): void
    {
        $this->congelar($ahora);
        $esperado = $motivo === 'menor' ? Textos::MENOR_DE_18 : Textos::FECHA_INVALIDA;

        $this->enviar('/registro', $this->datosRegistro(['fecha_nacimiento' => $fecha]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['fecha_nacimiento' => $esperado]);

        $this->assertSame(0, User::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fechasAceptadas(): array
    {
        return [
            '18 cumplidos hoy' => ['2008-12-01', '2026-12-01 12:00:00'],
            '18 cumplidos ayer' => ['2008-11-30', '2026-12-01 12:00:00'],
            'primer día permitido: 1900-01-01' => ['1900-01-01', '2026-12-01 12:00:00'],
            'la edad se mide en UTC: 02:00 UTC (todavía ayer en Argentina)' => ['2008-12-01', '2026-12-01 02:00:00'],
            'la edad se mide en UTC: 23:59 UTC' => ['2008-12-01', '2026-12-01 23:59:59'],
        ];
    }

    #[DataProvider('fechasAceptadas')]
    public function test_sesion_04_una_fecha_con_18_anos_cumplidos_se_acepta(string $fecha, string $ahora): void
    {
        $this->congelar($ahora);

        $this->enviar('/registro', $this->datosRegistro(['fecha_nacimiento' => $fecha]))->assertRedirect('/');

        $this->assertSame(1, User::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function contrasenas(): array
    {
        $emoji = "\u{1F600}";

        return [
            '7 caracteres: corta' => ['abcdefg', 'corta'],
            '8 caracteres: ok' => ['abcdefgh', 'ok'],
            '8 letras ñ (16 bytes): ok' => [str_repeat('ñ', 8), 'ok'],
            '7 emojis (28 bytes, 7 caracteres): corta' => [str_repeat($emoji, 7), 'corta'],
            '8 emojis (32 bytes): ok' => [str_repeat($emoji, 8), 'ok'],
            '72 bytes: ok' => [str_repeat('a', 72), 'ok'],
            '36 letras ñ (72 bytes): ok' => [str_repeat('ñ', 36), 'ok'],
            '73 bytes: larga' => [str_repeat('a', 73), 'larga'],
            '37 letras ñ (74 bytes): larga' => [str_repeat('ñ', 37), 'larga'],
            'UTF-8 inválido' => ["\xC3\x28abcdefgh", 'invalida'],
            'byte nulo' => ["abcdefg\0hij", 'invalida'],
        ];
    }

    #[DataProvider('contrasenas')]
    public function test_sesion_05_limites_de_la_contrasena_en_caracteres_y_en_bytes(string $clave, string $resultado): void
    {
        $respuesta = $this->enviar('/registro', $this->datosRegistro(['contrasena' => $clave]));

        if ($resultado === 'ok') {
            $respuesta->assertRedirect('/');
            $usuario = User::firstOrFail();
            $this->assertTrue(Hash::check($clave, $usuario->password), 'El hash corresponde a la contraseña completa');

            return;
        }

        $mensajes = ['corta' => Textos::CLAVE_CORTA, 'larga' => Textos::CLAVE_LARGA, 'invalida' => Textos::CLAVE_INVALIDA];
        $respuesta->assertRedirect('/registro')->assertSessionHasErrors(['contrasena' => $mensajes[$resultado]]);
        $this->assertSame(0, User::count());
    }

    public function test_sesion_05_la_contrasena_y_su_confirmacion_deben_coincidir(): void
    {
        $this->enviar('/registro', $this->datosRegistro(['contrasena_confirmation' => 'otra-clave-1234']))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['contrasena_confirmation' => Textos::CLAVE_CONFIRMACION]);

        $this->assertSame(0, User::count());
    }

    public function test_sesion_06_una_contrasena_con_espacios_se_guarda_tal_cual(): void
    {
        $clave = '  clave con espacios  ';
        $this->enviar('/registro', $this->datosRegistro(['contrasena' => $clave]))->assertRedirect('/');

        $usuario = User::firstOrFail();
        $this->assertTrue(Hash::check($clave, $usuario->password), 'Se guardó con los espacios');
        $this->assertFalse(Hash::check('clave con espacios', $usuario->password), 'No se guardó recortada');

        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => $clave])->assertRedirect('/');
        $this->assertAuthenticated();

        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => 'clave con espacios'])
            ->assertRedirect('/ingreso')
            ->assertSessionHasErrors(['ingreso' => Textos::INGRESO_GENERICO]);
        $this->assertGuest();
    }

    public function test_sesion_06_la_confirmacion_tampoco_se_recorta(): void
    {
        $this->enviar('/registro', $this->datosRegistro([
            'contrasena' => '  clave con espacios  ',
            'contrasena_confirmation' => 'clave con espacios',
        ]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['contrasena_confirmation' => Textos::CLAVE_CONFIRMACION]);

        $this->assertSame(0, User::count());
    }

    public function test_sesion_08_sin_aceptar_las_reglas_el_registro_se_rechaza(): void
    {
        foreach ([['acepta_reglas' => '0'], ['acepta_reglas' => '']] as $cambio) {
            $this->enviar('/registro', $this->datosRegistro($cambio))
                ->assertRedirect('/registro')
                ->assertSessionHasErrors(['acepta_reglas' => Textos::REGLAS]);
        }

        $datos = $this->datosRegistro();
        unset($datos['acepta_reglas']);
        $this->enviar('/registro', $datos)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['acepta_reglas' => Textos::REGLAS]);

        $this->assertSame(0, User::count());
    }

    public function test_sesion_08_al_aceptar_las_reglas_se_guardan_la_version_y_el_momento(): void
    {
        $ahora = $this->congelar('2026-12-01 15:00:00');

        $this->enviar('/registro', $this->datosRegistro())->assertRedirect('/');

        $usuario = User::firstOrFail();
        $this->assertSame('v1', $usuario->reglas_uso_version);
        $this->assertSame(config('demo.reglas_uso_version'), $usuario->reglas_uso_version);
        $this->assertEqualsWithDelta($ahora->getTimestamp(), $usuario->reglas_uso_aceptadas_en->getTimestamp(), 5);
        $this->assertEqualsWithDelta($ahora->getTimestamp(), $usuario->mayor_de_18_confirmado_en->getTimestamp(), 5);
    }

    public function test_sesion_02_ante_un_error_se_devuelven_los_valores_menos_contrasenas_y_fecha(): void
    {
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x', 'correo' => 'conservado@ejemplo.test']))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors('apodo')
            ->assertSessionHas('_old_input.correo', 'conservado@ejemplo.test')
            ->assertSessionMissing('_old_input.contrasena')
            ->assertSessionMissing('_old_input.contrasena_confirmation')
            ->assertSessionMissing('_old_input.fecha_nacimiento');
    }

    public function test_sesion_02_un_correo_ya_registrado_en_otras_mayusculas_se_rechaza_con_su_mensaje(): void
    {
        $existente = $this->usuario(['correo' => 'jugadora.ficticia@ejemplo.test', 'apodo' => 'Cuenta Original']);
        $hashOriginal = $existente->password;

        $this->enviar('/registro', $this->datosRegistro(['correo' => 'JUGADORA.Ficticia@Ejemplo.Test', 'apodo' => 'Intrusa']))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['correo' => Textos::CORREO_REGISTRADO]);

        $this->assertSame(1, User::count());
        $this->assertSame('Cuenta Original', $existente->fresh()->apodo);
        $this->assertSame($hashOriginal, $existente->fresh()->password, 'No se pisa la cuenta existente');
        $this->assertGuest();
    }

    public function test_sesion_02_repetir_el_pedido_de_registro_no_crea_dos_cuentas(): void
    {
        $this->sesionEnBase();
        $token = $this->obtenerToken();
        $galletaOriginal = $this->galleta;
        $datos = $this->datosRegistro() + ['_token' => $token];

        $primero = $this->pedir('POST', '/registro', $datos);
        $this->galleta = $galletaOriginal; // doble clic: el segundo pedido sale con la cookie anterior
        $segundo = $this->pedir('POST', '/registro', $datos);

        $this->assertSame(302, $primero->getStatusCode());
        $this->assertContains($segundo->getStatusCode(), [302, 419], 'El segundo pedido redirige o, con la cookie anterior, da 419 (contrato, sesion.md 4)');
        $this->assertSame(1, User::count());
    }

    public function test_sesion_09_la_base_no_tiene_ninguna_columna_con_la_fecha_de_nacimiento(): void
    {
        $this->assertEqualsCanonicalizing([
            'id', 'apodo', 'codigo_amigo', 'correo', 'password', 'rol', 'mayor_de_18_confirmado_en',
            'reglas_uso_version', 'reglas_uso_aceptadas_en', 'created_at', 'updated_at',
            'apodo_cambiado_en', // perfil-e-historial.md 4.2: fecha del último cambio de apodo
        ], BaseDePruebas::columnas($this->app, 'users'));

        // En cualquier tabla: ninguna columna que hable de nacimiento, cumpleaños o edad. Las columnas de otras
        // fechas (por ejemplo torneos.fecha_inicio, ficticia e informativa) son legítimas.
        $patronDeNacimiento = '/nacim|birth|cumple|(^|_)(dob|nac|edad)(_|$)/i';
        foreach (BaseDePruebas::tablas($this->app) as $tabla) {
            foreach (BaseDePruebas::columnas($this->app, $tabla) as $columna) {
                $this->assertDoesNotMatchRegularExpression($patronDeNacimiento, $columna, "{$tabla}.{$columna}");
                if ($tabla === 'users') {
                    // En la tabla de cuentas, cualquier columna "fecha..." podría ser la de nacimiento.
                    $this->assertDoesNotMatchRegularExpression('/fecha/i', $columna, "{$tabla}.{$columna}");
                }
            }
        }

        // Si alguien agrega una columna de nacimiento en cualquier tabla, el patrón la detecta.
        foreach (['fecha_nacimiento', 'nacimiento', 'birthdate', 'birth_date', 'dob', 'fecha_nac', 'nac', 'cumpleanos', 'edad', 'edad_aprox'] as $columnaProhibida) {
            $this->assertMatchesRegularExpression($patronDeNacimiento, $columnaProhibida, "El patrón debe detectar {$columnaProhibida}");
        }
        foreach (['fecha_inicio', 'creado_en', 'aceptado_en', 'publicado_en', 'created_at', 'updated_at', 'finish_reason', 'neuronas'] as $columnaLegitima) {
            $this->assertDoesNotMatchRegularExpression($patronDeNacimiento, $columnaLegitima, "El patrón no debe rechazar {$columnaLegitima}");
        }
    }

    public function test_sesion_09_la_fecha_no_se_guarda_en_ninguna_tabla_ni_en_la_sesion(): void
    {
        $this->sesionEnBase();
        $this->congelar('2026-12-01 12:00:00');

        // Un registro válido y uno rechazado por edad (el rechazo devuelve los valores a la sesión).
        $this->enviarConGalleta('/registro', $this->datosRegistro(['fecha_nacimiento' => '1987-03-09']))->assertRedirect('/');
        $this->galleta = [];
        $this->enviarConGalleta('/registro', $this->datosRegistro(['correo' => 'otra@ejemplo.test', 'fecha_nacimiento' => '2015-04-21']));

        $todo = BaseDePruebas::volcar($this->app);
        $this->assertNotEmpty($todo);
        foreach (['1987-03-09', '19870309', '09/03/1987', '2015-04-21', '20150421'] as $fecha) {
            $this->assertStringNotContainsString($fecha, $todo, "La fecha {$fecha} no puede estar guardada");
        }
    }
}
