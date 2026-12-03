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
     * Torneos, reglamentos con versión y artículos (contrato reglamentos-y-asistente, sección 2).
     * Un reglamento publicado nunca se edita: un cambio es una versión nueva.
     */
    public function up(): void
    {
        Schema::create('torneos', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('nombre', 80);
            $table->string('disciplina', 60);
            $table->string('descripcion', 300);
            // Fecha ficticia, solo informativa.
            $table->date('fecha_inicio');
            $table->timestampTz('creado_en')->useCurrent();
        });

        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_slug_check CHECK (slug ~ '^[a-z0-9-]{1,60}$')");
        DB::statement("ALTER TABLE torneos ADD CONSTRAINT torneos_textos_check CHECK (btrim(nombre) <> '' AND btrim(disciplina) <> '' AND btrim(descripcion) <> '')");

        Schema::create('reglamentos', function (Blueprint $table) {
            $table->id();
            // Restrict: no se puede borrar un torneo que tiene reglamentos.
            $table->foreignId('torneo_id')->constrained('torneos')->restrictOnDelete();
            $table->integer('version');
            $table->boolean('vigente')->default(false);
            $table->timestampTz('publicado_en')->useCurrent();
            // Palabras de títulos y textos, calculadas al cargar.
            $table->integer('palabras');

            // Única por torneo: sirve para buscar una versión (/torneos/{slug}/reglamento/{version}).
            $table->unique(['torneo_id', 'version']);
            // Necesaria para la clave foránea compuesta de consultas_asistente
            // (la consulta no puede apuntar a un reglamento de otro torneo).
            $table->unique(['id', 'torneo_id']);
        });

        DB::statement('ALTER TABLE reglamentos ADD CONSTRAINT reglamentos_version_check CHECK (version >= 1)');
        // Hasta 2.500 palabras en total (contrato 2.1).
        DB::statement('ALTER TABLE reglamentos ADD CONSTRAINT reglamentos_palabras_check CHECK (palabras BETWEEN 1 AND 2500)');
        // Un solo reglamento vigente por torneo. Es un índice único parcial: la base rechaza el segundo.
        // También sirve para buscar el reglamento vigente de un torneo.
        DB::statement('CREATE UNIQUE INDEX reglamentos_un_vigente_por_torneo ON reglamentos (torneo_id) WHERE vigente');

        Schema::create('articulos', function (Blueprint $table) {
            $table->id();
            // Restrict: un reglamento con artículos no se borra.
            $table->foreignId('reglamento_id')->constrained('reglamentos')->restrictOnDelete();
            $table->integer('numero');
            $table->string('titulo', 100);
            $table->string('texto', 1000);

            // Único por reglamento: sirve para leer los artículos en orden y para validar las citas.
            $table->unique(['reglamento_id', 'numero']);
        });

        // De 1 a 25 artículos por reglamento: el número no pasa de 25.
        DB::statement('ALTER TABLE articulos ADD CONSTRAINT articulos_numero_check CHECK (numero BETWEEN 1 AND 25)');
        // Sin chequeo de "<" o ">": el texto se guarda tal cual y la página lo escapa al mostrarlo.
        DB::statement("ALTER TABLE articulos ADD CONSTRAINT articulos_textos_check CHECK (btrim(titulo) <> '' AND btrim(texto) <> '')");

        // Los artículos nunca se modifican ni se borran (un cambio es una versión nueva).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION articulos_no_modificables() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Los articulos publicados no se modifican ni se borran: crear una version nueva del reglamento'
        USING ERRCODE = 'integrity_constraint_violation';
END;
$$
SQL);
        DB::unprepared('CREATE TRIGGER articulos_no_modificables BEFORE UPDATE OR DELETE ON articulos FOR EACH ROW EXECUTE FUNCTION articulos_no_modificables()');

        // De un reglamento solo puede cambiar "vigente" (al publicar una versión nueva). No se borra.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION reglamentos_no_modificables() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'Los reglamentos publicados no se borran'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    IF NEW.torneo_id IS DISTINCT FROM OLD.torneo_id
        OR NEW.version IS DISTINCT FROM OLD.version
        OR NEW.publicado_en IS DISTINCT FROM OLD.publicado_en
        OR NEW.palabras IS DISTINCT FROM OLD.palabras THEN
        RAISE EXCEPTION 'Los reglamentos publicados no se editan: crear una version nueva'
            USING ERRCODE = 'integrity_constraint_violation';
    END IF;
    RETURN NEW;
END;
$$
SQL);
        DB::unprepared('CREATE TRIGGER reglamentos_no_modificables BEFORE UPDATE OR DELETE ON reglamentos FOR EACH ROW EXECUTE FUNCTION reglamentos_no_modificables()');

        // Numeración consecutiva (1..N sin saltos): se comprueba al confirmar la transacción
        // (diferido), así se pueden insertar los artículos en cualquier orden dentro de ella.
        // Con unique(reglamento_id, numero) y numero >= 1, "cantidad = máximo" implica 1..N.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION articulos_consecutivos() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    total integer;
    maximo integer;
BEGIN
    SELECT count(*), max(numero) INTO total, maximo FROM articulos WHERE reglamento_id = NEW.reglamento_id;
    IF total <> maximo THEN
        RAISE EXCEPTION 'Los articulos del reglamento deben numerarse de forma consecutiva desde 1'
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NULL;
END;
$$
SQL);
        DB::unprepared('CREATE CONSTRAINT TRIGGER articulos_consecutivos AFTER INSERT ON articulos DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION articulos_consecutivos()');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('articulos');
        Schema::dropIfExists('reglamentos');
        Schema::dropIfExists('torneos');
        DB::unprepared('DROP FUNCTION IF EXISTS articulos_no_modificables()');
        DB::unprepared('DROP FUNCTION IF EXISTS reglamentos_no_modificables()');
        DB::unprepared('DROP FUNCTION IF EXISTS articulos_consecutivos()');
    }
};
