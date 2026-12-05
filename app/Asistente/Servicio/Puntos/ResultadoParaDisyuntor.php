<?php

namespace App\Asistente\Servicio\Puntos;

use App\Asistente\Consulta\ResultadoConsulta;
use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Estado\AlmacenEstado;
use App\Asistente\Servicio\Ventanas;
use App\Logging\Registro;
use App\Models\EstadoAsistente as FilaEstado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Paso 14 (contrato asistente-proteccion, 3.2 a 3.4 y 3.6): registro del resultado para el
 * disyuntor. Una clase por consulta que llamó a Cloudflare:
 *
 *  - exito: respuesta_con_cita, no_se, no_verificada. Reinicia la racha; abierto o prueba pasan a cerrado.
 *  - falla: solo timeout, conexion, http_5xx y http_4xx (no clave).
 *  - inconclusa: respuesta_invalida y json_mode_no_cumplido. No suma ni reinicia la racha; una prueba
 *    se libera (abierto con el mismo abierto_hasta, motivo prueba_liberada); tardía con abierto se ignora.
 *  - apagar: clave (401 o 403). D-092: el primero solo se anota (caché, evento asistente.clave_rechazada);
 *    el segundo dentro de la ventana pone apagado_por_clave = verdadero. El disyuntor no cambia nunca.
 *  - cupo: limite_cloudflare. No suma ni reinicia fallas; una prueba vuelve a `abierto` otra espera.
 *
 * Los rechazos de los pasos 1 a 8 y las repeticiones por clave NO se registran (el controlador no
 * llama acá). Corre después de la llamada, sin transacción abierta durante la espera.
 */
class ResultadoParaDisyuntor
{
    public const EXITO = 'exito';

    public const FALLA = 'falla';

    public const APAGAR = 'apagar';

    public const CUPO = 'cupo';

    /** Error de contenido que provoca el texto de la pregunta: ni suma ni reinicia la racha; libera la prueba. */
    public const INCONCLUSA = 'inconclusa';

    /** Categorías de error de formato o esquema de la respuesta del modelo. */
    private const CATEGORIAS_INCONCLUSA = ['respuesta_invalida', 'json_mode_no_cumplido'];

    /** Categoría de la última falla, solo durante registrarResultado(). */
    private ?string $categoria = null;

    /** Clase del resultado, según la tabla del contrato (3.2). */
    public static function clase(ResultadoConsulta $resultado): string
    {
        if (! $resultado->esError()) {
            return self::EXITO;
        }

        if (in_array($resultado->categoriaError, self::CATEGORIAS_INCONCLUSA, true)) {
            return self::INCONCLUSA;
        }

        return match ($resultado->categoriaError) {
            'clave' => self::APAGAR,
            'limite_cloudflare' => self::CUPO,
            default => self::FALLA, // timeout, conexion, http_5xx, http_4xx
        };
    }

    /**
     * Lo que tiene que llamar el controlador en el paso 14: calcula la clase y pasa la categoría
     * del error para el panel (`ultima_categoria_error`), y delega en registrar().
     */
    public function registrarResultado(ResultadoConsulta $resultado): void
    {
        $this->categoria = $resultado->esError() ? $resultado->categoriaError : null;

        try {
            $this->registrar(self::clase($resultado));
        } finally {
            $this->categoria = null;
        }
    }

    /**
     * @param  string  $clase  exito, falla, apagar o cupo. Otro valor no hace nada.
     */
    public function registrar(string $clase): void
    {
        match ($clase) {
            self::EXITO => $this->exito(),
            self::FALLA => $this->falla(),
            self::APAGAR => $this->apagar(),
            self::CUPO => $this->cupo(),
            self::INCONCLUSA => $this->inconclusa(),
            default => null,
        };
    }

