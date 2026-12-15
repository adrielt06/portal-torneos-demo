<?php

namespace Tests\Feature\Asistente;

use App\Models\User;
use App\Models\ConsultaAsistente;
use App\Models\PruebaIa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios automáticos 28 a 32, 29a, 33 (parte secuencial), 36, 37, 63 y 64 de
 * docs/contratos/reglamentos-y-asistente.md (sección 7: topes). Reloj controlado, PostgreSQL real, IA simulada.
 * Las pruebas de simultaneidad con procesos separados están en ConcurrenciaTest.
 */
class TopesTest extends CasoDeAsistente
{
    private function en(string $utc): void
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
    }

    private function pregunta(User $usuario, string $tipo = 'cita', array $cambios = []): TestResponse
    {
        return $this->preguntar($usuario, $this->simulacionDe($tipo), $cambios);
    }

    private function retryAfter(TestResponse $respuesta): int
    {
        $this->assertTrue($respuesta->headers->has('Retry-After'), 'Un 429 trae Retry-After');

        return (int) $respuesta->headers->get('Retry-After');
    }

    /**
     * Un 429 sin llamada al simulado, sin fila nueva y con Retry-After.
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function afirmar429(TestResponse $respuesta, string $codigo, ?string $mensaje = null): array
    {
        $json = $this->afirmarError($respuesta, 429, $codigo, $mensaje);
        $this->afirmarSinClaveSiguiente($json);
        $this->assertCount(0, $this->llamadas, 'Un tope alcanzado no llama');

        return [$json, $this->retryAfter($respuesta)];
    }

    // ---- Criterio 28: tope diario de la cuenta (solo respondidas) ----

    public function test_criterio_28_cinco_respondidas_llegan_al_simulado_la_6_da_429_limite_cuenta_dia_y_los_fallidos_no_cuentan(): void
    {
        $usuario = $this->jugadorConsentido();
        Sleep::fake(); // la pausa del reintento de conexión no hace esperar a la prueba

        // 5 intentos fallidos antes: ni bajan restantes_hoy ni impiden las 5 respondidas.
        $this->en('2026-12-03 00:10:00');
        foreach (['timeout', 'http500', 'invalida', 'conexion', 'timeout'] as $tipo) {
            $respuesta = $this->pregunta($usuario, $tipo);
            $this->assertGreaterThanOrEqual(502, $respuesta->getStatusCode(), "El intento {$tipo} falla");
            $this->assertArrayNotHasKey('restantes_hoy', (array) $respuesta->json());
        }

        // 5 respondidas, cada una en una hora distinta (así no se llega a 10 por hora).
        $tipos = ['respuesta_con_cita' => 'cita', 'no_se' => 'no_se', 'no_verificada' => 'no_verificada'];
        $nombres = array_keys($tipos);
        for ($i = 0; $i < 5; $i++) {
            $this->en('2026-12-03 01:00:00');
            $this->travelTo(now()->addHours($i));
            $respuesta = $this->pregunta($usuario, $tipos[$nombres[$i % 3]]);

            $respuesta->assertOk();
            $this->assertSame($nombres[$i % 3], $respuesta->json('tipo'), "Consulta respondida número ".($i + 1));
            $this->assertSame(4 - $i, $respuesta->json('restantes_hoy'), 'restantes_hoy baja de a uno, solo con las respondidas');
            $this->assertCount(1, $this->llamadas, 'Cada una llega al simulado');
        }

        // La 6.
        $this->en('2026-12-03 11:00:00');
        $respuesta = $this->pregunta($usuario);
        [, $espera] = $this->afirmar429($respuesta, 'limite_cuenta_dia', self::MSG_LIMITE_DIA);
        $this->assertGreaterThanOrEqual($this->segundosHasta('2026-12-04 00:00:00'), $espera + 1, 'Retry-After llega hasta las 00:00 UTC');
        $this->assertLessThanOrEqual($this->segundosHasta('2026-12-04 00:00:00') + 1, $espera);
        $this->assertSame(10, ConsultaAsistente::query()->count(), '5 fallidas + 5 respondidas; la 6 no deja fila');
        $this->assertSame(5, ConsultaAsistente::query()->whereIn('estado', ['respuesta_con_cita', 'no_se', 'no_verificada'])->count());
    }

    public function test_criterio_28_otra_cuenta_no_se_ve_afectada_por_el_tope_diario_de_la_primera(): void
    {
        $primera = $this->jugadorConsentido();
        $segunda = $this->jugadorConsentido();
        $this->sembrar(5, ['usuario_id' => $primera->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);

        $this->afirmar429($this->pregunta($primera), 'limite_cuenta_dia');
        $respuesta = $this->pregunta($segunda);

        $respuesta->assertOk();
        $this->assertSame(4, $respuesta->json('restantes_hoy'));
    }

    public function test_criterio_28_las_fallidas_e_interrumpidas_no_cuentan_como_respondidas_en_el_tope_diario(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->sembrar(7, ['usuario_id' => $usuario->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
        $this->sembrar(3, ['usuario_id' => $usuario->id, 'estado' => 'reservada', 'creada_en' => fn (int $i) => now()->subHours($i + 8)]);

        $respuesta = $this->pregunta($usuario);

        $respuesta->assertOk();
        $this->assertSame(4, $respuesta->json('restantes_hoy'), '10 filas fallidas o interrumpidas no bajan restantes_hoy');
    }

    // ---- Criterio 29: tope por hora de la cuenta ----

    private function vinculoDeHora(TestResponse $respuesta, int $espera): void
    {
        $json = $respuesta->json();
        $this->assertSame('limite_cuenta_hora', $json['codigo']);
        $this->assertMatchesRegularExpression('/^Hiciste demasiados intentos en esta hora \(se cuentan también los que fallaron\)\. Probá de nuevo en (\d+) minutos?\.$/u', $json['mensaje']);
        preg_match('/en (\d+) minuto/', $json['mensaje'], $m);
        $this->assertSame((int) ceil($espera / 60), (int) $m[1], 'N minutos coincide con Retry-After');
    }

    public function test_criterio_29_diez_intentos_en_la_hora_con_6_fallidos_y_4_respondidos_el_11_da_429_y_a_la_hora_siguiente_vuelve_a_poder(): void
    {
        $usuario = $this->jugadorConsentido();
        $otra = $this->jugadorConsentido();
        Sleep::fake();
        $this->en('2026-12-03 12:30:00');

        // 4 respondidas (no 5): con 5 la cuenta llegaría a su tope diario y a la hora siguiente el 429 sería del día, no de la hora.
        foreach (array_merge(array_fill(0, 4, 'cita'), ['timeout', 'http500', 'invalida', 'conexion', 'timeout', 'http500']) as $tipo) {
            $this->pregunta($usuario, $tipo);
        }
        $this->assertSame(10, ConsultaAsistente::query()->where('usuario_id', $usuario->id)->count(), '10 intentos en la hora');
        $antes = $this->conteo();

        $respuesta = $this->pregunta($usuario);

        [, $espera] = $this->afirmar429($respuesta, 'limite_cuenta_hora');
        $this->assertSame(1800, $espera, 'Faltan 30 minutos para cerrar la hora');
        $this->vinculoDeHora($respuesta, $espera);
        $this->assertSame($antes, $this->conteo(), 'El intento 11 no deja fila');
        $this->assertSame(200, $this->pregunta($otra)->getStatusCode(), 'El tope es por cuenta');

        $this->en('2026-12-03 13:00:00');
        $this->assertSame(200, $this->pregunta($usuario)->getStatusCode(), 'En la hora siguiente la cuenta vuelve a poder preguntar');
    }

    public function test_criterio_29_diez_intentos_fallidos_sin_ninguna_respuesta_tambien_llegan_al_tope_de_la_hora(): void
    {
        $usuario = $this->jugadorConsentido();
        Sleep::fake();
        $this->en('2026-12-03 12:10:00');

        for ($i = 0; $i < 10; $i++) {
            $this->assertGreaterThanOrEqual(502, $this->pregunta($usuario, ['timeout', 'http500', 'invalida'][$i % 3])->getStatusCode());
        }
        $respuesta = $this->pregunta($usuario);

        $this->afirmar429($respuesta, 'limite_cuenta_hora');
        $this->assertSame(0, ConsultaAsistente::query()->whereIn('estado', ['respuesta_con_cita', 'no_se', 'no_verificada'])->count());
    }

    public function test_criterio_29_el_chequeo_por_hora_va_antes_que_el_diario(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->en('2026-12-03 12:30:00');
        $this->sembrar(5, ['usuario_id' => $usuario->id, 'estado' => 'respuesta_con_cita', 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);
        $this->sembrar(5, ['usuario_id' => $usuario->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subMinutes($i + 6)]);

        // 10 intentos en la hora y 5 respondidas en el día: están alcanzados los dos topes.
        $respuesta = $this->pregunta($usuario);

        $this->afirmar429($respuesta, 'limite_cuenta_hora');
    }

    public function test_criterio_29_un_reintento_automatico_no_suma_en_el_tope_de_la_hora(): void
    {
        $usuario = $this->jugadorConsentido();
        Sleep::fake();
        $this->en('2026-12-03 12:30:00');
        for ($i = 0; $i < 8; $i++) {
            $this->pregunta($usuario, 'http500');
        }
        $conReintento = $this->pregunta($usuario, 'conexion_y_cita');
        $this->assertSame(200, $conReintento->getStatusCode());
        $this->assertCount(2, $this->llamadas, 'La consulta hizo un reintento de conexión');
        $this->assertSame(9, ConsultaAsistente::query()->where('usuario_id', $usuario->id)->count(), '8 + 1 intentos');

        $decimo = $this->pregunta($usuario);
        $this->assertSame(200, $decimo->getStatusCode(), 'Con 9 intentos y un reintento que no suma, el intento 10 todavía pasa');
        $this->afirmar429($this->pregunta($usuario), 'limite_cuenta_hora');
    }

    // ---- Criterio 29a: cuenta administrador ----

    public function test_criterio_29a_el_administrador_tiene_topes_propios_de_30_y_no_los_del_jugador_25_intentos_en_una_hora_y_mas_de_5_respondidas_pasan(): void
    {
        $admin = $this->administradorConsentido();
        Sleep::fake();
        $this->en('2026-12-03 12:30:00');
        $respondidas = 0;

        for ($i = 0; $i < 25; $i++) {
            $tipo = $i < 15 ? 'cita' : ['timeout', 'http500', 'invalida', 'conexion', 'no_se'][$i % 5];
            $respuesta = $this->pregunta($admin, $tipo);

            $this->assertNotSame(429, $respuesta->getStatusCode(), "Intento {$i}: más de 10 por hora y más de 5 por día no es tope para el administrador");
            if ($respuesta->getStatusCode() === 200) {
                $respondidas++;
                $this->assertSame(30 - $respondidas, $respuesta->json('restantes_hoy'), 'restantes_hoy del administrador es un entero sobre 30 (D-079 y cambio del 8/12/2026), nunca null');
            }
        }

        $this->assertGreaterThan(5, $respondidas, 'Más de 5 respondidas en el día');
        $this->assertSame(25, ConsultaAsistente::query()->where('usuario_id', $admin->id)->count());
    }

    // ---- Criterios 65 a 68 (D-079): topes propios de la cuenta administrador ----

    private function mensajeHora(TestResponse $respuesta): void
    {
        $this->vinculoDeHora($respuesta, $this->retryAfter($respuesta));
    }

    public function test_criterio_65_el_administrador_hace_30_intentos_fallidos_en_la_hora_el_31_da_429_limite_cuenta_hora_y_a_la_hora_siguiente_vuelve_a_poder(): void
    {
        $admin = $this->administradorConsentido();
        Sleep::fake();
        $this->en('2026-12-03 12:30:00');

        for ($i = 0; $i < 30; $i++) {
            $respuesta = $this->pregunta($admin, ['http500', 'invalida'][$i % 2]);
            $this->assertSame(502, $respuesta->getStatusCode(), "Intento {$i}: pasa al simulado y falla");
        }
        $this->assertSame(30, ConsultaAsistente::query()->where('usuario_id', $admin->id)->count());
        $antes = $this->conteo();

        $respuesta = $this->pregunta($admin);

        [, $espera] = $this->afirmar429($respuesta, 'limite_cuenta_hora');
        $this->assertSame(1800, $espera, 'Faltan 30 minutos para cerrar la hora');
        $this->mensajeHora($respuesta);
        $this->assertSame($antes, $this->conteo(), 'El intento 31 no deja fila ni cambia contadores');

        $this->en('2026-12-03 13:00:00');
        $this->assertSame(200, $this->pregunta($admin)->getStatusCode(), 'En la hora siguiente vuelve a poder preguntar');
    }

    public function test_criterio_65_el_intento_30_de_la_hora_todavia_pasa_con_29_sembrados(): void
    {
        $admin = $this->administradorConsentido();
        $this->en('2026-12-03 12:30:00');
        $this->sembrar(29, ['usuario_id' => $admin->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subSeconds($i + 1)]);

        $this->assertSame(200, $this->pregunta($admin)->getStatusCode(), 'El intento 30 pasa');
        $this->afirmar429($this->pregunta($admin), 'limite_cuenta_hora');
    }

    public function test_criterio_65_el_tope_por_hora_del_administrador_es_por_cuenta_y_el_jugador_conserva_el_suyo(): void
    {
        $admin = $this->administradorConsentido();
        $jugador = $this->jugadorConsentido();
        $this->en('2026-12-03 12:30:00');
        $this->sembrar(30, ['usuario_id' => $admin->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subSeconds($i + 1)]);

        $this->afirmar429($this->pregunta($admin), 'limite_cuenta_hora');
        $this->assertSame(200, $this->pregunta($jugador)->getStatusCode(), 'El jugador no se ve afectado');
    }

    public function test_criterio_66_el_administrador_responde_30_en_dos_horas_restantes_hoy_baja_de_29_a_0_nunca_null_y_la_31_da_429_limite_cuenta_dia_con_N_30(): void
    {
        $admin = $this->administradorConsentido();
        $tipos = ['cita', 'no_se', 'no_verificada'];

        for ($i = 0; $i < 30; $i++) {
            $this->en($i < 15 ? '2026-12-03 02:10:00' : '2026-12-03 03:10:00');
            $respuesta = $this->pregunta($admin, $tipos[$i % 3]);

            $respuesta->assertOk();
            $this->assertSame(29 - $i, $respuesta->json('restantes_hoy'), 'restantes_hoy baja de a uno y nunca es null');
            $this->assertSame(1, count($this->llamadas), "La respondida {$i} llega al simulado");
        }

        $this->en('2026-12-03 04:00:00');
        $respuesta = $this->pregunta($admin);
        [, $espera] = $this->afirmar429($respuesta, 'limite_cuenta_dia', self::mensajeLimiteDia(30));
        $this->assertSame($this->segundosHasta('2026-12-04 00:00:00'), $espera, 'Retry-After hasta las 00:00 UTC');
        $this->assertSame(30, ConsultaAsistente::query()->where('usuario_id', $admin->id)->count(), 'La 31 no deja fila');
        $this->assertSame(30, $this->conteo()['llamadas']);
    }

    public function test_criterio_66_las_fallidas_no_cuentan_en_las_30_del_dia_del_administrador(): void
    {
        $admin = $this->administradorConsentido();
        $this->sembrar(15, ['usuario_id' => $admin->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subHours(1 + intdiv($i, 10))->subSeconds($i)]);
        $this->sembrar(29, ['usuario_id' => $admin->id, 'creada_en' => fn (int $i) => now()->subHours(1 + intdiv($i, 15))->subMinutes(40 + $i % 10)]);

        $ultima = $this->pregunta($admin);

        $ultima->assertOk();
        $this->assertSame(0, $ultima->json('restantes_hoy'), 'La respondida 30 deja 0');
        $this->afirmar429($this->pregunta($admin), 'limite_cuenta_dia', self::mensajeLimiteDia(30));
    }

    public function test_criterio_66_el_dia_nuevo_a_las_00_00_utc_el_administrador_vuelve_a_tener_30(): void
    {
        $admin = $this->administradorConsentido();
        $this->en('2026-12-03 23:59:59');
        $this->sembrar(30, ['usuario_id' => $admin->id, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-03 10:00:00', 'UTC')->addHours(intdiv($i, 15))->addMinutes($i % 15)]);

        [, $espera] = $this->afirmar429($this->pregunta($admin), 'limite_cuenta_dia', self::mensajeLimiteDia(30));
        $this->assertSame(1, $espera);

        $this->en('2026-12-04 00:00:00');
        $respuesta = $this->pregunta($admin);
        $respuesta->assertOk();
        $this->assertSame(29, $respuesta->json('restantes_hoy'));
    }

    public function test_criterio_67_con_variables_admin_en_5_el_administrador_recibe_429_en_el_intento_6_de_la_hora_y_el_jugador_no_cambia(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_ADMIN_HORA' => '5', 'ASISTENTE_TOPE_ADMIN_DIA' => '5']);
        Sleep::fake();
        $admin = $this->administradorConsentido();
        $jugador = $this->jugadorConsentido();

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(502, $this->pregunta($admin, 'http500')->getStatusCode(), "Intento {$i} del administrador");
        }
        $this->afirmar429($this->pregunta($admin), 'limite_cuenta_hora');

        // El jugador sigue con 10 por hora: 9 intentos sembrados y el 10 pasa, el 11 no.
        $this->sembrar(9, ['usuario_id' => $jugador->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subSeconds($i + 1)]);
        $this->assertSame(200, $this->pregunta($jugador)->getStatusCode(), 'El intento 10 del jugador pasa');
        $this->afirmar429($this->pregunta($jugador), 'limite_cuenta_hora');
    }

    public function test_criterio_67_con_variables_admin_en_5_el_administrador_recibe_429_en_la_respondida_6_del_dia_con_N_5_y_el_jugador_sigue_con_5(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_ADMIN_HORA' => '5', 'ASISTENTE_TOPE_ADMIN_DIA' => '5']);
        $admin = $this->administradorConsentido();
        $jugador = $this->jugadorConsentido();
        $this->sembrar(5, ['usuario_id' => $admin->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
        $this->sembrar(4, ['usuario_id' => $jugador->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);

        $this->afirmar429($this->pregunta($admin), 'limite_cuenta_dia', self::mensajeLimiteDia(5));
        $respuesta = $this->pregunta($jugador);
        $respuesta->assertOk();
        $this->assertSame(0, $respuesta->json('restantes_hoy'), 'El jugador conserva su tope de 5');
        $this->afirmar429($this->pregunta($jugador), 'limite_cuenta_dia', self::mensajeLimiteDia(5));
    }

    public function test_criterio_67_con_variables_de_la_cuenta_en_5_el_jugador_baja_a_5_por_hora_y_el_administrador_sigue_con_30(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_CUENTA_HORA' => '5', 'ASISTENTE_TOPE_CUENTA_DIA' => '5']);
        Sleep::fake();
        $jugador = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();

        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(502, $this->pregunta($jugador, 'http500')->getStatusCode());
        }
        $this->afirmar429($this->pregunta($jugador), 'limite_cuenta_hora');

        for ($i = 0; $i < 12; $i++) {
            $respuesta = $this->pregunta($admin);
            $respuesta->assertOk();
            $this->assertSame(29 - $i, $respuesta->json('restantes_hoy'), 'El administrador sigue con 30');
        }
    }

    public function test_criterio_67_con_variables_de_la_cuenta_en_3_el_jugador_baja_a_3_por_dia_con_N_3_y_el_administrador_sigue_con_30(): void
    {
        // Con 5 el jugador ya está en su máximo (cambio del 8/12/2026): se usa 3 para comprobar que la variable baja el tope.
        $this->conVariables(['ASISTENTE_TOPE_CUENTA_HORA' => '5', 'ASISTENTE_TOPE_CUENTA_DIA' => '3']);
        $jugador = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();
        $this->sembrar(3, ['usuario_id' => $jugador->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
        $this->sembrar(5, ['usuario_id' => $admin->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);

        $this->afirmar429($this->pregunta($jugador), 'limite_cuenta_dia', self::mensajeLimiteDia(3));
        $respuesta = $this->pregunta($admin);
        $respuesta->assertOk();
        $this->assertSame(24, $respuesta->json('restantes_hoy'), '5 sembradas + esta: 6 de 30');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function variablesDelAdministradorFueraDeRango(): array
    {
        return [
            'hora mayor que 30 se limita a 30' => ['ASISTENTE_TOPE_ADMIN_HORA', '500', 30],
            'hora negativa equivale a 0' => ['ASISTENTE_TOPE_ADMIN_HORA', '-1', 0],
            'hora no entera equivale a 0' => ['ASISTENTE_TOPE_ADMIN_HORA', 'abc', 0],
            'dia mayor que 30 se limita a 30' => ['ASISTENTE_TOPE_ADMIN_DIA', '500', 30],
            'dia negativo equivale a 0' => ['ASISTENTE_TOPE_ADMIN_DIA', '-1', 0],
            'dia no entero equivale a 0' => ['ASISTENTE_TOPE_ADMIN_DIA', '2.5', 0],
        ];
    }

    #[DataProvider('variablesDelAdministradorFueraDeRango')]
    public function test_criterio_67_las_variables_del_administrador_solo_bajan_el_tope_nunca_lo_suben_y_un_valor_invalido_vale_0(string $variable, string $valor, int $efectivo): void
    {
        $this->conVariables([$variable => $valor]);
        $admin = $this->administradorConsentido();
        $esHora = $variable === 'ASISTENTE_TOPE_ADMIN_HORA';
        $codigo = $esHora ? 'limite_cuenta_hora' : 'limite_cuenta_dia';
        if ($efectivo === 30) {
            $this->sembrar(30, $esHora
                ? ['usuario_id' => $admin->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subSeconds($i + 1)]
                : ['usuario_id' => $admin->id, 'creada_en' => fn (int $i) => now()->subHours(1 + intdiv($i, 15))->subMinutes($i % 15)]);
        }

        $respuesta = $this->pregunta($admin);

        $this->afirmar429($respuesta, $codigo, $esHora ? null : self::mensajeLimiteDia($efectivo));
        $this->assertSame($efectivo === 30 ? 30 : 0, ConsultaAsistente::query()->count());
    }

    public function test_criterio_68_con_tope_del_sitio_en_8_cinco_del_administrador_y_tres_del_jugador_llegan_al_simulado_la_novena_da_429_limite_sitio_dia_y_restantes_hoy_nunca_es_null(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '8']);
        Sleep::fake();
        $admin = $this->administradorConsentido();
        $jugador = $this->jugadorConsentido();
        $otro = $this->jugadorConsentido();

        for ($i = 0; $i < 5; $i++) {
            $respuesta = $this->pregunta($admin);
            $respuesta->assertOk();
            $restantes = $respuesta->json('restantes_hoy');
            $this->assertIsInt($restantes, 'restantes_hoy del administrador es un entero');
            $this->assertSame(29 - $i, $restantes);
            $this->assertCount(1, $this->llamadas);
        }
        foreach (['cita', 'http500', 'no_se'] as $i => $tipo) {
            $respuesta = $this->pregunta($i % 2 === 0 ? $jugador : $otro, $tipo);
            $this->assertSame(self::HTTP_DE_SIMULACION[$tipo], $respuesta->getStatusCode(), "Llamada de jugador {$tipo}");
            $this->assertCount(1, $this->llamadas, 'Llega al simulado');
        }
        $this->assertSame(8, $this->conteo()['llamadas'], '8 llamadas de todas las cuentas');

        $novena = $this->pregunta($admin);

        $this->afirmar429($novena, 'limite_sitio_dia', self::MSG_LIMITE_SITIO_DIA);
        $this->afirmar429($this->pregunta($jugador), 'limite_sitio_dia');
        $this->assertSame(8, $this->conteo()['llamadas'], 'La novena no llegó a Cloudflare');
    }

    // ---- Criterio 30: tope del sitio por día y por mes ----

    public function test_criterio_30_con_100_llamadas_del_sitio_en_el_dia_repartidas_entre_cuentas_la_101_da_429_limite_sitio_dia(): void
    {
        $usuarios = [];
        for ($i = 0; $i < 5; $i++) {
            $usuarios[] = $this->jugador()->id;
        }
        $this->sembrar(99, ['usuario_id' => fn (int $i) => $usuarios[$i % 5], 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);
        $centesima = $this->jugadorConsentido();
        $siguiente = $this->jugadorConsentido();

        $this->assertSame(200, $this->pregunta($centesima)->getStatusCode(), 'La llamada 100 todavía pasa');
        $this->assertCount(1, $this->llamadas);
        $respuesta = $this->pregunta($siguiente);

        [, $espera] = $this->afirmar429($respuesta, 'limite_sitio_dia', self::MSG_LIMITE_SITIO_DIA);
        $this->assertGreaterThanOrEqual(1, $espera);
        $this->assertSame(100, $this->conteo()['llamadas']);
    }

    public function test_criterio_30_el_tope_del_sitio_suma_las_llamadas_enviadas_y_no_las_filas(): void
    {
        $this->sembrar(49, ['llamadas' => 2, 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]); // 98 llamadas en 49 filas
        $uno = $this->jugadorConsentido();
        $dos = $this->jugadorConsentido();
        $tres = $this->jugadorConsentido();

        $this->assertSame(200, $this->pregunta($uno)->getStatusCode(), '99');
        $this->assertSame(200, $this->pregunta($dos)->getStatusCode(), '100');
        $this->afirmar429($this->pregunta($tres), 'limite_sitio_dia');
    }

    public function test_criterio_30_con_1000_llamadas_en_el_mes_la_1001_da_429_limite_sitio_mes(): void
    {
        $this->en('2026-12-20 12:00:00');
        $otro = $this->jugador()->id;
        $this->sembrar(999, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addDays(intdiv($i, 60))->addSeconds($i)]);
        $milesima = $this->jugadorConsentido();
        $siguiente = $this->jugadorConsentido();

        $this->assertSame(200, $this->pregunta($milesima)->getStatusCode(), 'La llamada 1.000 todavía pasa');
        $respuesta = $this->pregunta($siguiente);

        [, $espera] = $this->afirmar429($respuesta, 'limite_sitio_mes', self::MSG_LIMITE_SITIO_MES);
        $this->assertSame($this->segundosHasta('2027-01-01 00:00:00'), $espera, 'Retry-After llega al día 1 del mes próximo, 00:00 UTC');
        $this->assertSame(1000, $this->conteo()['llamadas']);
    }

    public function test_criterio_30_si_estan_alcanzados_el_del_dia_y_el_del_mes_se_informa_primero_el_del_dia(): void
    {
        $this->en('2026-12-20 12:00:00');
        $otro = $this->jugador()->id;
        $this->sembrar(900, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addDays(intdiv($i, 100))]);
        $this->sembrar(100, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);

        $this->afirmar429($this->pregunta($this->jugadorConsentido()), 'limite_sitio_dia');
    }

    // ---- Criterio 31: reinicio con reloj controlado ----

    public function test_criterio_31_a_las_23_59_59_utc_el_tope_diario_del_sitio_sigue_y_a_las_00_00_00_utc_se_reinicia_las_21_00_de_argentina(): void
    {
        $dia = Carbon::parse('2026-12-10 20:59:59', 'America/Argentina/Buenos_Aires');
        $this->travelTo($dia);
        $this->assertSame('2026-12-10 23:59:59', now()->utc()->format('Y-m-d H:i:s'), '20:59:59 en Argentina es 23:59:59 UTC');
        $this->sembrar(100, ['creada_en' => fn (int $i) => Carbon::parse('2026-12-10 10:00:00', 'UTC')->addMinutes($i)]);
        $usuario = $this->jugadorConsentido();

        [, $espera] = $this->afirmar429($this->pregunta($usuario), 'limite_sitio_dia');
        $this->assertSame(1, $espera, 'Falta 1 segundo para las 21:00 de Argentina');

        $this->travelTo(Carbon::parse('2026-12-10 21:00:00', 'America/Argentina/Buenos_Aires'));
        $this->assertSame('2026-12-11 00:00:00', now()->utc()->format('Y-m-d H:i:s'));
        $respuesta = $this->pregunta($usuario);
        $respuesta->assertOk();
        $this->assertCount(1, $this->llamadas, 'A las 21:00 de Argentina el tope diario del sitio se reinició');
    }

    public function test_criterio_31_a_las_23_59_59_utc_el_tope_diario_de_la_cuenta_sigue_y_a_las_00_00_00_utc_se_reinicia(): void
    {
        $this->en('2026-12-10 23:59:59');
        $usuario = $this->jugadorConsentido();
        $this->sembrar(5, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-10 00:30:00', 'UTC')->addHours($i)]);

        [, $espera] = $this->afirmar429($this->pregunta($usuario), 'limite_cuenta_dia', self::MSG_LIMITE_DIA);
        $this->assertSame(1, $espera);

        $this->en('2026-12-11 00:00:00');
        $respuesta = $this->pregunta($usuario);
        $respuesta->assertOk();
        $this->assertSame(4, $respuesta->json('restantes_hoy'), 'El día nuevo arranca con 5 disponibles');
    }

    public function test_decision_15_12_el_tope_del_jugador_agotado_a_las_20_50_de_argentina_sigue_a_las_20_59_y_vuelve_a_las_21_01(): void
    {
        $ar = 'America/Argentina/Buenos_Aires';
        $usuario = $this->jugadorConsentido();

        $this->travelTo(Carbon::parse('2026-12-10 20:50:00', $ar));
        $this->assertSame('2026-12-10 23:50:00', now()->utc()->format('Y-m-d H:i:s'));
        for ($i = 0; $i < 5; $i++) {
            $this->pregunta($usuario)->assertOk();
            $this->assertCount(1, $this->llamadas, 'Cada una de las 5 del día llega al simulado');
        }

        $this->travelTo(Carbon::parse('2026-12-10 20:59:00', $ar));
        $this->afirmar429($this->pregunta($usuario), 'limite_cuenta_dia', self::MSG_LIMITE_DIA);

        $this->travelTo(Carbon::parse('2026-12-10 21:01:00', $ar));
        $this->assertSame('2026-12-11 00:01:00', now()->utc()->format('Y-m-d H:i:s'));
        $respuesta = $this->pregunta($usuario);
        $respuesta->assertOk();
        $this->assertSame(4, $respuesta->json('restantes_hoy'), 'A las 21:01 de Argentina arranca un día nuevo con 5 disponibles');
        $this->assertCount(1, $this->llamadas, 'La de las 21:01 llegó al simulado');
    }

    public function test_criterio_31_el_mensual_no_se_reinicia_a_medianoche_del_dia_siguiente_y_si_el_dia_1_a_las_00_00_utc(): void
    {
        $otro = $this->jugador()->id;
        $this->sembrar(900, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addDays(intdiv($i, 100))]);
        $this->sembrar(100, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-15 10:00:00', 'UTC')->addMinutes($i)]);
        $usuario = $this->jugadorConsentido();

        // 23:59:59 del día 15: están alcanzados el diario y el mensual; se informa el diario.
        $this->en('2026-12-15 23:59:59');
        $this->afirmar429($this->pregunta($usuario), 'limite_sitio_dia');

        // 00:00:00 del día 16: el diario se reinició, el mensual no.
        $this->en('2026-12-16 00:00:00');
        [, $espera] = $this->afirmar429($this->pregunta($usuario), 'limite_sitio_mes', self::MSG_LIMITE_SITIO_MES);
        $this->assertSame($this->segundosHasta('2027-01-01 00:00:00'), $espera);

        // 23:59:59 del día 31: sigue alcanzado.
        $this->en('2026-12-31 23:59:59');
        [, $espera] = $this->afirmar429($this->pregunta($usuario), 'limite_sitio_mes');
        $this->assertSame(1, $espera);

        // 00:00:00 del día 1 del mes siguiente: se reinicia.
        $this->en('2027-01-01 00:00:00');
        $this->assertSame(200, $this->pregunta($usuario)->getStatusCode());
        $this->assertCount(1, $this->llamadas);
    }

    public function test_criterio_31_la_hora_se_reinicia_en_el_minuto_00(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->sembrar(10, ['usuario_id' => $usuario->id, 'estado' => 'error', 'creada_en' => fn (int $i) => Carbon::parse('2026-12-03 12:00:00', 'UTC')->addSeconds($i)]);

        $this->en('2026-12-03 12:59:59');
        $this->afirmar429($this->pregunta($usuario), 'limite_cuenta_hora');

        $this->en('2026-12-03 13:00:00');
        $this->assertSame(200, $this->pregunta($usuario)->getStatusCode());
    }

    // ---- Criterio 32: los rechazos no cambian ningún contador ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function rechazos(): array
    {
        return [
            'sin sesion 401' => ['sin_sesion'],
            'sin consentimiento 403' => ['sin_consentimiento'],
            'csrf 419' => ['csrf'],
            'pregunta invalida 422' => ['pregunta_invalida'],
            'torneo invalido 422' => ['torneo_invalido'],
            'clave mal formada 422' => ['clave_mal_formada'],
            'modo invalido del administrador 422' => ['modo_invalido'],
            'otra consulta en curso 409' => ['ocupado'],
            'tope por hora 429' => ['limite_hora'],
            'tope por dia de la cuenta 429' => ['limite_dia'],
            'tope del sitio por dia 429' => ['limite_sitio_dia'],
            'tope del sitio por mes 429' => ['limite_sitio_mes'],
            'asistente apagado 503' => ['apagado'],
            'sin configurar 503' => ['no_configurado'],
            'modo de la variable invalido 503' => ['modo_variable'],
        ];
    }

    #[DataProvider('rechazos')]
    public function test_criterio_32_un_rechazo_no_cambia_ningun_contador_ni_crea_fila(string $caso): void
    {
        $usuario = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();
        $otro = $this->jugador()->id;

        switch ($caso) {
            case 'limite_hora':
                $this->sembrar(10, ['usuario_id' => $usuario->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);
                break;
            case 'limite_dia':
                $this->sembrar(5,['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
                break;
            case 'limite_sitio_dia':
                $this->sembrar(100, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);
                break;
            case 'limite_sitio_mes':
                $this->sembrar(1000, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addSeconds($i)]);
                $this->en('2026-12-30 12:00:00');
                break;
            case 'ocupado':
                $this->sembrar(1, ['usuario_id' => $otro, 'estado' => 'reservada', 'creada_en' => now()->subSeconds(20)]);
                break;
            case 'apagado':
                $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
                break;
            case 'modo_variable':
                $this->conVariables(['ASISTENTE_MODO_MODELO' => 'X']);
                break;
            case 'no_configurado':
                config(['services.workers_ai.token' => null]);
                break;
        }
        $this->simular();
        $antes = $this->conteo();

        $respuesta = match ($caso) {
            'sin_sesion' => $this->consultar(null),
            'sin_consentimiento' => $this->consultar($this->jugador()),
            'csrf' => $this->consultar($usuario, null, null),
            'pregunta_invalida' => $this->consultar($usuario, $this->cuerpo(['pregunta' => 'ab'])),
            'torneo_invalido' => $this->consultar($usuario, $this->cuerpo(['torneo' => 'no-existe'])),
            'clave_mal_formada' => $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => 'x'])),
            'modo_invalido' => $this->consultar($admin, $this->cuerpo(['modo' => 'Z'])),
            default => $this->consultar($usuario),
        };

        $this->assertContains($respuesta->getStatusCode(), [401, 403, 409, 419, 422, 429, 503], 'Fue un rechazo');
        $this->afirmarNadaReservado($antes, $caso);
    }

    // ---- D-094 y cambio del 8/12/2026: valores por defecto del tope del sitio (250 por día, 7.500 por mes; antes 500 y 15.000) ----
    // La base de las pruebas fija 100 y 1.000 (las variables solo pueden bajar el tope); estas pruebas las quitan.

    public function test_d094_sin_variables_el_tope_del_sitio_por_dia_es_250_la_250_pasa_y_la_251_da_429(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => null, 'ASISTENTE_TOPE_SITIO_MES' => null]);
        $otro = $this->jugador()->id;
        $this->sembrar(249, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => now()->subMinutes($i % 600 + 1)]);
        $doscientasCincuenta = $this->jugadorConsentido();
        $siguiente = $this->jugadorConsentido();

        $this->assertSame(200, $this->pregunta($doscientasCincuenta)->getStatusCode(), 'La llamada 250 todavía pasa');
        $this->afirmar429($this->pregunta($siguiente), 'limite_sitio_dia', self::MSG_LIMITE_SITIO_DIA);
        $this->assertSame(250, $this->conteo()['llamadas']);
    }

    public function test_d094_sin_variables_el_tope_del_sitio_por_mes_es_7500_la_7500_pasa_y_la_7501_da_429(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => null, 'ASISTENTE_TOPE_SITIO_MES' => null]);
        $this->en('2026-12-20 12:00:00');
        $otro = $this->jugador()->id;
        // 7.499 llamadas repartidas entre los días 1 y 13 (antes del día 20, que es "hoy").
        $this->sembrar(7499, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addDays(intdiv($i, 600))->addSeconds($i % 600)]);
        $ultima = $this->jugadorConsentido();
        $siguiente = $this->jugadorConsentido();

        $this->assertSame(200, $this->pregunta($ultima)->getStatusCode(), 'La llamada 7.500 todavía pasa');
        $this->afirmar429($this->pregunta($siguiente), 'limite_sitio_mes', self::MSG_LIMITE_SITIO_MES);
        $this->assertSame(7500, $this->conteo()['llamadas']);
    }

    // ---- Criterio 33 (parte secuencial) ----

    public function test_criterio_33_con_tope_efectivo_8_el_simulado_recibe_exactamente_8_llamadas_y_la_novena_no_llega(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '8']);
        $usuarios = [];
        for ($i = 0; $i < 9; $i++) {
            $usuarios[] = $this->jugadorConsentido();
        }

        $llamadas = 0;
        for ($i = 0; $i < 8; $i++) {
            $this->assertSame(200, $this->pregunta($usuarios[$i])->getStatusCode());
            $llamadas += count($this->llamadas);
        }
        $novena = $this->pregunta($usuarios[8]);

        $this->afirmar429($novena, 'limite_sitio_dia');
        $this->assertSame(8, $llamadas);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function variablesMayoresQueElMaximo(): array
    {
        return [
            'sitio por dia 1000' => ['ASISTENTE_TOPE_SITIO_DIA', '1000', 'limite_sitio_dia'],
            'sitio por mes 20000' => ['ASISTENTE_TOPE_SITIO_MES', '20000', 'limite_sitio_mes'],
            'cuenta por dia 50' => ['ASISTENTE_TOPE_CUENTA_DIA', '50', 'limite_cuenta_dia'],
            'cuenta por hora 100' => ['ASISTENTE_TOPE_CUENTA_HORA', '100', 'limite_cuenta_hora'],
        ];
    }

    #[DataProvider('variablesMayoresQueElMaximo')]
    public function test_criterio_33_una_variable_mayor_que_el_maximo_del_codigo_se_limita_al_maximo(string $variable, string $valor, string $codigo): void
    {
        // D-094 y cambio del 8/12/2026: el máximo del código es 250 por día y 7.500 por mes (las cuentas: 5 por día y 10 por hora).
        $this->conVariables([$variable => $valor]);
        $this->en('2026-12-20 12:30:00'); // no a las :00: el tope por hora es por hora de reloj y las filas sembradas van hacia atrás
        $usuario = $this->jugadorConsentido();
        $otro = $this->jugador()->id;
        match ($variable) {
            'ASISTENTE_TOPE_SITIO_DIA' => $this->sembrar(250, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => now()->subMinutes($i % 600 + 1)]),
            'ASISTENTE_TOPE_SITIO_MES' => $this->sembrar(7500, ['usuario_id' => $otro, 'creada_en' => fn (int $i) => Carbon::parse('2026-12-01 10:00:00', 'UTC')->addDays(intdiv($i, 1100))->addSeconds($i % 1100)]),
            'ASISTENTE_TOPE_CUENTA_DIA' => $this->sembrar(5, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]),
            'ASISTENTE_TOPE_CUENTA_HORA' => $this->sembrar(10,['usuario_id' => $usuario->id, 'estado' => 'error', 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]),
        };

        $this->afirmar429($this->pregunta($usuario), $codigo);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function variablesNegativasONoEnteras(): array
    {
        $casos = [];
        $variables = ['ASISTENTE_TOPE_SITIO_DIA' => 'limite_sitio_dia', 'ASISTENTE_TOPE_SITIO_MES' => 'limite_sitio_mes', 'ASISTENTE_TOPE_CUENTA_DIA' => 'limite_cuenta_dia', 'ASISTENTE_TOPE_CUENTA_HORA' => 'limite_cuenta_hora'];
        foreach ($variables as $variable => $codigo) {
            foreach (['-1' => 'negativa', 'abc' => 'texto', '2.5' => 'decimal', '5x' => 'numero con letras'] as $valor => $nombre) {
                $casos["{$variable} {$nombre}"] = [$variable, (string) $valor, $codigo];
            }
        }

        return $casos;
    }

    #[DataProvider('variablesNegativasONoEnteras')]
    public function test_criterio_33_una_variable_negativa_o_no_entera_equivale_a_0_y_ninguna_llamada_llega(string $variable, string $valor, string $codigo): void
    {
        $this->conVariables([$variable => $valor]);
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->pregunta($usuario);

        $this->afirmar429($respuesta, $codigo);
        $this->assertSame(0, $this->conteo()['filas']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function variablesQueBajanElTope(): array
    {
        return [
            'cuenta por hora 2' => ['ASISTENTE_TOPE_CUENTA_HORA', 'limite_cuenta_hora'],
            'cuenta por dia 2' => ['ASISTENTE_TOPE_CUENTA_DIA', 'limite_cuenta_dia'],
            'sitio por dia 2' => ['ASISTENTE_TOPE_SITIO_DIA', 'limite_sitio_dia'],
            'sitio por mes 2' => ['ASISTENTE_TOPE_SITIO_MES', 'limite_sitio_mes'],
        ];
    }

    #[DataProvider('variablesQueBajanElTope')]
    public function test_criterio_33_una_variable_puede_bajar_el_tope(string $variable, string $codigo): void
    {
        $this->conVariables([$variable => '2']);
        $usuario = $this->jugadorConsentido();

        $primera = $this->pregunta($usuario);
        $segunda = $this->pregunta($usuario);

        $this->assertSame(200, $primera->getStatusCode());
        $this->assertSame(200, $segunda->getStatusCode());
        if ($variable === 'ASISTENTE_TOPE_CUENTA_DIA') {
            $this->assertSame(1, $primera->json('restantes_hoy'), 'restantes_hoy usa el tope efectivo de la cuenta');
            $this->assertSame(0, $segunda->json('restantes_hoy'));
        }
        $this->afirmar429($this->pregunta($usuario), $codigo);
    }

    // ---- Criterio 36: reservas de menos y de más de 60 s ----

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function antiguedadesDeLaReserva(): array
    {
        return [
            '1 segundo' => [1, true],
            '30 segundos' => [30, true],
            '59 segundos' => [59, true],
            '60 segundos exactos' => [60, false],
            '61 segundos' => [61, false],
            '5 minutos' => [300, false],
        ];
    }

    #[DataProvider('antiguedadesDeLaReserva')]
    public function test_criterio_36_una_reservada_de_menos_de_60_s_bloquea_con_409_ocupado_y_una_de_60_s_o_mas_no_bloquea(int $segundos, bool $bloquea): void
    {
        $this->sembrar(1, ['estado' => 'reservada', 'creada_en' => now()->subSeconds($segundos)]);
        $usuario = $this->jugadorConsentido();
        $antes = $this->conteo();

        $respuesta = $this->pregunta($usuario);

        if ($bloquea) {
            $json = $this->afirmarError($respuesta, 409, 'ocupado', self::MSG_OCUPADO);
            $this->assertSame('5', $respuesta->headers->get('Retry-After'));
            $this->afirmarSinClaveSiguiente($json);
            $this->afirmarNadaReservado($antes);

            return;
        }
        $respuesta->assertOk();
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(2, $this->conteo()['filas']);
    }

    public function test_criterio_36_una_reservada_de_60_s_o_mas_sigue_contando_en_el_tope_del_sitio(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        $this->sembrar(1, ['estado' => 'reservada', 'creada_en' => now()->subSeconds(120)]);

        $this->afirmar429($this->pregunta($this->jugadorConsentido()), 'limite_sitio_dia');
    }

    public function test_criterio_36_las_reservadas_viejas_cuentan_en_el_tope_de_la_hora_de_la_cuenta_pero_no_en_el_diario(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->sembrar(10, ['usuario_id' => $usuario->id, 'estado' => 'reservada', 'creada_en' => fn (int $i) => now()->subSeconds(120 + $i)]);
        $this->afirmar429($this->pregunta($usuario), 'limite_cuenta_hora');

        // 5 interrumpidas igualan el tope diario (5) si se las contara como respondidas, y quedan 5 intentos de la hora.
        $otra = $this->jugadorConsentido();
        $this->sembrar(5, ['usuario_id' => $otra->id, 'estado' => 'reservada', 'creada_en' => fn (int $i) => now()->subSeconds(120 + $i)]);
        $respuesta = $this->pregunta($otra);

        $respuesta->assertOk();
        $this->assertSame(4, $respuesta->json('restantes_hoy'), 'Las interrumpidas no cuentan como respondidas');
    }

    // ---- Criterio 37: el contador persiste ----

    public function test_criterio_37_con_filas_existentes_reiniciar_la_aplicacion_no_reinicia_el_contador(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->sembrar(3, ['usuario_id' => $usuario->id, 'creada_en' => fn (int $i) => now()->subHours($i + 1)]);
        $this->sembrar(3, ['llamadas' => 1, 'creada_en' => fn (int $i) => now()->subMinutes($i + 1)]);

        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '7']); // aplicación nueva: la memoria del proceso anterior no existe
        $respuesta = $this->pregunta($usuario);

        $respuesta->assertOk();
        $this->assertSame(1, $respuesta->json('restantes_hoy'), '3 respondidas guardadas + esta = 4 de 5');
        $this->assertSame(7, $this->conteo()['llamadas'], '6 guardadas + 1');

        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '7']);
        $this->afirmar429($this->pregunta($usuario), 'limite_sitio_dia');
    }

    // ---- Criterio 63: el principio del cupo ----

    /**
     * Cada llamada que llega al simulado ya tiene su reserva guardada, sin transacción abierta.
     *
     * @param  array<int, array{0: int, 1: int, 2: int}>  $vistas  [número de llamada, reservas guardadas, nivel de transacción]
     */
    private function afirmarReservaPrevia(array $vistas): void
    {
        $this->assertNotEmpty($vistas);
        foreach ($vistas as [$numero, $reservadas, $nivel]) {
            $this->assertGreaterThanOrEqual($numero, $reservadas, "La llamada {$numero} al simulado no tenía reserva previa (había {$reservadas})");
            $this->assertSame(0, $nivel, "La llamada {$numero} se hizo con una transacción abierta");
        }
    }

    /**
     * @param  list<array{0: User, 1: string}>  $escenarios
     * @return array{0: int, 1: array<int, array{0: int, 1: int, 2: int}>, 2: list<int>}
     */
    private function correrMezcla(array $escenarios): array
    {
        $acumulado = 0;
        $vistas = [];
        $estados = [];
        foreach ($escenarios as [$usuario, $tipo]) {
            $base = $acumulado;
            $simulacion = $this->simulacionDe($tipo);
            $espiado = function (int $n, $pedido) use ($simulacion, $base, &$vistas) {
                $vistas[] = [$base + $n, (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'), DB::transactionLevel()];

                return $simulacion($n, $pedido);
            };
            $respuesta = $this->preguntar($usuario, $espiado);
            $acumulado += count($this->llamadas);
            $estados[] = $respuesta->getStatusCode();
        }

        return [$acumulado, $vistas, $estados];
    }

    public function test_criterio_63_con_fallas_reintentos_y_llamadas_de_jugador_y_administrador_el_simulado_recibe_tantas_llamadas_como_reservas_y_nunca_mas_que_el_tope_del_dia(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '8']);
        Sleep::fake();
        $jugador = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();

        [$total, $vistas, $estados] = $this->correrMezcla([
            [$jugador, 'cita'],            // 1 llamada
            [$admin, 'http500'],           // 1
            [$jugador, 'conexion_y_cita'], // 2 (reintento)
            [$admin, 'timeout'],           // 1
            [$jugador, 'invalida'],        // 1
            [$admin, 'conexion'],          // 2 (reintento y falla otra vez)
        ]);

        $this->assertSame([200, 502, 200, 504, 502, 502], $estados);
        $this->assertSame(8, $total, 'El simulado recibió 8 llamadas');
        $this->assertSame($total, $this->conteo()['llamadas'], 'Llamadas del simulado = suma de llamadas_enviadas');
        $this->assertSame(6, $this->conteo()['filas']);
        $this->afirmarReservaPrevia($vistas);

        foreach ([$jugador, $admin, $this->jugadorConsentido()] as $usuario) {
            $this->afirmar429($this->pregunta($usuario), 'limite_sitio_dia');
        }
        $this->assertSame(8, $this->conteo()['llamadas'], 'Nunca supera el tope efectivo del sitio por día');
    }

    public function test_criterio_63_con_tope_del_mes_en_5_no_hay_reintento_si_el_tope_se_alcanza_despues_de_la_primera_llamada(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_MES' => '5']);
        Sleep::fake();
        $jugador = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();

        [$total, $vistas] = $this->correrMezcla([
            [$jugador, 'cita'],            // 1
            [$admin, 'http500'],           // 2
            [$jugador, 'conexion_y_cita'], // 4 (con reintento)
            [$admin, 'conexion'],          // 5: tras la primera llamada el tope está alcanzado y no se reintenta
        ]);

        $this->assertSame(5, $total);
        $this->assertSame(5, $this->conteo()['llamadas']);
        $this->afirmarReservaPrevia($vistas);
        $ultima = $this->ultimaFila();
        $this->assertSame(1, (int) $ultima->llamadas_enviadas, 'Sin reintento con el tope alcanzado');
        $this->afirmar429($this->pregunta($jugador), 'limite_sitio_mes');
        $this->afirmar429($this->pregunta($admin), 'limite_sitio_mes');
        $this->assertSame(5, $this->conteo()['llamadas']);
    }

    public function test_criterio_63_el_administrador_no_puede_saltear_el_tope_del_sitio_con_ningun_modo(): void
    {
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        $admin = $this->administradorConsentido();
        $this->assertSame(200, $this->pregunta($admin, 'cita', ['modo' => 'B'])->getStatusCode());

        foreach (['A', 'B', 'C', null] as $modo) {
            $cambios = $modo === null ? [] : ['modo' => $modo];
            $this->afirmar429($this->pregunta($admin, 'cita', $cambios), 'limite_sitio_dia');
        }
        $this->assertSame(1, $this->conteo()['llamadas']);
    }

    // ---- Criterio 64: la prueba de IA permanece apagada y no suma al contador ----

    public function test_criterio_64_con_la_prueba_de_ia_apagada_admin_prueba_ia_devuelve_404_y_no_suma_al_contador_del_sitio(): void
    {
        $this->conVariables(['PRUEBA_IA_HABILITADA' => 'false']);
        config(['demo.prueba_ia.habilitada' => false]);
        $admin = $this->administradorConsentido();
        $antes = $this->conteo();

        $this->verPagina('/admin/prueba-ia', $admin)->assertNotFound();
        foreach (['A', 'B', 'C'] as $variante) {
            $this->enviarFormulario('/admin/prueba-ia', $admin, ['variante' => $variante, 'clave_idempotencia' => $this->uuid()])->assertNotFound();
        }

        $this->assertCount(0, $this->llamadas, 'Ninguna llamada llegó al simulado');
        $this->assertSame(0, PruebaIa::query()->count(), 'La prueba apagada no deja filas');
        $this->assertSame($antes, $this->conteo(), 'No suma al contador del sitio');

        // Y el asistente sigue contando solo lo suyo.
        $this->assertSame(200, $this->pregunta($admin)->getStatusCode());
        $this->assertSame(1, $this->conteo()['llamadas']);
    }
}
