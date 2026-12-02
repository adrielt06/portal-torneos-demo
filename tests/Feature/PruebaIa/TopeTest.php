<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios automáticos 7, 8 y 20 de docs/contratos/prueba-ia.md (sección 4): tope persistente.
 */
class TopeTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    private function pedir429(?string $clave = null): void
    {
        $respuesta = $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $clave ?? $this->uuid()]);
        $this->assertSame(429, $respuesta->getStatusCode());
        $this->assertStringContainsString(self::MSG_TOPE, $this->textoVisible((string) $respuesta->getContent()));
    }

    // ---- Criterio 7: tope efectivo ----

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function valoresQueEquivalenAACero(): array
    {
        return [
            'ausente' => [null],
            'vacío' => [''],
            'cero' => ['0'],
            'negativo' => ['-1'],
            'negativo grande' => ['-8'],
            'texto' => ['abc'],
            'decimal' => ['2.5'],
            'número escrito en letras' => ['ocho'],
        ];
    }

    #[DataProvider('valoresQueEquivalenAACero')]
    public function test_criterio_07_con_tope_efectivo_cero_ninguna_llamada_llega_al_simulado_y_responde_429(?string $valor): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => $valor]);

        $this->pedir429();

        $this->afirmarSinLlamadasNiFilas();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function valoresMayoresQue12(): array
    {
        return ['13' => ['13'], '50' => ['50'], '1000' => ['1000']];
    }

    #[DataProvider('valoresMayoresQue12')]
    public function test_criterio_07_con_un_valor_mayor_que_12_el_tope_efectivo_es_12(string $valor): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => $valor]);
        $this->sembrarFilas(11);

        $ultima = $this->enviarPrueba($this->administrador(), ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
        $this->assertSame(302, $ultima->getStatusCode(), 'La fila 12 todavía entra');
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(12, PruebaIa::query()->count());

        $this->pedir429();

        $this->assertCount(1, $this->llamadas, 'La 13 no llega al simulado');
        $this->assertSame(12, PruebaIa::query()->count());
    }

    public function test_criterio_07_en_el_ultimo_uso_disponible_pasa_y_con_el_tope_alcanzado_responde_429(): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => '3']);
        $this->sembrarFilas(2);

        $conUnoLibre = $this->enviarPrueba($this->administrador(), ['variante' => 'B', 'clave_idempotencia' => $this->uuid()]);
        $this->assertSame(302, $conUnoLibre->getStatusCode());
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(3, PruebaIa::query()->count());

        $this->pedir429();

        $this->assertCount(1, $this->llamadas);
        $this->assertSame(3, PruebaIa::query()->count(), 'El rechazo no deja fila');
    }

    public function test_criterio_07_el_tope_cuenta_las_filas_en_cualquier_estado_incluidas_las_interrumpidas(): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => '3']);
        $this->sembrarFilas(1, 'ok');
        $this->sembrarFilas(1, 'timeout');
        $this->sembrarReservada(300); // reserva interrumpida hace 5 minutos: se cuenta de más, nunca de menos

        $this->pedir429();

        $this->assertCount(0, $this->llamadas);
        $this->assertSame(3, PruebaIa::query()->count());
    }

    // ---- Criterio 8: las llamadas fallidas cuentan ----

    public function test_criterio_08_con_tope_8_las_llamadas_1_a_8_llegan_al_simulado_aunque_fallen_y_la_novena_da_429(): void
    {
        $this->simular(function (int $n) {
            return match ($n) {
                1 => throw new ConnectionException('cURL error 28: Operation timed out'),
                2 => Http::response('error interno', 500),
                3 => Http::response('esto no es JSON', 200),
                4 => self::cuerpoRaiz(),
                5 => Http::response(['errors' => [['message' => 'limite']]], 429),
                6 => self::cuerpoRaiz('hola, no devuelvo JSON'),
                7 => self::cuerpoRaiz(),
                default => Http::response('', 401),
            };
        });
        $admin = $this->administrador();

        for ($i = 1; $i <= 8; $i++) {
            $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
            $this->assertSame(302, $respuesta->getStatusCode(), "La llamada {$i} se hizo (aunque falle): redirige a la página");
            $this->assertCount($i, $this->llamadas, "La llamada {$i} llegó al simulado");
        }

        $novena = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(429, $novena->getStatusCode());
        $this->assertStringContainsString(self::MSG_TOPE, $this->textoVisible((string) $novena->getContent()));
        $this->assertCount(8, $this->llamadas, 'La novena no llega al simulado');
        $estados = PruebaIa::query()->pluck('estado')->all();
        $this->assertCount(8, $estados, 'Cada llamada, también la fallida, dejó su fila y cuenta');
        $conteo = array_count_values($estados);
        ksort($conteo);
        $this->assertSame([
            'clave' => 1,
            'http_5xx' => 1,
            'limite_cloudflare' => 1,
            'ok' => 2,
            'respuesta_invalida' => 2,
            'timeout' => 1,
        ], $conteo);
    }

    public function test_criterio_08_si_las_ocho_llamadas_fallan_la_novena_igual_da_429(): void
    {
        $this->simular(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });
        $admin = $this->administrador();

        for ($i = 1; $i <= 8; $i++) {
            $this->enviarPrueba($admin, ['variante' => 'B', 'clave_idempotencia' => $this->uuid()])->assertStatus(302);
        }
        $novena = $this->enviarPrueba($admin, ['variante' => 'B', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(429, $novena->getStatusCode());
        $this->assertCount(8, $this->llamadas, 'Sin reintentos: exactamente una llamada por pedido');
        $this->assertSame(8, PruebaIa::query()->where('estado', 'timeout')->count());
    }

    // ---- Criterio 20: el contador persiste ----

    public function test_criterio_20_con_filas_existentes_reiniciar_la_aplicacion_no_reinicia_el_contador(): void
    {
        $this->configurar(['demo.prueba_ia.max_llamadas' => '3']);
        $this->sembrarFilas(3);
        $admin = $this->administrador();
        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()])->assertStatus(429);

        // Se reinicia el proceso: aplicación nueva, la misma base.
        $this->refreshApplication();
        $this->reconfigurarAplicacion();
        $this->configurar(['demo.prueba_ia.max_llamadas' => '3']);
        $this->simular();

        $despues = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(429, $despues->getStatusCode(), 'El contador sigue en 3 tras reiniciar');
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(3, PruebaIa::query()->count());

        // Y subir el tope sí habilita el uso siguiente (el contador sigue contando desde 3).
        $this->configurar(['demo.prueba_ia.max_llamadas' => '4']);
        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()])->assertStatus(302);
        $this->assertCount(1, $this->llamadas);
        $this->assertSame(4, PruebaIa::query()->count());
    }
}
