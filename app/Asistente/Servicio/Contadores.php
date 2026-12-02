<?php

namespace App\Asistente\Servicio;

use App\Models\ConsultaAsistente;

/**
 * Contadores de los topes. Salen siempre de la tabla consultas_asistente (no de la memoria ni de
 * la caché): no se reinician con el proceso. Para decidir un tope se llaman con el cerrojo tomado.
 */
final class Contadores
{
    /** Cuenta por hora: TODOS los intentos de la cuenta (también fallidos e interrumpidos). */
    public static function cuentaHora(int $usuarioId, Ventanas $v): int
    {
        return ConsultaAsistente::query()
            ->where('usuario_id', $usuarioId)
            ->where('creada_en', '>=', Ventanas::sql($v->inicioHora))
            ->where('creada_en', '<', Ventanas::sql($v->finHora))
            ->count();
    }

    /** Cuenta por día: SOLO las respondidas (respuesta_con_cita, no_se, no_verificada). */
    public static function cuentaDia(int $usuarioId, Ventanas $v): int
    {
        return ConsultaAsistente::query()
            ->where('usuario_id', $usuarioId)
            ->where('creada_en', '>=', Ventanas::sql($v->inicioDia))
            ->where('creada_en', '<', Ventanas::sql($v->finDia))
            ->whereIn('estado', ConsultaAsistente::ESTADOS_RESPONDIDA)
            ->count();
    }

    /** Sitio por día: cada llamada enviada (suma de llamadas_enviadas) de todas las cuentas. */
    public static function sitioDia(Ventanas $v): int
    {
        return (int) ConsultaAsistente::query()
            ->where('creada_en', '>=', Ventanas::sql($v->inicioDia))
            ->where('creada_en', '<', Ventanas::sql($v->finDia))
            ->sum('llamadas_enviadas');
    }

    /** Sitio por mes: igual, con el mes calendario. */
    public static function sitioMes(Ventanas $v): int
    {
        return (int) ConsultaAsistente::query()
            ->where('creada_en', '>=', Ventanas::sql($v->inicioMes))
            ->where('creada_en', '<', Ventanas::sql($v->finMes))
            ->sum('llamadas_enviadas');
    }
}
