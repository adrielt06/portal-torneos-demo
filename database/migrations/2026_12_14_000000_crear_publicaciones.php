<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contrato publicaciones, secciones 3.1 y 12. Solo agrega: una tabla nueva, sus índices y datos
     * ficticios. No toca filas de otras tablas. Las horas de los datos de ejemplo son de Argentina
     * (UTC-3); la columna sigue siendo timestamptz, así que la base guarda el instante exacto.
     * Los datos son idempotentes: se insertan por clave_envio fija y, si ya existen, no se repiten.
     */
    public function up(): void
    {
        // Si la tabla ya existe (segunda corrida), no se repite la estructura: solo se cargan los ejemplos.
        if (! Schema::hasTable('publicaciones')) {
            $this->crearEstructura();
        }

        $this->cargarEjemplos();
    }

    private function crearEstructura(): void
    {
        Schema::create('publicaciones', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 10);
            $table->string('titulo', 100);
            $table->string('texto', 2000);
            $table->timestampTz('fecha_evento')->nullable();
            // RESTRICT: un torneo con avisos no se puede borrar sin decidir qué pasa con ellos.
            $table->foreignId('torneo_id')->nullable()->constrained('torneos')->restrictOnDelete();
            // Nulo = visible.
            $table->timestampTz('oculta_en')->nullable();
            // Sube en 1 en cada edición (control de edición simultánea).
            $table->integer('version')->default(1);
            // Idempotencia de la creación y de la carga inicial. Los nulos no chocan.
            $table->uuid('clave_envio')->nullable()->unique('publicaciones_clave_envio_unico');
            // Constancia interna; nunca se muestra. Si se borra la cuenta, la publicación queda.
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        DB::statement("ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_tipo_check CHECK (tipo IN ('noticia', 'evento', 'aviso'))");
        DB::statement('ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_titulo_check CHECK (char_length(titulo) >= 3)');
        DB::statement('ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_texto_check CHECK (char_length(texto) >= 10)');
        // Solo los eventos llevan fecha, y todos los eventos la llevan.
        DB::statement("ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_fecha_evento_check CHECK ((tipo = 'evento') = (fecha_evento IS NOT NULL))");
        // Solo los avisos llevan torneo, y todos los avisos lo llevan.
        DB::statement("ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_torneo_check CHECK ((tipo = 'aviso') = (torneo_id IS NOT NULL))");
        DB::statement('ALTER TABLE publicaciones ADD CONSTRAINT publicaciones_version_check CHECK (version >= 1)');

        // Los tres son parciales: las consultas deben repetir su filtro para que PostgreSQL los use.
        // Lista pública de noticias (más nuevas primero; el id desempata).
        DB::statement("CREATE INDEX publicaciones_noticias_idx ON publicaciones (creado_en DESC, id DESC) WHERE tipo = 'noticia' AND oculta_en IS NULL");
        // Calendario: eventos visibles por fecha.
        DB::statement("CREATE INDEX publicaciones_eventos_idx ON publicaciones (fecha_evento) WHERE tipo = 'evento' AND oculta_en IS NULL");
        // Avisos visibles de un torneo, para su ficha.
        DB::statement("CREATE INDEX publicaciones_avisos_idx ON publicaciones (torneo_id, creado_en DESC, id DESC) WHERE tipo = 'aviso' AND oculta_en IS NULL");
    }

    /**
     * Solo para el entorno local. Borra únicamente la tabla nueva.
     */
    public function down(): void
    {
        Schema::dropIfExists('publicaciones');
    }

    private function cargarEjemplos(): void
    {
        $filas = [
            ['1', 'noticia', 'Bienvenidos al Portal de Torneos de demostración', 'Este sitio es una demo académica con datos inventados. Podés mirar los torneos de ejemplo y probar el asistente de reglamentos.', null, null],
            ['2', 'noticia', 'Cómo usar el asistente de reglamentos', 'Elegí un torneo y hacele una pregunta sobre su reglamento. El asistente responde solo con lo que dicen los artículos de la versión vigente.', null, null],
            ['3', 'noticia', 'Nuevas reglas de cupo para los torneos de la demo', 'Cada torneo de ejemplo tiene ahora un cupo de equipos. Cuando se completa, ya no se aceptan más inscripciones.', null, null],
            ['4', 'evento', 'Charla abierta de reglamentos (ficticia)', 'Encuentro en línea inventado para conversar sobre cómo se leen los reglamentos. No hace falta anotarse.', '2027-02-20 18:00:00-03:00', null],
            ['5', 'evento', 'Prueba general de la plataforma (ficticia)', 'Ensayo inventado de la plataforma antes de abrir las inscripciones. Ya pasó: sirve para ver la sección de eventos pasados.', '2026-11-20 15:00:00-03:00', null],
            ['6', 'evento', 'Sorteo de grupos de demostración', 'Sorteo inventado de los grupos de un torneo de ejemplo. Los resultados no corresponden a ninguna competencia real.', '2027-02-27 19:00:00-03:00', null],
            ['7', 'aviso', 'Horario de la primera ronda: 18:00 (hora de Argentina)', 'La primera ronda de este torneo de ejemplo se juega a las 18:00, hora de Argentina. Conectate unos minutos antes.', null, 'duelo-dupla-2v2'],
            ['8', 'aviso', 'Recordatorio: revisá el reglamento vigente', 'Antes de jugar, leé la versión vigente del reglamento de este torneo ficticio. Ahí están las reglas de puntualidad y de conducta.', null, 'copa-shooter-tactico-5v5'],
        ];

        foreach ($filas as [$n, $tipo, $titulo, $texto, $fecha, $slug]) {
            $torneoId = null;
            if ($slug !== null) {
                $torneoId = DB::table('torneos')->where('slug', $slug)->value('id');
                if ($torneoId === null) {
                    // Sin el torneo no hay aviso: se omite sin error.
                    continue;
                }
            }

            DB::table('publicaciones')->insertOrIgnore([
                'tipo' => $tipo,
                'titulo' => $titulo,
                'texto' => $texto,
                'fecha_evento' => $fecha,
                'torneo_id' => $torneoId,
                'clave_envio' => '00000000-0000-4000-8000-00000000000'.$n,
            ]);
        }
    }
};
