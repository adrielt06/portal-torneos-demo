<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterio automático 18 de docs/contratos/prueba-ia.md (sección 8): lo que se guarda en la base
 * (texto truncado a 4.000 caracteres) y lo que muestra la pantalla de la persona administradora.
 * También lo que la fila guarda de la llamada (usuario, horas, validaciones).
 */
class PantallaYBaseTest extends TestCase
{
    use ConNavegador;
    use ConPruebaIa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararPruebaIa();
    }

    // ---- Base ----

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function largosDeTexto(): array
    {
        return [
            '100 caracteres (entero)' => [100, 100],
            '3999 caracteres (entero)' => [3999, 3999],
            '4000 caracteres (límite exacto, entero)' => [4000, 4000],
            '4001 caracteres (se trunca)' => [4001, 4000],
            '5000 caracteres (se trunca)' => [5000, 4000],
        ];
    }

    #[DataProvider('largosDeTexto')]
    public function test_criterio_18_la_base_guarda_texto_respuesta_truncado_a_4000_caracteres(int $largo, int $esperado): void
    {
        $contenido = str_repeat('á', $largo); // con tilde: se cuentan caracteres, no bytes

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz($contenido));

        $this->assertSame($esperado, mb_strlen((string) $fila->texto_respuesta));
        $this->assertSame(mb_substr($contenido, 0, 4000), $fila->texto_respuesta, 'Se conserva el principio del texto');
    }

    public function test_criterio_18_una_respuesta_correcta_guarda_el_texto_del_modelo_tal_cual(): void
    {
        $contenido = self::contenidoCorrecto();

        [$fila] = $this->llamarUnaVez(self::cuerpoRaiz($contenido));

        $this->assertSame($contenido, $fila->texto_respuesta);
    }

    public function test_criterio_18_la_fila_guarda_usuario_variante_clave_horas_y_validaciones(): void
    {
        $admin = $this->administrador();
        $this->simular();
        $clave = $this->uuid();

        $this->enviarPrueba($admin, ['variante' => 'C', 'clave_idempotencia' => $clave])->assertStatus(302);

        $fila = PruebaIa::query()->where('clave_idempotencia', $clave)->firstOrFail();
        $this->assertSame($admin->id, $fila->user_id, 'El número del usuario que ejecutó');
        $this->assertSame('C', $fila->variante);
        $this->assertSame('ok', $fila->estado);
        $this->assertNotNull($fila->created_at);
        $this->assertNotNull($fila->terminada_en);
        $this->assertGreaterThanOrEqual($fila->created_at->getTimestamp(), $fila->terminada_en->getTimestamp(), 'La hora de fin no es anterior a la de creación');
        $this->assertIsInt($fila->ms);
        $this->assertTrue($fila->json_valido);
        $this->assertTrue($fila->esquema_ok);
        $this->assertTrue($fila->cita_esperada);
    }

    // ---- Pantalla ----

    public function test_criterio_18_la_pantalla_muestra_contadores_estado_codigo_texto_validaciones_y_tokens(): void
    {
        // Filas previas con los cuatro tokens informados: ninguna muestra "no informado".
        PruebaIa::factory()->count(2)->create(['tokens_entrada' => 410, 'tokens_salida' => 60, 'tokens_total' => 470, 'tokens_razonamiento' => 12]);
        $this->configurar(['demo.prueba_ia.max_llamadas' => '11']);
        $usage = ['prompt_tokens' => 4111, 'completion_tokens' => 617, 'total_tokens' => 4728, 'completion_tokens_details' => ['reasoning_tokens' => 389]];
        $this->simular(self::cuerpoRaiz(self::contenidoCorrecto(['respuesta' => 'Texto-visible-en-pantalla-ZX42 según el artículo 2']), 'stop', $usage));
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'B', 'clave_idempotencia' => $this->uuid()]);
        $texto = $this->textoTras($respuesta);

        $this->assertStringContainsString('Texto-visible-en-pantalla-ZX42', $texto, 'Se ve el texto de la respuesta');
        foreach (['4111', '617', '4728', '389'] as $numero) {
            $this->assertStringContainsString($numero, $texto, "Se ve el número de tokens {$numero}");
        }
        $this->assertMatchesRegularExpression('/(?<!\d)3(?!\d)/', $texto, 'Se ven las llamadas usadas (2 sembradas más 1)');
        $this->assertMatchesRegularExpression('/(?<!\d)11(?!\d)/', $texto, 'Se ve el tope efectivo');
        $this->assertStringContainsString('raiz', $texto, 'Se ve la forma de la respuesta');
        $this->assertStringContainsString('stop', $texto, 'Se ve el finish_reason');
        $this->assertMatchesRegularExpression('/\bok\b/i', $texto, 'Se ve el estado');
        $this->assertMatchesRegularExpression('/(?<!\d)200(?!\d)/', $texto, 'Se ve el código HTTP');
        $this->assertStringNotContainsString('no informado', $texto, 'Los tokens sí fueron informados');
    }

    public function test_criterio_18_la_pantalla_dice_no_informado_cuando_no_hay_datos_de_tokens(): void
    {
        $this->simular(self::cuerpoRaiz('CORRECTO', 'stop', null));
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
        $texto = $this->textoTras($respuesta);

        $this->assertStringContainsString('no informado', $texto);
    }

    public function test_criterio_18_la_pantalla_muestra_las_filas_existentes_al_abrirla(): void
    {
        PruebaIa::factory()->create([
            'variante' => 'C',
            'texto_respuesta' => '{"respuesta":"Texto-de-fila-previa-KJ90","articulo":2,"no_se":false}',
            'tokens_entrada' => 5551,
        ]);

        $texto = $this->textoVisible((string) $this->verPagina($this->administrador())->getContent());

        $this->assertStringContainsString('Texto-de-fila-previa-KJ90', $texto);
        $this->assertStringContainsString('5551', $texto);
    }

    public function test_criterio_18_la_pantalla_escapa_el_texto_de_la_respuesta(): void
    {
        $this->simular(self::cuerpoRaiz('<script>alert("intruso-7788")</script>'));
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);
        $html = $this->htmlTras($respuesta);

        $this->assertStringNotContainsString('<script>alert("intruso-7788")', $html, 'El texto del modelo se escapa y no se ejecuta');
        $this->assertStringContainsString('intruso-7788', $html, 'Pero se muestra');
    }

    public function test_criterio_18_la_pantalla_muestra_el_mensaje_de_la_categoria_de_error(): void
    {
        $this->simular(function (): never {
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        });
        $admin = $this->administrador();

        $respuesta = $this->enviarPrueba($admin, ['variante' => 'A', 'clave_idempotencia' => $this->uuid()]);

        $this->assertStringContainsString('Cloudflare no respondió en 20 segundos.', $this->textoTras($respuesta));
    }
}
