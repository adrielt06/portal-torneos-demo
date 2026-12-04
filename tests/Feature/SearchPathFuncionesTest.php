<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Asistente\CasoDeAsistente;

/**
 * Las funciones de los triggers fijan su propio search_path (pg_catalog y el esquema actual al migrar), para que
 * no dependan del search_path de quien las dispara. Se consulta pg_proc en la base de pruebas (PostgreSQL real).
 * Además, el trigger de numeración sigue rechazando lo que debe.
 */
class SearchPathFuncionesTest extends CasoDeAsistente
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function funciones(): array
    {
        return [
            'articulos_no_modificables' => ['articulos_no_modificables'],
            'reglamentos_no_modificables' => ['reglamentos_no_modificables'],
            'articulos_consecutivos' => ['articulos_consecutivos'],
            'respuestas_guardadas_validar' => ['respuestas_guardadas_validar'],
            'respuestas_guardadas_no_modificables' => ['respuestas_guardadas_no_modificables'],
        ];
    }

    private function exigirPostgres(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Esta prueba necesita PostgreSQL (pgsql): consulta pg_proc y la conexión actual no es pgsql.');
        }
    }

    /**
     * @return list<string> Una entrada por cada función visible con ese nombre (cada una con su proconfig, en JSON).
     */
    private function configuraciones(string $nombre): array
    {
        $filas = DB::select(
            'select proname, coalesce(array_to_json(proconfig)::text, \'[]\') as proconfig '
            .'from pg_proc where proname = ? and pg_function_is_visible(oid)',
            [$nombre]
        );

        return array_map(fn (object $f) => (string) $f->proconfig, $filas);
    }

    #[DataProvider('funciones')]
    public function test_la_funcion_del_trigger_fija_search_path_pg_catalog_y_el_esquema_actual(string $nombre): void
    {
        $this->exigirPostgres();
        $esquema = (string) DB::selectOne('select current_schema() as e')->e;
        $this->assertNotSame('', $esquema);

        $configuraciones = $this->configuraciones($nombre);
        $this->assertCount(1, $configuraciones, "Debe existir exactamente una función {$nombre}.");
        $lista = json_decode($configuraciones[0], true);
        $this->assertIsArray($lista);

        // PostgreSQL guarda el nombre entre comillas dobles solo si lo necesita: se aceptan ambas formas.
        $validos = [
            'search_path=pg_catalog, '.$esquema,
            'search_path=pg_catalog, "'.str_replace('"', '""', $esquema).'"',
        ];
        $this->assertNotEmpty(
            array_intersect($validos, $lista),
            "La función {$nombre} debe tener uno de ".json_encode($validos)." en proconfig; tiene: {$configuraciones[0]}"
        );
    }

    public function test_con_el_search_path_fijado_articulos_consecutivos_sigue_rechazando_la_numeracion_1_y_3(): void
    {
        $this->exigirPostgres();
        $copa = $this->torneoId(self::COPA);
        $nuevo = DB::table('reglamentos')->insertGetId(['torneo_id' => $copa, 'version' => 8, 'vigente' => false, 'palabras' => 10]);
        $articulo = fn (int $numero) => ['reglamento_id' => $nuevo, 'numero' => $numero, 'titulo' => 'Título', 'texto' => 'Texto.'];

        try {
            DB::transaction(function () use ($articulo): void {
                DB::table('articulos')->insert($articulo(1));
                DB::table('articulos')->insert($articulo(3));
            });
        } catch (QueryException|\PDOException) {
            $this->assertSame(0, DB::table('articulos')->where('reglamento_id', $nuevo)->count(), 'Nada de lo rechazado quedó guardado.');

            return;
        }
        $this->fail('La base debía rechazar la numeración 1 y 3.');
    }
}
