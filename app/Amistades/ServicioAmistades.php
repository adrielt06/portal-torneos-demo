<?php

namespace App\Amistades;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de amistades y bloqueos (contrato amistades-e-inscripcion.md, 4.1, 4.3 y 6.2).
 * Toda operación con varias filas va en una transacción que bloquea las dos filas de users en orden
 * de número ascendente. Las demás son una sola sentencia condicionada por estado y por participante.
 * Lo ajeno (otra persona, o una solicitud rechazada vista por quien la envió) responde 404.
 */
final class ServicioAmistades
{
    public const TOPE_AMIGOS = 50;

    public const TOPE_PENDIENTES = 20;

    public const TOPE_BLOQUEOS = 100;

    /** Solicitudes pendientes que una persona puede tener recibidas. */
    public const TOPE_RECIBIDAS = 50;

    /** Espera, en segundos, para que quien envió pueda reintentar tras un rechazo. */
    public const ESPERA_REINTENTO = 3600;

    /**
     * Envía una solicitud (los mismos pasos por apodo o por código).
     *
     * @return 'ok'|'repetida'|'reintento'|'destino_no_acepta'
     */
    public function enviar(int $yo, int $otro): string
    {
        return Transaccion::ejecutar(function () use ($yo, $otro) {
            self::bloquearUsuarios($yo, $otro);

            if (DB::table('bloqueos')->where('bloqueador_id', $yo)->where('bloqueado_id', $otro)->exists()) {
                throw new ErrorDeRegla('bloqueaste_a_esa_persona', Mensajes::BLOQUEASTE);
            }

            // Me bloqueó: éxito aparente y no se crea nada (RN-AI-26). Solo se anota en el log interno.
            if (DB::table('bloqueos')->where('bloqueador_id', $otro)->where('bloqueado_id', $yo)->exists()) {
                return 'destino_no_acepta';
            }

            $fila = self::filaDelPar($yo, $otro);

            if ($fila === null) {
                self::verificarTopesDeEnvio($yo, $otro);

                // Sin nombrar columnas: el índice único del par es de expresión.
                $insertadas = DB::affectingStatement(
                    "INSERT INTO amistades (solicitante_id, destinatario_id, estado, creada_en) VALUES (?, ?, 'pendiente', ?) ON CONFLICT DO NOTHING",
                    [$yo, $otro, Ayudas::ahoraSql()]
                );
                if ($insertadas === 1) {
                    return 'ok';
                }

                $fila = self::filaDelPar($yo, $otro);
                if ($fila === null) {
                    return 'repetida';
                }
            }

            return $this->resolverExistente($fila, $yo, $otro);
        });
    }

