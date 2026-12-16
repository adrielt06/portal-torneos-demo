<?php

namespace Tests\Feature\Asistente\Proteccion;

use App\Asistente\Servicio\Puntos\FiltroEntrada;
use App\Models\Torneo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Criterios 43, 44 y 45 de docs/contratos/asistente-proteccion.md (4.2: cómo se cargan las respuestas guardadas).
 *
 * SUPUESTOS (el contrato no da el nombre ni la interfaz de la migración de datos):
 * - La migración de datos es un archivo database/migrations/*cargar*respuestas*guardadas*.php que devuelve un objeto
 *   con up() (como la de los torneos de ejemplo). Si todavía no existe, las pruebas que la necesitan se omiten con
 *   un mensaje claro (el contenido lo aprueba la persona responsable cuando exista).
 * - Su clave de «ya existe» es (reglamento_id, orden), igual que la tabla.
 * - El tope de 3 respuestas por reglamento y el orden único se comprueban en la base (inserción directa).
 */
class CargaDeRespuestasGuardadasTest extends CasoDeProteccion
{
    private function correrLaMigracionDeRespuestas(): void
    {
        if ((glob(base_path('database/migrations/*cargar*respuestas*guardadas*.php')) ?: []) === []) {
            $this->markTestSkipped('Todavía no existe la migración de datos de las respuestas guardadas (database/migrations/*cargar*respuestas*guardadas*.php): se espera el contenido aprobado por la persona responsable.');
        }
        // Las respuestas se cargan sobre los reglamentos v2/v3 del sitio, que los ejemplos sembrados no traen.
        $this->cargarReglamentosComoEnElSitio();
        $this->migracionDeDatos('*cargar*respuestas*guardadas*.php')->up();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filas(): array
    {
        return array_map(fn ($f) => (array) $f, DB::table('respuestas_guardadas')->orderBy('reglamento_id')->orderBy('orden')->get()->all());
    }

    /**
     * @return list<int>
     */
    private function articulosDeLaFila(array $fila): array
    {
        $valor = $fila['articulos'];
        $lista = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?? array_map('intval', explode(',', trim((string) $valor, '{}'))));

        return array_map('intval', $lista);
    }

