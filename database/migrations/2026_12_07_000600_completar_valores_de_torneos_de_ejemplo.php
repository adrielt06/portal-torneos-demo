<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Valores de inscripción de los 3 torneos de ejemplo existentes (contrato amistades-e-inscripcion, sección 11).
 *
 * La carga original (2026_12_02_000200) nunca actualiza, por eso los torneos que ya existen en la base
 * necesitan esta migración nueva. Solo completa una columna cuando está en su valor por defecto
 * (titulares_por_equipo = 1, permite_suplente = false) o nula (cupo_equipos, cierre_inscripcion):
 * lo que ya tenga otro valor no se toca. Correrla otra vez no cambia nada. No toca reglamentos ni artículos
 * ni ninguna otra columna. Si un torneo no existe, no hace nada con él.
 */
return new class extends Migration
{
    /**
     * @var array<string, array{titulares: int, suplente: bool, cupo: ?int, cierre: string}>
     */
    private const VALORES = [
        'copa-shooter-tactico-5v5' => ['titulares' => 5, 'suplente' => true, 'cupo' => 8, 'cierre' => '2027-02-28 00:00:00+00'],
        'liga-futbol-virtual-1v1' => ['titulares' => 1, 'suplente' => false, 'cupo' => 16, 'cierre' => '2027-04-11 00:00:00+00'],
        'torneo-cartas-digital' => ['titulares' => 1, 'suplente' => false, 'cupo' => null, 'cierre' => '2027-05-09 00:00:00+00'],
        // El torneo de dúos lo inserta la migración siguiente con estos mismos valores; aquí solo
        // se completaría si ya existiera con los valores por defecto (si no existe, no hace nada).
        'duelo-dupla-2v2' => ['titulares' => 2, 'suplente' => false, 'cupo' => 1, 'cierre' => '2027-06-05 00:00:00+00'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::VALORES as $slug => $v) {
                // Un solo UPDATE por torneo: las restricciones (suplente solo con más de 1 titular)
                // se comprueban con la fila ya completa.
                DB::update(
                    'UPDATE torneos SET '
                    .'titulares_por_equipo = CASE WHEN titulares_por_equipo = 1 THEN ?::smallint ELSE titulares_por_equipo END, '
                    .'permite_suplente = CASE WHEN permite_suplente = false THEN ?::boolean ELSE permite_suplente END, '
                    .'cupo_equipos = COALESCE(cupo_equipos, ?::smallint), '
                    .'cierre_inscripcion = COALESCE(cierre_inscripcion, ?::timestamptz) '
                    .'WHERE slug = ?',
                    [$v['titulares'], $v['suplente'] ? 'true' : 'false', $v['cupo'], $v['cierre'], $slug]
                );
            }
        });
    }

    /**
     * Sin acción: no se deshacen los datos de ejemplo. En local, las columnas se eliminan con la
     * migración que las crea.
     */
    public function down(): void
    {
        //
    }
};