    /** @return 'aceptada'|'ya_aceptada' */
    public function aceptar(int $id, int $yo): string
    {
        return Transaccion::ejecutar(function () use ($id, $yo) {
            $fila = self::filaVisible($id, $yo) ?? abort(404);
            self::bloquearUsuarios((int) $fila->solicitante_id, (int) $fila->destinatario_id);
            $fila = self::filaVisible($id, $yo, true) ?? abort(404);

            if ((int) $fila->solicitante_id === $yo) {
                throw new ErrorDeRegla('sin_permiso', Mensajes::SIN_PERMISO, 403);
            }
            if ($fila->estado === 'aceptada') {
                return 'ya_aceptada';
            }
            if ($fila->estado !== 'pendiente') {
                throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::SOLICITUD_NO_PENDIENTE);
            }
            if (self::contarAmigos($yo) >= self::TOPE_AMIGOS) {
                throw new ErrorDeRegla('tope_amigos', Mensajes::TOPE_AMIGOS);
            }
            if (self::contarAmigos((int) $fila->solicitante_id) >= self::TOPE_AMIGOS) {
                throw new ErrorDeRegla('tope_amigos_otra_persona', Mensajes::TOPE_AMIGOS_OTRA_PERSONA);
            }

            $cambios = DB::affectingStatement(
                "UPDATE amistades SET estado = 'aceptada', respondida_en = ? WHERE id = ? AND destinatario_id = ? AND estado = 'pendiente'",
                [Ayudas::ahoraSql(), $id, $yo]
            );
            if ($cambios !== 1) {
                throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::SOLICITUD_NO_PENDIENTE);
            }

            return 'aceptada';
        });
    }

    /** @return 'rechazada'|'ya_rechazada' */
    public function rechazar(int $id, int $yo): string
    {
        $cambios = DB::affectingStatement(
            "UPDATE amistades SET estado = 'rechazada', respondida_en = ? WHERE id = ? AND destinatario_id = ? AND estado = 'pendiente'",
            [Ayudas::ahoraSql(), $id, $yo]
        );
        if ($cambios === 1) {
            return 'rechazada';
        }

        $fila = self::filaVisible($id, $yo) ?? abort(404);
        if ((int) $fila->solicitante_id === $yo) {
            throw new ErrorDeRegla('sin_permiso', Mensajes::SIN_PERMISO, 403);
        }
        if ($fila->estado === 'rechazada') {
            return 'ya_rechazada';
        }

        throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::SOLICITUD_NO_PENDIENTE);
    }

    public function cancelar(int $id, int $yo): void
    {
        $cambios = DB::affectingStatement(
            "DELETE FROM amistades WHERE id = ? AND solicitante_id = ? AND estado = 'pendiente'",
            [$id, $yo]
        );
        if ($cambios === 1) {
            return;
        }

        $fila = self::filaVisible($id, $yo) ?? abort(404);
        if ((int) $fila->destinatario_id === $yo) {
            throw new ErrorDeRegla('sin_permiso', Mensajes::SIN_PERMISO, 403);
        }

        throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::SOLICITUD_NO_PENDIENTE);
    }

    public function eliminar(int $id, int $yo): void
    {
        $cambios = DB::affectingStatement(
            "DELETE FROM amistades WHERE id = ? AND estado = 'aceptada' AND (solicitante_id = ? OR destinatario_id = ?)",
            [$id, $yo, $yo]
        );
        if ($cambios === 1) {
            return;
        }

        self::filaVisible($id, $yo) ?? abort(404);

        throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::AMISTAD_NO_ACTIVA);
    }

    /**
     * Bloquear a quien me envió una solicitud pendiente (R-AI-12) o a un amigo (R-AI-13).
     */
    public function bloquear(int $id, int $yo, bool $desdeSolicitud): void
    {
        Transaccion::ejecutar(function () use ($id, $yo, $desdeSolicitud) {
            $fila = self::filaVisible($id, $yo) ?? abort(404);
            self::bloquearUsuarios((int) $fila->solicitante_id, (int) $fila->destinatario_id);
            // La persona ya se comprobó como participante antes de esperar el bloqueo. Si otro pedido borró la
            // fila mientras esperábamos (p. ej. el bloqueo de la otra persona), se bloquea igual: así dos
            // bloqueos mutuos simultáneos dejan las dos filas (criterio 94, 6.2).
            $actual = self::filaVisible($id, $yo, true);

            if ($desdeSolicitud && (int) $fila->solicitante_id === $yo) {
                throw new ErrorDeRegla('sin_permiso', Mensajes::SIN_PERMISO, 403);
            }
            if ($actual !== null) {
                if ($desdeSolicitud && $actual->estado !== 'pendiente') {
                    throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::SOLICITUD_NO_PENDIENTE);
                }
                if (! $desdeSolicitud && $actual->estado !== 'aceptada') {
                    throw new ErrorDeRegla('solicitud_no_pendiente', Mensajes::AMISTAD_NO_ACTIVA);
                }
            }

            $otro = (int) $fila->solicitante_id === $yo ? (int) $fila->destinatario_id : (int) $fila->solicitante_id;

            $yaBloqueado = DB::table('bloqueos')->where('bloqueador_id', $yo)->where('bloqueado_id', $otro)->exists();
            if (! $yaBloqueado) {
                if (DB::table('bloqueos')->where('bloqueador_id', $yo)->count() >= self::TOPE_BLOQUEOS) {
                    throw new ErrorDeRegla('tope_bloqueos', Mensajes::TOPE_BLOQUEOS);
                }

                DB::affectingStatement(
                    'INSERT INTO bloqueos (bloqueador_id, bloqueado_id, creado_en) VALUES (?, ?, ?) ON CONFLICT DO NOTHING',
                    [$yo, $otro, Ayudas::ahoraSql()]
                );
            }

            // Se borra la fila de amistad del par en cualquier estado y sentido. Las inscripciones no se tocan.
            DB::affectingStatement(
                'DELETE FROM amistades WHERE (solicitante_id = ? AND destinatario_id = ?) OR (solicitante_id = ? AND destinatario_id = ?)',
                [$yo, $otro, $otro, $yo]
            );
        });
    }

    public function desbloquear(int $id, int $yo): void
    {
        $cambios = DB::affectingStatement('DELETE FROM bloqueos WHERE id = ? AND bloqueador_id = ?', [$id, $yo]);
        if ($cambios !== 1) {
            abort(404);
        }
    }

    /**
     * Qué pasa cuando ya hay una fila entre las dos personas (RN-AI-05 a RN-AI-07).
     *
     * @return 'ok'|'repetida'|'reintento'
     */
    private function resolverExistente(object $fila, int $yo, int $otro): string
    {
        if ($fila->estado === 'aceptada') {
            throw new ErrorDeRegla('ya_son_amigos', Mensajes::YA_SON_AMIGOS);
        }

        if ($fila->estado === 'pendiente') {
            if ((int) $fila->solicitante_id === $yo) {
                return 'repetida';
            }

            throw new ErrorDeRegla('solicitud_recibida', Mensajes::SOLICITUD_RECIBIDA);
        }

        // Rechazada.
        if ((int) $fila->solicitante_id === $yo) {
            // Yo envié y la otra persona rechazó: el reintento vale desde 1 hora después (sin avisar nada antes).
            $respondida = Ayudas::marca($fila->respondida_en) ?? 0;
            if (Carbon::now()->getTimestamp() - $respondida < self::ESPERA_REINTENTO) {
                return 'repetida';
            }

            self::verificarTopesDeEnvio($yo, $otro);
            self::reabrir((int) $fila->id, $yo, $otro);

            return 'reintento';
        }

        // Yo había rechazado: puedo enviar en cualquier momento, con los roles invertidos.
        self::verificarTopesDeEnvio($yo, $otro);
        self::reabrir((int) $fila->id, $yo, $otro);

        return 'ok';
    }

    private static function reabrir(int $id, int $solicitante, int $destinatario): void
    {
        DB::affectingStatement(
            "UPDATE amistades SET solicitante_id = ?, destinatario_id = ?, estado = 'pendiente', respondida_en = NULL, creada_en = ? WHERE id = ? AND estado = 'rechazada'",
            [$solicitante, $destinatario, Ayudas::ahoraSql(), $id]
        );
    }

    private static function verificarTopesDeEnvio(int $yo, int $otro): void
    {
        if (self::contarAmigos($yo) >= self::TOPE_AMIGOS) {
            throw new ErrorDeRegla('tope_amigos', Mensajes::TOPE_AMIGOS);
        }

        $pendientes = DB::table('amistades')->where('solicitante_id', $yo)->where('estado', 'pendiente')->count();
        if ($pendientes >= self::TOPE_PENDIENTES) {
            throw new ErrorDeRegla('tope_solicitudes', Mensajes::TOPE_SOLICITUDES);
        }

        // Tope de la otra persona. Su fila de users ya quedó bloqueada por bloquearUsuarios (en orden de número),
        // así que dos envíos simultáneos al mismo destinatario se turnan y el recuento es fiable.
        $recibidas = DB::table('amistades')->where('destinatario_id', $otro)->where('estado', 'pendiente')->count();
        if ($recibidas >= self::TOPE_RECIBIDAS) {
            throw new ErrorDeRegla('tope_recibidas_otra_persona', Mensajes::TOPE_RECIBIDAS_OTRA_PERSONA);
        }
    }

    private static function contarAmigos(int $usuario): int
    {
        return DB::table('amistades')
            ->where('estado', 'aceptada')
            ->where(fn ($q) => $q->where('solicitante_id', $usuario)->orWhere('destinatario_id', $usuario))
            ->count();
    }

    /**
     * Bloquea las dos filas de users, una por sentencia y en orden de número ascendente,
     * para que dos pedidos cruzados nunca se esperen entre sí.
     */
    private static function bloquearUsuarios(int $a, int $b): void
    {
        foreach (array_unique([min($a, $b), max($a, $b)]) as $id) {
            DB::selectOne('SELECT id FROM users WHERE id = ? FOR UPDATE', [$id]);
        }
    }

    private static function filaDelPar(int $a, int $b): ?object
    {
        return DB::selectOne(
            'SELECT id, solicitante_id, destinatario_id, estado, respondida_en FROM amistades WHERE LEAST(solicitante_id, destinatario_id) = ? AND GREATEST(solicitante_id, destinatario_id) = ? FOR UPDATE',
            [min($a, $b), max($a, $b)]
        );
    }

    /**
     * La fila, solo si la persona participa. Una solicitud rechazada deja de existir para quien la envió
     * (no se le revela el rechazo): también da null.
     */
    private static function filaVisible(int $id, int $yo, bool $bloquear = false): ?object
    {
        $fila = DB::selectOne(
            'SELECT id, solicitante_id, destinatario_id, estado FROM amistades WHERE id = ? AND (solicitante_id = ? OR destinatario_id = ?)'.($bloquear ? ' FOR UPDATE' : ''),
            [$id, $yo, $yo]
        );

        if ($fila === null || ($fila->estado === 'rechazada' && (int) $fila->solicitante_id === $yo)) {
            return null;
        }

        return $fila;
    }
}
