<?php

namespace Tests\Feature\Asistente;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Criterios 69 a 77 de docs/contratos/reglamentos-y-asistente.md (D-080): tope de 30 consultas por IP y por hora
 * (variable ASISTENTE_TOPE_IP_HORA). La IP se simula con CF-Connecting-IP; la IA, siempre simulada; el reloj, controlado.
 * La simultaneidad con procesos (criterio 73) está al final, con procesos separados.
 */
class LimitePorIpTest extends CasoDeAsistente
{
    private const IP_A = '203.0.113.20';

    private const IP_B = '203.0.113.21';

    /** Mensaje de limite_ip con N minutos (4.4). */
    private const PATRON_MENSAJE = '/^Hiciste demasiadas consultas desde tu conexión en esta hora\. Probá de nuevo en (\d+) minutos?\. Podés leer el reglamento\.$/u';

    /**
     * Consultas válidas desde $ip, repartidas entre cuentas nuevas (5 por cuenta: dentro de todos sus topes).
     *
     * @return list<User>
     */
    private function consumir(string $ip, int $cantidad, int $porCuenta = 5): array
    {
        $usuarios = [];
        $this->ipDeLaConsulta = $ip;
        for ($i = 0; $i < $cantidad; $i++) {
            if ($i % $porCuenta === 0) {
                $usuarios[] = $this->jugadorConsentido();
            }
            $this->consultar($usuarios[intdiv($i, $porCuenta)])->assertOk();
        }

        return $usuarios;
    }

    /**
     * @return array<string, mixed>
     */
    private function afirmarLimiteIp(TestResponse $respuesta): array
    {
        $json = $this->afirmarError($respuesta, 429, 'limite_ip');
        $this->assertSame(1, preg_match(self::PATRON_MENSAJE, (string) $json['mensaje'], $m), 'Mensaje de 4.4: '.$json['mensaje']);
        $espera = (int) $respuesta->headers->get('Retry-After');
        $this->assertGreaterThanOrEqual(1, $espera);
        $this->assertLessThanOrEqual(3600, $espera);
        $this->assertEqualsWithDelta(ceil($espera / 60), (int) $m[1], 1, 'N minutos del mensaje');
        $this->afirmarSinClaveSiguiente($json);

        return $json;
    }

