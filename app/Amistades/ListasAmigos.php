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

        return [
            'amigos' => self::lista(
                "SELECT a.id, u.apodo FROM amistades a JOIN users u ON u.id = CASE WHEN a.solicitante_id = ? THEN a.destinatario_id ELSE a.solicitante_id END
                 WHERE a.estado = 'aceptada' AND (a.solicitante_id = ? OR a.destinatario_id = ?) ORDER BY lower(u.apodo), a.id LIMIT {$limite}",
                [$yo, $yo, $yo]
            ),
            'recibidas' => self::lista(
                "SELECT a.id, u.apodo FROM amistades a JOIN users u ON u.id = a.solicitante_id
                 WHERE a.estado = 'pendiente' AND a.destinatario_id = ? ORDER BY a.creada_en DESC, a.id DESC LIMIT {$limite}",
                [$yo]
            ),
            'enviadas' => self::lista(
                "SELECT a.id, u.apodo FROM amistades a JOIN users u ON u.id = a.destinatario_id
                 WHERE a.estado = 'pendiente' AND a.solicitante_id = ? ORDER BY a.creada_en DESC, a.id DESC LIMIT {$limite}",
                [$yo]
            ),
            'bloqueados' => self::lista(
                "SELECT b.id, u.apodo FROM bloqueos b JOIN users u ON u.id = b.bloqueado_id
                 WHERE b.bloqueador_id = ? ORDER BY lower(u.apodo), b.id LIMIT {$limite}",
                [$yo]
            ),
        ];
    }

    /**
     * @param  list<mixed>  $parametros
     * @return list<array{id: int, apodo: string}>
     */
    private static function lista(string $sql, array $parametros): array
    {
        return array_map(
            fn ($fila) => ['id' => (int) $fila->id, 'apodo' => (string) $fila->apodo],
            DB::select($sql, $parametros)
        );
    }
}
