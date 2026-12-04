<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Las funciones de los triggers fijan su propio search_path (pg_catalog, public), para que no dependan del
 * search_path de quien las dispara. Se consulta pg_proc en la base de pruebas (PostgreSQL real).
 */
class SearchPathFuncionesTest extends TestCase
{
    private const ESPERADO = 'search_path=pg_catalog, public';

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

    /**
     * @return list<string> Una entrada por cada función visible con ese nombre (cada una con su proconfig).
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
    public function test_la_funcion_del_trigger_fija_search_path_pg_catalog_public(string $nombre): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Esta prueba necesita PostgreSQL (pgsql): consulta pg_proc y la conexión actual no es pgsql.');
        }

        $configuraciones = $this->configuraciones($nombre);

        $this->assertCount(1, $configuraciones, "Debe existir exactamente una función {$nombre}.");
        $lista = json_decode($configuraciones[0], true);
        $this->assertIsArray($lista);
        $this->assertContains(
            self::ESPERADO,
            $lista,
            "La función {$nombre} debe tener '".self::ESPERADO."' en proconfig; tiene: ".$configuraciones[0]
        );
    }
}
