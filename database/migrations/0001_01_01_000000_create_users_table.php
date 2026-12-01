<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('apodo', 30);
            // El índice único se llama users_correo_unique. Junto con el CHECK de
            // minúsculas, "A@x" y "a@x" chocan aunque los pedidos sean simultáneos.
            $table->string('correo', 254)->unique();
            $table->string('password');
            $table->string('rol', 20)->default('jugador');
            // Solo se guarda que confirmó 18 años o más y cuándo; nunca la fecha de nacimiento.
            $table->timestampTz('mayor_de_18_confirmado_en');
            $table->string('reglas_uso_version', 20);
            $table->timestampTz('reglas_uso_aceptadas_en');
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_rol_check CHECK (rol IN ('jugador', 'administrador'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_correo_minusculas_check CHECK (correo = lower(correo) AND correo = btrim(correo) AND correo <> \'\')');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_apodo_longitud_check CHECK (char_length(apodo) BETWEEN 3 AND 30 AND apodo = btrim(apodo))');
        // Solo admite un hash bcrypt: una contraseña en claro no puede guardarse.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_password_bcrypt_check CHECK (password ~ \'^\$2[aby]\$[0-9]{2}\$[./A-Za-z0-9]{53}$\')');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_reglas_uso_version_check CHECK (reglas_uso_version <> \'\')');

        // Sin ip_address ni user_agent: el contrato prohíbe guardarlos.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->cascadeOnDelete();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
