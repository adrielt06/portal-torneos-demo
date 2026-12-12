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
     * Contrato panel-administrador, 11.1. Solo agrega columnas, restricciones, un índice y una tabla.
     * No borra ni modifica filas existentes, salvo completar las columnas nuevas de torneos (estado
     * "activo" y publicado_en = creado_en). Lo único que se quita y se vuelve a crear es
     * inscripciones_estado_check y el índice de cupo (Postgres no permite alterarlos).
     * Corre en una sola transacción (Postgres admite DDL transaccional): o queda todo o no queda nada.
     */
    public function up(): void
    {
        // ---- torneos ----
        Schema::table('torneos', function (Blueprint $table) {
            // El valor por defecto completa las filas existentes y las inserciones de migraciones
            // viejas como "activo" (los torneos de ejemplo ya están publicados). El servidor
            // siempre indica el estado al insertar, sin depender de este valor.
            $table->string('estado', 10)->default('activo');
            $table->timestampTz('publicado_en')->nullable();
            $table->timestampTz('cancelado_en')->nullable();
            $table->string('cancelado_motivo', 300)->nullable();
            // Si se borrara la cuenta administradora, el torneo conserva el resto del registro.
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->nullOnDelete();
            // Idempotencia de la creación (una clave por carga del formulario). Los nulos no chocan.
            $table->uuid('clave_envio')->nullable()->unique('torneos_clave_envio_unico');
        });

        // Los valores por defecto cubren solo las inserciones de las migraciones de datos viejas
        // (que no indican estado): quedan como torneo publicado. El servidor siempre los indica
        // explícitos; un NULL explícito en publicado_en (borrador) no usa el default.
        DB::statement('ALTER TABLE torneos ALTER COLUMN publicado_en SET DEFAULT CURRENT_TIMESTAMP');
        // Las filas existentes ya estaban publicadas desde que se crearon.
        DB::statement('UPDATE torneos SET publicado_en = creado_en WHERE publicado_en IS NULL');

        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_estado_check CHECK (estado IN ('borrador', 'activo', 'cancelado'))");
        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_publicado_check CHECK (estado <> 'activo' OR publicado_en IS NOT NULL)");
        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_cancelado_check CHECK ((estado = 'cancelado') = (cancelado_en IS NOT NULL))");
        // El motivo solo existe si está cancelado...
        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_cancelado_motivo_solo_cancelado_check CHECK (estado = 'cancelado' OR cancelado_motivo IS NULL)");
        // ...y es obligatorio salvo para un borrador cancelado (nunca publicado: publicado_en nulo).
        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_cancelado_motivo_obligatorio_check CHECK (estado <> 'cancelado' OR cancelado_motivo IS NOT NULL OR publicado_en IS NULL)");

        // ---- inscripciones ----
        // 'descalificada' tiene 13 caracteres y la columna era varchar(10): se amplía (solo agranda, no toca datos).
        DB::statement('ALTER TABLE inscripciones ALTER COLUMN estado TYPE varchar(20)');
        DB::statement('ALTER TABLE inscripciones DROP CONSTRAINT inscripciones_estado_check');
        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_estado_check CHECK (estado IN ('activa', 'baja', 'descalificada'))");

        Schema::table('inscripciones', function (Blueprint $table) {
            $table->timestampTz('descalificada_en')->nullable();
            $table->string('descalificada_motivo', 300)->nullable();
            $table->foreignId('descalificada_por')->nullable()->constrained('users')->nullOnDelete();
            // Decidido al descalificar: true = deja libre su lugar; false = el lugar sigue ocupado.
            $table->boolean('descalificada_libera_cupo')->nullable();
        });

        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_descalificada_en_check CHECK ((estado = 'descalificada') = (descalificada_en IS NOT NULL))");
        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_descalificada_motivo_check CHECK ((estado = 'descalificada') = (descalificada_motivo IS NOT NULL))");
        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_descalificada_libera_cupo_check CHECK ((estado = 'descalificada') = (descalificada_libera_cupo IS NOT NULL))");

        // Antes: solo las activas. Ahora: lugares ocupados = activas + descalificadas que no liberaron el lugar.
        // Sirve para contar el cupo con el torneo bloqueado. Para que PostgreSQL lo use, la consulta tiene que
        // repetir este mismo filtro. El nombre del equipo no cambia: su índice único parcial sigue siendo solo de "activa".
        DB::statement('DROP INDEX inscripciones_activas_por_torneo_idx');
        DB::statement("CREATE INDEX inscripciones_lugares_ocupados_por_torneo_idx ON inscripciones (torneo_id) WHERE estado = 'activa' OR (estado = 'descalificada' AND descalificada_libera_cupo = false)");

        // ---- reglamento_lecturas ----
        // Solo (usuario, versión que abrió): sin fecha, IP ni contador (D-120).
        Schema::create('reglamento_lecturas', function (Blueprint $table) {
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            // Los reglamentos nunca se borran (lo impide un trigger); restrict lo refuerza.
            $table->foreignId('reglamento_id')->constrained('reglamentos')->restrictOnDelete();

            // Sirve para "¿esta persona ya abrió esta versión?" y para el "ON CONFLICT DO NOTHING".
            $table->primary(['usuario_id', 'reglamento_id']);
        });
    }

    /**
     * Reverse the migrations. Solo para el entorno local (falla si ya hay inscripciones descalificadas
     * o torneos en borrador sin volver a un estado válido: no se borran datos para evitarlo).
     */
    public function down(): void
    {
        Schema::dropIfExists('reglamento_lecturas');

        DB::statement('DROP INDEX IF EXISTS inscripciones_lugares_ocupados_por_torneo_idx');
        DB::statement("CREATE INDEX inscripciones_activas_por_torneo_idx ON inscripciones (torneo_id) WHERE estado = 'activa'");

        DB::statement('ALTER TABLE inscripciones DROP CONSTRAINT IF EXISTS inscripciones_descalificada_en_check');
        DB::statement('ALTER TABLE inscripciones DROP CONSTRAINT IF EXISTS inscripciones_descalificada_motivo_check');
        DB::statement('ALTER TABLE inscripciones DROP CONSTRAINT IF EXISTS inscripciones_descalificada_libera_cupo_check');
        DB::statement('ALTER TABLE inscripciones DROP CONSTRAINT IF EXISTS inscripciones_estado_check');

        Schema::table('inscripciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('descalificada_por');
            $table->dropColumn(['descalificada_en', 'descalificada_motivo', 'descalificada_libera_cupo']);
        });

        // Se vuelve a varchar(10) solo si no quedan filas más largas (no se borra nada).
        if (! DB::table('inscripciones')->where('estado', 'descalificada')->exists()) {
            DB::statement('ALTER TABLE inscripciones ALTER COLUMN estado TYPE varchar(10)');
        }
        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_estado_check CHECK (estado IN ('activa', 'baja'))");

        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_estado_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_publicado_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_cancelado_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_cancelado_motivo_solo_cancelado_check');
        DB::statement('ALTER TABLE torneos DROP CONSTRAINT IF EXISTS torneos_cancelado_motivo_obligatorio_check');

        // Los defaults se van con sus columnas (dropColumn).
        Schema::table('torneos', function (Blueprint $table) {
            $table->dropUnique('torneos_clave_envio_unico');
            $table->dropConstrainedForeignId('cancelado_por');
            $table->dropColumn(['estado', 'publicado_en', 'cancelado_en', 'cancelado_motivo', 'clave_envio']);
        });
    }
};
