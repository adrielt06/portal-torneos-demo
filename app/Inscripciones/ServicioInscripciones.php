<?php

namespace App\Inscripciones;

use App\Amistades\Ayudas;
use App\Amistades\ErrorDeRegla;
use App\Amistades\Mensajes;
use App\Amistades\Transaccion;
use App\Asistente\Servicio\Claves;
use App\Models\Inscripcion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Inscripción de equipos, baja y salida (contrato amistades-e-inscripcion.md, 4.2, 4.3, 6.1 y 8.2).
 * Cada operación es una sola transacción que toma primero el bloqueo del torneo (así se serializan
 * inscripciones, bajas y salidas de un mismo torneo y nunca hay interbloqueos). Dentro no hay llamadas
 * de red ni a la IA. Las restricciones únicas de la base son la segunda defensa.
 */
class ServicioInscripciones
{
    /** Slug del torneo de la última operación (público): lo usa el controlador para el log. */
    public ?string $torneo = null;

    /**
     * Valida forma y formato de los campos, sin tocar la base (paso 5 de 8.2).
     *
     * @param  array<string, mixed>  $post
     * @return array{clave: string, nombre: ?string, nombre_clave: ?string, integrantes: list<int>, suplente: ?int, version: ?int}
     */
    public static function validar(object $torneo, array $post, int $yo): array
    {
        $clave = $post['clave_envio'] ?? null;
        if (! Claves::esUuidV4($clave)) {
            throw ErrorDeRegla::campo('clave_invalida', Mensajes::CLAVE_INVALIDA);
        }

        $titulares = (int) $torneo->titulares_por_equipo;
        $nombre = null;
        $nombreClave = null;
        $integrantes = [];

        // En los torneos individuales el nombre y la lista de integrantes se ignoran.
        if ($titulares > 1) {
            $nombre = is_string($post['nombre_equipo'] ?? null) ? preg_replace('/ {2,}/', ' ', trim($post['nombre_equipo'])) : null;
            if ($nombre === null || preg_match('/\A[\p{L}\p{N} _.\-]{3,40}\z/u', $nombre) !== 1) {
                throw ErrorDeRegla::campo('nombre_invalido', Mensajes::NOMBRE_INVALIDO);
            }
            $nombreClave = mb_strtolower($nombre, 'UTF-8');

            $necesarios = $titulares - 1;
            $lista = $post['integrantes'] ?? null;
            // Más de 10 elementos se rechaza sin mirar nada más.
            if (! is_array($lista) || count($lista) > 10 || count($lista) !== $necesarios) {
                throw ErrorDeRegla::campo('integrantes_cantidad', Mensajes::integrantesCantidad($necesarios));
            }
            foreach (array_values($lista) as $valor) {
                $id = Ayudas::id($valor);
                if ($id === null) {
                    throw ErrorDeRegla::campo('integrantes_cantidad', Mensajes::integrantesCantidad($necesarios));
                }
                $integrantes[] = $id;
            }
            if (count(array_unique($integrantes)) !== count($integrantes)) {
                throw ErrorDeRegla::campo('integrante_repetido', Mensajes::INTEGRANTE_REPETIDO);
            }
            if (in_array($yo, $integrantes, true)) {
                throw ErrorDeRegla::campo('integrante_propio', Mensajes::INTEGRANTE_PROPIO);
            }
        }

        $suplente = null;
        if (($post['suplente'] ?? null) !== null) {
            if (! (bool) $torneo->permite_suplente) {
                throw ErrorDeRegla::campo('suplente_no_permitido', Mensajes::SUPLENTE_NO_PERMITIDO);
            }
            // Un valor que no es un número de usuario válido se trata como una cuenta inexistente (no_es_amigo).
            $suplente = Ayudas::id($post['suplente']) ?? 0;
            if ($suplente === $yo) {
                throw ErrorDeRegla::campo('integrante_propio', Mensajes::INTEGRANTE_PROPIO);
            }
            if (in_array($suplente, $integrantes, true)) {
                throw ErrorDeRegla::campo('integrante_repetido', Mensajes::INTEGRANTE_REPETIDO);
            }
        }

        if (($post['acepta_reglamento'] ?? null) !== '1') {
            throw ErrorDeRegla::campo('reglamento_sin_aceptar', Mensajes::REGLAMENTO_SIN_ACEPTAR);
        }

        return [
            'clave' => strtolower($post['clave_envio']),
            'nombre' => $nombre,
            'nombre_clave' => $nombreClave,
            'integrantes' => $integrantes,
            'suplente' => $suplente,
            'version' => Ayudas::id($post['reglamento_version'] ?? null),
        ];
    }

