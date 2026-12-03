<?php

namespace Tests\Feature\Asistente;

use App\Models\ConsultaAsistente;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterio 48 (D-072) de docs/contratos/reglamentos-y-asistente.md, partes de base y modelo:
 * columna numeric(12,4) con restricción >= 0 y lectura como número con decimales.
 */
class NeuronasEnBaseTest extends CasoDeAsistente
{
    private function filaSembrada(): int
    {
        $this->sembrar(1);

        return (int) $this->ultimaFila()->id;
    }

    public function test_criterio_48_la_columna_neuronas_es_numerica_exacta_12_4_y_admite_nulo(): void
    {
        $columna = DB::selectOne("select data_type, numeric_precision, numeric_scale, is_nullable from information_schema.columns where table_schema = current_schema() and table_name = 'consultas_asistente' and column_name = 'neuronas'");

        $this->assertNotNull($columna);
        $this->assertSame('numeric', $columna->data_type);
        $this->assertSame(12, (int) $columna->numeric_precision);
        $this->assertSame(4, (int) $columna->numeric_scale);
        $this->assertSame('YES', $columna->is_nullable);
    }

    public function test_criterio_48_los_tokens_siguen_siendo_enteros(): void
    {
        foreach (['tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento'] as $nombre) {
            $tipo = DB::selectOne("select data_type from information_schema.columns where table_schema = current_schema() and table_name = 'consultas_asistente' and column_name = ?", [$nombre]);
            $this->assertContains($tipo->data_type, ['integer', 'bigint', 'smallint'], "{$nombre} no cambia");
        }
    }

    /**
     * @return array<string, array{0: float|int|string}>
     */
    public static function negativos(): array
    {
        return ['-1' => [-1], '-0.5' => [-0.5], '-0.0001' => [-0.0001]];
    }

    #[DataProvider('negativos')]
    public function test_criterio_48_la_base_rechaza_un_neuronas_negativo_escrito_directamente(float|int $valor): void
    {
        $id = $this->filaSembrada();

        try {
            DB::transaction(fn () => DB::table('consultas_asistente')->where('id', $id)->update(['neuronas' => $valor]));
            $this->fail('La base debía rechazar un neuronas negativo (restricción >= 0).');
        } catch (QueryException $e) {
            $this->assertSame('23514', (string) $e->getCode(), 'Violación de restricción CHECK');
        }

        $this->assertNull(DB::table('consultas_asistente')->where('id', $id)->value('neuronas'), 'La fila no cambió');
    }

    public function test_criterio_48_la_restriccion_de_los_otros_contadores_sigue_vigente(): void
    {
        $id = $this->filaSembrada();

        foreach (['tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento'] as $columna) {
            try {
                DB::transaction(fn () => DB::table('consultas_asistente')->where('id', $id)->update([$columna => -1]));
                $this->fail("La base debía rechazar {$columna} negativo.");
            } catch (QueryException $e) {
                $this->assertSame('23514', (string) $e->getCode(), $columna);
            }
        }
    }

    public function test_criterio_48_la_base_acepta_cero_y_un_valor_con_cuatro_decimales(): void
    {
        $id = $this->filaSembrada();

        DB::table('consultas_asistente')->where('id', $id)->update(['neuronas' => 0]);
        $this->assertSame('0.0000', (string) DB::table('consultas_asistente')->where('id', $id)->value('neuronas'));

        DB::table('consultas_asistente')->where('id', $id)->update(['neuronas' => '63.2514']);
        $this->assertSame('63.2514', (string) DB::table('consultas_asistente')->where('id', $id)->value('neuronas'));
    }

    /**
     * @return array<string, array{0: string, 1: float}>
     */
    public static function valoresGuardados(): array
    {
        return [
            'con decimales' => ['63.2514', 63.2514],
            'entero guardado como 63.0000' => ['63', 63.0],
            'cero' => ['0', 0.0],
            'cercano al limite' => ['99999999.9999', 99999999.9999],
        ];
    }

    #[DataProvider('valoresGuardados')]
    public function test_criterio_48_el_modelo_devuelve_neuronas_como_float_con_sus_decimales_y_no_como_entero_ni_texto(string $guardado, float $esperado): void
    {
        $id = $this->filaSembrada();
        DB::table('consultas_asistente')->where('id', $id)->update(['neuronas' => $guardado]);

        $modelo = ConsultaAsistente::query()->findOrFail($id);

        $this->assertIsFloat($modelo->neuronas, 'Ni entero ni texto');
        $this->assertEqualsWithDelta($esperado, $modelo->neuronas, 0.00005);
    }

    public function test_criterio_48_el_modelo_devuelve_null_si_no_hay_neuronas(): void
    {
        $id = $this->filaSembrada();

        $this->assertNull(ConsultaAsistente::query()->findOrFail($id)->neuronas);
    }
}
