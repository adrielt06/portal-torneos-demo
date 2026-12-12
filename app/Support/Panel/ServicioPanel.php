<?php

namespace App\Support\Panel;

use App\Amistades\Ayudas;
use App\Amistades\ErrorDeRegla;
use App\Amistades\Transaccion;
use App\Models\Inscripcion;
use App\Models\Torneo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Escrituras del panel (contrato panel-administrador.md, RN-PA-02 a RN-PA-11). Cada operación es una sola
 * transacción: primero el bloqueo del torneo (en la creación, el bloqueo de asesoramiento) y después, si hay,
 * el de la inscripción. Dentro no hay red ni IA. Los controladores registran el log y responden DESPUÉS del COMMIT.
 * Un torneo inexistente dentro de la transacción da 404.
 */
final class ServicioPanel
{
    public const TOPE_TORNEOS = 30;

    public const TOPE_VERSIONES = 20;

    /** Constante fija del bloqueo de asesoramiento que serializa las creaciones (tope de 30 torneos). */
    private const BLOQUEO_CREAR = 6104011;

    /**
     * @param  array{clave: ?string, nombre: string, slug: string, disciplina: string, descripcion: string, fecha_inicio: string, titulares: int, suplente: bool, cupo: ?int, cierre: ?int}  $d
     * @return array{0: 'creado'|'repetida', 1: string} resultado y slug
     */
    public function crear(array $d): array
    {
        return Transaccion::ejecutar(function () use ($d) {
            DB::select('SELECT pg_advisory_xact_lock('.self::BLOQUEO_CREAR.')');

            $previa = DB::selectOne('SELECT slug FROM torneos WHERE clave_envio = ?', [$d['clave']]);
            if ($previa !== null) {
                return ['repetida', (string) $previa->slug];
            }
            if (DB::selectOne('SELECT 1 AS x FROM torneos WHERE slug = ?', [$d['slug']]) !== null) {
                throw new ErrorDeRegla('slug_repetido', MensajesPanel::SLUG_REPETIDO);
            }
            // Los borradores cancelados (nunca publicados) no cuentan para el tope; los publicados sí, aunque se cancelen.
            $cuentan = DB::table('torneos')->whereNot(fn ($q) => $q->where('estado', Torneo::ESTADO_CANCELADO)->whereNull('publicado_en'))->count();
            if ($cuentan >= self::TOPE_TORNEOS) {
                throw new ErrorDeRegla('tope_torneos', MensajesPanel::TOPE_TORNEOS);
            }

            // Nada viene del pedido salvo los campos validados; estado y fechas los pone el servidor.
            $torneo = new Torneo;
            $torneo->fill([
                'slug' => $d['slug'],
                'nombre' => $d['nombre'],
                'disciplina' => $d['disciplina'],
                'descripcion' => $d['descripcion'],
                'fecha_inicio' => $d['fecha_inicio'],
            ]);
            $torneo->titulares_por_equipo = $d['titulares'];
            $torneo->permite_suplente = $d['suplente'];
            $torneo->cupo_equipos = $d['cupo'];
            $torneo->cierre_inscripcion = $d['cierre'] === null ? null : Carbon::createFromTimestampUTC($d['cierre']);
            $torneo->estado = Torneo::ESTADO_BORRADOR;
            $torneo->publicado_en = null;
            $torneo->clave_envio = $d['clave'];
            $torneo->save();

            return ['creado', $d['slug']];
        }, function (string $restriccion) use ($d) {
            if ($restriccion === 'torneos_slug_unique') {
                return new ErrorDeRegla('slug_repetido', MensajesPanel::SLUG_REPETIDO);
            }
            if ($restriccion === 'torneos_clave_envio_unico') {
                $previa = DB::selectOne('SELECT slug FROM torneos WHERE clave_envio = ?', [$d['clave']]);

                return $previa === null ? null : ['repetida', (string) $previa->slug];
            }

            return null;
        });
    }

