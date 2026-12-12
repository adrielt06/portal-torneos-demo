<?php

namespace App\Inscripciones;

use Illuminate\Support\Facades\DB;

/**
 * Quién participa en un torneo y qué ve (contrato panel-administrador.md, RN-PA-06, RN-PA-07 y RN-PA-12).
 * Solo consultas de lectura, salvo registrarLectura (una fila de dos datos, sin fecha ni IP).
 */
final class Participacion
{
    /**
     * ¿Tiene o tuvo una inscripción en el torneo? Capitán de cualquier inscripción (también en baja) o
     * integrante de una activa o descalificada (las bajas no conservan integrantes). Es quien puede ver
     * el motivo de la cancelación.
     */
    public static function tuvoInscripcion(int $usuario, int $torneoId): bool
    {
        return DB::table('inscripciones')->where('torneo_id', $torneoId)->where('capitan_id', $usuario)->exists()
            || DB::table('integrantes')->where('torneo_id', $torneoId)->where('cuenta_id', $usuario)->exists();
    }

    /**
     * Aviso "El reglamento se actualizó a la versión M" para una inscripción `activa` de un torneo no cancelado
     * cuyo reglamento aceptado es anterior al vigente y que la persona todavía no abrió.
     *
     * @param  list<int>  $inscripciones  números de inscripción propios
     * @return array<int, array{version: int, url: string}> por número de inscripción
     */
    public static function avisosPorInscripcion(int $usuario, array $inscripciones): array
    {
        if ($inscripciones === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($inscripciones), '?'));
        $filas = DB::select(
            "SELECT i.id, t.slug, v.version
             FROM inscripciones i
             JOIN torneos t ON t.id = i.torneo_id AND t.estado <> 'cancelado'
             JOIN reglamentos a ON a.id = i.reglamento_id
             JOIN reglamentos v ON v.torneo_id = i.torneo_id AND v.vigente
             WHERE i.id IN ({$marcas}) AND i.estado = 'activa' AND a.version < v.version
               AND NOT EXISTS (SELECT 1 FROM reglamento_lecturas l WHERE l.usuario_id = ? AND l.reglamento_id = v.id)",
            [...$inscripciones, $usuario]
        );

        $avisos = [];
        foreach ($filas as $fila) {
            $avisos[(int) $fila->id] = [
                'version' => (int) $fila->version,
                'url' => '/torneos/'.$fila->slug.'/reglamento/'.(int) $fila->version,
            ];
        }

        return $avisos;
    }

    /**
     * Aviso del reglamento actualizado para la persona en un torneo (su inscripción activa, si la tiene).
     *
     * @return array{version: int, url: string}|null
     */
    public static function avisoEnTorneo(int $usuario, int $torneoId): ?array
    {
        $propia = DB::selectOne(
            "SELECT i.id FROM integrantes g JOIN inscripciones i ON i.id = g.inscripcion_id
             WHERE g.torneo_id = ? AND g.cuenta_id = ? AND i.estado = 'activa'",
            [$torneoId, $usuario]
        );

        return $propia === null ? null : (self::avisosPorInscripcion($usuario, [(int) $propia->id])[(int) $propia->id] ?? null);
    }

    /**
     * Al abrir la página del reglamento VIGENTE: si la persona participa en una inscripción activa del torneo,
     * se inserta (usuario, versión vigente) sin hacer nada si ya existe. Una versión vieja no cuenta.
     */
    public static function registrarLectura(int $usuario, int $torneoId, int $reglamentoId, bool $vigente): void
    {
        if (! $vigente) {
            return;
        }

        $participa = DB::selectOne(
            "SELECT 1 AS x FROM integrantes g JOIN inscripciones i ON i.id = g.inscripcion_id
             WHERE g.torneo_id = ? AND g.cuenta_id = ? AND i.estado = 'activa'",
            [$torneoId, $usuario]
        );
        if ($participa === null) {
            return;
        }

        DB::table('reglamento_lecturas')->insertOrIgnore([['usuario_id' => $usuario, 'reglamento_id' => $reglamentoId]]);
    }
}
