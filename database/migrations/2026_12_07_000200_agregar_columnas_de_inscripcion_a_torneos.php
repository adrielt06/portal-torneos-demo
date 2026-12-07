<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Contrato amistades-e-inscripcion, 5.1. Solo agrega columnas con valores por defecto seguros
     * (torneo individual, sin suplente, sin cupo, sin cierre): no modifica ni borra filas.
     * Los valores de los torneos de ejemplo los completa otra migración.
     */
    public function up(): void
    {
        Schema::table('torneos', function (Blueprint $table) {
            $table->smallInteger('titulares_por_equipo')->default(1);
            $table->boolean('permite_suplente')->default(false);
            // Nulo = sin cupo.
            $table->smallInteger('cupo_equipos')->nullable();
            // Nulo = sin cierre definido.
            $table->timestampTz('cierre_inscripcion')->nullable();
        });

        DB::statement('ALTER TABLE torneos ADD CONSTRAINT torneos_titulares_check CHECK (titulares_por_equipo BETWEEN 1 AND 10)');
        DB::statement('ALTER TABLE torneos ADD CONSTRAINT torneos_suplente_check CHECK (NOT permite_suplente OR titulares_por_equipo > 1)');
        DB::statement('ALTER TABLE torneos ADD CONSTRAINT torneos_cupo_check CHECK (cupo_equipos BETWEEN 1 AND 256)');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_titulares_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_suplente_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_cupo_check');

        Schema::table('torneos', function (Blueprint $table) {
            $table->dropColumn(['titulares_por_equipo', 'permite_suplente', 'cupo_equipos', 'cierre_inscripcion']);
        });
    }
};