    /**
     * @param  array{nombre: string, disciplina: string, descripcion: string, fecha_inicio: string, titulares: int, suplente: bool, cupo: ?int, cierre: ?int}  $d
     * @return 'guardado'|'sin_cambios'
     */
    public function editar(int $torneoId, array $d): string
    {
        return Transaccion::ejecutar(function () use ($torneoId, $d) {
            $t = $this->bloquear($torneoId);

            if ($t->estado === Torneo::ESTADO_CANCELADO) {
                throw new ErrorDeRegla('torneo_cancelado', MensajesPanel::EDITAR_CANCELADO);
            }
            if ($t->estado === Torneo::ESTADO_ACTIVO && Ayudas::comenzado((string) $t->fecha_inicio)) {
                throw new ErrorDeRegla('torneo_comenzado', MensajesPanel::EDITAR_COMENZADO);
            }

            $tieneInscripciones = DB::table('inscripciones')->where('torneo_id', $torneoId)->exists();
            if ($tieneInscripciones && ($d['titulares'] !== (int) $t->titulares_por_equipo || $d['suplente'] !== (bool) $t->permite_suplente)) {
                throw new ErrorDeRegla('estructura_bloqueada', MensajesPanel::ESTRUCTURA_BLOQUEADA);
            }

            if ($d['cupo'] !== null) {
                $ocupan = Inscripcion::query()->where('torneo_id', $torneoId)->queOcupanLugar()->count();
                if ($d['cupo'] < $ocupan) {
                    throw new ErrorDeRegla('cupo_menor_a_inscriptos', MensajesPanel::cupoMenor($ocupan));
                }
            }

            // Cierre: igual si coincide al minuto (el formulario no muestra segundos).
            $cierreGuardado = Ayudas::marca($t->cierre_inscripcion);
            $cierreIgual = $cierreGuardado === null || $d['cierre'] === null
                ? $cierreGuardado === $d['cierre']
                : intdiv($cierreGuardado, 60) === intdiv($d['cierre'], 60);

            $cupoGuardado = $t->cupo_equipos === null ? null : (int) $t->cupo_equipos;
            $igual = $t->nombre === $d['nombre']
                && $t->disciplina === $d['disciplina']
                && $t->descripcion === $d['descripcion']
                && substr((string) $t->fecha_inicio, 0, 10) === $d['fecha_inicio']
                && (int) $t->titulares_por_equipo === $d['titulares']
                && (bool) $t->permite_suplente === $d['suplente']
                && $cupoGuardado === $d['cupo']
                && $cierreIgual;
            if ($igual) {
                return 'sin_cambios';
            }

            $cambios = [
                'nombre' => $d['nombre'],
                'disciplina' => $d['disciplina'],
                'descripcion' => $d['descripcion'],
                'fecha_inicio' => $d['fecha_inicio'],
                'titulares_por_equipo' => $d['titulares'],
                'permite_suplente' => $d['suplente'],
                'cupo_equipos' => $d['cupo'],
            ];
            if (! $cierreIgual) {
                $cambios['cierre_inscripcion'] = $d['cierre'] === null
                    ? null
                    : Carbon::createFromTimestampUTC($d['cierre'])->format('Y-m-d H:i:sP');
            }
            DB::table('torneos')->where('id', $torneoId)->update($cambios);

            return 'guardado';
        });
    }

    /**
     * @return 'ok'|'ya_cancelado'
     */
    public function cancelar(int $torneoId, int $admin, ?string $motivo): string
    {
        return Transaccion::ejecutar(function () use ($torneoId, $admin, $motivo) {
            $t = $this->bloquear($torneoId);

            if ($t->estado === Torneo::ESTADO_CANCELADO) {
                return 'ya_cancelado';
            }
            // Solo un torneo que nunca se publicó puede cancelarse sin motivo (lo exige también la base).
            if ($t->publicado_en !== null && $motivo === null) {
                throw ErrorDeRegla::campo('motivo_invalido', MensajesPanel::CANCELAR_MOTIVO);
            }

            DB::table('torneos')->where('id', $torneoId)->update([
                'estado' => Torneo::ESTADO_CANCELADO,
                'cancelado_en' => Ayudas::ahoraSql(),
                'cancelado_por' => $admin,
                'cancelado_motivo' => $motivo,
            ]);

            return 'ok';
        });
    }

    /**
     * @return 'libre'|'ocupado'|'ya_descalificada'
     */
    public function descalificar(int $torneoId, int $inscripcionId, int $admin, string $motivo): string
    {
        return Transaccion::ejecutar(function () use ($torneoId, $inscripcionId, $admin, $motivo) {
            $t = $this->bloquear($torneoId);
            $ins = DB::selectOne('SELECT id, estado FROM inscripciones WHERE id = ? AND torneo_id = ? FOR UPDATE', [$inscripcionId, $torneoId]);
            if ($ins === null) {
                abort(404);
            }

            if ($t->estado === Torneo::ESTADO_CANCELADO) {
                throw new ErrorDeRegla('torneo_cancelado', MensajesPanel::DESCALIFICAR_CANCELADO);
            }
            if ($ins->estado === Inscripcion::ESTADO_DESCALIFICADA) {
                return 'ya_descalificada';
            }
            if ($ins->estado === Inscripcion::ESTADO_BAJA) {
                throw new ErrorDeRegla('inscripcion_en_baja', MensajesPanel::INSCRIPCION_EN_BAJA);
            }

            // El lugar se libera solo si el cierre está vacío o todavía no venció. Se decide ahora y queda guardado.
            $cierre = Ayudas::marca($t->cierre_inscripcion);
            $libera = $cierre === null || Carbon::now()->getTimestamp() < $cierre;

            // Las filas de integrantes no se tocan: así nadie del equipo puede volver a inscribirse.
            DB::table('inscripciones')->where('id', $inscripcionId)->where('estado', Inscripcion::ESTADO_ACTIVA)->update([
                'estado' => Inscripcion::ESTADO_DESCALIFICADA,
                'descalificada_en' => Ayudas::ahoraSql(),
                'descalificada_por' => $admin,
                'descalificada_motivo' => $motivo,
                'descalificada_libera_cupo' => $libera,
            ]);

            return $libera ? 'libre' : 'ocupado';
        });
    }

