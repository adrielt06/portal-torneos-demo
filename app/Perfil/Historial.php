<?php

namespace App\Perfil;

use App\Amistades\Ayudas;
use App\Models\Inscripcion;
use App\Models\Integrante;
use App\Models\Torneo;

/**
 * Historial de torneos de GET /perfil (contrato perfil-e-historial.md, 5): solo las inscripciones
 * propias (capitán o integrante). De otras personas, solo el apodo y el rol de los compañeros.
 */
final class Historial
{
    private const MAXIMO = 50;

    /**
     * @return list<array<string, mixed>>
     */
    public static function para(int $yo): array
    {
        return Inscripcion::deLaCuenta($yo)
            ->enOrdenDeHistorial()
            ->with(['torneo', 'integrantes.cuenta:id,apodo'])
            ->limit(self::MAXIMO)
            ->get()
            ->map(function (Inscripcion $inscripcion) use ($yo) {
                $torneo = $inscripcion->torneo;
                $baja = $inscripcion->estado === Inscripcion::ESTADO_BAJA;
                $descalificada = $inscripcion->estado === Inscripcion::ESTADO_DESCALIFICADA;
                $cancelado = $torneo->estado === Torneo::ESTADO_CANCELADO;
                $integrantes = $inscripcion->integrantes;

                return [
                    'inscripcion_id' => (int) $inscripcion->getKey(),
                    'torneo_nombre' => $torneo->nombre,
                    'torneo_slug' => $torneo->slug,
                    'disciplina' => $torneo->disciplina,
                    'fecha_inicio' => $torneo->fecha_inicio->format('d/m/Y'),
                    'equipo' => $inscripcion->nombre_equipo,
                    'mi_rol' => (int) $inscripcion->capitan_id === $yo
                        ? Integrante::ROL_CAPITAN
                        : $integrantes->first(fn (Integrante $i) => (int) $i->cuenta_id === $yo)?->rol,
                    'companeros' => $baja ? [] : $integrantes
                        ->reject(fn (Integrante $i) => (int) $i->cuenta_id === $yo)
                        // Capitán, titulares y suplente; a igual rol, por orden de alta.
                        ->sortBy(fn (Integrante $i) => [array_search($i->rol, Integrante::ROLES, true), $i->getKey()])
                        ->map(fn (Integrante $i) => ['apodo' => $i->cuenta->apodo, 'rol' => $i->rol])
                        ->values()
                        ->all(),
                    // Panel del administrador: quien tiene esta fila participa (o fue capitán), así que ve los motivos.
                    'torneo_cancelado' => $cancelado,
                    'motivo_cancelacion' => $cancelado ? $torneo->cancelado_motivo : null,
                    'motivo_descalificacion' => $descalificada ? $inscripcion->descalificada_motivo : null,
                    'situacion' => match (true) {
                        $baja => 'baja',
                        $descalificada => 'descalificada',
                        Ayudas::comenzado($torneo->fecha_inicio->format('Y-m-d')) => 'comenzado',
                        default => 'por_jugarse',
                    },
                ];
            })
            ->values()
            ->all();
    }
}
