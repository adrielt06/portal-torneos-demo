<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterios automáticos 1, 2, 3, 4 y 12 de docs/contratos/prueba-ia.md (secciones 1, 2, 4 y 9).
 */
class AccesoTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    // ---- Criterio 1: interruptor ----

    public function test_criterio_01_con_el_interruptor_apagado_get_y_post_devuelven_404_sin_llamada_ni_fila(): void
    {
        $this->configurar(['demo.prueba_ia.habilitada' => false]);
        $admin = $this->administrador();
        $datos = ['variante' => 'A', 'clave_idempotencia' => $this->uuid()];

        $this->verPagina($admin)->assertNotFound();
        $this->enviarPrueba($admin, $datos)->assertNotFound();
        // También sin sesión: la ruta apagada no existe para nadie (no redirige a /ingreso).
        $this->verPagina(null)->assertNotFound();
        $this->enviarPrueba(null, $datos)->assertNotFound();

        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_01_el_interruptor_se_lee_en_cada_pedido(): void
    {
        $admin = $this->administrador();

        $this->verPagina($admin)->assertOk();
        $this->configurar(['demo.prueba_ia.habilitada' => false]);
        $this->verPagina($admin)->assertNotFound();
        $this->configurar(['demo.prueba_ia.habilitada' => true]);
        $this->verPagina($admin)->assertOk();
    }

    // ---- Criterio 2: sesión y rol ----

    public function test_criterio_02_sin_sesion_get_y_post_redirigen_a_ingreso_sin_llamada_ni_fila(): void
    {
        $datos = ['variante' => 'A', 'clave_idempotencia' => $this->uuid()];

        $get = $this->verPagina(null);
        $post = $this->enviarPrueba(null, $datos);

        $get->assertStatus(302);
        $post->assertStatus(302);
        $this->assertSame('/ingreso', $this->rutaDe($get));
        $this->assertSame('/ingreso', $this->rutaDe($post));
        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_02_un_jugador_recibe_403_en_get_y_post_sin_llamada_ni_fila(): void
    {
        $jugador = $this->jugador();
        $datos = ['variante' => 'A', 'clave_idempotencia' => $this->uuid()];

        $get = $this->verPagina($jugador);
        $post = $this->enviarPrueba($jugador, $datos);

        $get->assertForbidden();
        $post->assertForbidden();
        $this->assertStringContainsString(self::MSG_SIN_PERMISO, $this->textoVisible((string) $get->getContent()));
        $this->assertStringContainsString(self::MSG_SIN_PERMISO, $this->textoVisible((string) $post->getContent()));
        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_02_el_administrador_ve_la_pagina_con_un_boton_por_variante_y_claves_nuevas_en_cada_carga(): void
    {
        $admin = $this->administrador();

        $primera = $this->verPagina($admin);
        $primera->assertOk();
        $html1 = (string) $primera->getContent();
        $html2 = (string) $this->verPagina($admin)->getContent();

        foreach (['A', 'B', 'C'] as $variante) {
            $this->assertMatchesRegularExpression(
                '/name=["\']variante["\'][^>]*value=["\']'.$variante.'["\']|value=["\']'.$variante.'["\'][^>]*name=["\']variante["\']/i',
                $html1,
                "Falta el botón de la variante {$variante}"
            );
        }
        $this->assertNotNull($this->tokenDe($html1), 'El formulario lleva el token CSRF');

        $claves1 = $this->clavesDe($html1);
        $claves2 = $this->clavesDe($html2);
        $this->assertNotEmpty($claves1, 'El formulario lleva la clave de idempotencia oculta');
        foreach ($claves1 as $clave) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $clave);
        }
        $this->assertSame([], array_intersect($claves1, $claves2), 'Cada carga trae una clave nueva');
        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_02_con_la_clave_y_el_token_de_la_pagina_el_pedido_se_acepta_y_redirige_a_la_misma_pagina(): void
    {
        $admin = $this->administrador();
        $pagina = $this->verPagina($admin);
        $html = (string) $pagina->getContent();
        $clave = $this->clavesDe($html)[0] ?? $this->fail('La página no trae clave de idempotencia.');
        $token = $this->tokenDe($html) ?? $this->fail('La página no trae token CSRF.');

        $respuesta = $this->post(self::RUTA, ['variante' => 'C', 'clave_idempotencia' => $clave, '_token' => $token]);

        $respuesta->assertStatus(302);
        $this->assertSame(self::RUTA, $this->rutaDe($respuesta));
        $this->assertCount(1, $this->llamadas);
        $fila = PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail();
        $this->assertSame('C', $fila->variante);
        $this->assertSame($admin->id, $fila->user_id, 'La fila guarda quién ejecutó la prueba');
    }

    // ---- Criterio 3: CSRF ----

    public function test_criterio_03_un_post_sin_token_devuelve_419_sin_llamada_ni_fila(): void
    {
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()], [], null);

        $respuesta->assertStatus(419);
        $this->assertStringContainsString(self::MSG_CADUCO, $this->textoVisible((string) $respuesta->getContent()));
        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_03_un_post_con_token_incorrecto_devuelve_419_sin_llamada_ni_fila(): void
    {
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'B', 'clave_idempotencia' => $this->uuid()], [], 'token-que-no-es-el-de-la-sesion');

        $respuesta->assertStatus(419);
        $this->assertStringContainsString(self::MSG_CADUCO, $this->textoVisible((string) $respuesta->getContent()));
        $this->afirmarSinLlamadasNiFilas();
    }

    // ---- Criterio 4: validación ----

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function pedidosInvalidos(): array
    {
        $clave = '00000000-0000-4000-8000-000000000001';

        return [
            'variante D' => [['variante' => 'D', 'clave_idempotencia' => $clave]],
            'variante vacía' => [['variante' => '', 'clave_idempotencia' => $clave]],
            'variante ausente' => [['clave_idempotencia' => $clave]],
            'variante en minúscula' => [['variante' => 'a', 'clave_idempotencia' => $clave]],
            'variante con dos letras' => [['variante' => 'AB', 'clave_idempotencia' => $clave]],
            'variante numérica' => [['variante' => '1', 'clave_idempotencia' => $clave]],
            'variante en arreglo' => [['variante' => ['A'], 'clave_idempotencia' => $clave]],
            'clave ausente' => [['variante' => 'A']],
            'clave vacía' => [['variante' => 'A', 'clave_idempotencia' => '']],
            'clave que no es UUID' => [['variante' => 'A', 'clave_idempotencia' => 'esto-no-es-un-uuid']],
            'clave con un carácter de menos' => [['variante' => 'A', 'clave_idempotencia' => '00000000-0000-4000-8000-00000000000']],
            'clave con un carácter de más' => [['variante' => 'A', 'clave_idempotencia' => '00000000-0000-4000-8000-0000000000012']],
            'clave con caracteres no hexadecimales' => [['variante' => 'A', 'clave_idempotencia' => 'zzzzzzzz-0000-4000-8000-000000000001']],
            'clave numérica' => [['variante' => 'A', 'clave_idempotencia' => 12345]],
            'clave en arreglo' => [['variante' => 'A', 'clave_idempotencia' => [$clave]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    #[DataProvider('pedidosInvalidos')]
    public function test_criterio_04_variante_o_clave_invalidas_devuelven_422_sin_llamada_ni_fila(array $datos): void
    {
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, $datos);

        $this->assertSame(422, $respuesta->getStatusCode());
        $this->assertStringContainsString(self::MSG_PEDIDO_INVALIDO, $this->textoVisible((string) $respuesta->getContent()));
        $this->afirmarSinLlamadasNiFilas();
    }

    // ---- Criterio 12: variables de la IA ----

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function configuracionesIncompletas(): array
    {
        return [
            'sin identificador de cuenta (nulo)' => [['services.workers_ai.account_id' => null]],
            'sin identificador de cuenta (vacío)' => [['services.workers_ai.account_id' => '']],
            'sin clave (nula)' => [['services.workers_ai.token' => null]],
            'sin clave (vacía)' => [['services.workers_ai.token' => '']],
            'sin ninguna de las dos' => [['services.workers_ai.account_id' => null, 'services.workers_ai.token' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('configuracionesIncompletas')]
    public function test_criterio_12_sin_las_variables_de_la_ia_el_pedido_da_503_sin_llamada_ni_fila(array $cambios): void
    {
        $this->configurar($cambios);
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(503, $respuesta->getStatusCode());
        $this->assertStringContainsString(self::MSG_SIN_CONFIGURAR, $this->textoVisible((string) $respuesta->getContent()));
        $this->afirmarSinLlamadasNiFilas();
    }

    public function test_criterio_12_la_falta_de_variables_se_comprueba_antes_de_validar_y_antes_del_tope(): void
    {
        $this->configurar(['services.workers_ai.token' => null, 'demo.prueba_ia.max_llamadas' => '0']);
        $admin = $this->administrador();

        $conPedidoInvalido = $this->enviarPrueba($admin, ['variante' => 'D', 'clave_idempotencia' => 'no-es-uuid']);
        $conTopeCero = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertSame(503, $conPedidoInvalido->getStatusCode(), 'Paso 1 (variables) antes del paso 2 (validación)');
        $this->assertSame(503, $conTopeCero->getStatusCode(), 'Paso 1 (variables) antes del tope');
        $this->afirmarSinLlamadasNiFilas();
    }

    /**
     * @return list<string>
     */
    private function clavesDe(string $html): array
    {
        $claves = [];
        $patrones = [
            '/<input[^>]*name=["\']clave_idempotencia["\'][^>]*value=["\']([^"\']+)["\']/i',
            '/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']clave_idempotencia["\']/i',
        ];
        foreach ($patrones as $patron) {
            if (preg_match_all($patron, $html, $coincidencias) > 0) {
                $claves = array_merge($claves, $coincidencias[1]);
            }
        }

        return array_values(array_unique($claves));
    }
}
