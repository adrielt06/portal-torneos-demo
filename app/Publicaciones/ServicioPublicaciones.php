<?php

namespace App\Publicaciones;

use App\Amistades\Ayudas;
use App\Amistades\ErrorDeRegla;
use App\Amistades\Transaccion;
use App\Models\Publicacion;
use App\Support\HoraArgentina;
use Illuminate\Support\Facades\DB;

/**
 * Escrituras de las publicaciones (contrato publicaciones.md, RN-PU-01 a RN-PU-04). Cada operación es una
 * sola transacción: en la creación, bloqueo de asesoramiento antes de contar; en las demás, la fila FOR UPDATE.
 * Dentro no hay red ni IA. El controlador registra el log y responde DESPUÉS del COMMIT.
 */
final class ServicioPublicaciones
{
    public const TOPE = 200;

    /** Constante propia de este contrato para serializar las creaciones (distinta de la del panel). */
    private const BLOQUEO_CREAR = 6104021;

    /**
     * @param  array{clave: ?string, tipo: string, titulo: string, texto: string, fecha: ?\Illuminate\Support\Carbon, torneo: ?string}  $d
     * @return 'creada'|'repetida'
     */
    public function crear(array $d, int $admin): string
    {
        return Transaccion::ejecutar(function () use ($d, $admin) {
            DB::select('SELECT pg_advisory_xact_lock('.self::BLOQUEO_CREAR.')');

            if (Publicacion::query()->where('clave_envio', $d['clave'])->exists()) {
                return 'repetida';
            }
            if (Publicacion::query()->count() >= self::TOPE) {
                throw new ErrorDeRegla('tope_publicaciones', MensajesPublicaciones::TOPE);
            }

            $torneoId = null;
            if ($d['tipo'] === Publicacion::TIPO_AVISO) {
                $torneoId = DB::table('torneos')->where('slug', $d['torneo'])->value('id');
                if ($torneoId === null) {
                    throw new ErrorDeRegla('torneo_invalido', MensajesPublicaciones::TORNEO_NO_EXISTE);
                }
            }

            // Nada viene del pedido salvo los campos validados; el resto lo pone el servidor, de a uno.
            $p = new Publicacion;
            $p->tipo = $d['tipo'];
            $p->titulo = $d['titulo'];
            $p->texto = $d['texto'];
            $p->fecha_evento = $d['tipo'] === Publicacion::TIPO_EVENTO ? $d['fecha'] : null;
            $p->torneo_id = $torneoId === null ? null : (int) $torneoId;
            $p->oculta_en = null;
            $p->version = 1;
            $p->clave_envio = $d['clave'];
            $p->creado_por = $admin;
            $p->save();

            return 'creada';
        }, function (string $restriccion) {
            // Dos pedidos con la misma clave: el segundo es un éxito repetido.
            return $restriccion === 'publicaciones_clave_envio_unico' ? 'repetida' : null;
        });
    }

    /**
     * @param  array{titulo: string, texto: string, fecha: ?\Illuminate\Support\Carbon, version_base: ?int}  $d
     * @return 'guardado'|'sin_cambios'
     */
    public function editar(int $id, array $d): string
    {
        return Transaccion::ejecutar(function () use ($id, $d) {
            $p = $this->bloquear($id);

            $fechaIgual = $p->tipo !== Publicacion::TIPO_EVENTO
                || ($p->fecha_evento !== null && $d['fecha'] !== null
                    && intdiv($p->fecha_evento->getTimestamp(), 60) === intdiv($d['fecha']->getTimestamp(), 60));

            // 1. Igual al guardado: sin cambios, aunque la versión base sea vieja (doble clic).
            if ($p->titulo === $d['titulo'] && $p->texto === $d['texto'] && $fechaIgual) {
                return 'sin_cambios';
            }
            // 2. Edición simultánea: no gana la última escritura.
            if ($d['version_base'] !== (int) $p->version) {
                throw new ErrorDeRegla('publicacion_desactualizada', MensajesPublicaciones::DESACTUALIZADA);
            }

            $p->titulo = $d['titulo'];
            $p->texto = $d['texto'];
            if ($p->tipo === Publicacion::TIPO_EVENTO) {
                $p->fecha_evento = $d['fecha'];
            }
            $p->version = (int) $p->version + 1;
            $p->save();

            return 'guardado';
        });
    }

    /**
     * @return 'cambio'|'repetida'
     */
    public function cambiarVisibilidad(int $id, bool $ocultar): string
    {
        return Transaccion::ejecutar(function () use ($id, $ocultar) {
            $p = $this->bloquear($id);

            if (($p->oculta_en !== null) === $ocultar) {
                return 'repetida';
            }

            // No sube la versión ni toca actualizado_en.
            Publicacion::query()->whereKey($id)->toBase()->update([
                'oculta_en' => $ocultar ? Ayudas::ahoraSql() : null,
            ]);

            return 'cambio';
        });
    }

    private function bloquear(int $id): Publicacion
    {
        return Publicacion::query()->whereKey($id)->lockForUpdate()->first() ?? abort(404);
    }

    /** Valor del campo datetime-local de un evento, o ''. */
    public static function campoFecha(Publicacion $p): string
    {
        return $p->fecha_evento === null ? '' : HoraArgentina::paraCampo($p->fecha_evento);
    }
}