    private function exito(): void
    {
        $ahora = Ventanas::ahora()->ahora;
        $antes = AlmacenEstado::leer($ahora);

        // D-092: un éxito borra la anotación del primer rechazo de clave.
        $this->olvidarRechazoDeClave();

        // Nada que reiniciar: ni racha ni disyuntor fuera de `cerrado`.
        if ($antes->estado === 'cerrado' && $antes->fallasSeguidas === 0 && $antes->primeraFallaEn === null) {
            return;
        }

        // Cierra el disyuntor y reinicia la racha. Nunca toca apagado_manual ni apagado_por_clave.
        $cambio = [
            'estado' => 'cerrado',
            'fallas_seguidas' => 0,
            'primera_falla_en' => null,
            'abierto_hasta' => null,
            'prueba_vence_en' => null,
        ];
        $cierra = $antes->estado !== 'cerrado';

        if ($cierra) {
            $cambio['cambiado_en'] = Ventanas::sql($ahora);
            $cambio['motivo_cambio'] = 'prueba_ok';
        }

        AlmacenEstado::fila()->update($cambio);

        if ($cierra) {
            AlmacenEstado::registrarCambio($antes->estado, 'cerrado', 'prueba_ok', 0, 'info');
        }
    }

    private function falla(): void
    {
        $ahora = Ventanas::ahora()->ahora;
        $categoria = $this->categoriaValida();
        $evento = null;

        // Transacción corta con la fila bloqueada: serializa fallas simultáneas (abre una sola vez).
        DB::transaction(function () use ($ahora, $categoria, &$evento): void {
            $estado = AlmacenEstado::leer($ahora, true);

            // Fallas tardías con el sistema apagado o el disyuntor abierto: se ignoran (3.3).
            if ($estado->apagadoManual || $estado->apagadoPorClave || $estado->esperaVigente() || $estado->estado === 'abierto') {
                return;
            }

            $espera = Ventanas::sql($ahora->addSeconds(ConfigAsistente::disyuntorEsperaSegundos()));
            $hora = Ventanas::sql($ahora);
            $cambio = $categoria === null ? [] : ['ultima_categoria_error' => $categoria];

            if ($estado->estado === 'prueba') {
                // La prueba de reapertura falló: abierto otra espera; la racha no se reinicia.
                AlmacenEstado::fila()->update($cambio + [
                    'estado' => 'abierto',
                    'abierto_hasta' => $espera,
                    'prueba_vence_en' => null,
                    'cambiado_en' => $hora,
                    'motivo_cambio' => 'prueba_fallida',
                ]);
                $evento = ['prueba', 'abierto', 'prueba_fallida', $estado->fallasSeguidas, 'warning'];

                return;
            }

            // Estado cerrado: racha nueva si no hay o si la primera falla es de hace más que la ventana.
            $nueva = $estado->primeraFallaEn === null
                || $estado->fallasSeguidas <= 0
                || ($ahora->getTimestamp() - $estado->primeraFallaEn->getTimestamp()) > ConfigAsistente::disyuntorVentanaSegundos();

            $fallas = $nueva ? 1 : $estado->fallasSeguidas + 1;
            $cambio += [
                'fallas_seguidas' => $fallas,
                'primera_falla_en' => $nueva ? $hora : Ventanas::sql($estado->primeraFallaEn),
            ];

            if ($fallas >= ConfigAsistente::disyuntorFallas()) {
                $cambio += [
                    'estado' => 'abierto',
                    'abierto_hasta' => $espera,
                    'cambiado_en' => $hora,
                    'motivo_cambio' => 'fallas_seguidas',
                ];
                $evento = ['cerrado', 'abierto', 'fallas_seguidas', $fallas, 'warning'];
            }

            AlmacenEstado::fila()->update($cambio);
        });

        // El log se escribe después del COMMIT.
        if ($evento !== null) {
            AlmacenEstado::registrarCambio(...$evento);
        }
    }

