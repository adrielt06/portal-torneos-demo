<?php

namespace Tests\Feature\Sesion;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\Support\Textos;
use Tests\TestCase;

/**
 * Criterios 22 a 31 de sesion.md (D-080, sección 7.1): tope de 10 pedidos por minuto y por IP en
 * POST /registro y POST /ingreso. La IP se simula con CF-Connecting-IP; el reloj se controla.
 * La simultaneidad (criterio 26) está en SimultaneidadIpTest.
 */
class LimitePorIpTest extends TestCase
{
    use ConNavegador;

    private const IP_A = '203.0.113.10';

    private const IP_B = '203.0.113.11';

    protected function setUp(): void
    {
        parent::setUp();
        // Aquí la IP la fija cada pedido: ninguna IP automática.
        $this->ipAutomatica = false;
    }

    /**
     * @param  array<string, string>  $cabeceras
     * @param  array<string, string>  $servidor
     */
    private function ingreso(?string $ip, string $correo, string $clave = 'clave-equivocada-1', array $cabeceras = [], array $servidor = []): TestResponse
    {
        if ($ip !== null) {
            $cabeceras += ['CF-Connecting-IP' => $ip];
        }

        return $this->enviar('/ingreso', ['correo' => $correo, 'contrasena' => $clave], [], $cabeceras, $servidor);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  array<string, string>  $cabeceras
     * @param  array<string, string>  $servidor
     */
    private function registro(?string $ip, string $correo, array $cambios = [], array $cabeceras = [], array $servidor = []): TestResponse
    {
        if ($ip !== null) {
            $cabeceras += ['CF-Connecting-IP' => $ip];
        }

        // D-095: el apodo es único; cada registro usa uno propio derivado del correo (salvo que la prueba lo fije).
        $apodo = 'Persona '.substr(md5($correo), 0, 10);

        return $this->enviar('/registro', $this->datosRegistro(['correo' => $correo] + $cambios + ['apodo' => $apodo]), [], $cabeceras, $servidor);
    }

    /** El 429 por IP tiene su propio mensaje; $patron (el del tope global o de registros) se ignora a propósito. */
    private function bloqueo(TestResponse $respuesta, string $patron = ''): void
    {
        $patron = Textos::LIMITE_IP;
        $respuesta->assertStatus(429);
        $espera = $this->reintentoEn($respuesta);
        $this->assertGreaterThanOrEqual(1, $espera, 'Retry-After mínimo');
        $this->assertLessThanOrEqual(60, $espera, 'Retry-After: la ventana es de un minuto');
        $this->assertSame(1, preg_match($patron, $this->textoVisible((string) $respuesta->getContent()), $m), 'Falta el mensaje del contrato');
        // La ventana nunca pasa de 60 s: el contrato dice los segundos que faltan.
        $this->assertStringStartsWith('segundo', $m[2], 'Hasta 60 s se expresa en segundos');
        $this->assertEqualsWithDelta($espera, (int) $m[1], 1, 'N segundos del mensaje = Retry-After');
    }

    private function pasaIngreso(TestResponse $respuesta): void
    {
        $respuesta->assertRedirect('/ingreso');
    }

    private function llenarIngreso(string $ip, int $cantidad = 10): void
    {
        for ($i = 1; $i <= $cantidad; $i++) {
            $this->pasaIngreso($this->ingreso($ip, "lleno{$i}-".substr(md5($ip), 0, 6).'@ejemplo.test'));
        }
    }

    private function llenarRegistro(string $ip, int $cantidad = 10): void
    {
        for ($i = 1; $i <= $cantidad; $i++) {
            $this->registro($ip, "lleno{$i}-".substr(md5($ip), 0, 6).'@ejemplo.test')->assertRedirect('/');
        }
    }

    // ---- Criterio 22: ingreso ----

    public function test_sesion_22_el_pedido_11_de_ingreso_en_un_minuto_desde_la_misma_ip_da_429_sin_verificar_la_clave(): void
    {
        $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 1; $i <= 10; $i++) {
            $this->pasaIngreso($this->ingreso(self::IP_A, "nadie{$i}@ejemplo.test"));
        }

        $respuesta = $this->ingreso(self::IP_A, $usuario->correo, UserFactory::CLAVE_DE_PRUEBA);

        $this->bloqueo($respuesta, Textos::LIMITE_INGRESO);
        $this->assertStringContainsString('name="contrasena"', (string) $respuesta->getContent(), 'Se muestra la página /ingreso');
        $this->assertGuest();
    }

