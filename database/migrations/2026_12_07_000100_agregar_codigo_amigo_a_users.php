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
     * D-096: código de amigo. Solo agrega una columna: no modifica ni borra filas.
     * Nulo hasta el primer uso (la aplicación lo genera y lo guarda). El índice único no se
     * aplica a los nulos (en PostgreSQL varios nulos no chocan). El formato excluye las letras
     * I, O y los dígitos 0 y 1 para evitar confusiones al leerlo.
     * El índice único sirve también para buscar a una persona por su código.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('codigo_amigo', 8)->nullable();
            $table->unique('codigo_amigo', 'users_codigo_amigo_unique');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_codigo_amigo_check CHECK (codigo_amigo ~ '^[A-HJ-NP-Z2-9]{8}$')");
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_codigo_amigo_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_codigo_amigo_unique');
            $table->dropColumn('codigo_amigo');
        });
    }
};
