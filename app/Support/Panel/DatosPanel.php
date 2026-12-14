<?php

namespace App\Support\Panel;

use App\Amistades\Ayudas;
use App\Support\HoraArgentina;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Datos de lectura de las páginas del panel (contrato panel-administrador.md, secciones 6.6 y 8).
 * Solo apodos de las personas inscriptas: nunca correo, edad, código de amigo ni número de usuario (D-118).
 */
final class DatosPanel
{
    public const MAX_INSCRIPCIONES = 300;

    /** Torneo por slug (cualquier estado), o null si el slug no cumple el formato o no existe. */
    public static function torneo(string $slug): ?object
    {
        if (preg_match('/\A[a-z0-9-]{1,60}\z/', $slug) !== 1) {
            return null;
        }

        return DB::selectOne('SELECT * FROM torneos WHERE slug = ?', [$slug]);
    }

    /** 'borrador' | 'activo' | 'comenzado' | 'cancelado' */
    public static function estado(object $t): string
    {
        return match (true) {
            $t->estado === 'cancelado' => 'cancelado',
            $t->estado === 'borrador' => 'borrador',
            Ayudas::comenzado((string) $t->fecha_inicio) => 'comenzado',
            default => 'activo',
        };
    }

    /**
     * Variable $torneos de admin.torneos.index.
     *
     * @return list<array<string, mixed>>
     */
    public static function lista(): array
    {
        $filas = DB::select(
            "SELECT t.id, t.slug, t.nombre, t.disciplina, t.fecha_inicio, t.estado, t.cupo_equipos,
                (SELECT count(*) FROM inscripciones i WHERE i.torneo_id = t.id
                    AND (i.estado = 'activa' OR (i.estado = 'descalificada' AND i.descalificada_libera_cupo = false))) AS ocupan,
                (SELECT r.version FROM reglamentos r WHERE r.torneo_id = t.id AND r.vigente) AS reglamento_version
             FROM torneos t ORDER BY t.fecha_inicio DESC, t.id DESC LIMIT 100"
        );

        return array_map(function ($f) {
            $estado = self::estado($f);

            return [
                'slug' => (string) $f->slug,
                'nombre' => (string) $f->nombre,
                'disciplina' => (string) $f->disciplina,
                'fecha_inicio' => Carbon::createFromFormat('!Y-m-d', substr((string) $f->fecha_inicio, 0, 10), 'UTC')->format('d/m/Y'),
                'estado' => $estado,
                'ocupan' => (int) $f->ocupan,
                'cupo' => $f->cupo_equipos === null ? null : (int) $f->cupo_equipos,
                'reglamento_version' => $f->reglamento_version === null ? null : (int) $f->reglamento_version,
                'puede_editar' => $estado === 'borrador' || $estado === 'activo',
                'puede_cancelar' => $estado !== 'cancelado',
                'puede_publicar' => $estado === 'borrador',
            ];
        }, $filas);
    }

    /**
     * Variables $torneo y $valores de admin.torneos.editar.
     *
     * @return array{torneo: array<string, mixed>, valores: array<string, mixed>}
     */
    public static function edicion(object $t): array
    {
        $cierre = Ayudas::marca($t->cierre_inscripcion);

        return [
            'torneo' => [
                'slug' => (string) $t->slug,
                'nombre' => (string) $t->nombre,
                'estado' => self::estado($t),
                'cancelado_motivo' => $t->cancelado_motivo,
                'cancelado_en' => ($m = Ayudas::marca($t->cancelado_en)) === null ? null : Ayudas::formatoCierre($m),
                'tiene_inscripciones' => DB::table('inscripciones')->where('torneo_id', $t->id)->exists(),
            ],
            'valores' => [
                'nombre' => (string) $t->nombre,
                'disciplina' => (string) $t->disciplina,
                'descripcion' => (string) $t->descripcion,
                'fecha_inicio' => substr((string) $t->fecha_inicio, 0, 10),
                'titulares_por_equipo' => (int) $t->titulares_por_equipo,
                'permite_suplente' => (bool) $t->permite_suplente,
                'cupo_equipos' => $t->cupo_equipos === null ? '' : (int) $t->cupo_equipos,
                'cierre_inscripcion' => $cierre === null ? '' : HoraArgentina::paraCampo($cierre),
            ],
        ];
    }

