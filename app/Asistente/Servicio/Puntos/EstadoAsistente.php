<?php

namespace App\Asistente\Servicio\Puntos;

use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\Estado\AlmacenEstado;
use App\Asistente\Servicio\Estado\EntradaAlAsistente;
use App\Asistente\Servicio\Estado\LecturaEstado;
use App\Asistente\Servicio\Ventanas;
use App\Logging\Registro;
use Carbon\CarbonImmutable;

/**
 * Paso 4 del recorrido (contrato asistente-proteccion, 3.1 a 3.7): estado del asistente con
 * interruptor manual, apagado por clave y disyuntor, guardado en la fila única `estado_asistente`.
 *
 * Todo cambio es una sentencia atómica con condición (compare-and-set). Nunca abre una transacción
 * ni deja un bloqueo mientras se espera a Cloudflare. Las horas salen de Ventanas::ahora().
 * No mira ASISTENTE_HABILITADO (eso lo decide el controlador en el paso 3).
 *
 * Una falla de la base lanza la excepción: el controlador la responde como `base_no_disponible`.
 */
class EstadoAsistente
{
    /**
     * Solo lectura (páginas y panel). Nunca reserva la prueba de reapertura ni llama a la IA.
     * Si la fila no existe, la crea en `cerrado`.
     */
    public function leer(): LecturaEstado
    {
        return AlmacenEstado::leer(Ventanas::ahora()->ahora);
    }

    /**
     * Solo lectura: motivo público por el que no está disponible, o null. No reserva nada.
     * El apagado por clave sale como `apagado_manual` (3.7). Con la espera cumplida devuelve null.
     *
     * @return string|null `apagado_manual` o `disyuntor_abierto`; null si está disponible.
     */
    public function motivoNoDisponible(): ?string
    {
        return $this->leer()->motivoPublico();
    }

    /**
     * Paso 4 de POST /asistente/consultas: SOLO LEE, nunca reserva. Si no está disponible (apagado,
     * espera vigente o prueba vigente) devuelve el 503 con su motivo y Retry-After. Con la espera
     * vencida deja pasar sin marca (`pruebaPosible`): el paso 7 bis reserva la prueba.
     */
    public function leerEntrada(): EntradaAlAsistente
    {
        $lectura = AlmacenEstado::leer(Ventanas::ahora()->ahora);

        if ($lectura->causa() !== null) {
            return EntradaAlAsistente::noDisponible($lectura);
        }

        return $lectura->puedeIntentarPrueba() ? EntradaAlAsistente::pruebaPosible() : EntradaAlAsistente::normal();
    }

    /**
     * Paso 7 bis (después del filtro, antes de reservar los topes). Vuelve a comprobar el estado:
     * si ya está cerrado, sigue sin marca; si está apagado o hay una prueba vigente, devuelve el
     * 503 que corresponde; si la espera terminó, intenta reservar la prueba con un UPDATE atómico
     * (solo una consulta la gana; quien pierde recibe disyuntor_abierto con Retry-After 5).
     * Con el interruptor o la clave apagados no hay prueba.
     */
    public function reservarPrueba(): EntradaAlAsistente
    {
        for ($intento = 0; $intento < 2; $intento++) {
            $ahora = Ventanas::ahora()->ahora;
            $lectura = AlmacenEstado::leer($ahora);

            if ($lectura->causa() !== null) {
                return EntradaAlAsistente::noDisponible($lectura);
            }

            if (! $lectura->puedeIntentarPrueba()) {
                return EntradaAlAsistente::normal();
            }

            $marca = $this->intentarReserva($lectura, $ahora);
            if ($marca !== null) {
                return EntradaAlAsistente::prueba($marca);
            }
            // Otra consulta ganó o el estado cambió: se vuelve a leer una vez.
        }

        return EntradaAlAsistente::pruebaEnCurso();
    }

