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
     * Respuestas guardadas (contrato asistente-proteccion, 4.1 y 4.2): pregunta sugerida y respuesta
     * ya validada, fijas, para una versión de un reglamento. Solo texto cargado por migración de
     * datos; nunca preguntas ni respuestas de usuarios. Esta migración no carga contenido.
     */
    public function up(): void
    {
        Schema::create('respuestas_guardadas', function (Blueprint $table) {
            $table->id();
            // De la versión del reglamento salen el torneo y la versión. Restrict: no se borra un
            // reglamento con respuestas guardadas.
            $table->foreignId('reglamento_id')->constrained('reglamentos')->restrictOnDelete();
            $table->smallInteger('orden');
            $table->string('pregunta', 150);
            $table->string('respuesta', 400);
            // Lista de 1 a 3 números de artículo distintos, existentes en ese reglamento.
            $table->jsonb('articulos');
            // Modelo que la generó (se muestra solo si es igual al modelo actual del código).
            $table->string('modelo', 100);
            $table->timestampTz('generada_en');
            $table->timestampTz('creada_en')->useCurrent();

            // Único por reglamento. Junto con el CHECK orden BETWEEN 1 AND 3 garantiza en la base
            // el tope de 3 respuestas por reglamento. También es el índice de la lectura:
            // WHERE reglamento_id = ? AND modelo = ? ORDER BY orden (a lo sumo 3 filas).
            $table->unique(['reglamento_id', 'orden']);
        });

        // Tope de 3 por reglamento: solo existen los órdenes 1, 2 y 3 y no se pueden repetir.
        DB::statement('ALTER TABLE respuestas_guardadas ADD CONSTRAINT respuestas_guardadas_orden_check CHECK (orden BETWEEN 1 AND 3)');
        DB::statement('ALTER TABLE respuestas_guardadas ADD CONSTRAINT respuestas_guardadas_pregunta_check CHECK (char_length(btrim(pregunta)) BETWEEN 3 AND 150)');
        DB::statement("ALTER TABLE respuestas_guardadas ADD CONSTRAINT respuestas_guardadas_respuesta_check CHECK (btrim(respuesta) <> '')");
        DB::statement("ALTER TABLE respuestas_guardadas ADD CONSTRAINT respuestas_guardadas_modelo_check CHECK (btrim(modelo) <> '')");
        DB::statement("ALTER TABLE respuestas_guardadas ADD CONSTRAINT respuestas_guardadas_articulos_check CHECK (jsonb_typeof(articulos) = 'array' AND jsonb_array_length(articulos) BETWEEN 1 AND 3)");

        // Los artículos tienen que ser enteros, distintos y existir en el reglamento de la fila.
        // Una restricción CHECK no puede consultar otra tabla, por eso es un trigger. Corre al
        // insertar; los artículos de un reglamento publicado no cambian (trigger propio de articulos).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION respuestas_guardadas_validar() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    elemento jsonb;
    numeros integer[] := ARRAY[]::integer[];
BEGIN
    FOR elemento IN SELECT value FROM jsonb_array_elements(NEW.articulos) LOOP
        IF jsonb_typeof(elemento) <> 'number' OR (elemento #>> '{}') !~ '^[0-9]{1,2}$' THEN
            RAISE EXCEPTION 'Los articulos de una respuesta guardada deben ser numeros enteros'
                USING ERRCODE = 'check_violation';
        END IF;
        numeros := array_append(numeros, (elemento #>> '{}')::integer);
    END LOOP;

    IF (SELECT count(DISTINCT n) FROM unnest(numeros) AS n) <> cardinality(numeros) THEN
        RAISE EXCEPTION 'Los articulos de una respuesta guardada no pueden repetirse'
            USING ERRCODE = 'check_violation';
    END IF;

    IF (SELECT count(*) FROM articulos WHERE reglamento_id = NEW.reglamento_id AND numero = ANY (numeros)) <> cardinality(numeros) THEN
        RAISE EXCEPTION 'Todos los articulos citados deben existir en el reglamento de la respuesta guardada'
            USING ERRCODE = 'check_violation';
    END IF;

    RETURN NEW;
END;
$$
SQL);
        DB::unprepared('CREATE TRIGGER respuestas_guardadas_validar BEFORE INSERT ON respuestas_guardadas FOR EACH ROW EXECUTE FUNCTION respuestas_guardadas_validar()');

        // Una respuesta guardada no se edita ni se borra (una corrección es una fila nueva).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION respuestas_guardadas_no_modificables() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Las respuestas guardadas no se modifican ni se borran'
        USING ERRCODE = 'integrity_constraint_violation';
END;
$$
SQL);
        DB::unprepared('CREATE TRIGGER respuestas_guardadas_no_modificables BEFORE UPDATE OR DELETE ON respuestas_guardadas FOR EACH ROW EXECUTE FUNCTION respuestas_guardadas_no_modificables()');
    }

    /**
     * Reverse the migrations. Solo para el entorno local.
     */
    public function down(): void
    {
        Schema::dropIfExists('respuestas_guardadas');
        DB::unprepared('DROP FUNCTION IF EXISTS respuestas_guardadas_validar()');
        DB::unprepared('DROP FUNCTION IF EXISTS respuestas_guardadas_no_modificables()');
    }
};