    public function test_sesion_22_el_pedido_bloqueado_no_suma_en_el_contador_del_correo(): void
    {
        $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);
        $this->llenarIngreso(self::IP_A);
        for ($i = 1; $i <= 5; $i++) {
            $this->ingreso(self::IP_A, $usuario->correo)->assertStatus(429);
        }

        // Desde otra IP, el correo conserva sus 10 intentos completos: los 5 bloqueados no contaron.
        for ($i = 1; $i <= 10; $i++) {
            $this->pasaIngreso($this->ingreso(self::IP_B, $usuario->correo));
        }
        $this->ingreso(self::IP_B, $usuario->correo)->assertStatus(429);
    }

    public function test_sesion_22_el_pedido_bloqueado_no_suma_en_el_contador_global_de_ingreso(): void
    {
        $this->congelar();
        $this->llenarIngreso(self::IP_A);
        for ($i = 1; $i <= 6; $i++) {
            $this->ingreso(self::IP_A, "bloqueado{$i}@ejemplo.test")->assertStatus(429);
        }

        // El tope global es 100 cada 15 minutos: contaron 10; quedan 90 desde otras IP.
        for ($i = 1; $i <= 90; $i++) {
            $this->pasaIngreso($this->ingreso($this->ipNueva(), "otro{$i}@ejemplo.test"));
        }
        $this->ingreso($this->ipNueva(), 'otro91@ejemplo.test')->assertStatus(429);
    }

    // ---- Criterio 23: registro ----

    public function test_sesion_23_el_pedido_11_de_registro_en_un_minuto_desde_la_misma_ip_da_429_y_no_crea_cuenta(): void
    {
        $this->congelar();
        $this->llenarRegistro(self::IP_A);
        $this->assertSame(10, User::count());

        $respuesta = $this->registro(self::IP_A, 'once@ejemplo.test');

        $this->bloqueo($respuesta, Textos::LIMITE_REGISTRO);
        $this->assertSame(10, User::count(), 'El pedido bloqueado no crea cuenta');
        $this->assertNull(User::where('correo', 'once@ejemplo.test')->first());
    }

    public function test_sesion_23_el_pedido_bloqueado_no_suma_en_el_tope_de_registros_del_sitio(): void
    {
        $this->congelar();
        $this->llenarRegistro(self::IP_A);
        for ($i = 1; $i <= 5; $i++) {
            $this->registro(self::IP_A, "bloqueado{$i}@ejemplo.test")->assertStatus(429);
        }

        // El tope del sitio es 30 por hora: contaron 10; quedan 20 desde otras IP.
        for ($i = 1; $i <= 20; $i++) {
            $this->registro($this->ipNueva(), "otro{$i}@ejemplo.test")->assertRedirect('/');
        }
        $this->registro($this->ipNueva(), 'otro21@ejemplo.test')->assertStatus(429);
        $this->assertSame(30, User::count());
    }

    public function test_sesion_23_los_registros_invalidos_tambien_cuentan_en_el_tope_de_la_ip(): void
    {
        $this->congelar();
        for ($i = 1; $i <= 10; $i++) {
            $this->registro(self::IP_A, "invalido{$i}@ejemplo.test", ['apodo' => 'x'])->assertRedirect('/registro');
        }

        $this->bloqueo($this->registro(self::IP_A, 'valido@ejemplo.test'), Textos::LIMITE_REGISTRO);
        $this->assertSame(0, User::count());
    }

    // ---- Criterio 24: contadores independientes ----

    public function test_sesion_24_con_10_pedidos_a_registro_el_primero_a_ingreso_desde_esa_ip_pasa(): void
    {
        $this->congelar();
        $this->llenarRegistro(self::IP_A);
        $this->registro(self::IP_A, 'once@ejemplo.test')->assertStatus(429);

        $this->pasaIngreso($this->ingreso(self::IP_A, 'nadie@ejemplo.test'));
    }

    public function test_sesion_24_con_10_pedidos_a_ingreso_el_primero_a_registro_desde_esa_ip_pasa(): void
    {
        $this->congelar();
        $this->llenarIngreso(self::IP_A);
        $this->ingreso(self::IP_A, 'nadie@ejemplo.test')->assertStatus(429);

        $this->registro(self::IP_A, 'nueva@ejemplo.test')->assertRedirect('/');
        $this->assertSame(1, User::count());
    }

    // ---- Criterio 25: otra IP ----

    public function test_sesion_25_una_ip_distinta_no_comparte_contador_ni_en_ingreso_ni_en_registro(): void
    {
        $this->congelar();
        $this->llenarIngreso(self::IP_A);
        $this->ingreso(self::IP_A, 'nadie@ejemplo.test')->assertStatus(429);
        $this->pasaIngreso($this->ingreso(self::IP_B, 'nadie@ejemplo.test'));

        $this->llenarRegistro(self::IP_A);
        $this->registro(self::IP_A, 'once@ejemplo.test')->assertStatus(429);
        $this->registro(self::IP_B, 'otra@ejemplo.test')->assertRedirect('/');
    }

    // ---- Criterio 27: ventana ----

    public function test_sesion_27_la_ventana_es_fija_desde_el_primer_intento_y_a_los_61_segundos_la_ip_vuelve_a_intentar(): void
    {
        $inicio = $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);
        $this->llenarIngreso(self::IP_A);

        $this->travelTo($inicio->copy()->addSeconds(30));
        $respuesta = $this->ingreso(self::IP_A, $usuario->correo, UserFactory::CLAVE_DE_PRUEBA);
        $respuesta->assertStatus(429);
        $this->assertEqualsWithDelta(30, $this->reintentoEn($respuesta), 2, 'Retry-After es lo que falta para cerrar la ventana');

        $this->travelTo($inicio->copy()->addSeconds(61));
        $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA], [], ['CF-Connecting-IP' => self::IP_A])->assertRedirect('/');
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_sesion_27_la_ventana_de_registro_tambien_se_reinicia_a_los_61_segundos(): void
    {
        $inicio = $this->congelar();
        $this->llenarRegistro(self::IP_A);
        $this->registro(self::IP_A, 'once@ejemplo.test')->assertStatus(429);

        $this->travelTo($inicio->copy()->addSeconds(61));
        $this->registro(self::IP_A, 'once@ejemplo.test')->assertRedirect('/');
    }

    // ---- Criterio 28: origen de la IP ----

    public function test_sesion_28_sin_cf_connecting_ip_se_usa_la_direccion_de_la_conexion(): void
    {
        $this->congelar();
        for ($i = 1; $i <= 10; $i++) {
            $this->pasaIngreso($this->ingreso(null, "nadie{$i}@ejemplo.test", servidor: ['REMOTE_ADDR' => '198.51.100.25']));
        }

        $this->ingreso(null, 'nadie11@ejemplo.test', servidor: ['REMOTE_ADDR' => '198.51.100.25'])->assertStatus(429);
        // Otra dirección de conexión no comparte contador.
        $this->pasaIngreso($this->ingreso(null, 'nadie12@ejemplo.test', servidor: ['REMOTE_ADDR' => '198.51.100.26']));
    }

    public function test_sesion_28_con_un_cf_connecting_ip_invalido_se_usa_la_direccion_de_la_conexion(): void
    {
        $this->congelar();
        $conexion = ['REMOTE_ADDR' => '198.51.100.30'];

        // Valores inválidos distintos entre sí: si se usaran como clave, nunca llegarían al tope.
        for ($i = 1; $i <= 10; $i++) {
            $basura = $i % 2 === 0 ? 'xxx' : "no-es-una-ip-{$i}";
            $this->pasaIngreso($this->ingreso(null, "nadie{$i}@ejemplo.test", cabeceras: ['CF-Connecting-IP' => $basura], servidor: $conexion));
        }

        $this->ingreso(null, 'nadie11@ejemplo.test', cabeceras: ['CF-Connecting-IP' => 'xxx'], servidor: $conexion)->assertStatus(429);
        $this->ingreso(null, 'nadie12@ejemplo.test', servidor: $conexion)->assertStatus(429);
    }

    public function test_sesion_28_con_un_cf_connecting_ip_valido_manda_ese_valor_y_no_la_direccion_de_la_conexion(): void
    {
        $this->congelar();
        // Cada pedido llega por una conexión distinta pero con la misma IP del visitante.
        for ($i = 1; $i <= 10; $i++) {
            $this->pasaIngreso($this->ingreso(self::IP_A, "nadie{$i}@ejemplo.test", servidor: ['REMOTE_ADDR' => "198.51.100.{$i}"]));
        }

        $this->ingreso(self::IP_A, 'nadie11@ejemplo.test', servidor: ['REMOTE_ADDR' => '198.51.100.99'])->assertStatus(429);
    }

    public function test_sesion_28_una_ip_v6_en_cf_connecting_ip_tambien_cuenta(): void
    {
        $this->congelar();
        for ($i = 1; $i <= 10; $i++) {
            $this->pasaIngreso($this->ingreso('2001:db8::10', "nadie{$i}@ejemplo.test"));
        }

        $this->ingreso('2001:db8::10', 'nadie11@ejemplo.test')->assertStatus(429);
        $this->pasaIngreso($this->ingreso('2001:db8::11', 'nadie12@ejemplo.test'));
    }

    // ---- Criterio 29: el éxito no reinicia ----

    public function test_sesion_29_diez_ingresos_correctos_seguidos_desde_la_misma_ip_bloquean_el_undecimo(): void
    {
        $this->congelar();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 1; $i <= 10; $i++) {
            $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => UserFactory::CLAVE_DE_PRUEBA], [], ['CF-Connecting-IP' => self::IP_A])->assertRedirect('/');
        }

        $respuesta = $this->ingreso(self::IP_A, $usuario->correo, UserFactory::CLAVE_DE_PRUEBA);
        $this->bloqueo($respuesta, Textos::LIMITE_INGRESO);
        $this->assertGuest();
    }

    // ---- Criterio 30: sin la IP en ningún lado ----

    public function test_sesion_30_ni_los_logs_ni_las_tablas_ni_las_respuestas_contienen_la_ip_y_el_bloqueo_se_registra_con_su_motivo(): void
    {
        $this->congelar();
        $logs = $this->capturarLogs();
        $respuestas = [];

        for ($i = 1; $i <= 10; $i++) {
            $respuestas[] = $this->ingreso(self::IP_A, "nadie{$i}@ejemplo.test");
            $respuestas[] = $this->registro(self::IP_A, "reg{$i}@ejemplo.test");
        }
        $bloqueadoIngreso = $this->ingreso(self::IP_A, 'nadie11@ejemplo.test');
        $bloqueadoRegistro = $this->registro(self::IP_A, 'reg11@ejemplo.test');
        array_push($respuestas, $bloqueadoIngreso, $bloqueadoRegistro);
        $bloqueadoIngreso->assertStatus(429);
        $bloqueadoRegistro->assertStatus(429);

        foreach ([['sesion.ingreso', 'limite_ip_ingreso'], ['sesion.registro', 'limite_ip_registro']] as [$evento, $motivo]) {
            $bloqueos = array_values(array_filter($this->eventos($logs, $evento), fn (array $e) => ($e['motivo'] ?? null) === $motivo));
            $this->assertCount(1, $bloqueos, "Un solo bloqueo registrado con el motivo {$motivo}");
            $this->assertSame('bloqueado', $bloqueos[0]['resultado'] ?? null);
            foreach ($bloqueos[0] as $campo => $valor) {
                $this->assertStringNotContainsString(self::IP_A, (string) json_encode([$campo => $valor]), "El campo {$campo} del evento no puede llevar la IP");
            }
        }

        $log = (string) file_get_contents($logs);
        $this->assertStringNotContainsString(self::IP_A, $log);
        $this->assertStringNotContainsString('203.0.113', $log);
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $log, 'Ninguna IP, ni parcial, en los logs');

        $almacenamiento = BaseDePruebas::volcar($this->app);
        $this->assertStringContainsString('"key"', $almacenamiento, 'Tienen que existir contadores en la tabla cache');
        foreach ([self::IP_A, base64_encode(self::IP_A), rawurlencode(self::IP_A), hash('sha256', self::IP_A), md5(self::IP_A), sha1(self::IP_A)] as $forma) {
            $this->assertStringNotContainsString($forma, $almacenamiento, 'Ninguna tabla guarda la IP ni un hash simple de ella');
        }

        foreach ($respuestas as $indice => $respuesta) {
            $this->assertStringNotContainsString(self::IP_A, (string) $respuesta->getContent().' '.$respuesta->headers->get('Location'), "La respuesta {$indice} contiene la IP");
            $this->assertStringNotContainsString(self::IP_A, (string) $respuesta->headers, "Los encabezados de la respuesta {$indice} contienen la IP");
        }
    }

    // ---- Criterio 31: variable SESION_TOPE_IP_MINUTO y CSRF ----

    public function test_sesion_31_con_tope_3_el_cuarto_pedido_del_minuto_da_429(): void
    {
        $this->conEntorno(['SESION_TOPE_IP_MINUTO' => '3'], function (): void {
            $this->ipAutomatica = false;
            $this->congelar();
            for ($i = 1; $i <= 3; $i++) {
                $this->pasaIngreso($this->ingreso(self::IP_A, "nadie{$i}@ejemplo.test"));
            }

            $this->ingreso(self::IP_A, 'nadie4@ejemplo.test')->assertStatus(429);
            $this->pasaIngreso($this->ingreso(self::IP_B, 'nadie5@ejemplo.test'));
        });
    }

    public function test_sesion_31_con_tope_50_el_tope_sigue_en_10_porque_la_variable_solo_puede_bajarlo(): void
    {
        $this->conEntorno(['SESION_TOPE_IP_MINUTO' => '50'], function (): void {
            $this->ipAutomatica = false;
            $this->congelar();
            $this->llenarIngreso(self::IP_A);

            $this->ingreso(self::IP_A, 'nadie11@ejemplo.test')->assertStatus(429);
        });
    }

    public function test_sesion_31_con_un_tope_negativo_el_primer_pedido_ya_da_429_en_ingreso_y_en_registro(): void
    {
        $this->conEntorno(['SESION_TOPE_IP_MINUTO' => '-1'], function (): void {
            $this->ipAutomatica = false;
            $this->congelar();

            $this->ingreso(self::IP_A, 'nadie@ejemplo.test')->assertStatus(429);
            $this->registro(self::IP_A, 'nueva@ejemplo.test')->assertStatus(429);
            $this->assertSame(0, User::count());
        });
    }

    public function test_sesion_31_con_un_tope_no_entero_el_primer_pedido_ya_da_429(): void
    {
        $this->conEntorno(['SESION_TOPE_IP_MINUTO' => 'abc'], function (): void {
            $this->ipAutomatica = false;
            $this->congelar();

            $this->ingreso(self::IP_A, 'nadie@ejemplo.test')->assertStatus(429);
            $this->registro(self::IP_A, 'nueva@ejemplo.test')->assertStatus(429);
        });
    }

    public function test_sesion_31_los_pedidos_sin_token_csrf_dan_419_y_no_suman_en_el_contador_de_la_ip(): void
    {
        $this->congelar();

        // Sin sesión ni _token: 419, también muchas veces.
        for ($i = 1; $i <= 15; $i++) {
            $this->flushSession();
            $this->defaultHeaders = ['CF-Connecting-IP' => self::IP_A];
            $this->serverVariables = [];
            $this->post('/ingreso', ['correo' => "nadie{$i}@ejemplo.test", 'contrasena' => 'clave-equivocada-1'])->assertStatus(419);
            $this->flushSession();
            $this->post('/registro', $this->datosRegistro(['correo' => "nadie{$i}@ejemplo.test"]))->assertStatus(419);
        }

        // Los 10 pedidos con token siguen pasando y el 11 se bloquea.
        $this->llenarIngreso(self::IP_A);
        $this->ingreso(self::IP_A, 'nadie11@ejemplo.test')->assertStatus(429);
        $this->llenarRegistro(self::IP_A);
        $this->assertSame(10, User::count());
    }
}
