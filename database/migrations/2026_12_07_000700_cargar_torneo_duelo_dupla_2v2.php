<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cuarto torneo de ejemplo (contrato amistades-e-inscripcion, sección 11, D-097). Todo es ficticio.
 *
 * Mismas reglas que la carga original (reglamentos-y-asistente, 2.2): solo inserta si no existe un torneo
 * con ese slug; si existe, no toca nada. Nunca borra ni actualiza. Si el reglamento no cumple los
 * límites de 2.1, rechaza la carga y no inserta nada.
 */
return new class extends Migration
{
    private const SLUG = 'duelo-dupla-2v2';

    public function up(): void
    {
        $articulos = $this->articulos();
        $this->validar($articulos);

        DB::transaction(function () use ($articulos) {
            if (DB::table('torneos')->where('slug', self::SLUG)->exists()) {
                return;
            }

            $torneoId = DB::table('torneos')->insertGetId([
                'slug' => self::SLUG,
                'nombre' => 'Duelo de duplas 2 contra 2 (ficticio)',
                'disciplina' => 'Combate por duplas',
                'descripcion' => 'Torneo ficticio por duplas de un videojuego de combate. Series al mejor de 3 combates.',
                'fecha_inicio' => '2027-06-06',
                'titulares_por_equipo' => 2,
                'permite_suplente' => false,
                'cupo_equipos' => 1,
                'cierre_inscripcion' => '2027-06-05 00:00:00+00',
            ]);

            $reglamentoId = DB::table('reglamentos')->insertGetId([
                'torneo_id' => $torneoId,
                'version' => 1,
                'vigente' => true,
                'publicado_en' => '2026-12-07 00:00:00+00',
                'palabras' => $this->palabras($articulos),
            ]);

            foreach ($articulos as $i => [$titulo, $texto]) {
                DB::table('articulos')->insert([
                    'reglamento_id' => $reglamentoId,
                    'numero' => $i + 1,
                    'titulo' => $titulo,
                    'texto' => $texto,
                ]);
            }
        });
    }

    /**
     * Sin acción: la carga nunca borra datos. En local, las tablas se eliminan con las migraciones
     * que las crean.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $articulos
     */
    private function palabras(array $articulos): int
    {
        $total = 0;
        foreach ($articulos as [$titulo, $texto]) {
            $total += count(preg_split('/\s+/u', trim($titulo.' '.$texto), -1, PREG_SPLIT_NO_EMPTY));
        }

        return $total;
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $articulos
     */
    private function validar(array $articulos): void
    {
        $cantidad = count($articulos);
        if ($cantidad < 8 || $cantidad > 10) {
            throw new RuntimeException('El reglamento de '.self::SLUG.' debe tener de 8 a 10 artículos.');
        }

        if ($this->palabras($articulos) > 2500) {
            throw new RuntimeException('El reglamento de '.self::SLUG.' supera las 2500 palabras.');
        }

        foreach ($articulos as [$titulo, $texto]) {
            if (mb_strlen($titulo) > 100 || mb_strlen($texto) > 1000) {
                throw new RuntimeException('Un artículo de '.self::SLUG.' supera el largo permitido.');
            }
        }
    }

    /**
     * Reglamento ficticio, versión 1. Cifras en dígitos; sin costos, premios, edades ni seguros.
     * Los artículos se numeran por su posición (1, 2, 3...).
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function articulos(): array
    {
        return [
            ['Objeto', 'Este reglamento ficticio rige el Duelo de duplas 2 contra 2, un torneo por equipos de un videojuego de combate que se juega en línea, en la plataforma que indica la organización. Cada serie enfrenta a 2 duplas.'],
            ['Equipos', 'Cada equipo se anota con 2 titulares: el capitán y 1 integrante más. No hay suplentes y la lista no puede modificarse después de anotarse. Cada persona integra una sola dupla en el torneo.'],
            ['Formato', 'Cada serie se juega al mejor de 3 combates. Un combate termina cuando una dupla gana 2 rondas. La organización publica el orden de las series antes de comenzar.'],
            ['Puntos y desempate', 'La serie ganada vale 3 puntos y la serie perdida vale 0 puntos. No hay empates. Si 2 duplas igualan en puntos, se compara primero el resultado entre ellas y después la diferencia de rondas.'],
            ['Puntualidad', 'Cada dupla debe estar lista 10 minutos antes de la hora fijada. Si pasados 5 minutos de la hora fijada falta 1 integrante, la dupla pierde el primer combate. Si falta la dupla completa, pierde la serie por 2 a 0.'],
            ['Desconexiones y pausas', 'La conexión es responsabilidad de cada integrante. Si 1 integrante pierde la conexión, su dupla tiene 3 minutos para que vuelva; vencido ese plazo, pierde el combate en curso. Cada dupla puede pedir 1 pausa de 2 minutos por combate, siempre al árbitro.'],
            ['Programas externos', 'Está prohibido usar cualquier programa externo que dé ventaja sobre las otras duplas. Quien lo haga descalifica a su dupla del torneo.'],
            ['Conducta y sanciones', 'El trato entre participantes y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas. Las sanciones son escalonadas: advertencia, pérdida del combate y descalificación. La organización evalúa la gravedad de cada caso.'],
            ['Reclamos y conformidad', 'Los resultados y los avisos se publican en los canales oficiales del torneo. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la serie. Anotarse en el torneo implica aceptar este reglamento.'],
        ];
    }
};
