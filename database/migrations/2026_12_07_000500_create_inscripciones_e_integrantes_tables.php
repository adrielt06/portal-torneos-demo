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
     * Contrato amistades-e-inscripcion, 5.3 y 5.4. Las claves foráneas a users no borran en cascada
     * (restrict): el borrado de cuentas, si algún día existe, deberá resolverlo antes.
     */
    public function up(): void
    {
        Schema::create('inscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('torneo_id')->constrained('torneos')->restrictOnDelete();
            $table->foreignId('capitan_id')->constrained('users')->restrictOnDelete();
            // Lo que ve el público. Nulo solo en torneos individuales.
            $table->string('nombre_equipo', 40)->nullable();
            // Nombre normalizado por la aplicación (RN-AI-17): minúsculas y espacios reducidos.
            $table->string('nombre_clave', 40)->nullable();
            $table->string('estado', 10)->default('activa');
            $table->unsignedBigInteger('reglamento_id');
            $table->timestampTz('reglamento_aceptado_en');
            // Idempotencia del envío (sección 7).
            $table->uuid('clave_envio');
            $table->timestampTz('creada_en')->useCurrent();
            $table->timestampTz('baja_en')->nullable();

            // Necesario para la clave foránea compuesta de integrantes: un integrante
            // no puede apuntar a una inscripción de otro torneo.
            $table->unique(['id', 'torneo_id'], 'inscripciones_id_torneo_unico');
            // Idempotencia: repetir el envío con la misma clave no duplica. Su primera columna
            // también sirve para buscar las inscripciones de un capitán.
            $table->unique(['capitan_id', 'clave_envio'], 'inscripciones_capitan_clave_unico');
            // Lista "mis inscripciones" (lo pide el contrato; ver nota en el informe sobre la redundancia).
            $table->index('capitan_id', 'inscripciones_capitan_idx');
        });

        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_estado_check CHECK (estado IN ('activa', 'baja'))");
        DB::statement("ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_baja_check CHECK ((estado = 'baja') = (baja_en IS NOT NULL))");
        DB::statement('ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_nombre_check CHECK ((nombre_equipo IS NULL) = (nombre_clave IS NULL))');
        // El reglamento aceptado tiene que ser del mismo torneo (usa el índice único (id, torneo_id) de reglamentos).
        DB::statement('ALTER TABLE inscripciones ADD CONSTRAINT inscripciones_reglamento_fk FOREIGN KEY (reglamento_id, torneo_id) REFERENCES reglamentos (id, torneo_id) ON DELETE RESTRICT');

        // Dos equipos activos del mismo torneo no pueden tener el mismo nombre normalizado.
        // Una inscripción en baja libera el nombre.
        DB::statement("CREATE UNIQUE INDEX inscripciones_nombre_activo_unico ON inscripciones (torneo_id, nombre_clave) WHERE estado = 'activa' AND nombre_clave IS NOT NULL");
        // Sirve para contar el cupo (COUNT de activas por torneo) y para listar los equipos activos de un torneo.
        DB::statement("CREATE INDEX inscripciones_activas_por_torneo_idx ON inscripciones (torneo_id) WHERE estado = 'activa'");

        Schema::create('integrantes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inscripcion_id');
            $table->unsignedBigInteger('torneo_id');
            $table->foreignId('cuenta_id')->constrained('users')->restrictOnDelete();
            $table->string('rol', 10);
            $table->timestampTz('creado_en')->useCurrent();

            // Una cuenta está como máximo una vez por torneo (RN-AI-16), también con pedidos simultáneos.
            $table->unique(['torneo_id', 'cuenta_id'], 'integrantes_torneo_cuenta_unico');
            // Sirve para: "mis equipos" (buscar por cuenta).
            $table->index('cuenta_id', 'integrantes_cuenta_idx');
            // Sirve para: listar los integrantes de un equipo y para el borrado en cascada de la inscripción.
            $table->index('inscripcion_id', 'integrantes_inscripcion_idx');
        });

        DB::statement("ALTER TABLE integrantes ADD CONSTRAINT integrantes_rol_check CHECK (rol IN ('capitan', 'titular', 'suplente'))");
        // El integrante pertenece a una inscripción del mismo torneo que dice tener. Se borra con ella.
        DB::statement('ALTER TABLE integrantes ADD CONSTRAINT integrantes_inscripcion_fk FOREIGN KEY (inscripcion_id, torneo_id) REFERENCES inscripciones (id, torneo_id) ON DELETE CASCADE');

        // Un solo capitán y a lo sumo un suplente por inscripción.
        DB::statement("CREATE UNIQUE INDEX integrantes_un_capitan_unico ON integrantes (inscripcion_id) WHERE rol = 'capitan'");
        DB::statement("CREATE UNIQUE INDEX integrantes_un_suplente_unico ON integrantes (inscripcion_id) WHERE rol = 'suplente'");
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('integrantes');
        Schema::dropIfExists('inscripciones');
    }
};