    /**
     * @return array{0: 'guardado'|'sin_cambios', 1: int} resultado y versión vigente
     */
    public function guardarReglamento(int $torneoId, AnalisisReglamento $analisis, ?int $versionBase): array
    {
        return Transaccion::ejecutar(function () use ($torneoId, $analisis, $versionBase) {
            $t = $this->bloquear($torneoId);

            if ($t->estado === Torneo::ESTADO_CANCELADO) {
                throw new ErrorDeRegla('torneo_cancelado', MensajesPanel::REGLAMENTO_CANCELADO);
            }
            if (Ayudas::comenzado((string) $t->fecha_inicio)) {
                throw new ErrorDeRegla('torneo_comenzado', MensajesPanel::REGLAMENTO_COMENZADO);
            }
            if (! $analisis->valido()) {
                throw new ErrorDeRegla('reglamento_invalido', MensajesPanel::REGLAMENTO_INVALIDO, 422);
            }

            $vigente = DB::selectOne('SELECT id, version FROM reglamentos WHERE torneo_id = ? AND vigente', [$torneoId]);
            $contenido = $analisis->contenido();

            if ($vigente !== null) {
                $actual = array_map(
                    fn ($f) => ['numero' => (int) $f->numero, 'titulo' => (string) $f->titulo, 'texto' => (string) $f->texto],
                    DB::select('SELECT numero, titulo, texto FROM articulos WHERE reglamento_id = ? ORDER BY numero', [$vigente->id])
                );
                if ($actual === $contenido) {
                    return ['sin_cambios', (int) $vigente->version];
                }
            }

            $versionVigente = $vigente === null ? 0 : (int) $vigente->version;
            if ($versionBase !== $versionVigente) {
                throw new ErrorDeRegla('reglamento_desactualizado', MensajesPanel::REGLAMENTO_DESACTUALIZADO);
            }

            $fila = DB::selectOne('SELECT COALESCE(MAX(version), 0) AS maxima, COUNT(*) AS total FROM reglamentos WHERE torneo_id = ?', [$torneoId]);
            if ((int) $fila->total >= self::TOPE_VERSIONES) {
                throw new ErrorDeRegla('tope_versiones', MensajesPanel::TOPE_VERSIONES);
            }

            // Primero se baja la vigente y después se inserta la nueva (el índice único parcial no es diferible).
            if ($vigente !== null) {
                DB::affectingStatement('UPDATE reglamentos SET vigente = false WHERE id = ?', [$vigente->id]);
            }

            $version = (int) $fila->maxima + 1;
            $reglamentoId = DB::table('reglamentos')->insertGetId([
                'torneo_id' => $torneoId,
                'version' => $version,
                'vigente' => true,
                'publicado_en' => Ayudas::ahoraSql(),
                'palabras' => $analisis->palabras,
            ]);
            DB::table('articulos')->insert(array_map(fn (array $a) => [
                'reglamento_id' => $reglamentoId,
                'numero' => $a['numero'],
                'titulo' => $a['titulo'],
                'texto' => $a['texto'],
            ], $contenido));

            return ['guardado', $version];
        }, function (string $restriccion) {
            if (in_array($restriccion, ['reglamentos_torneo_id_version_unique', 'reglamentos_un_vigente_por_torneo'], true)) {
                return new ErrorDeRegla('reglamento_desactualizado', MensajesPanel::REGLAMENTO_DESACTUALIZADO);
            }

            return null;
        });
    }

    /**
     * @return 'publicado'|'ya_publicado'
     */
    public function publicar(int $torneoId): string
    {
        return Transaccion::ejecutar(function () use ($torneoId) {
            $t = $this->bloquear($torneoId);

            if ($t->estado === Torneo::ESTADO_ACTIVO) {
                return 'ya_publicado';
            }
            if ($t->estado === Torneo::ESTADO_CANCELADO) {
                throw new ErrorDeRegla('torneo_cancelado', MensajesPanel::PUBLICAR_CANCELADO);
            }
            if (DB::selectOne('SELECT 1 AS x FROM reglamentos WHERE torneo_id = ? AND vigente', [$torneoId]) === null) {
                throw new ErrorDeRegla('sin_reglamento', MensajesPanel::SIN_REGLAMENTO);
            }
            if (Ayudas::comenzado((string) $t->fecha_inicio)) {
                throw new ErrorDeRegla('fecha_invalida', MensajesPanel::PUBLICAR_FECHA);
            }

            DB::table('torneos')->where('id', $torneoId)->where('estado', Torneo::ESTADO_BORRADOR)->update([
                'estado' => Torneo::ESTADO_ACTIVO,
                'publicado_en' => Ayudas::ahoraSql(),
            ]);

            return 'publicado';
        });
    }

    /** Toma el bloqueo del torneo. Siempre es lo primero que se bloquea. */
    private function bloquear(int $id): object
    {
        return DB::selectOne('SELECT * FROM torneos WHERE id = ? FOR UPDATE', [$id]) ?? abort(404);
    }
}
