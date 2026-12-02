<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Datos de ejemplo (contrato reglamentos-y-asistente, sección 2.2). Todo es ficticio.
 *
 * Solo inserta lo que no existe: un torneo si no hay otro con ese slug y una versión de reglamento
 * (con sus artículos) si no existe esa versión en ese torneo. Nunca borra, actualiza ni recrea.
 * Si un reglamento no cumple los límites de 2.1, rechaza la carga y no inserta nada.
 */
return new class extends Migration
{
    private const MAX_ARTICULOS = 25;

    private const MAX_PALABRAS = 2500;

    public function up(): void
    {
        DB::transaction(function () {
            // Se validan todos antes de insertar cualquier cosa.
            $torneos = $this->torneos();
            foreach ($torneos as $torneo) {
                foreach ($torneo['versiones'] as $version) {
                    $this->validar($torneo['slug'], $version);
                }
            }

            foreach ($torneos as $torneo) {
                $torneoId = DB::table('torneos')->where('slug', $torneo['slug'])->value('id');

                if ($torneoId === null) {
                    $torneoId = DB::table('torneos')->insertGetId([
                        'slug' => $torneo['slug'],
                        'nombre' => $torneo['nombre'],
                        'disciplina' => $torneo['disciplina'],
                        'descripcion' => $torneo['descripcion'],
                        'fecha_inicio' => $torneo['fecha_inicio'],
                    ]);
                }

                foreach ($torneo['versiones'] as $version) {
                    $existe = DB::table('reglamentos')
                        ->where('torneo_id', $torneoId)
                        ->where('version', $version['version'])
                        ->exists();

                    if ($existe) {
                        continue;
                    }

                    // Si el torneo ya tiene otro vigente, esta versión entra como no vigente:
                    // la carga nunca cambia cuál es la vigente.
                    $hayVigente = DB::table('reglamentos')
                        ->where('torneo_id', $torneoId)
                        ->where('vigente', true)
                        ->exists();

                    $reglamentoId = DB::table('reglamentos')->insertGetId([
                        'torneo_id' => $torneoId,
                        'version' => $version['version'],
                        'vigente' => $version['vigente'] && ! $hayVigente,
                        'publicado_en' => $version['publicado_en'],
                        'palabras' => $this->palabras($version['articulos']),
                    ]);

                    foreach ($version['articulos'] as $i => [$titulo, $texto]) {
                        DB::table('articulos')->insert([
                            'reglamento_id' => $reglamentoId,
                            'numero' => $i + 1,
                            'titulo' => $titulo,
                            'texto' => $texto,
                        ]);
                    }
                }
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
     * @param  array<string, mixed>  $version
     */
    private function validar(string $slug, array $version): void
    {
        $articulos = $version['articulos'];
        $cantidad = count($articulos);

        if ($cantidad < 1 || $cantidad > self::MAX_ARTICULOS) {
            throw new RuntimeException("El reglamento {$slug} v{$version['version']} debe tener de 1 a ".self::MAX_ARTICULOS.' artículos.');
        }

        if ($this->palabras($articulos) > self::MAX_PALABRAS) {
            throw new RuntimeException("El reglamento {$slug} v{$version['version']} supera las ".self::MAX_PALABRAS.' palabras.');
        }

        foreach ($articulos as [$titulo, $texto]) {
            if (mb_strlen($titulo) > 100 || mb_strlen($texto) > 1000) {
                throw new RuntimeException("Un artículo de {$slug} v{$version['version']} supera el largo permitido.");
            }
        }
    }

    /**
     * Torneos ficticios de videojuegos por género genérico (D-070).
     * Los artículos se numeran por su posición (1, 2, 3...).
     *
     * @return array<int, array<string, mixed>>
     */
    private function torneos(): array
    {
        $ligaComun = static fn (string $duracion): array => [
            ['Información general', 'Este reglamento ficticio rige la Liga de fútbol virtual 1 contra 1, un torneo individual de un videojuego de fútbol que se juega en línea, en la plataforma que indica la organización. El cupo es de 16 participantes y cada persona se anota una sola vez.'],
            ['Formato', 'Todos juegan contra todos, una vez cada pareja. La victoria vale 3 puntos, el empate vale 1 punto y la derrota vale 0 puntos. Si 2 participantes igualan en puntos, se ubica primero a quien tenga mayor diferencia de goles. La organización puede ajustar el formato si el evento lo requiere.'],
            ['Duración de las partidas', $duracion.' La organización publica antes de comenzar la configuración estándar del juego, sin cambios, y nadie puede modificarla por su cuenta.'],
            ['Cuentas', 'Cada participante juega con su cuenta personal, que es intransferible: está prohibido compartirla o jugar con la cuenta de otra persona. El apodo puede cambiarse hasta 3 días antes del inicio de la liga.'],
            ['Programas externos', 'Está prohibido usar cualquier programa externo que dé ventaja sobre el rival. Quien lo haga queda descalificado de la liga.'],
            ['Desconexiones, pausas y reinicios', 'La conexión es responsabilidad de quien juega. Si un participante pierde la conexión durante la partida, tiene 3 minutos para volver; si no vuelve en ese plazo, pierde la partida por 3 a 0. Las pausas solo se piden al árbitro y por un motivo justificado, y su abuso se sanciona. Las partidas no se rehacen, salvo que ambos participantes acuerden y el árbitro lo apruebe.'],
            ['Puntualidad', 'Cada participante debe estar listo 10 minutos antes de la hora fijada. Quien no se presenta a la sala de la partida dentro de los 5 minutos posteriores a la hora fijada pierde la partida.'],
            ['Conducta y sanciones', 'El trato entre participantes y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas. Las sanciones son escalonadas: advertencia, pérdida de la partida y descalificación. La organización evalúa la gravedad de cada caso.'],
            ['Información oficial y reclamos', 'Los resultados y los avisos se publican en los canales oficiales de la liga. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la partida; pasado ese plazo, el resultado queda firme.'],
            ['Conformidad', 'Anotarse en la liga implica aceptar este reglamento.'],
        ];

        return [
            [
                'slug' => 'copa-shooter-tactico-5v5',
                'nombre' => 'Copa de shooter táctico 5 contra 5 (ficticia)',
                'disciplina' => 'Shooter táctico',
                'descripcion' => 'Torneo ficticio por equipos de un videojuego de disparos tácticos. Series al mejor de 3 mapas.',
                'fecha_inicio' => '2027-03-01',
                'versiones' => [
                    [
                        'version' => 1,
                        'vigente' => true,
                        'publicado_en' => '2026-11-01 00:00:00+00',
                        'articulos' => [
                            ['Objeto', 'Este reglamento ficticio rige la Copa de shooter táctico 5 contra 5. Cada serie enfrenta a 2 equipos de 5 jugadores en mapas elegidos por la organización.'],
                            ['Lista del equipo', 'Cada equipo puede anotar hasta 8 personas en su lista, entre titulares y suplentes. Una vez iniciada la copa no se pueden agregar personas a la lista.'],
                            ['Mínimo para jugar', 'Un equipo necesita al menos 4 jugadores conectados para comenzar una serie. Si pasados 10 minutos de la hora fijada no cumple ese mínimo, pierde la serie por 2 a 0.'],
                            ['Formato', 'Cada serie se juega al mejor de 3 mapas. Un mapa termina cuando un equipo gana 13 rondas.'],
                            ['Pausas tácticas', 'Cada equipo puede pedir hasta 2 pausas tácticas por mapa. Cada pausa dura 60 segundos.'],
                            ['Puntos', 'La serie ganada vale 3 puntos y la serie perdida vale 0 puntos. No hay empates.'],
                            ['Conducta', 'La primera falta de conducta en el chat o en la voz recibe una advertencia. La segunda expulsa al jugador del mapa en curso y lo suspende en la serie siguiente.'],
                            ['Desempate', 'Si 2 equipos empatan en puntos, se compara primero el resultado entre ellos y después la diferencia de rondas.'],
                            ['Fallas técnicas', 'Si un jugador pierde la conexión, su equipo puede pausar el mapa hasta 5 minutos para que vuelva. Si hay una caída general del servicio, la organización puede suspender la serie y fijar una nueva fecha, que se avisa con 24 horas de anticipación.'],
                            ['Reclamos', 'Los reclamos se presentan por escrito al organizador dentro de las 24 horas posteriores a la serie.'],
                        ],
                    ],
                ],
            ],
            [
                'slug' => 'liga-futbol-virtual-1v1',
                'nombre' => 'Liga de fútbol virtual 1 contra 1 (ficticia)',
                'disciplina' => 'Fútbol virtual',
                'descripcion' => 'Liga ficticia individual de un videojuego de fútbol. Todos juegan contra todos.',
                'fecha_inicio' => '2027-04-12',
                'versiones' => [
                    [
                        'version' => 1,
                        'vigente' => false,
                        'publicado_en' => '2026-11-01 00:00:00+00',
                        'articulos' => $ligaComun('Cada partida se juega en 2 tiempos de 4 minutos.'),
                    ],
                    [
                        'version' => 2,
                        'vigente' => true,
                        'publicado_en' => '2026-12-01 00:00:00+00',
                        'articulos' => $ligaComun('Cada partida se juega en 2 tiempos de 6 minutos.'),
                    ],
                ],
            ],
            [
                'slug' => 'torneo-cartas-digital',
                'nombre' => 'Torneo de juego de cartas digital (ficticio)',
                'disciplina' => 'Juego de cartas digital',
                'descripcion' => 'Torneo ficticio individual de un juego de cartas coleccionables digital. Rondas por sistema suizo.',
                'fecha_inicio' => '2027-05-10',
                'versiones' => [
                    [
                        'version' => 1,
                        'vigente' => true,
                        'publicado_en' => '2026-11-01 00:00:00+00',
                        'articulos' => [
                            ['Información general', 'Este reglamento ficticio rige el Torneo de juego de cartas digital, un torneo individual de un juego de cartas coleccionables que se juega en línea, en la plataforma que indica la organización. Cada serie enfrenta a 2 jugadores.'],
                            ['Formato', 'Cada serie se juega al mejor de 3 partidas y la final, al mejor de 7 partidas. El torneo tiene 5 rondas por sistema suizo. La serie ganada vale 1 punto y la perdida vale 0 puntos. Si 2 jugadores igualan en puntos, se compara primero el resultado entre ellos. La organización puede ajustar el formato si el evento lo requiere.'],
                            ['Mazo y turnos', 'Cada jugador lleva un mazo de exactamente 30 cartas, con hasta 2 copias de la misma carta. Un mazo que no cumple estas condiciones no puede usarse en la serie. Cada turno dura 60 segundos: si el tiempo se agota, el turno termina de forma automática.'],
                            ['Cuentas', 'Cada jugador usa su cuenta personal, que es intransferible: está prohibido compartirla. El apodo puede cambiarse hasta 7 días antes del inicio del torneo.'],
                            ['Programas externos', 'Está prohibido usar cualquier programa externo que dé ventaja sobre el rival. Quien lo haga queda descalificado del torneo.'],
                            ['Desconexiones, pausas y reinicios', 'La conexión es responsabilidad de quien juega. Si un jugador pierde la conexión, tiene 2 minutos para volver a la partida; si no vuelve en ese plazo, pierde la partida en curso. Las pausas solo se piden al árbitro por un motivo justificado y duran hasta 4 minutos; abusar de ellas se sanciona. Las partidas no se rehacen, salvo que ambos jugadores acuerden y el árbitro lo apruebe.'],
                            ['Puntualidad', 'Cada jugador debe estar listo 10 minutos antes de la hora fijada. La organización dispone de 15 minutos para crear la sala de cada ronda.'],
                            ['Conducta y sanciones', 'El trato entre jugadores y con la organización debe ser respetuoso: está prohibido amenazar o agredir a otras personas. Las sanciones son escalonadas: advertencia, pérdida de la partida y descalificación. La organización evalúa la gravedad de cada caso.'],
                            ['Información oficial, reclamos y conformidad', 'Los resultados y los avisos se publican en los canales oficiales del torneo. Los reclamos se presentan por escrito a la organización dentro de las 24 horas posteriores a la serie. Anotarse en el torneo implica aceptar este reglamento.'],
                        ],
                    ],
                ],
            ],
        ];
    }
};
