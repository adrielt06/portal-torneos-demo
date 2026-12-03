<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TOKENS_CHECK_SIN_NEURONAS = '(tokens_entrada IS NULL OR tokens_entrada >= 0) AND (tokens_salida IS NULL OR tokens_salida >= 0) AND (tokens_total IS NULL OR tokens_total >= 0) AND (tokens_razonamiento IS NULL OR tokens_razonamiento >= 0)';

    /**
     * Run the migrations.
     *
     * D-072: consultas_asistente.neuronas pasa de integer a numeric(12,4), nulo permitido.
     * No borra la tabla ni los datos: los valores existentes (nulos o enteros) se conservan.
     * La restricción agrupada se quita y se recrea con la misma condición, dentro de la misma
     * transacción de la migración (no hay ventana en la que falte la regla).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE consultas_asistente DROP CONSTRAINT consultas_asistente_tokens_check');
        DB::statement('ALTER TABLE consultas_asistente ALTER COLUMN neuronas TYPE numeric(12,4)');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_tokens_check CHECK ('.self::TOKENS_CHECK_SIN_NEURONAS.' AND (neuronas IS NULL OR neuronas >= 0))');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     * Los decimales se redondean al entero más cercano.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE consultas_asistente DROP CONSTRAINT consultas_asistente_tokens_check');
        DB::statement('ALTER TABLE consultas_asistente ALTER COLUMN neuronas TYPE integer USING round(neuronas)::integer');
        DB::statement('ALTER TABLE consultas_asistente ADD CONSTRAINT consultas_asistente_tokens_check CHECK ('.self::TOKENS_CHECK_SIN_NEURONAS.' AND (neuronas IS NULL OR neuronas >= 0))');
    }
};
