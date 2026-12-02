<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\BaseDePruebas;
use Tests\TestCase;

/**
 * Comprueba el arnés de pruebas: PostgreSQL real, base de pruebas y esquema propio, vacío en cada prueba.
 */
class ExampleTest extends TestCase
{
    public function test_las_pruebas_usan_postgresql_en_una_base_de_pruebas_y_un_esquema_propio(): void
    {
        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertTrue(BaseDePruebas::nombreEsDePruebas(DB::connection()->getDatabaseName()));
        $this->assertSame(BaseDePruebas::esquemaActual(), DB::selectOne('select current_schema() as esquema')->esquema);
        $this->assertMatchesRegularExpression('/^pt_\d+_[0-9a-f]{6}$/', BaseDePruebas::esquemaActual());
    }

    public function test_cada_prueba_empieza_con_las_tablas_vacias(): void
    {
        $this->usuario();
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_la_prueba_siguiente_no_ve_los_datos_de_la_anterior(): void
    {
        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertSame(0, DB::table('cache')->count());
    }
}
