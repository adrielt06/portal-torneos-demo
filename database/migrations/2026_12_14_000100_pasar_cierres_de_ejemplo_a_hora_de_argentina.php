<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pasa los cierres de inscripción de los torneos de ejemplo de las 00:00 UTC a las 00:00 de Argentina (UTC-3).
 *
 * Cambia una fila solo si el slug existe y el cierre sigue con el valor anterior: un cierre que el
 * administrador haya modificado no se toca. Correrla otra vez no hace nada más.
 */
return new class extends Migration
{
    private const CIERRES = [
        'copa-shooter-tactico-5v5' => ['viejo' => '2027-02-28 00:00:00+00', 'nuevo' => '2027-02-28 00:00:00-03'],
        'liga-futbol-virtual-1v1' => ['viejo' => '2027-04-11 00:00:00+00', 'nuevo' => '2027-04-11 00:00:00-03'],
        'torneo-cartas-digital' => ['viejo' => '2027-05-09 00:00:00+00', 'nuevo' => '2027-05-09 00:00:00-03'],
        'duelo-dupla-2v2' => ['viejo' => '2027-06-05 00:00:00+00', 'nuevo' => '2027-06-05 00:00:00-03'],
    ];

    public function up(): void
    {
        $this->cambiar('viejo', 'nuevo');
    }

    /**
     * Revierte el cambio con la misma condición. Solo tiene efecto en local.
     */
    public function down(): void
    {
        $this->cambiar('nuevo', 'viejo');
    }

    private function cambiar(string $desde, string $hacia): void
    {
        DB::transaction(function () use ($desde, $hacia) {
            foreach (self::CIERRES as $slug => $valores) {
                DB::table('torneos')
                    ->where('slug', $slug)
                    ->whereRaw('cierre_inscripcion = ?::timestamptz', [$valores[$desde]])
                    ->update(['cierre_inscripcion' => $valores[$hacia]]);
            }
        });
    }
};
