<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\Support\Concurrencia;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 32 a 38 y 33a de sesion.md (D-095): el apodo es único sin distinguir mayúsculas.
 * Todas las cuentas son ficticias. Los apodos se comparan con lower() en la base y se guardan normalizados.
 */
class ApodoUnicoTest extends TestCase
{
    use ConNavegador;

    private const APODO_EN_USO = 'Ese apodo ya está en uso. Elegí otro.';

    private const CORREO_DE_LA_PRIMERA = 'primera.cuenta@ejemplo.test';

    private function conApodo(string $apodo): User
    {
        return $this->usuario(['apodo' => $apodo, 'correo' => self::CORREO_DE_LA_PRIMERA]);
    }

    /**
     * Registro con otro correo y el apodo pedido (sesión en memoria, una persona nueva por llamada).
     */
    private function registrarApodo(string $apodo, string $correo = 'segunda.cuenta@ejemplo.test'): \Illuminate\Testing\TestResponse
    {
        return $this->enviar('/registro', $this->datosRegistro(['apodo' => $apodo, 'correo' => $correo]));
    }

    private function afirmarApodoEnUso(\Illuminate\Testing\TestResponse $respuesta): void
    {
        $respuesta->assertStatus(302)
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['apodo' => self::APODO_EN_USO]);
        $this->assertGuest();
    }

    // ---- Criterio 32 ----

    public function test_criterio_32_un_apodo_repetido_se_rechaza_con_el_mensaje_del_contrato_y_no_crea_cuenta(): void
    {
        $this->conApodo('Jugadora Ficticia');

        $respuesta = $this->registrarApodo('Jugadora Ficticia');

        $this->afirmarApodoEnUso($respuesta);
        $respuesta->assertSessionDoesntHaveErrors(['correo']);
        $this->assertSame(1, User::count(), 'No se creó otra cuenta');
        $this->assertSame(0, User::where('correo', 'segunda.cuenta@ejemplo.test')->count());
    }

    public function test_criterio_32_el_rechazo_conserva_lo_escrito_salvo_contrasenas_y_fecha(): void
    {
        $this->conApodo('Jugadora Ficticia');

        $this->registrarApodo('Jugadora Ficticia')
            ->assertSessionHas('_old_input.apodo', 'Jugadora Ficticia')
            ->assertSessionHas('_old_input.correo', 'segunda.cuenta@ejemplo.test')
            ->assertSessionMissing('_old_input.contrasena')
            ->assertSessionMissing('_old_input.contrasena_confirmation')
            ->assertSessionMissing('_old_input.fecha_nacimiento');
    }

    public function test_criterio_32_la_pagina_del_formulario_muestra_el_mensaje_con_el_codigo_apodo_tomado(): void
    {
        // El contrato de sesión no define data-error para /registro: solo se verifica el mensaje visible.
        $this->sesionEnBase();
        $this->conApodo('Jugadora Ficticia');

        $respuesta = $this->enviarConGalleta('/registro', $this->datosRegistro(['apodo' => 'Jugadora Ficticia', 'correo' => 'segunda.cuenta@ejemplo.test']));
        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertSame('/registro', $this->rutaDe($respuesta));

        $pagina = $this->pedir('GET', '/registro');
        $pagina->assertOk();
        $html = (string) $pagina->getContent();
        $this->assertStringContainsString(self::APODO_EN_USO, $this->textoVisible($html));
        $this->assertStringNotContainsString(Textos::CORREO_REGISTRADO, $this->textoVisible($html));
        $this->assertSame(1, User::count());
    }

    // ---- Criterio 33 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function mismaPalabraConOtrasMayusculas(): array
    {
        return [
            'todo en minúsculas' => ['jugadora ficticia'],
            'todo en mayúsculas' => ['JUGADORA FICTICIA'],
            'mayúsculas mezcladas' => ['jUGADORA fICTICIA'],
        ];
    }

    #[DataProvider('mismaPalabraConOtrasMayusculas')]
    public function test_criterio_33_el_mismo_apodo_con_otras_mayusculas_se_rechaza_y_el_guardado_conserva_las_suyas(string $intento): void
    {
        $existente = $this->conApodo('Jugadora Ficticia');

        $this->afirmarApodoEnUso($this->registrarApodo($intento));

        $this->assertSame(1, User::count());
        $this->assertSame('Jugadora Ficticia', $existente->fresh()->apodo, 'El apodo guardado conserva sus mayúsculas originales');
    }

    public function test_criterio_33_un_apodo_distinto_se_acepta_junto_al_existente(): void
    {
        $this->conApodo('Jugadora Ficticia');

        $this->registrarApodo('Jugadora Ficticia 2')->assertRedirect('/');

        $this->assertEqualsCanonicalizing(['Jugadora Ficticia', 'Jugadora Ficticia 2'], User::pluck('apodo')->all());
        $this->assertAuthenticated();
    }

    // ---- Criterio 33a ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function variantesDeAnaPerez(): array
    {
        return [
            'dos espacios adentro' => ['Ana  Pérez'],
            'espacios alrededor' => [' Ana Pérez '],
            'varios espacios adentro y alrededor' => ["  Ana     Pérez  "],
            'dos espacios y otras mayúsculas' => ['ANA  PÉREZ'],
        ];
    }

    #[DataProvider('variantesDeAnaPerez')]
    public function test_criterio_33a_los_espacios_extra_no_crean_un_apodo_distinto(string $intento): void
    {
        $this->conApodo('Ana Pérez');

        $this->afirmarApodoEnUso($this->registrarApodo($intento));

        $this->assertSame(1, User::count());
    }

    public function test_criterio_33a_los_espacios_internos_repetidos_se_guardan_como_uno_solo(): void
    {
        $this->registrarApodo('  Beto   Díaz ')->assertRedirect('/');

        $this->assertSame(['Beto Díaz'], User::pluck('apodo')->all());
    }

    public function test_criterio_33a_las_tildes_cuentan_ana_perez_sin_tilde_se_acepta_junto_a_ana_perez(): void
    {
        $this->conApodo('Ana Pérez');

        $this->registrarApodo('Ana Perez')->assertRedirect('/');

        $this->assertEqualsCanonicalizing(['Ana Pérez', 'Ana Perez'], User::pluck('apodo')->all());
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function largosNormalizados(): array
    {
        $a15 = str_repeat('a', 15);

        return [
            '33 caracteres escritos que son 29 al normalizar: se acepta' => [$a15.'     '.str_repeat('a', 13), $a15.' '.str_repeat('a', 13)],
            '30 al normalizar justo: se acepta' => [$a15.'   '.str_repeat('a', 14), $a15.' '.str_repeat('a', 14)],
            '31 al normalizar: se rechaza' => [$a15.'  '.str_repeat('a', 16), null],
            '6 escritos que son 3 al normalizar: se acepta' => ['a    b', 'a b'],
            '2 al recortar: se rechaza' => ['ab     ', null],
            '2 con espacios adentro y alrededor: se rechaza' => ['  a    ', null],
        ];
    }

    #[DataProvider('largosNormalizados')]
    public function test_criterio_33a_el_largo_de_3_a_30_se_cuenta_despues_de_normalizar(string $escrito, ?string $guardado): void
    {
        $respuesta = $this->registrarApodo($escrito);

        if ($guardado === null) {
            $respuesta->assertRedirect('/registro')->assertSessionHasErrors(['apodo' => Textos::APODO]);
            $this->assertSame(0, User::count());

            return;
        }

        $respuesta->assertRedirect('/');
        $this->assertSame([$guardado], User::pluck('apodo')->all());
    }

    // ---- Criterio 34 ----

    /**
     * @return array<string, array{0: int}>
     */
    public static function cantidadesSimultaneas(): array
    {
        return ['dos pedidos' => [2], 'diez pedidos' => [10]];
    }

    #[DataProvider('cantidadesSimultaneas')]
    public function test_criterio_34_registros_simultaneos_con_el_mismo_apodo_dejan_una_sola_cuenta_y_nunca_500(int $cantidad): void
    {
        $variantes = ['Carrera Uno', 'CARRERA UNO', 'carrera uno', 'Carrera  Uno', 'cARRERA uNO'];
        $trabajos = [];
        for ($p = 0; $p < $cantidad; $p++) {
            $correo = "carrera.apodo{$p}@ejemplo.test";
            $trabajos[] = ['pedidos' => [[
                'pagina' => '/registro',
                'ruta' => '/registro',
                'seguir' => true,
                'etiqueta' => $correo,
                'buscar' => [self::APODO_EN_USO, Textos::CORREO_REGISTRADO],
                'datos' => $this->datosRegistro(['correo' => $correo, 'apodo' => $variantes[$p % count($variantes)]]),
            ]]];
        }

        $salidas = Concurrencia::ejecutar($this->app, 'http', $trabajos);

        $resultados = [];
        foreach ($salidas as $indice => $salida) {
            $this->assertNotEmpty($salida['salida']['resultados'] ?? [], "El proceso {$indice} no devolvió resultados (código ".var_export($salida['codigo'], true).')');
            array_push($resultados, ...$salida['salida']['resultados']);
        }

        $this->assertCount($cantidad, $resultados);
        foreach ($resultados as $r) {
            $this->assertNotContains($r['estado'], [500, 503], 'Nunca un error del servidor');
            $this->assertSame(302, $r['estado']);
        }
        $ganadores = array_filter($resultados, fn ($r) => $r['ruta'] === '/');
        $perdedores = array_filter($resultados, fn ($r) => $r['ruta'] === '/registro');
        $this->assertCount(1, $ganadores, 'Una sola cuenta entra');
        $this->assertCount($cantidad - 1, $perdedores, 'Los demás vuelven al formulario');
        foreach ($perdedores as $r) {
            $this->assertSame([self::APODO_EN_USO], $r['hallados'], 'Reciben el mensaje de apodo, y no el de correo');
        }

        $this->assertSame(1, User::count(), 'Exactamente una cuenta en la base');
        $this->assertSame(1, DB::table('users')->whereRaw('lower(apodo) = ?', ['carrera uno'])->count());
        $this->assertSame([$ganadores[array_key_first($ganadores)]['etiqueta']], User::pluck('correo')->all(), 'La cuenta es la del pedido que entró');
    }

    // ---- Criterio 35 ----

    public function test_criterio_35a_apodo_tomado_y_correo_nuevo_da_el_mensaje_de_apodo_sin_nombrar_el_correo(): void
    {
        $this->conApodo('Jugadora Ficticia');
        $correoNuevo = 'correo.nuevo.escrito@ejemplo.test';

        $respuesta = $this->registrarApodo('jugadora FICTICIA', $correoNuevo);

        $this->afirmarApodoEnUso($respuesta);
        $mensajes = $this->mensajesDeError();
        $this->assertNotContains(Textos::CORREO_REGISTRADO, $mensajes);
        foreach ($mensajes as $mensaje) {
            $this->assertStringNotContainsString($correoNuevo, $mensaje);
            $this->assertStringNotContainsString(self::CORREO_DE_LA_PRIMERA, $mensaje);
        }
        $this->assertStringNotContainsStringIgnoringCase('correo', self::APODO_EN_USO);
        $this->assertSame(1, User::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function apodoYCorreoRepetidos(): array
    {
        return [
            'mismo apodo y mismo correo' => ['Jugadora Ficticia', self::CORREO_DE_LA_PRIMERA],
            'otro apodo escrito y correo en otras mayúsculas' => ['JUGADORA FICTICIA', 'PRIMERA.Cuenta@Ejemplo.Test'],
            'apodo con espacios dobles y mismo correo' => ['Jugadora  Ficticia', self::CORREO_DE_LA_PRIMERA],
        ];
    }

    #[DataProvider('apodoYCorreoRepetidos')]
    public function test_criterio_35b_con_apodo_tomado_y_correo_ya_registrado_se_muestra_el_mensaje_del_correo(string $apodo, string $correo): void
    {
        $existente = $this->conApodo('Jugadora Ficticia');
        $hash = $existente->password;

        $this->enviar('/registro', $this->datosRegistro(['apodo' => $apodo, 'correo' => $correo]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['correo' => Textos::CORREO_REGISTRADO])
            ->assertSessionDoesntHaveErrors(['apodo']);

        $this->assertNotContains(self::APODO_EN_USO, $this->mensajesDeError(), 'El mensaje de apodo no aparece cuando el correo ya existe');
        $this->assertSame(1, User::count());
        $this->assertSame($hash, $existente->fresh()->password);
        $this->assertGuest();
    }

    public function test_criterio_35c_el_mensaje_de_apodo_nunca_aparece_en_el_campo_correo(): void
    {
        $this->conApodo('Jugadora Ficticia');

        $this->registrarApodo('Jugadora Ficticia')->assertSessionDoesntHaveErrors(['correo']);

        $errores = $this->erroresDe();
        $this->assertArrayNotHasKey('correo', $errores);
        $this->assertSame([self::APODO_EN_USO], $errores['apodo'] ?? null);
    }

    // ---- Criterio 36 ----

    private function existeElIndice(): bool
    {
        $filas = DB::select(
            'select indexdef from pg_indexes where schemaname = ? and tablename = ? and indexname = ?',
            [BaseDePruebas::esquemaActual(), 'users', 'users_apodo_lower_unique']
        );

        if ($filas === []) {
            return false;
        }
        $definicion = strtolower((string) $filas[0]->indexdef);
        $this->assertStringContainsString('unique', $definicion);
        $this->assertStringContainsString('lower(', $definicion);
        $this->assertStringContainsString('apodo', $definicion);

        return true;
    }

    public function test_criterio_36_la_base_tiene_un_indice_unico_sobre_lower_apodo(): void
    {
        $this->assertTrue($this->existeElIndice(), 'Falta el índice users_apodo_lower_unique sobre lower(apodo)');
    }

    public function test_criterio_36_un_insert_directo_con_un_apodo_que_solo_difiere_en_mayusculas_falla_con_23505(): void
    {
        $this->usuario(['apodo' => 'Ana Directa']);

        try {
            $this->usuario(['apodo' => 'ANA DIRECTA']);
            $this->fail('La base debía rechazar el apodo repetido con otras mayúsculas');
        } catch (QueryException $e) {
            $this->assertSame('23505', (string) $e->getCode());
            $this->assertStringContainsString('users_apodo_lower_unique', $e->getMessage());
        }

        $this->assertSame(['Ana Directa'], User::pluck('apodo')->all());
    }

    public function test_criterio_36_la_migracion_nueva_agrega_el_indice_sin_tocar_las_filas_y_falla_sin_cambiar_nada_si_hay_repetidos(): void
    {
        $ruta = dirname(__DIR__, 3).'/database/migrations/2026_12_07_000000_apodo_unico_sin_mayusculas.php';
        $this->assertFileExists($ruta);
        $migracion = require $ruta;

        try {
            // Base "ya migrada con la 0001": se quita el índice para volver a ese estado.
            DB::statement('DROP INDEX IF EXISTS users_apodo_lower_unique');
            $this->assertFalse($this->existeElIndice());

            $uno = $this->usuario(['apodo' => 'Fila Previa Uno']);
            $dos = $this->usuario(['apodo' => 'Fila Previa Dos']);
            $antes = DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all();

            $migracion->up();

            $this->assertTrue($this->existeElIndice(), 'La migración agrega el índice');
            $this->assertSame($antes, DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all(), 'Ninguna fila cambió');

            // Con apodos repetidos al crearlo, la migración falla y no cambia nada.
            DB::statement('DROP INDEX users_apodo_lower_unique');
            DB::table('users')->where('id', $dos->id)->update(['apodo' => 'FILA PREVIA UNO']);
            $conRepetidos = DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all();

            $fallo = null;
            try {
                $migracion->up();
            } catch (QueryException $e) {
                $fallo = $e;
            }
            $this->assertNotNull($fallo, 'Con apodos repetidos la migración debe fallar');
            $this->assertSame('23505', (string) $fallo->getCode());
            $this->assertFalse($this->existeElIndice(), 'No quedó un índice a medias');
            $this->assertSame($conRepetidos, DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all(), 'Ninguna fila cambió');
            $this->assertSame($uno->id, (int) DB::table('users')->orderBy('id')->value('id'));
        } finally {
            // Las demás pruebas del proceso comparten el esquema: el índice tiene que quedar.
            DB::table('users')->delete();
            DB::statement('DROP INDEX IF EXISTS users_apodo_lower_unique');
            DB::statement('CREATE UNIQUE INDEX users_apodo_lower_unique ON users (lower(apodo))');
        }
    }

    // ---- Criterio 37 ----

    public function test_criterio_37_el_rechazo_por_apodo_se_registra_con_motivo_apodo_duplicado_y_sin_datos_personales(): void
    {
        $this->conApodo('Jugadora Ficticia');
        $logs = $this->capturarLogs();

        $this->registrarApodo('Jugadora Ficticia', 'segunda.cuenta@ejemplo.test')->assertSessionHasErrors('apodo');

        $eventos = $this->eventos($logs, 'sesion.registro');
        $this->assertCount(1, $eventos);
        $this->assertSame('rechazado', $eventos[0]['resultado']);
        $this->assertSame('apodo_duplicado', $eventos[0]['motivo']);
        $this->assertArrayNotHasKey('usuario', $eventos[0]);

        $todo = mb_strtolower((string) file_get_contents($logs));
        foreach (['jugadora ficticia', 'segunda.cuenta', 'primera.cuenta', 'ejemplo.test', 'clave-ficticia'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $todo, "El log no puede traer «{$prohibido}»");
        }
        foreach ($eventos[0] as $campo => $valor) {
            $this->assertNotContains($campo, ['apodo', 'correo', 'email', 'ip'], "Campo {$campo}");
        }
    }

    public function test_criterio_37_el_rechazo_por_correo_sigue_con_motivo_duplicado(): void
    {
        $this->conApodo('Jugadora Ficticia');
        $logs = $this->capturarLogs();

        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'Jugadora Ficticia', 'correo' => self::CORREO_DE_LA_PRIMERA]))
            ->assertSessionHasErrors(['correo' => Textos::CORREO_REGISTRADO]);

        $eventos = $this->eventos($logs, 'sesion.registro');
        $this->assertCount(1, $eventos);
        $this->assertSame('duplicado', $eventos[0]['motivo']);
    }

    public function test_criterio_37_un_rechazo_por_apodo_cuenta_en_el_tope_de_registros(): void
    {
        $this->congelar('2026-12-01 12:00:00');
        $this->conApodo('Jugadora Ficticia');

        $this->registrarApodo('Jugadora Ficticia')->assertSessionHasErrors('apodo');
        for ($i = 0; $i < 29; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['correo' => "relleno{$i}@ejemplo.test", 'apodo' => 'x']));
        }

        // Ya hubo 30 pedidos que llegaron al paso 1 (el del apodo repetido y 29 inválidos): el siguiente se bloquea.
        $this->enviar('/registro', $this->datosRegistro(['correo' => 'treinta.y.uno@ejemplo.test', 'apodo' => 'Persona Nueva']))
            ->assertStatus(429);
        $this->assertSame(0, User::where('correo', 'treinta.y.uno@ejemplo.test')->count());
    }

    // ---- Criterio 38 ----

    /**
     * @return list<array{apodo: string, rol: string, correo: string, clave: string}>
     */
    private function cuentasDePrueba(): array
    {
        return [
            ['apodo' => 'Jugador de prueba 1', 'rol' => 'jugador', 'correo' => 'jugador.uno@ejemplo.test', 'clave' => 'clave-uno-ficticia-1'],
            ['apodo' => 'Jugador de prueba 2', 'rol' => 'jugador', 'correo' => 'jugador.dos@ejemplo.test', 'clave' => 'clave-dos-ficticia-2'],
            ['apodo' => 'Administrador de prueba', 'rol' => 'administrador', 'correo' => 'admin.prueba@ejemplo.test', 'clave' => 'clave-admin-ficticia-3'],
        ];
    }

    public function test_criterio_38_demo_preparar_con_tabla_vacia_crea_las_tres_cuentas_y_con_tabla_no_vacia_no_cambia_nada(): void
    {
        config(['demo.cuentas_prueba' => $this->cuentasDePrueba()]);

        $this->assertSame(0, Artisan::call('demo:preparar'));

        $this->assertSame(3, User::count());
        $apodos = User::pluck('apodo')->all();
        $this->assertCount(3, array_unique(array_map('mb_strtolower', $apodos)), 'Apodos distintos sin distinguir mayúsculas');
        $antes = DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all();

        $this->assertSame(0, Artisan::call('demo:preparar'));

        $this->assertSame($antes, DB::table('users')->orderBy('id')->get()->map(fn ($f) => (array) $f)->all(), 'Con la tabla no vacía no cambia nada');
    }

    public function test_criterio_38_despues_de_crear_las_cuentas_de_prueba_su_apodo_ya_esta_en_uso(): void
    {
        config(['demo.cuentas_prueba' => $this->cuentasDePrueba()]);
        Artisan::call('demo:preparar');
        $this->assertSame(3, User::count());

        $this->afirmarApodoEnUso($this->registrarApodo('jugador de prueba 1', 'otra.persona@ejemplo.test'));
        $this->assertSame(3, User::count());
    }

    public function test_criterio_38_las_cuentas_de_prueba_siguen_pudiendo_ingresar(): void
    {
        config(['demo.cuentas_prueba' => $this->cuentasDePrueba()]);
        Artisan::call('demo:preparar');

        foreach ($this->cuentasDePrueba() as $cuenta) {
            $this->enviar('/ingreso', ['correo' => $cuenta['correo'], 'contrasena' => $cuenta['clave']])->assertRedirect('/');
            $this->assertAuthenticated();
        }
    }
}
