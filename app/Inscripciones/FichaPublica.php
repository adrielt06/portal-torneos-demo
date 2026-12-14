<?php

namespace App\Inscripciones;

use App\Amistades\Ayudas;
use App\Models\Inscripcion;
use App\Models\Torneo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bloque público de GET /torneos/{slug} (R-AI-11, contrato 8.3). Se ve también sin sesión.
 * Solo nombre del equipo y apodos con su rol de las inscripciones activas. Nunca correo, código,
 * número de usuario ni rol de cuenta. Todo texto se escapa en la vista.
 *
 * Variable de la vista torneos.mostrar: inscripcionPublica con estado (abiertas, cupo_completo,
 * cerradas o no_habilitadas; se calcula en cada pedido, sin caché), con_sesion, mostrar_inscribirme,
 * mostrar_ver_inscripcion, mostrar_ingreso (bool), cierre_texto (dd/mm/aaaa HH:mm (hora de Argentina) o null), inscriptos (int), cupo (int o null),
 * individual (bool; en la vista "participantes" en vez de "equipos"), lista (por inscripción activa, en orden
 * de creación: nombre, null si es individual, e integrantes con apodo y rol), lista_truncada (bool),
 * yo_inscripto (bool, solo con sesión) y url_inscripcion (/torneos/{slug}/inscripcion).
 */
final class FichaPublica
{
    private const MAXIMO = 500;

    /**
     * @return array<string, mixed>
     */
    public static function para(Torneo $torneo, ?int $usuario): array
    {
        $cierre = Ayudas::marca($torneo->getRawOriginal('cierre_inscripcion'));
        $estado = match (true) {
            $cierre === null => 'no_habilitadas',
            Carbon::now()->getTimestamp() >= $cierre => 'cerradas',
            default => 'abiertas',
        };

        // Lugares ocupados (D-116): activas más descalificadas que no liberaron el lugar. La lista sigue siendo solo de activas.
        $total = Inscripcion::query()->where('torneo_id', $torneo->getKey())->queOcupanLugar()->count();
        $activas = DB::table('inscripciones')->where('torneo_id', $torneo->getKey())->where('estado', 'activa')->count();

        $limite = self::MAXIMO;
        $inscripciones = DB::select(
            "SELECT id, nombre_equipo FROM inscripciones WHERE torneo_id = ? AND estado = 'activa' ORDER BY creada_en, id LIMIT {$limite}",
            [$torneo->getKey()]
        );

        $porInscripcion = [];
        if ($inscripciones !== []) {
            $ids = array_map(fn ($f) => (int) $f->id, $inscripciones);
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $integrantes = DB::select(
                "SELECT g.inscripcion_id, g.rol, u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id
                 WHERE g.inscripcion_id IN ({$marcas})
                 ORDER BY CASE g.rol WHEN 'capitan' THEN 0 WHEN 'titular' THEN 1 ELSE 2 END, g.id",
                $ids
            );
            foreach ($integrantes as $integrante) {
                $porInscripcion[(int) $integrante->inscripcion_id][] = ['apodo' => (string) $integrante->apodo, 'rol' => (string) $integrante->rol];
            }
        }

        $yoInscripto = $usuario !== null
            && DB::table('integrantes')->where('torneo_id', $torneo->getKey())->where('cuenta_id', $usuario)->exists();

        // Cambio del 8/12: con plazo abierto, cupo máximo definido y N >= M, el estado es cupo_completo.
        // Con plazo cerrado o no habilitado gana ese estado; sin cupo máximo nunca hay cupo completo.
        $cupo = $torneo->cupo_equipos === null ? null : (int) $torneo->cupo_equipos;
        if ($estado === 'abiertas' && $cupo !== null && $total >= $cupo) {
            $estado = 'cupo_completo';
        }
        $conSesion = $usuario !== null;

        // Torneo cancelado: prioridad sobre todos los demás. Sin "Inscribirme" ni enlace de ingreso; el motivo
        // solo viene para quien tiene o tuvo una inscripción en el torneo (RN-PA-06, punto 5).
        $cancelado = $torneo->estado === Torneo::ESTADO_CANCELADO;
        $motivoCancelacion = null;
        if ($cancelado) {
            $estado = 'cancelado';
            if ($usuario !== null && Participacion::tuvoInscripcion($usuario, (int) $torneo->getKey())) {
                $motivoCancelacion = $torneo->cancelado_motivo;
            }
        }

        return [
            'estado' => $estado,
            'motivo_cancelacion' => $motivoCancelacion,
            'con_sesion' => $conSesion,
            // Botones: sin "Inscribirme" con cupo completo; "Ver mi inscripción" para inscriptos;
            // sin sesión y con cupo completo, ni botón ni enlace a /ingreso.
            'mostrar_inscribirme' => $conSesion && ! $yoInscripto && $estado === 'abiertas',
            'mostrar_ver_inscripcion' => $conSesion && $yoInscripto,
            'mostrar_ingreso' => ! $conSesion && $estado !== 'cupo_completo' && ! $cancelado,
            'cierre_texto' => $cierre === null ? null : Ayudas::formatoCierre($cierre),
            'inscriptos' => $total,
            'cupo' => $cupo,
            'individual' => (int) $torneo->titulares_por_equipo === 1,
            'lista' => array_map(fn ($f) => [
                'nombre' => $f->nombre_equipo,
                'integrantes' => $porInscripcion[(int) $f->id] ?? [],
            ], $inscripciones),
            'lista_truncada' => $activas > count($inscripciones),
            'yo_inscripto' => $yoInscripto,
            'url_inscripcion' => '/torneos/'.$torneo->slug.'/inscripcion',
        ];
    }
}