    /**
     * Lo escrito en el formulario de creación o edición, para volver a mostrarlo (solo los campos del contrato).
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    public static function valoresEscritos(array $post): array
    {
        $texto = fn (string $campo, int $max) => is_string($post[$campo] ?? null) ? mb_substr($post[$campo], 0, $max) : '';

        return [
            'nombre' => $texto('nombre', 200),
            'disciplina' => $texto('disciplina', 200),
            'descripcion' => $texto('descripcion', 600),
            'fecha_inicio' => $texto('fecha_inicio', 20),
            'titulares_por_equipo' => $texto('titulares_por_equipo', 10),
            'permite_suplente' => ($post['permite_suplente'] ?? null) === '1',
            'cupo_equipos' => $texto('cupo_equipos', 10),
            'cierre_inscripcion' => $texto('cierre_inscripcion', 30),
        ];
    }

    /**
     * Variables $torneo, $inscripciones y $truncado de admin.torneos.inscriptos.
     *
     * @return array{torneo: array<string, mixed>, inscripciones: list<array<string, mixed>>, truncado: bool}
     */
    public static function inscriptos(object $t): array
    {
        $id = (int) $t->id;
        $limite = self::MAX_INSCRIPCIONES;

        $cuentas = [];
        foreach (DB::select('SELECT estado, count(*) AS n FROM inscripciones WHERE torneo_id = ? GROUP BY estado', [$id]) as $fila) {
            $cuentas[(string) $fila->estado] = (int) $fila->n;
        }
        $ocupan = DB::selectOne(
            "SELECT count(*) AS n FROM inscripciones WHERE torneo_id = ? AND (estado = 'activa' OR (estado = 'descalificada' AND descalificada_libera_cupo = false))",
            [$id]
        );

        $vigente = DB::selectOne('SELECT version FROM reglamentos WHERE torneo_id = ? AND vigente', [$id]);
        $versionVigente = $vigente === null ? null : (int) $vigente->version;

        $filas = DB::select(
            "SELECT i.id, i.nombre_equipo, i.estado, i.creada_en, i.descalificada_en, i.descalificada_motivo,
                    i.descalificada_libera_cupo, ud.apodo AS descalificada_por_apodo, r.version
             FROM inscripciones i
             JOIN reglamentos r ON r.id = i.reglamento_id
             LEFT JOIN users ud ON ud.id = i.descalificada_por
             WHERE i.torneo_id = ? AND i.estado IN ('activa', 'descalificada')
             ORDER BY i.creada_en, i.id LIMIT {$limite}",
            [$id]
        );

        $integrantes = [];
        if ($filas !== []) {
            $ids = array_map(fn ($f) => (int) $f->id, $filas);
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            foreach (DB::select(
                "SELECT g.inscripcion_id, g.rol, u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id
                 WHERE g.inscripcion_id IN ({$marcas})
                 ORDER BY CASE g.rol WHEN 'capitan' THEN 0 WHEN 'titular' THEN 1 ELSE 2 END, g.id",
                $ids
            ) as $g) {
                $integrantes[(int) $g->inscripcion_id][] = ['apodo' => (string) $g->apodo, 'rol' => (string) $g->rol];
            }
        }

        $inscripciones = array_map(function ($f) use ($integrantes, $versionVigente) {
            $descalificada = $f->estado === 'descalificada';

            return [
                'id' => (int) $f->id,
                'equipo' => $f->nombre_equipo,
                'estado' => (string) $f->estado,
                'creada_en' => Ayudas::formatoCierre((int) Ayudas::marca($f->creada_en)),
                'reglamento_version' => (int) $f->version,
                'reglamento_vigente' => $versionVigente !== null && $versionVigente !== (int) $f->version ? $versionVigente : null,
                'integrantes' => $integrantes[(int) $f->id] ?? [],
                'descalificacion' => $descalificada ? [
                    'en' => Ayudas::formatoCierre((int) Ayudas::marca($f->descalificada_en)),
                    'por' => (string) ($f->descalificada_por_apodo ?? 'cuenta eliminada'),
                    'motivo' => (string) $f->descalificada_motivo,
                    'libero_cupo' => (bool) $f->descalificada_libera_cupo,
                ] : null,
            ];
        }, $filas);

        $cancelacion = null;
        if ($t->estado === 'cancelado') {
            $por = $t->cancelado_por === null ? null : DB::selectOne('SELECT apodo FROM users WHERE id = ?', [$t->cancelado_por]);
            $cancelacion = [
                'en' => Ayudas::formatoCierre((int) Ayudas::marca($t->cancelado_en)),
                'por' => $por === null ? 'cuenta eliminada' : (string) $por->apodo,
                'motivo' => $t->cancelado_motivo,
            ];
        }

        return [
            'torneo' => [
                'slug' => (string) $t->slug,
                'nombre' => (string) $t->nombre,
                'estado' => self::estado($t),
                'ocupan' => (int) $ocupan->n,
                'cupo' => $t->cupo_equipos === null ? null : (int) $t->cupo_equipos,
                'descalificados' => $cuentas['descalificada'] ?? 0,
                'bajas' => $cuentas['baja'] ?? 0,
                'cancelacion' => $cancelacion,
            ],
            'inscripciones' => $inscripciones,
            'truncado' => ($cuentas['activa'] ?? 0) + ($cuentas['descalificada'] ?? 0) > $limite,
        ];
    }

    /**
     * Variables $torneo, $texto y $versionBase de admin.torneos.reglamento (la vista previa se arma aparte).
     *
     * @return array{torneo: array<string, mixed>, texto: string, versionBase: int}
     */
    public static function reglamento(object $t): array
    {
        $vigente = DB::selectOne('SELECT id, version FROM reglamentos WHERE torneo_id = ? AND vigente', [$t->id]);
        $texto = '';
        if ($vigente !== null) {
            $texto = AnalizadorReglamento::reconstruir(
                DB::select('SELECT numero, titulo, texto FROM articulos WHERE reglamento_id = ? ORDER BY numero', [$vigente->id])
            );
        }

        $estado = self::estado($t);
        $alcanzada = $t->estado !== 'cancelado' && Ayudas::comenzado((string) $t->fecha_inicio);

        return [
            'torneo' => [
                'slug' => (string) $t->slug,
                'nombre' => (string) $t->nombre,
                'estado' => $estado,
                'version_vigente' => $vigente === null ? null : (int) $vigente->version,
                'solo_lectura' => $t->estado === 'cancelado' || $alcanzada,
                'puede_publicar' => $t->estado === 'borrador',
            ],
            'texto' => $texto,
            'versionBase' => $vigente === null ? 0 : (int) $vigente->version,
        ];
    }
}
