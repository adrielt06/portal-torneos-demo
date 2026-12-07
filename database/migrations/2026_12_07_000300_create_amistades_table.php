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
     * Contrato amistades-e-inscripcion, 5.2. Una fila por par de cuentas, sin importar el sentido.
     * Borrar una cuenta borra sus amistades (cascada).
     */
    public function up(): void
    {
        Schema::create('amistades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitante_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('destinatario_id')->constrained('users')->cascadeOnDelete();
            $table->string('estado', 10);
            $table->timestampTz('creada_en')->useCurrent();
            $table->timestampTz('respondida_en')->nullable();

            // Sirve para: tope de solicitudes recibidas y lista de pendientes recibidas de una persona.
            $table->index(['destinatario_id', 'estado'], 'amistades_destinatario_estado_idx');
            // Sirve para: tope de pendientes enviadas y lista de "Enviadas" de una persona.
            $table->index(['solicitante_id', 'estado'], 'amistades_solicitante_estado_idx');
        });

        DB::statement('ALTER TABLE amistades ADD CONSTRAINT amistades_distintas_check CHECK (solicitante_id <> destinatario_id)');
        DB::statement("ALTER TABLE amistades ADD CONSTRAINT amistades_estado_check CHECK (estado IN ('pendiente', 'aceptada', 'rechazada'))");
        // Pendiente = sin respuesta; aceptada o rechazada = con fecha de respuesta.
        DB::statement("ALTER TABLE amistades ADD CONSTRAINT amistades_respondida_check CHECK ((estado = 'pendiente') = (respondida_en IS NULL))");

        // Un solo registro por par de personas, en cualquier sentido (A->B y B->A chocan).
        // Es la defensa real contra duplicados y contra envíos cruzados simultáneos.
        // Con INSERT ... ON CONFLICT DO NOTHING hay que usar la forma SIN destino de conflicto
        // (no se puede nombrar este índice por columnas), que ya cubre cualquier índice único.
        DB::statement('CREATE UNIQUE INDEX amistades_par_unico ON amistades (LEAST(solicitante_id, destinatario_id), GREATEST(solicitante_id, destinatario_id))');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('amistades');
    }
};
