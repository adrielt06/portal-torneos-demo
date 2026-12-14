<?php

namespace App\Amistades;

use Illuminate\Support\Facades\DB;

/**
 * Listas de la página /amigos. Solo datos propios y, de las otras personas, únicamente el apodo
 * (nunca correo, código, número de usuario ni fechas). El número que sale es el de la fila de amistad
 * o de bloqueo, que es de la persona de la sesión.
 */
final class ListasAmigos
{
    private const MAXIMO = 200;

    /**
     * @return array{amigos: list<array{id: int, apodo: string}>, recibidas: list<array{id: int, apodo: string}>, enviadas: list<array{id: int, apodo: string}>, bloqueados: list<array{id: int, apodo: string}>}
     */
    public static function para(int $yo): array
    {
        $limite = self::MAXIMO;

        $amigos = self::lista(
            "SELECT a.id, u.apodo, u.id AS otra_id FROM amistades a JOIN users u ON u.id = CASE WHEN a.solicitante_id = ? THEN a.destinatario_id ELSE a.solicitante_id END
             WHERE a.estado = 'aceptada' AND (a.solicitante_id = ? OR a.destinatario_id = ?) ORDER BY lower(u.apodo), a.id LIMIT {$limite}",
            [$yo, $yo, $yo]
        );
        $recibidas = self::lista(
            "SELECT a.id, u.apodo, u.id AS otra_id FROM amistades a JOIN users u ON u.id = a.solicitante_id
             WHERE a.estado = 'pendiente' AND a.destinatario_id = ? ORDER BY a.creada_en DESC, a.id DESC LIMIT {$limite}",
            [$yo]
        );

        $equipos = self::equiposCompartidos($yo, array_merge(array_column($amigos, 'otra_id'), array_column($recibidas, 'otra_id')));
        $conEquipos = static fn (array $filas): array => array_map(
            static fn (array $f): array => [
                'id' => $f['id'],
                'apodo' => $f['apodo'],
                'equipos_compartidos' => $equipos[$f['otra_id']] ?? [],
            ],
            $filas
        );

        return [
            'amigos' => $conEquipos($amigos),
            'recibidas' => $conEquipos($recibidas),
            'enviadas' => self::sinOtra(self::lista(
                "SELECT a.id, u.apodo FROM amistades a JOIN users u ON u.id = a.destinatario_id
                 WHERE a.estado = 'pendiente' AND a.solicitante_id = ? ORDER BY a.creada_en DESC, a.id DESC LIMIT {$limite}",
                [$yo]
            )),
            'bloqueados' => self::sinOtra(self::lista(
                "SELECT b.id, u.apodo FROM bloqueos b JOIN users u ON u.id = b.bloqueado_id
                 WHERE b.bloqueador_id = ? ORDER BY lower(u.apodo), b.id LIMIT {$limite}",
                [$yo]
            )),
        ];
    }

    /**
     * Una sola consulta para toda la página: nombres de torneos (no cancelados y que todavía no empezaron)
     * donde yo y cada otra cuenta somos integrantes de la misma inscripción activa. Clave: número de la otra cuenta
     * (solo de uso interno, no sale en la vista).
     *
     * @param  list<int>  $otras
     * @return array<int, list<string>>
     */
    private static function equiposCompartidos(int $yo, array $otras): array
    {
        $otras = array_values(array_unique($otras));
        if ($otras === []) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($otras), '?'));
        $filas = DB::select(
            "SELECT m2.cuenta_id AS otra_id, t.nombre, t.fecha_inicio
             FROM integrantes m1
             JOIN integrantes m2 ON m2.inscripcion_id = m1.inscripcion_id AND m2.cuenta_id <> m1.cuenta_id
             JOIN inscripciones i ON i.id = m1.inscripcion_id AND i.estado = 'activa'
             JOIN torneos t ON t.id = i.torneo_id AND t.estado <> 'cancelado'
             WHERE m1.cuenta_id = ? AND m2.cuenta_id IN ({$marcas})
             ORDER BY t.fecha_inicio, t.id",
            array_merge([$yo], $otras)
        );

        $mapa = [];
        foreach ($filas as $fila) {
            if (Ayudas::comenzado(substr((string) $fila->fecha_inicio, 0, 10))) {
                continue;
            }
            $mapa[(int) $fila->otra_id][] = (string) $fila->nombre;
        }

        return $mapa;
    }

    /**
     * @param  list<array{id: int, apodo: string, otra_id: int}>  $filas
     * @return list<array{id: int, apodo: string}>
     */
    private static function sinOtra(array $filas): array
    {
        return array_map(static fn (array $f): array => ['id' => $f['id'], 'apodo' => $f['apodo']], $filas);
    }

    /**
     * @param  list<mixed>  $parametros
     * @return list<array{id: int, apodo: string, otra_id: int}>
     */
    private static function lista(string $sql, array $parametros): array
    {
        return array_map(
            fn ($fila) => ['id' => (int) $fila->id, 'apodo' => (string) $fila->apodo, 'otra_id' => (int) ($fila->otra_id ?? 0)],
            DB::select($sql, $parametros)
        );
    }
}