    /**
     * Crea la inscripción (pasos 6 a 16 de 8.2).
     *
     * @param  array{clave: string, nombre: ?string, nombre_clave: ?string, integrantes: list<int>, suplente: ?int, version: ?int}  $d
     * @return 'creada'|'repetida'
     */
    public function crear(int $yo, int $torneoId, array $d): string
    {
        return Transaccion::ejecutar(function () use ($yo, $torneoId, $d) {
            $torneo = $this->torneoBloqueado($torneoId) ?? abort(404);
            // Un borrador no existe para el público (RN-PA-03).
            if ($torneo->publicado_en === null) {
                abort(404);
            }

            // Idempotencia primero: un doble clic sobre el último lugar no responde "cupo completo" a quien ya lo ocupó.
            $previa = DB::selectOne('SELECT torneo_id FROM inscripciones WHERE capitan_id = ? AND clave_envio = ?', [$yo, $d['clave']]);
            if ($previa !== null) {
                if ((int) $previa->torneo_id === $torneoId) {
                    return 'repetida';
                }

                throw ErrorDeRegla::campo('clave_invalida', Mensajes::CLAVE_INVALIDA);
            }

            // Después de la idempotencia y antes de las reglas de cierre y cupo (11.2, punto 3).
            if ($torneo->estado === 'cancelado') {
                throw new ErrorDeRegla('torneo_cancelado', Mensajes::TORNEO_CANCELADO);
            }

            $cierre = Ayudas::marca($torneo->cierre_inscripcion);
            if ($cierre === null) {
                throw new ErrorDeRegla('inscripcion_no_habilitada', Mensajes::NO_HABILITADA);
            }
            if (Carbon::now()->getTimestamp() >= $cierre) {
                throw new ErrorDeRegla('inscripciones_cerradas', Mensajes::CERRADAS);
            }

            if ($torneo->cupo_equipos !== null) {
                // Lugares ocupados: activas más descalificadas que no liberaron el lugar (D-116).
                $ocupados = Inscripcion::query()->where('torneo_id', $torneoId)->queOcupanLugar()->count();
                if ($ocupados >= (int) $torneo->cupo_equipos) {
                    throw new ErrorDeRegla('cupo_completo', Mensajes::CUPO_COMPLETO);
                }
            }

            $reglamento = DB::selectOne('SELECT id, version FROM reglamentos WHERE torneo_id = ? AND vigente', [$torneoId]);
            if ($reglamento === null) {
                throw new ErrorDeRegla('sin_reglamento', Mensajes::SIN_REGLAMENTO);
            }
            if ($d['version'] === null || (int) $reglamento->version !== $d['version']) {
                throw new ErrorDeRegla('reglamento_cambiado', Mensajes::REGLAMENTO_CAMBIADO);
            }

            // Cualquier lugar activo del torneo (capitán, titular o suplente) impide inscribirse de nuevo.
            if (DB::table('integrantes')->where('torneo_id', $torneoId)->where('cuenta_id', $yo)->exists()) {
                throw new ErrorDeRegla('capitan_ya_inscripto', Mensajes::CAPITAN_YA_INSCRIPTO);
            }

            $elegidos = $d['integrantes'];
            if ($d['suplente'] !== null) {
                $elegidos[] = $d['suplente'];
            }

            if ($elegidos !== []) {
                $this->verificarAmigos($yo, $elegidos);
                $this->verificarLibres($torneoId, $elegidos);
            }

            if ($d['nombre_clave'] !== null
                && DB::table('inscripciones')->where('torneo_id', $torneoId)->where('estado', 'activa')->where('nombre_clave', $d['nombre_clave'])->exists()) {
                throw new ErrorDeRegla('nombre_repetido', Mensajes::NOMBRE_REPETIDO);
            }

            $inscripcion = new Inscripcion;
            $inscripcion->torneo_id = $torneoId;
            $inscripcion->capitan_id = $yo;
            $inscripcion->nombre_equipo = $d['nombre'];
            $inscripcion->nombre_clave = $d['nombre_clave'];
            $inscripcion->estado = Inscripcion::ESTADO_ACTIVA;
            $inscripcion->reglamento_id = (int) $reglamento->id;
            $inscripcion->reglamento_aceptado_en = Carbon::now();
            $inscripcion->clave_envio = $d['clave'];
            $inscripcion->save();

            $ahora = Ayudas::ahoraSql();
            $filas = [['inscripcion_id' => $inscripcion->id, 'torneo_id' => $torneoId, 'cuenta_id' => $yo, 'rol' => 'capitan', 'creado_en' => $ahora]];
            foreach ($d['integrantes'] as $cuenta) {
                $filas[] = ['inscripcion_id' => $inscripcion->id, 'torneo_id' => $torneoId, 'cuenta_id' => $cuenta, 'rol' => 'titular', 'creado_en' => $ahora];
            }
            if ($d['suplente'] !== null) {
                $filas[] = ['inscripcion_id' => $inscripcion->id, 'torneo_id' => $torneoId, 'cuenta_id' => $d['suplente'], 'rol' => 'suplente', 'creado_en' => $ahora];
            }
            DB::table('integrantes')->insert($filas);

            return 'creada';
        }, fn (string $restriccion) => $this->traducirUnico($restriccion, $yo, $torneoId, $d['clave'], $d['integrantes'], $d['suplente']));
    }