    /**
     * @return array<string, int>
     */
    private function contadores(): array
    {
        return [
            'filas' => (int) DB::table('consultas_asistente')->count(),
            'llamadas' => (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'),
            'respondidas' => (int) DB::table('consultas_asistente')->where('estado', 'respuesta_con_cita')->count(),
        ];
    }

    // ---- Criterio 69 ----

    public function test_criterio_69_treinta_consultas_de_la_misma_ip_en_la_hora_llegan_al_simulado_y_la_31_da_429_limite_ip(): void
    {
        $this->consumir(self::IP_A, 30);
        $this->assertCount(30, $this->llamadas, 'Las 30 llegaron al simulado');

        $this->ipDeLaConsulta = self::IP_A;
        $respuesta = $this->consultar($this->jugadorConsentido());

        $this->afirmarLimiteIp($respuesta);
        $this->assertCount(30, $this->llamadas, 'La 31 no llama al simulado');
    }

    // ---- Criterio 70 ----

    public function test_criterio_70_el_429_limite_ip_no_llama_no_deja_fila_no_cuenta_y_la_misma_clave_desde_otra_ip_es_una_consulta_nueva(): void
    {
        $this->consumir(self::IP_A, 30);
        $usuario = $this->jugadorConsentido();
        $cuerpo = $this->cuerpo();
        $antes = $this->contadores();
        $llamadasAntes = count($this->llamadas);

        $this->ipDeLaConsulta = self::IP_A;
        $bloqueada = $this->consultar($usuario, $cuerpo);

        $json = $this->afirmarLimiteIp($bloqueada);
        $this->assertSame($antes, $this->contadores(), 'Sin fila nueva, sin llamadas contadas, sin cambios en los contadores');
        $this->assertCount($llamadasAntes, $this->llamadas, 'Sin llamada al simulado');
        $this->assertSame(0, DB::table('consultas_asistente')->where('usuario_id', $usuario->id)->count(), 'La cuenta no quedó con ninguna consulta');
        $this->assertArrayNotHasKey('restantes_hoy', $json);

        // La misma clave, desde otra IP: consulta nueva.
        $this->ipDeLaConsulta = self::IP_B;
        $nueva = $this->consultar($usuario, $cuerpo);

        $nueva->assertOk();
        $this->assertNotTrue($nueva->json('repetida') ?? false, 'No es una repetición');
        $this->assertSame($antes['filas'] + 1, $this->contadores()['filas']);
        $this->assertSame($antes['llamadas'] + 1, $this->contadores()['llamadas']);
        $this->assertCount($llamadasAntes + 1, $this->llamadas);
        $this->assertSame($cuerpo['clave_idempotencia'], $this->ultimaFila()->clave_idempotencia);
    }

    // ---- Criterio 71 ----

    public function test_criterio_71_otra_ip_no_comparte_contador_y_dos_cuentas_desde_la_misma_ip_si(): void
    {
        $this->consumir(self::IP_A, 30);

        // Una cuenta que nunca preguntó, desde la IP llena: bloqueada por la IP (las cuentas comparten contador).
        $nueva = $this->jugadorConsentido();
        $this->ipDeLaConsulta = self::IP_A;
        $this->afirmarLimiteIp($this->consultar($nueva));

        // La misma cuenta desde otra IP: responde.
        $this->ipDeLaConsulta = self::IP_B;
        $this->consultar($nueva)->assertOk()->assertJsonPath('tipo', 'respuesta_con_cita');
    }

    // ---- Criterio 72 ----

    public function test_criterio_72_los_pedidos_que_no_llegan_al_paso_7_no_suman_en_la_ip(): void
    {
        $sinConsentimiento = $this->jugador();
        $consentida = $this->jugadorConsentido();
        $this->ipDeLaConsulta = self::IP_A;

        for ($i = 1; $i <= 10; $i++) {
            $this->consultar(null)->assertStatus(401);
            $this->consultar($consentida, null, null)->assertStatus(419);
            $this->consultar($sinConsentimiento)->assertStatus(403);
            $this->consultar($consentida, $this->cuerpo(['pregunta' => 'a']))->assertStatus(422);
        }
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(0, DB::table('consultas_asistente')->count());

        // Los 40 rechazados no contaron: todavía pasan 30 válidas y la 31 es la que se bloquea.
        $this->consumir(self::IP_A, 30);
        $this->ipDeLaConsulta = self::IP_A;
        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
    }

    // ---- Criterio 74 ----

    public function test_criterio_74_la_ip_se_consulta_antes_que_los_topes_de_la_cuenta_y_no_los_cambia(): void
    {
        $this->consumir(self::IP_A, 30);
        $usuario = $this->jugadorConsentido();
        // La cuenta ya está sobre su tope por hora (10 intentos en la última hora).
        $this->sembrar(10,['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subMinutes(5 + $i)]);
        $antes = $this->contadores();

        // Con la IP en el tope, gana limite_ip.
        $this->ipDeLaConsulta = self::IP_A;
        $this->afirmarLimiteIp($this->consultar($usuario));
        $this->assertSame($antes, $this->contadores(), 'Los topes de cuenta no cambian');

        // Control: desde una IP libre, la misma cuenta sí está sobre su tope por hora.
        $this->ipDeLaConsulta = self::IP_B;
        $this->afirmarError($this->consultar($usuario), 429, 'limite_cuenta_hora');
        $this->assertSame($antes, $this->contadores());
    }

    // ---- Criterio 75 ----

    public function test_criterio_75_sin_cf_connecting_ip_se_usa_la_direccion_de_la_conexion(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '6']);
        $this->ipDeLaConsulta = '';
        $this->ipRemota = '198.51.100.40';
        // Una cuenta nueva por consulta: el tope diario de la cuenta (5) no entra en esta prueba, solo el de la IP.
        for ($i = 1; $i <= 6; $i++) {
            $this->consultar($this->jugadorConsentido())->assertOk();
        }

        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
        // Otra dirección de conexión no comparte contador.
        $this->ipRemota = '198.51.100.41';
        $this->consultar($this->jugadorConsentido())->assertOk();
    }

    public function test_criterio_75_con_un_encabezado_no_valido_se_usa_la_direccion_de_la_conexion_y_el_contador_es_consistente(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '6']);
        $this->ipRemota = '198.51.100.42';

