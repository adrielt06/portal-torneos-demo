<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BaseDePruebas;
use Tests\TestCase;

/**
 * Criterio 19 de sesion.md (sin simultaneidad): php artisan demo:preparar y las cuentas de prueba.
 * Los datos son ficticios. La simultaneidad está en SimultaneidadTest.
 */
class CuentasDePruebaTest extends TestCase
{
    /**
     * @return list<array{apodo: string, rol: string, correo: ?string, clave: ?string}>
     */
    private function cuentas(): array
    {
        return [
            ['apodo' => 'Jugador de prueba 1', 'rol' => 'jugador', 'correo' => 'jugador.uno@ejemplo.test', 'clave' => 'clave-uno-ficticia-1'],
            ['apodo' => 'Jugador de prueba 2', 'rol' => 'jugador', 'correo' => 'jugador.dos@ejemplo.test', 'clave' => 'clave-dos-ficticia-2'],
            ['apodo' => 'Administrador de prueba', 'rol' => 'administrador', 'correo' => 'admin.prueba@ejemplo.test', 'clave' => 'clave-admin-ficticia-3'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $cuentas
     * @return array{codigo: int, evento: array<string, mixed>, texto: string}
     */
    private function ejecutar(array $cuentas): array
    {
        config(['demo.cuentas_prueba' => $cuentas]);
        $logs = $this->capturarLogs();

        $codigo = Artisan::call('demo:preparar');

        $eventos = $this->eventos($logs, 'app.arranque');
        $this->assertCount(1, $eventos, 'Una sola línea app.arranque por ejecución');

        return ['codigo' => $codigo, 'evento' => $eventos[0], 'texto' => (string) file_get_contents($logs).Artisan::output()];
    }

    /**
     * El log del arranque dice solo el resultado: nunca correos, contraseñas ni la variable que falló.
     *
     * @param  array<string, mixed>  $resultado
     */
    private function assertSoloElResultado(array $resultado): void
    {
        $texto = $resultado['texto'];
        foreach ($this->cuentas() as $cuenta) {
            $this->assertStringNotContainsString((string) $cuenta['correo'], $texto);
            $this->assertStringNotContainsString((string) $cuenta['clave'], $texto);
        }
        $this->assertDoesNotMatchRegularExpression('/CUENTA_|JUGADOR_1|JUGADOR_2|ADMIN_/', $texto);
        $this->assertEmpty(
            array_diff(array_keys($resultado['evento']), ['ts', 'nivel', 'evento', 'solicitud', 'cuentas_prueba', 'ms']),
            'Solo los campos permitidos de app.arranque'
        );
        $this->assertContains($resultado['evento']['cuentas_prueba'], ['creadas', 'omitidas', 'sin_variables', 'invalidas', 'error']);
        $this->assertNotEmpty($resultado['evento']['solicitud']);
    }

    public function test_sesion_19_con_la_tabla_vacia_y_datos_validos_crea_las_tres_cuentas_con_sus_roles(): void
    {
        $this->congelar('2026-12-01 12:00:00');

        $resultado = $this->ejecutar($this->cuentas());

        $this->assertSame(0, $resultado['codigo']);
        $this->assertSame('creadas', $resultado['evento']['cuentas_prueba']);
        $this->assertSoloElResultado($resultado);
        $this->assertSame(3, User::count());

        foreach ($this->cuentas() as $esperada) {
            $usuario = User::where('correo', $esperada['correo'])->first();
            $this->assertNotNull($usuario, "Falta {$esperada['apodo']}");
            $this->assertSame($esperada['rol'], $usuario->rol);
            $this->assertSame($esperada['apodo'], $usuario->apodo, 'Apodo fijo');
            $this->assertTrue(Hash::check($esperada['clave'], $usuario->password));
            $this->assertNotNull($usuario->mayor_de_18_confirmado_en);
            $this->assertNotNull($usuario->reglas_uso_aceptadas_en);
            $this->assertSame(config('demo.reglas_uso_version'), $usuario->reglas_uso_version);
        }
        $this->assertSame(['administrador' => 1, 'jugador' => 2], User::query()->selectRaw('rol, count(*) as n')->groupBy('rol')->orderBy('rol')->pluck('n', 'rol')->all());
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: ?string}>
     */
    public static function variablesFaltantes(): array
    {
        $casos = [];
        foreach ([0 => 'jugador 1', 1 => 'jugador 2', 2 => 'administrador'] as $indice => $quien) {
            foreach (['correo', 'clave'] as $campo) {
                $casos["{$quien}: {$campo} ausente"] = [$indice, $campo, null];
                $casos["{$quien}: {$campo} vacío"] = [$indice, $campo, ''];
            }
        }

        return $casos;
    }

    #[DataProvider('variablesFaltantes')]
    public function test_sesion_19_si_falta_una_variable_o_esta_vacia_no_se_crea_ninguna_cuenta(int $indice, string $campo, ?string $valor): void
    {
        $cuentas = $this->cuentas();
        $cuentas[$indice][$campo] = $valor;

        $resultado = $this->ejecutar($cuentas);

        $this->assertSame(0, $resultado['codigo']);
        $this->assertSame('sin_variables', $resultado['evento']['cuentas_prueba']);
        $this->assertSoloElResultado($resultado);
        $this->assertSame(0, User::count());
    }

    public function test_sesion_19_sin_ninguna_cuenta_configurada_no_se_crea_nada(): void
    {
        $resultado = $this->ejecutar([]);

        $this->assertSame(0, $resultado['codigo']);
        $this->assertSame('sin_variables', $resultado['evento']['cuentas_prueba']);
        $this->assertSame(0, User::count());
    }

    /**
     * @return array<string, array{0: list<array{0: int, 1: string, 2: string}>}>
     */
    public static function datosInvalidos(): array
    {
        return [
            'dominio example.com (jugador 1)' => [[[0, 'correo', 'jugador@example.com']]],
            'subdominio de ejemplo.test (jugador 2)' => [[[1, 'correo', 'jugador@mail.ejemplo.test']]],
            'terminación distinta (admin)' => [[[2, 'correo', 'admin@ejemplo.tes']]],
            'sin parte local' => [[[0, 'correo', '@ejemplo.test']]],
            'correos repetidos (jugadores)' => [[[1, 'correo', 'jugador.uno@ejemplo.test']]],
            'correos repetidos con otras mayúsculas (jugador y admin)' => [[[2, 'correo', 'JUGADOR.UNO@Ejemplo.Test']]],
            'contraseña de 7 caracteres (jugador 1)' => [[[0, 'clave', 'abcdefg']]],
            'contraseña de 7 caracteres (admin)' => [[[2, 'clave', 'abcdefg']]],
            'contraseña de 73 bytes (jugador 2)' => [[[1, 'clave', str_repeat('a', 73)]]],
            'contraseña de 37 ñ (admin)' => [[[2, 'clave', str_repeat('ñ', 37)]]],
        ];
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string}>  $cambios
     */
    #[DataProvider('datosInvalidos')]
    public function test_sesion_19_si_un_dato_es_invalido_no_se_crea_ninguna_cuenta(array $cambios): void
    {
        $cuentas = $this->cuentas();
        foreach ($cambios as [$indice, $campo, $valor]) {
            $cuentas[$indice][$campo] = $valor;
        }

        $resultado = $this->ejecutar($cuentas);

        $this->assertSame(0, $resultado['codigo']);
        $this->assertSame('invalidas', $resultado['evento']['cuentas_prueba']);
        $this->assertSame(0, User::count(), 'Todo o nada: ni siquiera las cuentas válidas');
        $this->assertDoesNotMatchRegularExpression('/CUENTA_|JUGADOR_1|JUGADOR_2|ADMIN_/', $resultado['texto']);
    }

    public function test_sesion_19_con_un_usuario_existente_no_se_crea_ni_se_cambia_nada(): void
    {
        $existente = $this->usuario(['correo' => 'ya.existia@ejemplo.test', 'apodo' => 'Ya Existia']);
        $antes = DB::table('users')->where('id', $existente->id)->first();

        $resultado = $this->ejecutar($this->cuentas());

        $this->assertSame(0, $resultado['codigo']);
        $this->assertSame('omitidas', $resultado['evento']['cuentas_prueba']);
        $this->assertSoloElResultado($resultado);
        $this->assertSame(1, User::count());
        $this->assertEquals($antes, DB::table('users')->where('id', $existente->id)->first(), 'El usuario existente queda igual');
    }

    public function test_sesion_19_ejecutarlo_dos_veces_deja_tres_cuentas_y_no_toca_las_primeras(): void
    {
        $this->ejecutar($this->cuentas());
        $hashes = User::orderBy('id')->pluck('password', 'correo')->all();

        $segunda = $this->ejecutar($this->cuentas());

        $this->assertSame('omitidas', $segunda['evento']['cuentas_prueba']);
        $this->assertSame(3, User::count());
        $this->assertSame($hashes, User::orderBy('id')->pluck('password', 'correo')->all());
    }

    public function test_sesion_19_si_falla_solo_la_creacion_termina_sin_error_y_se_registra_error(): void
    {
        $esquema = BaseDePruebas::esquemaActual();
        DB::statement(sprintf(<<<'SQL'
CREATE FUNCTION %s.pt_rechazar() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'MARCADOR-SECRETO-123'; END
$$
SQL, $esquema));
        DB::statement("CREATE TRIGGER pt_rechazar BEFORE INSERT ON {$esquema}.users FOR EACH ROW EXECUTE FUNCTION {$esquema}.pt_rechazar()");

        try {
            $resultado = $this->ejecutar($this->cuentas());
        } finally {
            DB::statement("DROP TRIGGER IF EXISTS pt_rechazar ON {$esquema}.users");
            DB::statement("DROP FUNCTION IF EXISTS {$esquema}.pt_rechazar()");
        }

        $this->assertSame(0, $resultado['codigo'], 'El sitio sigue arrancando: sin código de error');
        $this->assertSame('error', $resultado['evento']['cuentas_prueba']);
        $this->assertSoloElResultado($resultado);
        $this->assertStringNotContainsString('MARCADOR-SECRETO-123', $resultado['texto'], 'Sin el mensaje de la excepción');
        $this->assertStringNotContainsString('SQLSTATE', $resultado['texto']);
        $this->assertSame(0, User::count(), 'Todo o nada');
    }

    public function test_estado_11_app_arranque_lleva_ts_nivel_evento_y_un_identificador_propio(): void
    {
        $resultado = $this->ejecutar($this->cuentas());

        $evento = $resultado['evento'];
        $this->assertSame('app.arranque', $evento['evento']);
        $this->assertContains($evento['nivel'], ['info', 'warning', 'error']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $evento['ts']);
        $this->assertIsNumeric($evento['ms']);
        $this->assertGreaterThanOrEqual(0, $evento['ms']);
        $this->assertIsString($evento['solicitud']);
        $this->assertNotSame('', $evento['solicitud']);
    }
}
