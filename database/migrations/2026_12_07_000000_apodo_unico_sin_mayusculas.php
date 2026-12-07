<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * D-095: el apodo es único sin distinguir mayúsculas. Se crea un índice único sobre lower(apodo).
     * No modifica ni borra filas; si ya hubiera apodos repetidos (comparando con lower), falla sin cambiar nada.
     * Las tildes cuentan (sin unaccent). La normalización de espacios la hace la aplicación antes de guardar.
     * La tabla se resuelve en el esquema actual de la conexión (public en producción; uno propio en las pruebas).
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('CREATE UNIQUE INDEX users_apodo_lower_unique ON users (lower(apodo))');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP INDEX IF EXISTS users_apodo_lower_unique');
    }
};
