<?php

namespace App\Inscripciones;

use App\Amistades\Ayudas;
use App\Asistente\Servicio\Claves;
use App\Models\Inscripcion;
use App\Models\Torneo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Datos de la página GET /torneos/{slug}/inscripcion (contrato amistades-e-inscripcion.md, 8.2).
 * La pantalla es informativa: lo decisivo se revalida en el POST. Solo datos propios y apodos del propio equipo.
 *
 * Variables de la vista inscripciones.formulario: torneo (modelo), estado (data-estado: inscripto,
 * no_habilitada, cerrada, cupo_completo, sin_reglamento o abierta), equipo (solo con inscripto),
 * formulario (solo con abierta), error, aviso y anterior (valores escritos).
 *
 * equipo: inscripcion_id, nombre (null en torneos individuales), individual, mi_rol, soy_capitan,
 *   reglamento_version, integrantes (lista de apodo y rol), puede_dar_de_baja, puede_salir.
 * formulario: clave_envio (UUID v4 nuevo en cada carga), cierre_texto (dd/mm/aaaa HH:mm (hora de Argentina)),
 *   cupo_libre (int o null sin cupo), es_equipo, titulares_por_equipo, amigos_requeridos,
 *   permite_suplente, amigos (lista de id y apodo; el id es el número de usuario del amigo), faltan_amigos,
 *   reglamento_version, reglamento_url.
 */
