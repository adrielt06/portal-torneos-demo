<?php

namespace Tests\Feature\PruebaIa;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios automáticos 5 y 6 de docs/contratos/prueba-ia.md (sección 3): lo que se envía al simulado.
 */
class PedidoACloudflareTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    /**
     * Hace una llamada de la variante y devuelve el cuerpo enviado.
     *
     * @return array<string, mixed>
     */
    private function cuerpoDeVariante(string $variante): array
    {
        $this->simular();
        $admin = $this->administrador();
        $respuesta = $this->enviarPrueba($admin, ['variante' => $variante, 'clave_idempotencia' => $this->uuid()]);
        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertCount(1, $this->llamadas);

        return $this->cuerpoEnviado(0);
    }

    // ---- Criterio 5: campos extra, datos fijos y sin datos de la cuenta ----

    public function test_criterio_05_los_campos_extra_no_cambian_lo_que_se_envia(): void
    {
        $admin = $this->administrador(['apodo' => 'Apodo Ficticio Zeta', 'correo' => 'zeta.admin@ejemplo.test']);

        $limpio = $this->enviarPrueba($admin, ['variante' => 'B', 'clave_idempotencia' => $this->uuid()]);
        $conExtras = $this->enviarPrueba($admin, [
            'variante' => 'B',
            'clave_idempotencia' => $this->uuid(),
            'modelo' => 'otro',
            'model' => 'otro',
            'pregunta' => 'hola',
            'messages' => 'hola',
            'max_completion_tokens' => 5,
            'stream' => true,
            'apodo' => 'Apodo Ficticio Zeta',
        ]);

        $this->assertSame(302, $limpio->getStatusCode());
        $this->assertSame(302, $conExtras->getStatusCode(), 'Los campos extra se ignoran: el pedido se acepta');
        $this->assertCount(2, $this->llamadas);
        $this->assertEquals($this->cuerpoEnviado(0), $this->cuerpoEnviado(1), 'El cuerpo es el mismo con y sin campos extra');
        $this->assertSame($this->llamadas[0]->url(), $this->llamadas[1]->url());
        $this->assertStringNotContainsString('otro', $this->llamadas[1]->url());
        $this->assertStringNotContainsString('otro', $this->llamadas[1]->body());
        $this->assertStringNotContainsString('hola', $this->llamadas[1]->body());
    }

    public function test_criterio_05_el_pedido_usa_la_ruta_el_modelo_la_clave_y_los_textos_fijos(): void
    {
        $this->simular();
        $admin = $this->administrador();
        $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()])->assertStatus(302);

        $pedido = $this->llamadas[0];
        $cuerpo = $this->cuerpoEnviado(0);

        $this->assertSame('POST', $pedido->method());
        $this->assertSame(self::URL_CLOUDFLARE, $pedido->url());
        $this->assertSame('Bearer token-ficticio', $pedido->header('Authorization')[0] ?? null);
        $this->assertCount(2, $cuerpo['messages']);
        $this->assertSame(['system', 'user'], array_column($cuerpo['messages'], 'role'));
        $sistema = (string) $cuerpo['messages'][0]['content'];
        $usuario = (string) $cuerpo['messages'][1]['content'];
        foreach (['respuesta', 'articulo', 'no_se'] as $campo) {
            $this->assertStringContainsString($campo, $sistema, "Las instrucciones piden el campo {$campo}");
        }
        $this->assertStringContainsString(self::PREGUNTA, $usuario, 'La pregunta es la fija del contrato');
        $this->assertStringContainsString('8', $usuario, 'El reglamento ficticio dice que son 8 como máximo');
    }

    public function test_criterio_05_el_pedido_no_contiene_datos_de_la_cuenta(): void
    {
        $this->simular();
        $admin = $this->administrador(['apodo' => 'Apodo Ficticio Zeta', 'correo' => 'zeta.admin@ejemplo.test']);
        $this->enviarPrueba($admin, ['variante' => 'C', 'clave_idempotencia' => $this->uuid()], ['REMOTE_ADDR' => '203.0.113.77'])->assertStatus(302);

        $todo = $this->llamadas[0]->body().json_encode($this->llamadas[0]->headers());

        $this->assertStringNotContainsString('Apodo Ficticio Zeta', $todo);
        $this->assertStringNotContainsString('zeta.admin', $todo);
        $this->assertStringNotContainsString('203.0.113.77', $todo);
        $this->assertStringNotContainsString(self::TOKEN_CSRF, $todo);
        $this->assertStringNotContainsString('laravel_session', $todo);
    }

    // ---- Criterio 6: las tres variantes ----

    public function test_criterio_06_la_variante_a_no_lleva_think_ni_chat_template_kwargs_ni_response_format(): void
    {
        $cuerpo = $this->cuerpoDeVariante('A');

        $this->assertArrayNotHasKey('chat_template_kwargs', $cuerpo);
        $this->assertArrayNotHasKey('response_format', $cuerpo);
        $this->assertStringNotContainsString('<|think|>', $this->llamadas[0]->body());
        foreach ($cuerpo['messages'] as $mensaje) {
            $this->assertStringNotContainsString('<|think|>', (string) $mensaje['content']);
        }
        $this->assertStringNotContainsString('enable_thinking', $this->llamadas[0]->body());
    }

    public function test_criterio_06_la_variante_b_es_igual_a_a_mas_enable_thinking_en_false(): void
    {
        $a = $this->cuerpoDeVariante('A');
        $b = $this->cuerpoDeVariante('B');

        $this->assertArrayHasKey('chat_template_kwargs', $b);
        $this->assertSame(['enable_thinking'], array_keys($b['chat_template_kwargs']), 'Solo cambia enable_thinking');
        $this->assertFalse($b['chat_template_kwargs']['enable_thinking']);
        $this->assertArrayNotHasKey('response_format', $b);
        unset($b['chat_template_kwargs']);
        $this->assertEquals($a, $b, 'B cambia una sola cosa respecto de A');
    }

    public function test_criterio_06_la_variante_c_es_igual_a_b_mas_response_format_y_conserva_enable_thinking(): void
    {
        $b = $this->cuerpoDeVariante('B');
        $c = $this->cuerpoDeVariante('C');

        $this->assertFalse($c['chat_template_kwargs']['enable_thinking'] ?? null, 'C conserva enable_thinking en false');
        $this->assertEquals([
            'type' => 'json_schema',
            'json_schema' => [
                'name' => 'respuesta_prueba',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'respuesta' => ['type' => 'string'],
                        'articulo' => ['type' => 'integer'],
                        'no_se' => ['type' => 'boolean'],
                    ],
                    'required' => ['respuesta', 'articulo', 'no_se'],
                    'additionalProperties' => false,
                ],
            ],
        ], $c['response_format'], 'response_format con el esquema de la sección 3');
        unset($c['response_format']);
        $this->assertEquals($b, $c, 'C cambia una sola cosa respecto de B');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function variantes(): array
    {
        return ['A' => ['A'], 'B' => ['B'], 'C' => ['C']];
    }

    #[DataProvider('variantes')]
    public function test_criterio_06_las_tres_variantes_llevan_max_completion_tokens_1000_stream_false_y_van_a_ai_run_con_el_modelo_fijo(string $variante): void
    {
        $cuerpo = $this->cuerpoDeVariante($variante);

        $this->assertSame(1000, $cuerpo['max_completion_tokens']);
        $this->assertArrayNotHasKey('max_tokens', $cuerpo, 'max_tokens está obsoleto y no se usa');
        $this->assertFalse($cuerpo['stream']);
        $this->assertSame(self::URL_CLOUDFLARE, $this->llamadas[0]->url());
        $this->assertStringContainsString('/ai/run/'.self::MODELO, $this->llamadas[0]->url());
        $this->assertStringNotContainsString('chat/completions', $this->llamadas[0]->url());
    }
}
