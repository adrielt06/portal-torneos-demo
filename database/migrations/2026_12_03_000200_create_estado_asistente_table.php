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
     * Estado del asistente: disyuntor e interruptores (contrato asistente-proteccion, 3.1 a 3.6).
     * Una sola fila (id = 1). No guarda preguntas, respuestas ni quién cambió el estado.
     */
    public function up(): void
    {
        Schema::create('estado_asistente', function (Blueprint $table) {
            // Siempre 1 (restricción más abajo): no puede existir otra fila.
            $table->smallInteger('id')->primary();
            // Disyuntor: cerrado (funciona), abierto (espera) o prueba (una consulta de reapertura en curso).
            $table->string('estado', 10)->default('cerrado');
            $table->integer('fallas_seguidas')->default(0);
            // Hora (UTC) de la primera falla de la racha actual.
            $table->timestampTz('primera_falla_en')->nullable();
            // Hora (UTC) desde la que se puede intentar la prueba.
            $table->timestampTz('abierto_hasta')->nullable();
            // Hora (UTC) en que vence la reserva de la prueba en curso.
            $table->timestampTz('prueba_vence_en')->nullable();
            // Solo lo cambia la persona administradora (el permiso lo controla el backend, no la base).
            $table->boolean('apagado_manual')->default(false);
            // Lo pone el sistema cuando la clave no funciona; solo se quita al reencender a mano.
            $table->boolean('apagado_por_clave')->default(false);
            $table->string('ultima_categoria_error', 30)->nullable();
            // Hora (UTC) y motivo del último cambio. Nunca un usuario.
            $table->timestampTz('cambiado_en')->nullable();
            $table->string('motivo_cambio', 40)->nullable();
        });

        DB::statement('ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_una_fila_check CHECK (id = 1)');
        DB::statement("ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_estado_check CHECK (estado IN ('cerrado', 'abierto', 'prueba'))");
        DB::statement('ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_fallas_check CHECK (fallas_seguidas >= 0)');
        DB::statement("ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_categoria_check CHECK (ultima_categoria_error IS NULL OR ultima_categoria_error IN ('timeout', 'conexion', 'http_4xx', 'http_5xx', 'respuesta_invalida', 'json_mode_no_cumplido', 'clave'))");
        DB::statement("ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_motivo_check CHECK (motivo_cambio IS NULL OR motivo_cambio IN ('fallas_seguidas', 'prueba_iniciada', 'prueba_vencida', 'prueba_ok', 'prueba_fallida', 'prueba_liberada', 'apagado_manual', 'encendido_manual', 'apagado_clave', 'cupo'))");
        // Coherencia entre el estado y sus horas (3.3 y 3.6):
        //  - abierto: tiene hora desde la que se puede probar y no tiene prueba en curso;
        //  - prueba: conserva abierto_hasta (vencido) y tiene hora de vencimiento de la reserva;
        //  - cerrado: sin ninguna de las dos horas.
        DB::statement("ALTER TABLE estado_asistente ADD CONSTRAINT estado_asistente_horas_check CHECK (
            (estado = 'cerrado' AND abierto_hasta IS NULL AND prueba_vence_en IS NULL)
            OR (estado = 'abierto' AND abierto_hasta IS NOT NULL AND prueba_vence_en IS NULL)
            OR (estado = 'prueba' AND abierto_hasta IS NOT NULL AND prueba_vence_en IS NOT NULL)
        )");

        // Estructural (no es un dato de ejemplo): la fila tiene que existir. Si ya existe no se toca.
        DB::statement("INSERT INTO estado_asistente (id, estado) VALUES (1, 'cerrado') ON CONFLICT (id) DO NOTHING");
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('estado_asistente');
    }

    /*
     * CÓMO USAR LA TABLA (para `ia` y `backend`)
     *
     * - No lleva índices propios: tiene una sola fila y se lee siempre por la clave (id = 1).
     * - Cada cambio es UNA sentencia atómica con condición en el WHERE (compare-and-set), por ejemplo
     *   la reserva de la prueba:
     *     UPDATE estado_asistente SET estado = 'prueba', prueba_vence_en = :ahora + 60 s, ...
     *      WHERE id = 1 AND NOT apagado_manual AND NOT apagado_por_clave
     *        AND ((estado = 'abierto' AND abierto_hasta <= :ahora)
     *          OR (estado = 'prueba' AND prueba_vence_en <= :ahora))
     *     RETURNING ...   -> 1 fila = ganó la prueba; 0 filas = 503 disyuntor_abierto.
     *   PostgreSQL serializa los UPDATE de una misma fila: solo uno gana.
     * - Si hace falta leer y decidir (sumar una falla), usar una transacción corta:
     *     BEGIN; SELECT ... FROM estado_asistente WHERE id = 1 FOR UPDATE; UPDATE ...; COMMIT;
     *   o una sola sentencia UPDATE con CASE. Es la ÚNICA fila que se bloquea en el módulo de estado.
     * - Orden si una misma transacción necesitara ambas filas: primero asistente_cerrojo (id = 1) y
     *   después estado_asistente (id = 1). Lo previsto es NO combinarlas: el estado se actualiza
     *   fuera de la transacción de reserva y nunca mientras se espera a Cloudflare.
     * - Nunca mantener transacción ni bloqueo abierto durante la llamada a la IA.
     * - Para cerrar el disyuntor hay que poner NULL en abierto_hasta y prueba_vence_en (lo exige la
     *   restricción estado_asistente_horas_check); para pasar de prueba a abierto, quitar solo
     *   prueba_vence_en.
     * - Si la fila no existe (la borró una prueba), crearla con
     *     INSERT INTO estado_asistente (id) VALUES (1) ON CONFLICT (id) DO NOTHING
     *   Los valores por defecto la dejan en estado 'cerrado'.
     * - Las horas son timestamptz (UTC). Pasarlas como parámetros con el reloj de Ventanas::ahora(),
     *   no con now() de la base, para que el reloj controlado de las pruebas valga.
     */
};
