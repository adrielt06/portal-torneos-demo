<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carga las 12 respuestas guardadas generadas por Gemma 4 y aceptadas sin cambios por la persona
 * responsable el 15 de diciembre de 2026 (contrato asistente-proteccion, 4.2). Los textos se copian tal
 * como los mostró el sitio: no se reescriben. Todo es ficticio.
 *
 * Solo inserta (la tabla no admite UPDATE ni DELETE). Busca el reglamento por slug del torneo y número
 * de versión. Rechaza la carga, sin insertar nada, si un texto supera los límites, si un artículo citado
 * no existe en ese reglamento, si la lista no es de 1 a 3 sin repetir, o si falta el torneo o la versión.
 * Idempotente por (reglamento_id, orden): una fila que ya existe se deja intacta y se cargan las demás.
 */
return new class extends Migration
{
    private const MODELO = '@cf/google/gemma-4-26b-a4b-it';

    // Fin de la tanda de generación (solo se registró la hora de la última).
    private const GENERADA_EN = '2026-12-16 00:09:50+00';

    public function up(): void
    {
        $especificaciones = $this->especificaciones();

        // Se resuelve y valida todo antes de insertar.
        $resueltas = [];
        foreach ($especificaciones as $slug => $spec) {
            $reglamentoId = DB::table('reglamentos')
                ->join('torneos', 'torneos.id', '=', 'reglamentos.torneo_id')
                ->where('torneos.slug', $slug)
                ->where('reglamentos.version', $spec['version'])
                ->value('reglamentos.id');

            if ($reglamentoId === null) {
                throw new RuntimeException("No existe el reglamento v{$spec['version']} del torneo {$slug}.");
            }

            $this->validar($slug, $reglamentoId, $spec['respuestas']);
            $resueltas[$slug] = $reglamentoId;
        }

        DB::transaction(function () use ($especificaciones, $resueltas) {
            foreach ($especificaciones as $slug => $spec) {
                $reglamentoId = $resueltas[$slug];

                foreach ($spec['respuestas'] as $i => [$pregunta, $respuesta, $articulos]) {
                    // Idempotencia por (reglamento_id, orden): la fila que ya existe no se toca.
                    $yaExiste = DB::table('respuestas_guardadas')
                        ->where('reglamento_id', $reglamentoId)
                        ->where('orden', $i + 1)
                        ->exists();
                    if ($yaExiste) {
                        continue;
                    }

                    DB::table('respuestas_guardadas')->insert([
                        'reglamento_id' => $reglamentoId,
                        'orden' => $i + 1,
                        'pregunta' => $pregunta,
                        'respuesta' => $respuesta,
                        'articulos' => json_encode($articulos),
                        'modelo' => self::MODELO,
                        'generada_en' => self::GENERADA_EN,
                    ]);
                }
            }
        });
    }

    /**
     * Sin acción: la tabla no admite DELETE y una carga nunca borra datos.
     */
    public function down(): void
    {
        //
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: array<int, int>}>  $respuestas
     */
    private function validar(string $slug, int $reglamentoId, array $respuestas): void
    {
        if (count($respuestas) < 1 || count($respuestas) > 3) {
            throw new RuntimeException("El torneo {$slug} debe tener de 1 a 3 respuestas guardadas.");
        }

        foreach ($respuestas as $i => [$pregunta, $respuesta, $articulos]) {
            $n = $i + 1;
            $largoPregunta = mb_strlen(trim($pregunta));
            if ($largoPregunta < 3 || $largoPregunta > 150) {
                throw new RuntimeException("La pregunta {$n} de {$slug} debe tener de 3 a 150 caracteres.");
            }
            if (trim($respuesta) === '' || mb_strlen($respuesta) > 400) {
                throw new RuntimeException("La respuesta {$n} de {$slug} debe tener hasta 400 caracteres.");
            }
            if (count($articulos) < 1 || count($articulos) > 3 || count(array_unique($articulos)) !== count($articulos)) {
                throw new RuntimeException("Los artículos de la respuesta {$n} de {$slug} deben ser de 1 a 3 sin repetir.");
            }
            $existentes = DB::table('articulos')
                ->where('reglamento_id', $reglamentoId)
                ->whereIn('numero', $articulos)
                ->count();
            if ($existentes !== count($articulos)) {
                throw new RuntimeException("La respuesta {$n} de {$slug} cita un artículo que no existe en ese reglamento.");
            }
        }
    }

    /**
     * @return array<string, array{version: int, respuestas: array<int, array{0: string, 1: string, 2: array<int, int>}>}>
     */
    private function especificaciones(): array
    {
        return [
            'copa-shooter-tactico-5v5' => [
                'version' => 2,
                'respuestas' => [
                    [
                        '¿Qué premios reciben los equipos que terminan en los primeros puestos?',
                        'El equipo campeón recibe 1 medalla digital de oro y 100 puntos de ranking ficticios; el subcampeón, 1 medalla de plata y 60 puntos; el tercer puesto, una medalla de bronce y 30 puntos. Los premios se otorgan a los titulares y suplentes que jugaron al menos 1 mapa.',
                        [14],
                    ],
                    [
                        '¿Qué pasa si un mapa llega a 12 rondas para cada equipo?',
                        'Si un mapa llega a 12 rondas para cada equipo, no rige el tope de 13 rondas. Se juegan rondas adicionales y el mapa lo gana el primer equipo que logre una diferencia de 2 rondas. Los equipos intercambian de bando cada 2 rondas adicionales.',
                        [5],
                    ],
                    [
                        '¿Cómo se informa el resultado al terminar una serie?',
                        'Al terminar cada serie, los 2 capitanes deben enviar al canal oficial, dentro de los 15 minutos, una captura de pantalla de la tabla final de cada mapa.',
                        [11],
                    ],
                ],
            ],
            'liga-futbol-virtual-1v1' => [
                'version' => 3,
                'respuestas' => [
                    [
                        '¿Puedo jugar una partida antes de la hora fijada?',
                        'Sí, ambos participantes pueden acordar jugar una partida antes de la hora fijada siempre que sea dentro de la misma fecha y se avise por escrito al árbitro.',
                        [6],
                    ],
                    [
                        '¿Qué sanciones hay por mala conducta?',
                        'Las sanciones por conductas como amenazas o agresiones son escalonadas: advertencia, pérdida de la partida y descalificación. La organización evalúa la gravedad de cada caso. Además, si no se corrigen los apodos ofensivos o inapropiados dentro de las 24 horas, el participante no puede jugar.',
                        [12],
                    ],
                    [
                        '¿Qué pasa si alguien usa un programa externo para tener ventaja?',
                        'Está prohibido usar cualquier programa externo que dé ventaja sobre el rival. Quien lo haga queda descalificado de la liga.',
                        [11],
                    ],
                ],
            ],
            'torneo-cartas-digital' => [
                'version' => 2,
                'respuestas' => [
                    [
                        '¿Quién empieza cada partida de una serie?',
                        'En la primera partida de una serie, el jugador que comienza se decide por sorteo en la sala. En las partidas siguientes, quien perdió la partida anterior elige quién empieza.',
                        [3],
                    ],
                    [
                        '¿Qué pasa si no llego a tiempo a la sala?',
                        'Quien no está en la sala a los 10 minutos de haber sido creada pierde la serie por 2 a 0 y su rival suma 1 punto. Si ninguno de los dos se presenta, ambos pierden la serie y suman 0 puntos.',
                        [9],
                    ],
                    [
                        '¿Qué pasa si abandono una partida o una serie?',
                        'Si abandonas una partida en curso, la pierdes y recibes una advertencia. Si abandonas la serie, pierdes la serie por 2 a 0.',
                        [14],
                    ],
                ],
            ],
            'duelo-dupla-2v2' => [
                'version' => 2,
                'respuestas' => [
                    [
                        '¿Cuánto dura cada ronda y qué pasa si se acaba el tiempo?',
                        'Cada ronda dura como máximo 3 minutos. Si se agota el tiempo de una ronda, la gana la dupla con más vida restante.',
                        [4],
                    ],
                    [
                        '¿Cómo se eligen los escenarios de cada combate?',
                        'Antes de cada serie, la organización publica 5 escenarios donde las duplas descartan 1 por vez, alternando y empezando por la dupla que fija el sorteo, hasta que queda 1 para el primer combate. En los combates siguientes, la dupla que ganó el combate anterior elige el escenario entre los que todavía no se usaron en la serie.',
                        [5],
                    ],
                    [
                        '¿Puedo tener un suplente en mi dupla?',
                        'No, no hay suplentes y la lista de integrantes no puede modificarse después de anotarse.',
                        [2],
                    ],
                ],
            ],
        ];
    }
};