final class PaginaInscripcion
{
    /**
     * @param  array{codigo: string, mensaje: string}|null  $error
     * @param  array<string, mixed>  $anterior
     * @return array<string, mixed>
     */
    public static function datos(Torneo $torneo, int $yo, ?array $error = null, ?string $aviso = null, array $anterior = []): array
    {
        $datos = [
            'torneo' => $torneo,
            'error' => $error,
            'aviso' => $aviso,
            'anterior' => $anterior,
            'equipo' => null,
            'formulario' => null,
            // Panel del administrador (11/12): motivos solo para quien puede verlos y aviso del reglamento (RN-PA-12).
            'motivoCancelacion' => null,
            'motivoDescalificacion' => null,
            'avisoReglamento' => null,
        ];

        // Torneo cancelado: prioridad sobre todas las vistas, incluida `inscripto`. El motivo, solo para quien
        // tiene o tuvo una inscripción en este torneo.
        if ($torneo->estado === Torneo::ESTADO_CANCELADO) {
            $datos['estado'] = 'cancelado';
            if (Participacion::tuvoInscripcion($yo, (int) $torneo->getKey())) {
                $datos['motivoCancelacion'] = $torneo->cancelado_motivo;
            }

            return $datos;
        }

        // Equipo descalificado: conserva sus integrantes (nadie vuelve a inscribirse) y ve el motivo.
        $descalificada = DB::selectOne(
            "SELECT i.id, i.nombre_equipo, i.descalificada_motivo, g.rol
             FROM integrantes g JOIN inscripciones i ON i.id = g.inscripcion_id
             WHERE g.torneo_id = ? AND g.cuenta_id = ? AND i.estado = 'descalificada'",
            [$torneo->getKey(), $yo]
        );
        if ($descalificada !== null) {
            $datos['estado'] = 'descalificada';
            $datos['motivoDescalificacion'] = $descalificada->descalificada_motivo;
            $datos['equipo'] = [
                'inscripcion_id' => (int) $descalificada->id,
                'nombre' => $descalificada->nombre_equipo,
                'individual' => (int) $torneo->titulares_por_equipo === 1,
                'mi_rol' => $descalificada->rol,
            ];

            return $datos;
        }

        $comenzado = Ayudas::comenzado((string) $torneo->getRawOriginal('fecha_inicio'));
        $titulares = (int) $torneo->titulares_por_equipo;

        $mia = DB::selectOne(
            "SELECT i.id, i.nombre_equipo, g.rol, r.version
             FROM integrantes g JOIN inscripciones i ON i.id = g.inscripcion_id JOIN reglamentos r ON r.id = i.reglamento_id
             WHERE g.torneo_id = ? AND g.cuenta_id = ? AND i.estado = 'activa'",
            [$torneo->getKey(), $yo]
        );

        if ($mia !== null) {
            $integrantes = DB::select(
                "SELECT g.rol, u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id WHERE g.inscripcion_id = ?
                 ORDER BY CASE g.rol WHEN 'capitan' THEN 0 WHEN 'titular' THEN 1 ELSE 2 END, g.id",
                [$mia->id]
            );

            $datos['estado'] = 'inscripto';
            $datos['avisoReglamento'] = Participacion::avisosPorInscripcion($yo, [(int) $mia->id])[(int) $mia->id] ?? null;
            $datos['equipo'] = [
                'inscripcion_id' => (int) $mia->id,
                'nombre' => $mia->nombre_equipo,
                'individual' => $titulares === 1,
                'mi_rol' => $mia->rol,
                'soy_capitan' => $mia->rol === 'capitan',
                'reglamento_version' => (int) $mia->version,
                'integrantes' => array_map(fn ($f) => ['apodo' => (string) $f->apodo, 'rol' => (string) $f->rol], $integrantes),
                'puede_dar_de_baja' => $mia->rol === 'capitan' && ! $comenzado,
                'puede_salir' => $mia->rol !== 'capitan' && ! $comenzado,
            ];

            return $datos;
        }

        $cierre = Ayudas::marca($torneo->getRawOriginal('cierre_inscripcion'));
        if ($cierre === null) {
            return $datos + ['estado' => 'no_habilitada'];
        }
        if (Carbon::now()->getTimestamp() >= $cierre) {
            return $datos + ['estado' => 'cerrada'];
        }

        $reglamento = DB::selectOne('SELECT version FROM reglamentos WHERE torneo_id = ? AND vigente', [$torneo->getKey()]);
        if ($reglamento === null) {
            return $datos + ['estado' => 'sin_reglamento'];
        }

        // Lugares ocupados (D-116), no solo las inscripciones activas.
        $activas = Inscripcion::query()->where('torneo_id', $torneo->getKey())->queOcupanLugar()->count();
        $cupo = $torneo->cupo_equipos;
        if ($cupo !== null && $activas >= (int) $cupo) {
            return $datos + ['estado' => 'cupo_completo'];
        }

        $esEquipo = $titulares > 1;
        $amigos = [];
        if ($esEquipo) {
            $amigos = array_map(
                fn ($f) => ['id' => (int) $f->id, 'apodo' => (string) $f->apodo],
                DB::select(
                    "SELECT u.id, u.apodo FROM amistades a JOIN users u ON u.id = CASE WHEN a.solicitante_id = ? THEN a.destinatario_id ELSE a.solicitante_id END
                     WHERE a.estado = 'aceptada' AND (a.solicitante_id = ? OR a.destinatario_id = ?) ORDER BY lower(u.apodo), u.id LIMIT 50",
                    [$yo, $yo, $yo]
                )
            );
        }

        $datos['estado'] = 'abierta';
        $datos['formulario'] = [
            'clave_envio' => Claves::nueva(),
            'cierre_texto' => Ayudas::formatoCierre($cierre),
            'cupo_libre' => $cupo === null ? null : max(0, (int) $cupo - $activas),
            'es_equipo' => $esEquipo,
            'titulares_por_equipo' => $titulares,
            'amigos_requeridos' => max(0, $titulares - 1),
            'permite_suplente' => (bool) $torneo->permite_suplente,
            'amigos' => $amigos,
            'faltan_amigos' => $esEquipo && count($amigos) < $titulares - 1,
            'reglamento_version' => (int) $reglamento->version,
            'reglamento_url' => '/torneos/'.$torneo->slug.'/reglamento/'.(int) $reglamento->version,
        ];

        return $datos;
    }
}