    /**
     * Cifras de un texto: dígitos (con coma o punto decimal) y palabras numéricas de la lista fija de 8.4.
     *
     * @return list<string>
     */
    private function cifrasDe(string $texto): array
    {
        $texto = strtr(mb_strtolower($texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        $palabras = [
            'cero' => 0, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9,
            'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14, 'quince' => 15, 'dieciseis' => 16, 'diecisiete' => 17,
            'dieciocho' => 18, 'diecinueve' => 19, 'veinte' => 20, 'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60,
            'setenta' => 70, 'ochenta' => 80, 'noventa' => 90, 'cien' => 100, 'ciento' => 100, 'mil' => 1000,
        ];
        $cifras = [];
        if (preg_match_all('/\d+(?:[.,]\d+)?|[a-z]+/', $texto, $m) > 0) {
            foreach ($m[0] as $token) {
                if (ctype_digit($token[0])) {
                    $cifras[] = (string) (float) str_replace(',', '.', $token);
                } elseif (isset($palabras[$token])) {
                    $cifras[] = (string) $palabras[$token];
                }
            }
        }

        return $cifras;
    }

    // ---- Criterio 43: lo cargado cumple los límites ----

    public function test_criterio_43_cada_respuesta_cargada_cumple_los_limites_las_citas_las_cifras_y_el_filtro(): void
    {
        $this->correrLaMigracionDeRespuestas();
        $filas = $this->filas();
        if ($filas === []) {
            $this->markTestSkipped('La migración de datos de las respuestas guardadas no cargó ninguna fila todavía (contenido pendiente de la persona responsable).');
        }
        $filtro = $this->app->make(FiltroEntrada::class);

        foreach ($filas as $fila) {
            $donde = "reglamento {$fila['reglamento_id']}, orden {$fila['orden']}";
            $reglamento = DB::table('reglamentos')->where('id', $fila['reglamento_id'])->first();
            $this->assertNotNull($reglamento, "El reglamento existe ({$donde}).");
            $this->assertLessThanOrEqual(400, mb_strlen((string) $fila['respuesta']), "La respuesta tiene hasta 400 caracteres ({$donde}).");
            $this->assertGreaterThanOrEqual(1, mb_strlen((string) $fila['respuesta']), "La respuesta no está vacía ({$donde}).");
            $this->assertGreaterThanOrEqual(3, mb_strlen((string) $fila['pregunta']), "Pregunta de 3 a 150 caracteres ({$donde}).");
            $this->assertLessThanOrEqual(150, mb_strlen((string) $fila['pregunta']), "Pregunta de 3 a 150 caracteres ({$donde}).");
            $this->assertSame(self::MODELO, $fila['modelo'], "El modelo es el del código: si no, nunca se mostraría ({$donde}).");
            $this->assertNotNull($fila['generada_en'], "Tiene fecha de generación ({$donde}).");

            $articulos = $this->articulosDeLaFila($fila);
            $this->assertGreaterThanOrEqual(1, count($articulos), "De 1 a 3 artículos ({$donde}).");
            $this->assertLessThanOrEqual(3, count($articulos), "De 1 a 3 artículos ({$donde}).");
            $this->assertSame(count($articulos), count(array_unique($articulos)), "Artículos distintos ({$donde}).");
            $textos = DB::table('articulos')->where('reglamento_id', $reglamento->id)->pluck('texto', 'numero')->all();
            foreach ($articulos as $numero) {
                $this->assertArrayHasKey($numero, $textos, "El artículo {$numero} existe en su reglamento ({$donde}).");
            }

            $respaldo = array_map('strval', $articulos); // el número de un artículo citado también vale
            foreach ($articulos as $numero) {
                $respaldo = array_merge($respaldo, $this->cifrasDe((string) $textos[$numero]));
            }
            foreach ($this->cifrasDe((string) $fila['respuesta']) as $cifra) {
                $this->assertContains($cifra, array_map(fn ($c) => (string) (float) $c, $respaldo), "La cifra {$cifra} está respaldada por los artículos citados ({$donde}).");
            }

            $torneo = Torneo::query()->findOrFail($reglamento->torneo_id);
            $this->assertNull($filtro->evaluar((string) $fila['pregunta'], $torneo), "La pregunta sugerida pasa el filtro ({$donde}).");
        }
    }

    public function test_criterio_43_no_hay_mas_de_3_respuestas_por_reglamento_ni_ordenes_repetidos_en_lo_cargado(): void
    {
        $this->correrLaMigracionDeRespuestas();

        $porReglamento = [];
        foreach ($this->filas() as $fila) {
            $porReglamento[$fila['reglamento_id']][] = (int) $fila['orden'];
        }

        foreach ($porReglamento as $reglamento => $ordenes) {
            $this->assertLessThanOrEqual(3, count($ordenes), "Hasta 3 por reglamento (reglamento {$reglamento}).");
            $this->assertSame(count($ordenes), count(array_unique($ordenes)), 'Orden único por reglamento.');
            $this->assertGreaterThanOrEqual(1, min($ordenes), 'El orden empieza en 1.');
        }
    }

    // ---- Criterio 44: la migración solo inserta ----

    public function test_criterio_44_correr_la_migracion_dos_veces_no_duplica_ni_cambia_nada(): void
    {
        $this->correrLaMigracionDeRespuestas();
        $primera = $this->filas();

        $this->correrLaMigracionDeRespuestas();

        $this->assertEquals($primera, $this->filas(), 'La segunda corrida no agrega, cambia ni borra filas.');
    }

    public function test_criterio_44_una_fila_ya_existente_con_texto_distinto_no_se_cambia_ni_se_duplica(): void
    {
        $this->correrLaMigracionDeRespuestas();
        $filas = $this->filas();
        if ($filas === []) {
            $this->markTestSkipped('La migración no cargó filas todavía: no hay una clave (reglamento, orden) con la cual probar.');
        }
        $modelo = $filas[0];
        DB::statement('TRUNCATE TABLE respuestas_guardadas RESTART IDENTITY');
        $previa = $modelo;
        unset($previa['id']);
        $previa['pregunta'] = 'Pregunta previa con otro texto ficticio';
        $previa['respuesta'] = 'Respuesta previa con otro texto ficticio.';
        DB::table('respuestas_guardadas')->insert($previa);
        $antes = DB::table('respuestas_guardadas')->where('reglamento_id', $modelo['reglamento_id'])->where('orden', $modelo['orden'])->first();

        $this->correrLaMigracionDeRespuestas();

        $despues = DB::table('respuestas_guardadas')->where('reglamento_id', $modelo['reglamento_id'])->where('orden', $modelo['orden'])->get();
        $this->assertCount(1, $despues, 'No se duplicó la fila existente.');
        $this->assertEquals($antes, $despues[0], 'La fila ya existente no se cambió.');
        $this->assertSame(count($filas), DB::table('respuestas_guardadas')->count(), 'El resto se cargó con normalidad.');
    }

    // ---- Criterio 45: hasta 3 por reglamento ----

    public function test_criterio_45_hasta_3_respuestas_por_reglamento_la_cuarta_se_rechaza(): void
    {
        foreach ([1, 2, 3] as $orden) {
            $this->guardada(self::COPA, ['orden' => $orden, 'pregunta' => "Pregunta ficticia número {$orden}"]);
        }

        try {
            $this->guardada(self::COPA, ['orden' => 4, 'pregunta' => 'Pregunta ficticia número 4']);
            $this->fail('La base debía rechazar la cuarta respuesta de un reglamento.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(3, DB::table('respuestas_guardadas')->count());
    }

    public function test_criterio_45_el_orden_no_se_repite_ni_vale_cero_dentro_de_un_reglamento(): void
    {
        $this->guardada(self::COPA, ['orden' => 1]);

        foreach ([1, 0] as $orden) {
            try {
                $this->guardada(self::COPA, ['orden' => $orden, 'pregunta' => "Otra pregunta ficticia orden {$orden}"]);
                $this->fail("La base debía rechazar el orden {$orden}.");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, DB::table('respuestas_guardadas')->count());
    }

    public function test_criterio_45_cada_reglamento_tiene_sus_propias_3_respuestas(): void
    {
        foreach ([1, 2, 3] as $orden) {
            $this->guardada(self::COPA, ['orden' => $orden, 'pregunta' => "Copa ficticia {$orden}"]);
            $this->guardada(self::LIGA, ['orden' => $orden, 'pregunta' => "Liga ficticia {$orden}"]);
            $this->guardada(self::LIGA, ['orden' => $orden, 'pregunta' => "Liga anterior ficticia {$orden}"], 1);
        }

        $this->assertSame(9, DB::table('respuestas_guardadas')->count());
    }
}