    /**
     * D-092 (2026-12-05): el primer rechazo de clave (401 o 403) solo se anota; el segundo, dentro de
     * la ventana del disyuntor, apaga. La anotación vive en la caché de Laravel (en producción,
     * CACHE_STORE=database, compartida entre procesos; sin migración nueva). `Cache::add` es atómico:
     * de dos rechazos simultáneos, solo uno anota. Un éxito la borra. No toca la racha ni el disyuntor.
     * Si la caché falla, se apaga (el comportamiento anterior): ante la duda, protege la cuenta.
     */
    private function apagar(): void
    {
        $ahora = Ventanas::ahora()->ahora;

        if ($this->primerRechazoDeClave()) {
            Registro::evento('asistente.clave_rechazada', ['ventana_segundos' => ConfigAsistente::disyuntorVentanaSegundos()], 'warning');

            return;
        }

        $this->olvidarRechazoDeClave();
        AlmacenEstado::leer($ahora);

        $filas = AlmacenEstado::fila()
            ->where('apagado_por_clave', false)
            ->update([
                'apagado_por_clave' => true,
                'ultima_categoria_error' => 'clave',
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'apagado_clave',
            ]);

        if ($filas > 0) {
            Registro::evento('asistente.apagado', ['motivo' => 'clave'], 'warning');
        }
    }

    /** Clave de la caché con la anotación del primer rechazo de clave. */
    public const CLAVE_RECHAZO_EN_CACHE = 'asistente:rechazo_de_clave';

    /** Verdadero si este rechazo es el primero de la ventana (queda anotado). Falso si ya había uno o la caché falla. */
    private function primerRechazoDeClave(): bool
    {
        try {
            return Cache::add(self::CLAVE_RECHAZO_EN_CACHE, 1, ConfigAsistente::disyuntorVentanaSegundos());
        } catch (Throwable) {
            return false;
        }
    }

    private function olvidarRechazoDeClave(): void
    {
        try {
            Cache::forget(self::CLAVE_RECHAZO_EN_CACHE);
        } catch (Throwable) {
            // Sin caché no hay anotación que borrar.
        }
    }

    private function cupo(): void
    {
        $ahora = Ventanas::ahora()->ahora;
        $antes = AlmacenEstado::leer($ahora);

        // Solo cambia algo si era la prueba de reapertura: vuelve a `abierto` por otra espera completa.
        if ($antes->estado !== 'prueba') {
            return;
        }

        $filas = AlmacenEstado::fila()
            ->where('estado', 'prueba')
            ->update([
                'estado' => 'abierto',
                'abierto_hasta' => Ventanas::sql($ahora->addSeconds(ConfigAsistente::disyuntorEsperaSegundos())),
                'prueba_vence_en' => null,
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'cupo',
            ]);

        if ($filas > 0) {
            AlmacenEstado::registrarCambio('prueba', 'abierto', 'cupo', $antes->fallasSeguidas, 'warning');
        }
    }

    private function inconclusa(): void
    {
        $ahora = Ventanas::ahora()->ahora;
        $antes = AlmacenEstado::leer($ahora);

        // Fuera de la prueba (cerrado, o abierto con una consulta tardía) no cambia nada.
        if ($antes->estado !== 'prueba') {
            return;
        }

        // Se libera: vuelve a `abierto` con el mismo abierto_hasta (vencido) y sin reserva.
        $filas = AlmacenEstado::fila()
            ->where('estado', 'prueba')
            ->update([
                'estado' => 'abierto',
                'prueba_vence_en' => null,
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'prueba_liberada',
            ]);

        if ($filas > 0) {
            AlmacenEstado::registrarCambio('prueba', 'abierto', 'prueba_liberada', $antes->fallasSeguidas, 'info');
        }
    }

    /** Solo las categorías que acepta la base (limite_cloudflare, por ejemplo, no se guarda). */
    private function categoriaValida(): ?string
    {
        return in_array($this->categoria, FilaEstado::CATEGORIAS_ERROR, true) ? $this->categoria : null;
    }
}
