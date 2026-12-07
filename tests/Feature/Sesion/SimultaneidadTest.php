<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Tests\Concerns\ConNavegador;
use Tests\Support\Concurrencia;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 11, 14, 15, 16 y 19 de sesion.md con procesos y conexiones distintos (sin transacciones
 * que se deshagan). Cada proceso hijo hace pedidos completos a la aplicación y todos arrancan a la vez.
 * Los datos quedan en el esquema temporal de las pruebas, que se vacía al empezar cada prueba.
 */
class SimultaneidadTest extends TestCase
{
    use ConNavegador;

    /**
     * @param  list<array<string, mixed>>  $trabajos
     * @return list<array<string, mixed>>
     */
    private function lanzarHttp(array $trabajos): array
    {
        $salidas = Concurrencia::ejecutar($this->app, 'http', $trabajos);

        $resultados = [];
        foreach ($salidas as $indice => $salida) {
            $this->assertNotEmpty($salida['salida']['resultados'] ?? [], "El proceso {$indice} no devolvió resultados (código ".var_export($salida['codigo'], true).')');
            foreach ($salida['salida']['resultados'] as $resultado) {
                $resultados[] = $resultado;
            }
        }

        return $resultados;
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function registro(string $correo, array $cambios = [], bool $seguir = false): array
    {
        return [
            'pagina' => '/registro',
            'ruta' => '/registro',
            'seguir' => $seguir,
            'etiqueta' => strtolower($correo),
            'buscar' => [Textos::CORREO_REGISTRADO],
            'datos' => $this->datosRegistro(['correo' => $correo] + $cambios),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ingreso(string $correo, string $clave, string $etiqueta = ''): array
    {
        return [
            'pagina' => '/ingreso',
            'ruta' => '/ingreso',
            'seguir' => true,
            'etiqueta' => $etiqueta !== '' ? $etiqueta : $correo,
            'buscar' => [Textos::INGRESO_GENERICO],
            'datos' => ['correo' => $correo, 'contrasena' => $clave],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return array<int, int>
     */
    private function contarEstados(array $resultados): array
    {
        $cuenta = [];
        foreach ($resultados as $r) {
            $cuenta[$r['estado']] = ($cuenta[$r['estado']] ?? 0) + 1;
        }
        ksort($cuenta);

        return $cuenta;
    }

    public function test_sesion_11_dos_registros_simultaneos_con_el_mismo_correo_crean_una_sola_cuenta(): void
    {
        $correos = ['carrera.uno@ejemplo.test', 'carrera.dos@ejemplo.test'];
        $trabajos = [];
        for ($p = 0; $p < 10; $p++) {
            $pedidos = [];
            foreach ($correos as $indiceCorreo => $correo) {
                // Distintas mayúsculas: el índice único sobre el correo en minúsculas decide.
                // Apodo distinto por correo (D-095): el apodo no debe ser la causa del rechazo.
                $pedidos[] = $this->registro($p % 2 === 0 ? $correo : strtoupper($correo), ['apodo' => "Persona {$p} {$indiceCorreo}"], true);
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzarHttp($trabajos);

        foreach ($correos as $correo) {
            $deEste = array_values(array_filter($resultados, fn ($r) => $r['etiqueta'] === $correo));
            $this->assertCount(10, $deEste);
            $ganadores = array_filter($deEste, fn ($r) => $r['estado'] === 302 && $r['ruta'] === '/');
            $perdedores = array_filter($deEste, fn ($r) => $r['estado'] === 302 && $r['ruta'] === '/registro' && in_array(Textos::CORREO_REGISTRADO, $r['hallados'], true));
            $this->assertCount(1, $ganadores, "Una sola cuenta para {$correo}");
            $this->assertCount(9, $perdedores, 'Las demás reciben el mensaje de correo registrado');
        }
        $this->assertEqualsCanonicalizing($correos, User::pluck('correo')->all());
    }

    public function test_sesion_14_con_60_pedidos_simultaneos_de_registro_pasan_exactamente_30(): void
    {
        $trabajos = [];
        for ($p = 0; $p < 12; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 5; $i++) {
                $n = $p * 5 + $i;
                // Pares válidos, impares inválidos (apodo corto): los inválidos también cuentan.
                $pedidos[] = $this->registro("masivo{$n}@ejemplo.test", $n % 2 === 0 ? ['apodo' => "Masivo {$n}"] : ['apodo' => 'x']);
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzarHttp($trabajos);

        $this->assertCount(60, $resultados);
        $this->assertSame([302 => 30, 429 => 30], $this->contarEstados($resultados));
        foreach (array_filter($resultados, fn ($r) => $r['estado'] === 429) as $r) {
            $this->assertGreaterThanOrEqual(1, (int) $r['reintento'], 'El 429 trae Retry-After');
            $this->assertLessThanOrEqual(3600, (int) $r['reintento']);
        }
        $creadas = count(array_filter($resultados, fn ($r) => $r['estado'] === 302 && $r['ruta'] === '/'));
        $this->assertSame($creadas, User::count(), 'Cada alta aceptada creó una cuenta y nada más');
    }

    public function test_sesion_15_con_120_pedidos_simultaneos_de_ingreso_pasan_exactamente_100(): void
    {
        $trabajos = [];
        for ($p = 0; $p < 12; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 10; $i++) {
                // Un correo distinto por pedido: el tope por correo no interviene.
                $pedidos[] = $this->ingreso('cola'.($p * 10 + $i).'@ejemplo.test', 'clave-equivocada-1');
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzarHttp($trabajos);

        $this->assertCount(120, $resultados);
        $this->assertSame([302 => 100, 429 => 20], $this->contarEstados($resultados));
        foreach (array_filter($resultados, fn ($r) => $r['estado'] === 429) as $r) {
            $this->assertGreaterThanOrEqual(1, (int) $r['reintento']);
            $this->assertLessThanOrEqual(900, (int) $r['reintento']);
        }
        foreach (array_filter($resultados, fn ($r) => $r['estado'] === 302) as $r) {
            $this->assertSame('/ingreso', $r['ruta']);
            $this->assertContains(Textos::INGRESO_GENERICO, $r['hallados']);
        }
    }

    public function test_sesion_16_con_15_pedidos_simultaneos_por_correo_solo_10_llegan_a_verificar(): void
    {
        $this->usuario(['correo' => 'concurrente@ejemplo.test']);
        $trabajos = [];
        for ($p = 0; $p < 6; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 5; $i++) {
                // Mitad contra una cuenta real y mitad contra un correo inexistente: se comportan igual.
                $correo = ($p * 5 + $i) % 2 === 0 ? 'concurrente@ejemplo.test' : 'fantasma.concurrente@ejemplo.test';
                $pedidos[] = $this->ingreso($correo, 'clave-equivocada-1');
            }
            $trabajos[] = ['pedidos' => $pedidos];
        }

        $resultados = $this->lanzarHttp($trabajos);

        foreach (['concurrente@ejemplo.test', 'fantasma.concurrente@ejemplo.test'] as $correo) {
            $deEste = array_values(array_filter($resultados, fn ($r) => $r['etiqueta'] === $correo));
            $this->assertCount(15, $deEste);
            $verificados = array_filter($deEste, fn ($r) => $r['estado'] === 302 && $r['ruta'] === '/ingreso' && in_array(Textos::INGRESO_GENERICO, $r['hallados'], true));
            $bloqueados = array_filter($deEste, fn ($r) => $r['estado'] === 429);
            $this->assertCount(10, $verificados, "Solo 10 llegan a verificar para {$correo}");
            $this->assertCount(5, $bloqueados);
        }
    }

    /**
     * @param  array<string, string|false>  $cambios
     * @return array<string, string|false>
     */
    private function entornoDeCuentas(array $cambios = []): array
    {
        return $cambios + [
            'CUENTA_JUGADOR_1_CORREO' => 'jugador.uno@ejemplo.test',
            'CUENTA_JUGADOR_1_CLAVE' => 'clave-uno-ficticia-1',
            'CUENTA_JUGADOR_2_CORREO' => 'jugador.dos@ejemplo.test',
            'CUENTA_JUGADOR_2_CLAVE' => 'clave-dos-ficticia-2',
            'CUENTA_ADMIN_CORREO' => 'admin.prueba@ejemplo.test',
            'CUENTA_ADMIN_CLAVE' => 'clave-admin-ficticia-3',
        ];
    }

    /**
     * @param  list<array{salida: array<string, mixed>, errores: string, codigo: int|null}>  $salidas
     * @return list<array<string, mixed>>
     */
    private function arranques(array $salidas): array
    {
        $arranques = [];
        foreach ($salidas as $indice => $salida) {
            $texto = $salida['errores']."\n".($salida['salida']['salida'] ?? '');
            $propios = [];
            foreach (preg_split('/\R/', $texto) ?: [] as $linea) {
                $json = str_starts_with(trim($linea), '{') ? json_decode(trim($linea), true) : null;
                if (is_array($json) && ($json['evento'] ?? null) === 'app.arranque') {
                    $propios[] = $json;
                }
            }
            $this->assertCount(1, $propios, "El proceso {$indice} imprime una sola línea app.arranque");
            $arranques[] = $propios[0];
        }

        return $arranques;
    }

    public function test_sesion_19_dos_arranques_simultaneos_dejan_exactamente_tres_cuentas(): void
    {
        $salidas = Concurrencia::ejecutar(
            $this->app,
            'artisan',
            array_fill(0, 8, ['comando' => 'demo:preparar']),
            $this->entornoDeCuentas()
        );

        foreach ($salidas as $indice => $salida) {
            $this->assertSame(0, $salida['salida']['codigo'] ?? null, "El comando del proceso {$indice} termina sin error");
        }
        $arranques = $this->arranques($salidas);

        $this->assertSame(3, User::count(), 'Exactamente tres cuentas');
        $this->assertSame(['administrador' => 1, 'jugador' => 2], User::query()->selectRaw('rol, count(*) as n')->groupBy('rol')->orderBy('rol')->pluck('n', 'rol')->all());
        $resultados = array_count_values(array_column($arranques, 'cuentas_prueba'));
        $this->assertSame(['creadas' => 1, 'omitidas' => 7], $resultados, 'Una sola ejecución crea las cuentas: las otras las omiten');

        // Cada arranque tiene su propio identificador y el log trae solo el resultado.
        $this->assertCount(8, array_unique(array_column($arranques, 'solicitud')));
        $todo = implode("\n", array_map(fn ($s) => $s['errores'].($s['salida']['salida'] ?? ''), $salidas));
        foreach ($this->entornoDeCuentas() as $nombre => $valor) {
            $this->assertStringNotContainsString($valor, $todo, 'El log no trae correos ni contraseñas');
            $this->assertStringNotContainsString($nombre, $todo, 'El log no dice qué variable es');
        }
    }

    public function test_sesion_19_si_falta_una_variable_de_entorno_no_se_crea_ninguna_cuenta(): void
    {
        $salidas = Concurrencia::ejecutar(
            $this->app,
            'artisan',
            [['comando' => 'demo:preparar']],
            $this->entornoDeCuentas(['CUENTA_ADMIN_CLAVE' => false])
        );

        $this->assertSame('sin_variables', $this->arranques($salidas)[0]['cuentas_prueba']);
        $this->assertSame(0, User::count());
        $this->assertStringNotContainsString('CUENTA_', $salidas[0]['errores'].($salidas[0]['salida']['salida'] ?? ''));
    }

    public function test_sesion_19_si_una_variable_de_entorno_es_invalida_no_se_crea_ninguna_cuenta(): void
    {
        $salidas = Concurrencia::ejecutar(
            $this->app,
            'artisan',
            [['comando' => 'demo:preparar']],
            $this->entornoDeCuentas(['CUENTA_ADMIN_CORREO' => 'admin.prueba@example.com'])
        );

        $this->assertSame('invalidas', $this->arranques($salidas)[0]['cuentas_prueba']);
        $this->assertSame(0, User::count());
    }
}
