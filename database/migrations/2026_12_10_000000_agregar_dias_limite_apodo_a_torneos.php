<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Días antes del inicio en que vence el plazo para cambiar el apodo, según el reglamento
     * vigente de cada torneo de ejemplo. Los torneos que no figuran no limitan.
     *
     * @var array<string, int>
     */
    private const VALORES = [
        'liga-futbol-virtual-1v1' => 3,
        'torneo-cartas-digital' => 7,
    ];

    /**
     * Run the migrations.
     *
     * Contrato perfil-e-historial, 4.1. Agrega una columna nula y completa los dos valores solo donde
     * esté vacía. No modifica reglamentos ni inscripciones, no borra filas. Si un torneo no existe,
     * no hace nada con él.
     */
    public function up(): void
    {
        Schema::table('torneos', function (Blueprint $table) {
            // Nulo = el torneo no limita el cambio de apodo.
            $table->smallInteger('dias_limite_apodo')->nullable();
        });

        DB::statement('ALTER TABLE torneos ADD CONSTRAINT torneos_dias_limite_apodo_check CHECK (dias_limite_apodo BETWEEN 1 AND 365)');

        foreach (self::VALORES as $slug => $dias) {
            DB::table('torneos')
                ->where('slug', $slug)
                ->whereNull('dias_limite_apodo')
                ->update(['dias_limite_apodo' => $dias]);
        }
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_dias_limite_apodo_check');

        Schema::table('torneos', function (Blueprint $table) {
            $table->dropColumn('dias_limite_apodo');
        });
    }
};