    /**
     * Baja del equipo por el capitán (R-AI-10).
     *
     * @return 'baja'|'ya_baja'
     */
    public function baja(int $id, int $yo, bool $confirma): string
    {
        return Transaccion::ejecutar(function () use ($id, $yo, $confirma) {
            // La persona tiene que participar: ajeno e inexistente dan lo mismo (404).
            $previa = self::participacion($id, $yo) ?? abort(404);
            $torneo = $this->torneoBloqueado((int) $previa->torneo_id) ?? abort(404);
            $ins = self::participacion($id, $yo, true) ?? abort(404);

            if ($ins->mi_rol !== 'capitan') {
                throw new ErrorDeRegla('sin_permiso', Mensajes::BAJA_SOLO_CAPITAN, 403);
            }
            if (! $confirma) {
                throw ErrorDeRegla::campo('confirmacion_requerida', Mensajes::BAJA_CONFIRMAR);
            }
            if ($ins->estado === 'baja') {
                return 'ya_baja';
            }
            if ($torneo->estado === 'cancelado') {
                throw new ErrorDeRegla('torneo_cancelado', Mensajes::BAJA_TORNEO_CANCELADO);
            }
            // Sin esto la baja borraría los integrantes y anularía la descalificación (11.2, punto 4).
            if ($ins->estado === 'descalificada') {
                throw new ErrorDeRegla('inscripcion_descalificada', Mensajes::BAJA_DESCALIFICADA);
            }
            if (Ayudas::comenzado((string) $torneo->fecha_inicio)) {
                throw new ErrorDeRegla('torneo_comenzado', Mensajes::BAJA_COMENZADO);
            }

            DB::affectingStatement(
                "UPDATE inscripciones SET estado = 'baja', baja_en = ? WHERE id = ? AND estado = 'activa'",
                [Ayudas::ahoraSql(), $id]
            );
            DB::affectingStatement('DELETE FROM integrantes WHERE inscripcion_id = ?', [$id]);

            return 'baja';
        });
    }

