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
     * Contrato amistades-e-inscripcion, 5.6 (D-097). Cada dirección es independiente:
     * A puede haber bloqueado a B y B a A. Borrar una cuenta borra sus bloqueos (cascada).
     */
    public function up(): void
    {
        Schema::create('bloqueos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bloqueador_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('bloqueado_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('creado_en')->useCurrent();

            // Un solo bloqueo por dirección, también con pedidos simultáneos. Sirve además para
            // contar y listar los bloqueos de quien bloquea (tope de 100).
            $table->unique(['bloqueador_id', 'bloqueado_id'], 'bloqueos_direccion_unico');
            // Sirve para: revisar rápido si alguien me bloqueó (RN-AI-26) y para la cascada de borrado.
            $table->index('bloqueado_id', 'bloqueos_bloqueado_idx');
        });

        DB::statement('ALTER TABLE bloqueos ADD CONSTRAINT bloqueos_distintos_check CHECK (bloqueador_id <> bloqueado_id)');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('bloqueos');
    }
};
