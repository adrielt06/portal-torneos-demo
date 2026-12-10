<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Contrato perfil-e-historial, 4.2. Momento del último cambio de apodo. Nula y sin valor por
     * defecto: las cuentas existentes y las nuevas quedan vacías (su primer cambio es libre).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('apodo_cambiado_en')->nullable();
        });
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('apodo_cambiado_en');
        });
    }
};