    /**
     * Salida de un integrante que no es capitán (R-AI-15, RN-AI-27 y 28). Si sale un titular y hay
     * suplente, el suplente pasa a titular; si no hay, el equipo se da de baja. Todo en la misma transacción.
     *
     * @return bool true si el equipo quedó dado de baja
     */
    public function salir(int $id, int $yo, bool $confirma): bool
    {
        return Transaccion::ejecutar(function () use ($id, $yo, $confirma) {
            $previa = self::participacion($id, $yo);
            if ($previa === null || $previa->estado !== 'activa' || $previa->mi_rol === null) {
                abort(404);
            }

            $torneo = $this->torneoBloqueado((int) $previa->torneo_id) ?? abort(404);
            $ins = self::participacion($id, $yo, true);
            if ($ins === null || $ins->estado !== 'activa' || $ins->mi_rol === null) {
                abort(404);
            }

            if ($ins->mi_rol === 'capitan') {
                throw new ErrorDeRegla('sin_permiso', Mensajes::SALIR_CAPITAN, 403);
            }
            if (! $confirma) {
                throw ErrorDeRegla::campo('confirmacion_requerida', Mensajes::SALIR_CONFIRMAR);
            }

            if ($torneo->estado === 'cancelado') {
                throw new ErrorDeRegla('torneo_cancelado', Mensajes::SALIR_TORNEO_CANCELADO);
            }
            if (Ayudas::comenzado((string) $torneo->fecha_inicio)) {
                throw new ErrorDeRegla('torneo_comenzado', Mensajes::SALIR_COMENZADO);
            }

            $haySuplente = DB::table('integrantes')->where('inscripcion_id', $id)->where('rol', 'suplente')->exists();
            $sale = $ins->mi_rol === 'titular';

            if ($sale && ! $haySuplente) {
                // Queda incompleto: baja del equipo, igual que la del capitán. Se borran todas las filas de
                // integrantes para liberar a los demás (el índice único es por torneo y persona).
                DB::affectingStatement(
                    "UPDATE inscripciones SET estado = 'baja', baja_en = ? WHERE id = ? AND estado = 'activa'",
                    [Ayudas::ahoraSql(), $id]
                );
                DB::affectingStatement('DELETE FROM integrantes WHERE inscripcion_id = ?', [$id]);

                return true;
            }

            $borradas = DB::affectingStatement('DELETE FROM integrantes WHERE inscripcion_id = ? AND cuenta_id = ?', [$id, $yo]);
            if ($borradas !== 1) {
                abort(404);
            }
            if ($sale) {
                DB::affectingStatement("UPDATE integrantes SET rol = 'titular' WHERE inscripcion_id = ? AND rol = 'suplente'", [$id]);
            }

            return false;
        });
    }

    /**
     * Toma el bloqueo del torneo. Siempre es lo primero que se bloquea en la transacción.
     */
    private function torneoBloqueado(int $id): ?object
    {
        $torneo = DB::selectOne(
            'SELECT id, slug, fecha_inicio, titulares_por_equipo, permite_suplente, cupo_equipos, cierre_inscripcion, estado, publicado_en FROM torneos WHERE id = ? FOR UPDATE',
            [$id]
        );
        $this->torneo = $torneo?->slug;

        return $torneo;
    }

    /**
     * La inscripción solo si la persona participa (capitán o con fila en integrantes), con su rol actual.
     */
    private static function participacion(int $id, int $yo, bool $bloquear = false): ?object
    {
        return DB::selectOne(
            "SELECT i.id, i.torneo_id, i.estado,
                CASE WHEN i.capitan_id = ? THEN 'capitan' ELSE (SELECT g.rol FROM integrantes g WHERE g.inscripcion_id = i.id AND g.cuenta_id = ?) END AS mi_rol
             FROM inscripciones i
             WHERE i.id = ? AND (i.capitan_id = ? OR EXISTS (SELECT 1 FROM integrantes g2 WHERE g2.inscripcion_id = i.id AND g2.cuenta_id = ?))"
            .($bloquear ? ' FOR UPDATE OF i' : ''),
            [$yo, $yo, $id, $yo, $yo]
        );
    }