        // Tres pedidos con basura distinta, tres sin encabezado: todos cuentan en la misma dirección de conexión.
        // Una cuenta nueva por pedido: el tope diario de la cuenta (5) no entra en esta prueba, solo el de la IP.
        foreach (['xxx', 'no-es-una-ip', '999.999.999.999', '', '', ''] as $encabezado) {
            $this->ipDeLaConsulta = $encabezado;
            $this->consultar($this->jugadorConsentido())->assertOk();
        }

        $this->ipDeLaConsulta = 'yyy';
        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
        $this->ipDeLaConsulta = '';
        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
    }

    public function test_criterio_75_con_un_cf_connecting_ip_valido_manda_ese_valor_y_no_la_direccion_de_la_conexion(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '4']);
        $usuario = $this->jugadorConsentido();
        $this->ipDeLaConsulta = self::IP_A;
        for ($i = 1; $i <= 4; $i++) {
            $this->ipRemota = "198.51.100.{$i}";
            $this->consultar($usuario)->assertOk();
        }

        $this->ipRemota = '198.51.100.99';
        $this->afirmarLimiteIp($this->consultar($usuario));
    }

    // ---- Criterio 76 ----

    public function test_criterio_76_con_tope_5_la_consulta_6_da_limite_ip_y_a_la_hora_siguiente_la_ip_vuelve_a_preguntar(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '5']);
        $usuario = $this->jugadorConsentido();
        $this->ipDeLaConsulta = self::IP_A;
        for ($i = 1; $i <= 5; $i++) {
            $this->consultar($usuario)->assertOk();
        }
        $this->afirmarLimiteIp($this->consultar($usuario));

        $this->travelTo(now()->addMinutes(61));

        // Cuenta nueva: la primera ya respondió sus 5 del día y la hora siguiente es del mismo día UTC.
        $this->consultar($this->jugadorConsentido())->assertOk();
    }

    public function test_criterio_76_con_tope_100_el_tope_sigue_en_30(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '100']);
        $this->consumir(self::IP_A, 30);

        $this->ipDeLaConsulta = self::IP_A;
        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
    }

    public function test_criterio_76_con_un_tope_negativo_el_primer_pedido_ya_da_limite_ip(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '-1']);
        $this->ipDeLaConsulta = self::IP_A;
        $antes = $this->contadores();

        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
        $this->assertSame($antes, $this->contadores());
        $this->assertCount(0, $this->llamadas);
    }

    public function test_criterio_76_con_un_tope_no_entero_el_primer_pedido_ya_da_limite_ip(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => 'abc']);
        $this->ipDeLaConsulta = self::IP_A;

        $this->afirmarLimiteIp($this->consultar($this->jugadorConsentido()));
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 77 ----

    public function test_criterio_77_ni_los_logs_ni_las_tablas_ni_las_respuestas_contienen_la_ip(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_IP_HORA' => '3']);
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();
        $this->ipDeLaConsulta = self::IP_A;
        $this->ipRemota = '198.51.100.77';

        $respuestas = [];
        for ($i = 1; $i <= 3; $i++) {
            $respuestas[] = $this->consultar($usuario);
        }
        $bloqueada = $this->consultar($usuario);
        $respuestas[] = $bloqueada;
        $this->afirmarLimiteIp($bloqueada);

        $rechazos = array_values(array_filter($this->eventos($logs, 'asistente.consulta_rechazada'), fn (array $e) => ($e['motivo'] ?? null) === 'limite_ip'));
        $this->assertCount(1, $rechazos, 'Un rechazo registrado con motivo limite_ip');
        $this->assertSame(429, $rechazos[0]['http'] ?? null);
        $this->assertSame('warning', $rechazos[0]['nivel'] ?? null);

        $log = (string) file_get_contents($logs);
        foreach ([self::IP_A, '198.51.100.77', '203.0.113'] as $ip) {
            $this->assertStringNotContainsString($ip, $log, 'Los logs no llevan la IP');
        }
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $log, 'Ninguna IP, ni parcial');

        $tablas = $this->volcado();
        $this->assertStringContainsString('"key"', $tablas, 'Tienen que existir contadores en la tabla cache');
        foreach ([self::IP_A, '198.51.100.77', base64_encode(self::IP_A), rawurlencode(self::IP_A), hash('sha256', self::IP_A), md5(self::IP_A), sha1(self::IP_A)] as $forma) {
            $this->assertStringNotContainsString($forma, $tablas, 'Las tablas no guardan la IP ni un hash simple de ella');
        }

        foreach ($respuestas as $indice => $respuesta) {
            $this->assertStringNotContainsString(self::IP_A, (string) $respuesta->getContent().(string) $respuesta->headers, "La respuesta {$indice} contiene la IP");
        }
    }

    // ---- Criterio 73: simultaneidad con procesos separados ----

    public function test_criterio_73_con_20_pedidos_simultaneos_desde_la_misma_ip_y_tope_8_pasan_exactamente_8(): void
    {
        $this->travelBack();
        DB::statement("INSERT INTO estado_asistente (id, estado) VALUES (1, 'cerrado') ON CONFLICT (id) DO NOTHING");
        $contador = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pt_ip_'.bin2hex(random_bytes(6));
        $this->beforeApplicationDestroyed(static function () use ($contador): void {
            @unlink($contador);
        });
        $trabajos = [];
        for ($i = 0; $i < 20; $i++) {
            $usuario = $this->jugadorConsentido();
            $trabajos[] = [
                'correo' => $usuario->correo,
                'contrasena' => UserFactory::CLAVE_DE_PRUEBA,
                'torneo' => self::COPA,
                'pregunta' => self::PREGUNTA,
                'clave_idempotencia' => $this->uuid(),
                'contador' => $contador,
                'ip' => '203.0.113.60',
            ];
        }
        // La caché de los hijos es la de la base: un contador en memoria de cada proceso no se compartiría.
        $grupo = new GrupoDeProcesos($this->app, ['ASISTENTE_TOPE_IP_HORA' => '8', 'CACHE_STORE' => 'database']);
        $this->beforeApplicationDestroyed(static fn () => $grupo->detener());

        $grupo->iniciar($trabajos);
        $grupo->soltar();
        $salidas = $grupo->terminar();

        $resultados = [];
        foreach ($salidas as $i => $salida) {
            $this->assertNotEmpty($salida['resultado'], "El proceso {$i} no devolvió resultado (código ".var_export($salida['codigo'], true).'). '.$salida['errores']);
            $this->assertNull($salida['resultado']['error'] ?? null, "El proceso {$i} no pudo prepararse: ".($salida['resultado']['error'] ?? ''));
            $resultados[] = $salida['resultado'];
        }

        $bloqueados = array_filter($resultados, fn ($r) => $r['estado'] === 429 && $r['codigo'] === 'limite_ip');
        $pasaron = array_filter($resultados, fn ($r) => in_array($r['estado'], [200, 409], true));
        $this->assertCount(12, $bloqueados, 'Exactamente 12 de 20 reciben limite_ip: '.json_encode(array_column($resultados, 'estado')));
        $this->assertCount(8, $pasaron, 'Exactamente 8 pasan al paso siguiente (200, o 409 si el sitio estaba ocupado)');
        foreach ($bloqueados as $r) {
            $this->assertGreaterThanOrEqual(1, (int) $r['retry_after']);
            $this->assertLessThanOrEqual(3600, (int) $r['retry_after']);
        }
        $llamadas = is_file($contador) ? count(file($contador, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : 0;
        $this->assertLessThanOrEqual(8, $llamadas, 'Los bloqueados no llaman al simulado');
        $this->assertSame($llamadas, (int) DB::table('consultas_asistente')->count(), 'Los bloqueados no dejan fila');
    }
}
