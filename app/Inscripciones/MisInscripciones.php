<?php

namespace App\Inscripciones;

use App\Amistades\Ayudas;
use Illuminate\Support\Facades\DB;

/**
 * Lista de GET /mis-inscripciones: solo las inscripciones propias (capitán o integrante), la más reciente
 * primero. De otras personas solo los apodos del propio equipo (y solo mientras la inscripción está activa).
 *
 * Cada elemento: inscripcion_id, torneo_nombre, torneo_slug, equipo (nombre, o null = "Individual"),
 * mi_rol (capitan, titular o suplente), estado (activa, baja o descalificada), integrantes (lista de apodo y rol; vacía
 * si está dada de baja), puede_dar_de_baja y puede_salir (informativos: lo decisivo se revalida en el POST),
 * torneo_cancelado (bool), motivo_cancelacion y motivo_descalificacion (texto o null) y aviso_reglamento
 * (null o ['version', 'url']).
 */
final class MisInscripciones
{
    private const MAXIMO = 200;

    /**
     * @return list<array<string, mixed>>
     */
    public static function para(int $yo): array
    {
        $limite = self::MAXIMO;

        $filas = DB::select(
            "SELECT i.id, i.estado, i.nombre_equipo, i.descalificada_motivo, t.slug, t.nombre, t.titulares_por_equipo, t.fecha_inicio,
                t.estado AS torneo_estado, t.cancelado_motivo,
                CASE WHEN i.capitan_id = ? THEN 'capitan' ELSE (SELECT g.rol FROM integrantes g WHERE g.inscripcion_id = i.id AND g.cuenta_id = ?) END AS mi_rol
             FROM inscripciones i JOIN torneos t ON t.id = i.torneo_id
             WHERE i.capitan_id = ? OR EXISTS (SELECT 1 FROM integrantes g2 WHERE g2.inscripcion_id = i.id AND g2.cuenta_id = ?)
             ORDER BY i.creada_en DESC, i.id DESC LIMIT {$limite}",
            [$yo, $yo, $yo, $yo]
        );

        // Integrantes: de las activas y de las descalificadas (conservan sus filas).
        $activas = [];
        $soloActivas = [];
        foreach ($filas as $fila) {
            if ($fila->estado === 'activa' || $fila->estado === 'descalificada') {
                $activas[] = (int) $fila->id;
            }
            if ($fila->estado === 'activa') {
                $soloActivas[] = (int) $fila->id;
            }
        }
        // RN-PA-12: aviso del reglamento actualizado (solo activas de torneos no cancelados).
        $avisos = Participacion::avisosPorInscripcion($yo, $soloActivas);

        $porInscripcion = [];
        if ($activas !== []) {
            $marcas = implode(',', array_fill(0, count($activas), '?'));
            $integrantes = DB::select(
                "SELECT g.inscripcion_id, g.rol, u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id
                 WHERE g.inscripcion_id IN ({$marcas})
                 ORDER BY CASE g.rol WHEN 'capitan' THEN 0 WHEN 'titular' THEN 1 ELSE 2 END, g.id",
                $activas
            );
            foreach ($integrantes as $integrante) {
                $porInscripcion[(int) $integrante->inscripcion_id][] = ['apodo' => (string) $integrante->apodo, 'rol' => (string) $integrante->rol];
            }
        }

        return array_map(function ($fila) use ($porInscripcion, $avisos) {
            $cancelado = $fila->torneo_estado === 'cancelado';
            // Sin bajas ni salidas con el torneo cancelado.
            $activa = $fila->estado === 'activa' && ! $cancelado;
            $comenzado = Ayudas::comenzado((string) $fila->fecha_inicio);

            return [
                'inscripcion_id' => (int) $fila->id,
                'torneo_nombre' => (string) $fila->nombre,
                'torneo_slug' => (string) $fila->slug,
                'equipo' => $fila->nombre_equipo,
                'mi_rol' => $fila->mi_rol,
                'estado' => (string) $fila->estado,
                'integrantes' => $porInscripcion[(int) $fila->id] ?? [],
                'puede_dar_de_baja' => $activa && $fila->mi_rol === 'capitan' && ! $comenzado,
                'puede_salir' => $activa && $fila->mi_rol !== 'capitan' && ! $comenzado,
                // Panel del administrador: quien lista acá participa (o fue capitán), así que puede ver los motivos.
                'torneo_cancelado' => $cancelado,
                'motivo_cancelacion' => $cancelado ? $fila->cancelado_motivo : null,
                'motivo_descalificacion' => $fila->estado === 'descalificada' ? $fila->descalificada_motivo : null,
                'aviso_reglamento' => $avisos[(int) $fila->id] ?? null,
            ];
        }, $filas);
    }
}