    /**
     * Todos los elegidos son amigos aceptados del capitán y no hay ningún bloqueo entre ellos en ningún sentido.
     * Un número inexistente, un no amigo y un bloqueado dan el mismo error.
     *
     * @param  list<int>  $ids
     */
    private function verificarAmigos(int $yo, array $ids): void
    {
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $validos = DB::select(
            "SELECT u.id FROM users u
             WHERE u.id IN ({$marcas})
               AND EXISTS (SELECT 1 FROM amistades a WHERE a.estado = 'aceptada'
                           AND ((a.solicitante_id = ? AND a.destinatario_id = u.id) OR (a.solicitante_id = u.id AND a.destinatario_id = ?)))
               AND NOT EXISTS (SELECT 1 FROM bloqueos b
                               WHERE (b.bloqueador_id = ? AND b.bloqueado_id = u.id) OR (b.bloqueador_id = u.id AND b.bloqueado_id = ?))",
            [...$ids, $yo, $yo, $yo, $yo]
        );

        if (count($validos) !== count($ids)) {
            throw new ErrorDeRegla('no_es_amigo', Mensajes::NO_ES_AMIGO);
        }
    }

    /**
     * @param  list<int>  $ids
     */
    private function verificarLibres(int $torneoId, array $ids): void
    {
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $ocupado = DB::selectOne(
            "SELECT u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id WHERE g.torneo_id = ? AND g.cuenta_id IN ({$marcas}) ORDER BY u.id LIMIT 1",
            [$torneoId, ...$ids]
        );

        if ($ocupado !== null) {
            throw new ErrorDeRegla('integrante_ocupado', Mensajes::integranteOcupado((string) $ocupado->apodo));
        }
    }

    /**
     * Segunda defensa: la base rechazó un duplicado. Se traduce al error de negocio que corresponde.
     * La transacción ya se deshizo, así que acá se puede consultar.
     *
     * @param  list<int>  $integrantes
     */
    private function traducirUnico(string $restriccion, int $yo, int $torneoId, string $clave, array $integrantes, ?int $suplente): mixed
    {
        switch ($restriccion) {
            case 'inscripciones_nombre_activo_unico':
                return new ErrorDeRegla('nombre_repetido', Mensajes::NOMBRE_REPETIDO);

            case 'inscripciones_capitan_clave_unico':
                $previa = DB::selectOne('SELECT torneo_id FROM inscripciones WHERE capitan_id = ? AND clave_envio = ?', [$yo, $clave]);

                return $previa !== null && (int) $previa->torneo_id === $torneoId
                    ? 'repetida'
                    : ErrorDeRegla::campo('clave_invalida', Mensajes::CLAVE_INVALIDA);

            case 'integrantes_torneo_cuenta_unico':
            case 'integrantes_un_capitan_unico':
            case 'integrantes_un_suplente_unico':
                if (DB::table('integrantes')->where('torneo_id', $torneoId)->where('cuenta_id', $yo)->exists()) {
                    return new ErrorDeRegla('capitan_ya_inscripto', Mensajes::CAPITAN_YA_INSCRIPTO);
                }

                $elegidos = $suplente === null ? $integrantes : [...$integrantes, $suplente];
                if ($elegidos !== []) {
                    $marcas = implode(',', array_fill(0, count($elegidos), '?'));
                    $ocupado = DB::selectOne(
                        "SELECT u.apodo FROM integrantes g JOIN users u ON u.id = g.cuenta_id WHERE g.torneo_id = ? AND g.cuenta_id IN ({$marcas}) ORDER BY u.id LIMIT 1",
                        [$torneoId, ...$elegidos]
                    );
                    if ($ocupado !== null) {
                        return new ErrorDeRegla('integrante_ocupado', Mensajes::integranteOcupado((string) $ocupado->apodo));
                    }
                }

                return new ErrorDeRegla('capitan_ya_inscripto', Mensajes::CAPITAN_YA_INSCRIPTO);

            default:
                return null;
        }
    }
}
