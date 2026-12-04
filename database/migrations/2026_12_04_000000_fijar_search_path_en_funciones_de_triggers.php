<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Funciones de los triggers (sin argumentos) que quedan con search_path fijo.
     */
    private const FUNCIONES = [
        'articulos_no_modificables',
        'reglamentos_no_modificables',
        'articulos_consecutivos',
        'respuestas_guardadas_validar',
        'respuestas_guardadas_no_modificables',
    ];

    /**
     * Run the migrations.
     *
     * Fija el search_path de las funciones de los triggers para que no dependan del de la sesión.
     * Solo cambia un ajuste de la función; no toca su cuerpo ni borra nada. Las funciones solo usan
     * la tabla articulos (esquema public) y funciones y operadores propios de PostgreSQL (pg_catalog).
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::FUNCIONES as $funcion) {
            DB::unprepared("ALTER FUNCTION {$funcion}() SET search_path = pg_catalog, public");
        }
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::FUNCIONES as $funcion) {
            DB::unprepared("ALTER FUNCTION {$funcion}() RESET search_path");
        }
    }
};