    /**
     * Devuelve la prueba a `abierto` sin cambiar abierto_hasta (sigue vencido) cuando la consulta
     * con marca terminó SIN llamar a Cloudflare. Solo actúa si la reserva sigue siendo la suya
     * (misma marca): si venció y otra consulta la tomó, no la pisa.
     *
     * @param  string|null  $marca  EntradaAlAsistente::$marcaPrueba; null no hace nada.
     * @return bool true si la liberó.
     */
    public function liberarPrueba(?string $marca): bool
    {
        if ($marca === null) {
            return false;
        }

        $ahora = Ventanas::ahora()->ahora;
        $lectura = AlmacenEstado::leer($ahora);

        $filas = AlmacenEstado::fila()
            ->where('estado', 'prueba')
            ->where('prueba_vence_en', '=', $marca)
            ->update([
                'estado' => 'abierto',
                'prueba_vence_en' => null,
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'prueba_liberada',
            ]);

        if ($filas > 0) {
            AlmacenEstado::registrarCambio('prueba', 'abierto', 'prueba_liberada', $lectura->fallasSeguidas, 'info');
        }

        return $filas > 0;
    }

    /**
     * Interruptor del panel: apagado_manual = verdadero.
     *
     * @return bool false si ya estaba apagado (no es un error).
     */
    public function apagarManualmente(): bool
    {
        $ahora = Ventanas::ahora()->ahora;
        AlmacenEstado::leer($ahora);

        $filas = AlmacenEstado::fila()
            ->where('apagado_manual', false)
            ->update([
                'apagado_manual' => true,
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'apagado_manual',
            ]);

        if ($filas > 0) {
            Registro::evento('asistente.apagado', ['motivo' => 'manual'], 'warning');
        }

        return $filas > 0;
    }

    /**
     * Interruptor del panel: apagado_manual y apagado_por_clave en falso, disyuntor cerrado con la
     * racha en cero. No cambia ASISTENTE_HABILITADO ni prueba la clave.
     *
     * @return bool false si ya estaba todo encendido y el disyuntor cerrado y sin racha.
     */
    public function encenderManualmente(): bool
    {
        $ahora = Ventanas::ahora()->ahora;
        AlmacenEstado::leer($ahora);

        $filas = AlmacenEstado::fila()
            ->where(function ($q): void {
                $q->where('apagado_manual', true)
                    ->orWhere('apagado_por_clave', true)
                    ->orWhere('estado', '<>', 'cerrado')
                    ->orWhere('fallas_seguidas', '>', 0)
                    ->orWhereNotNull('primera_falla_en');
            })
            ->update([
                'apagado_manual' => false,
                'apagado_por_clave' => false,
                'estado' => 'cerrado',
                'fallas_seguidas' => 0,
                'primera_falla_en' => null,
                'abierto_hasta' => null,
                'prueba_vence_en' => null,
                'cambiado_en' => Ventanas::sql($ahora),
                'motivo_cambio' => 'encendido_manual',
            ]);

        if ($filas > 0) {
            Registro::evento('asistente.encendido', ['motivo' => 'manual'], 'info');
        }

        return $filas > 0;
    }

    /**
     * UPDATE único: solo gana si, en ese instante, la fila sigue permitiendo la prueba.
     *
     * @return string|null La marca (hora de vencimiento de la reserva) si ganó; null si no.
     */
    private function intentarReserva(LecturaEstado $lectura, CarbonImmutable $ahora): ?string
    {
        $limite = Ventanas::sql($ahora);
        $marca = Ventanas::sql($ahora->addSeconds(ConfigAsistente::SEGUNDOS_EN_CURSO));
        $motivo = $lectura->estado === 'prueba' ? 'prueba_vencida' : 'prueba_iniciada';

        $filas = AlmacenEstado::fila()
            ->where('apagado_manual', false)
            ->where('apagado_por_clave', false)
            ->where(function ($q) use ($limite): void {
                $q->where(function ($q) use ($limite): void {
                    $q->where('estado', 'abierto')->where('abierto_hasta', '<=', $limite);
                })->orWhere(function ($q) use ($limite): void {
                    $q->where('estado', 'prueba')->where('prueba_vence_en', '<=', $limite);
                });
            })
            ->update([
                'estado' => 'prueba',
                'prueba_vence_en' => $marca,
                'cambiado_en' => $limite,
                'motivo_cambio' => $motivo,
            ]);

        if ($filas === 0) {
            return null;
        }

        AlmacenEstado::registrarCambio($lectura->estado, 'prueba', $motivo, $lectura->fallasSeguidas, 'info');

        return $marca;
    }
}
