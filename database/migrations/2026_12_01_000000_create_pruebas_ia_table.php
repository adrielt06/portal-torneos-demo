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
     * Tabla temporal de la prueba de conexión con la IA. Toda fila cuenta para el tope.
     */
    public function up(): void
    {
        Schema::create('pruebas_ia', function (Blueprint $table) {
            $table->id();
            // Única: evita dos llamadas con la misma clave (doble clic, pedidos repetidos).
            $table->uuid('clave_idempotencia')->unique();
            $table->string('variante', 1);
            $table->string('estado', 30);
            // Si se borra el usuario, la fila se conserva (cuenta para el tope) y queda sin dueño.
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->smallInteger('http')->nullable();
            $table->integer('ms')->nullable();
            $table->string('forma_respuesta', 10)->nullable();
            $table->string('finish_reason', 20)->nullable();
            // Nulo significa "no informado" o "no evaluado"; nunca se reemplaza por 0 o false.
            $table->boolean('json_valido')->nullable();
            $table->boolean('esquema_ok')->nullable();
            $table->boolean('cita_esperada')->nullable();
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_salida')->nullable();
            $table->integer('tokens_total')->nullable();
            $table->integer('tokens_razonamiento')->nullable();
            $table->jsonb('estructura_respuesta')->nullable();
            $table->text('texto_respuesta')->nullable();
            // Hora de reserva, tomada del reloj de la base.
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('terminada_en')->nullable();
        });

        DB::statement("ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_variante_check CHECK (variante IN ('A', 'B', 'C'))");
        DB::statement("ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_estado_check CHECK (estado IN ('reservada', 'ok', 'timeout', 'conexion', 'clave', 'limite_cloudflare', 'json_mode_no_cumplido', 'http_4xx', 'http_5xx', 'respuesta_invalida'))");
        DB::statement("ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_forma_respuesta_check CHECK (forma_respuesta IS NULL OR forma_respuesta IN ('raiz', 'result', 'ninguna'))");
        DB::statement("ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_finish_reason_check CHECK (finish_reason IS NULL OR finish_reason IN ('stop', 'length', 'tool_calls', 'content_filter', 'function_call', 'otro'))");
        DB::statement('ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_http_check CHECK (http IS NULL OR http BETWEEN 100 AND 599)');
        DB::statement('ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_ms_check CHECK (ms IS NULL OR ms >= 0)');
        DB::statement('ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_tokens_check CHECK ((tokens_entrada IS NULL OR tokens_entrada >= 0) AND (tokens_salida IS NULL OR tokens_salida >= 0) AND (tokens_total IS NULL OR tokens_total >= 0) AND (tokens_razonamiento IS NULL OR tokens_razonamiento >= 0))');
        DB::statement('ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_texto_respuesta_check CHECK (texto_respuesta IS NULL OR char_length(texto_respuesta) <= 4000)');
        // Reservada: sin hora de fin. Cualquier otro estado: con hora de fin.
        DB::statement("ALTER TABLE pruebas_ia ADD CONSTRAINT pruebas_ia_terminada_en_check CHECK ((estado = 'reservada') = (terminada_en IS NULL))");
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('pruebas_ia');
    }
};
