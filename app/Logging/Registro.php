<?php

namespace App\Logging;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Único punto por donde la aplicación escribe eventos. Una falla al escribir
 * el log nunca rompe el pedido.
 */
final class Registro
{
    /**
     * @param  array<string, mixed>  $campos  Solo salen los permitidos para ese evento.
     */
    public static function evento(string $evento, array $campos = [], string $nivel = 'info'): void
    {
        try {
            Log::log($nivel, $evento, $campos);
        } catch (Throwable) {
            // Sin log, el pedido sigue.
        }
    }

    /**
     * Eventos sesion.registro, sesion.ingreso y sesion.salida.
     */
    public static function sesion(string $tipo, string $resultado, ?string $motivo = null, ?int $usuario = null): void
    {
        self::evento('sesion.'.$tipo, array_filter([
            'resultado' => $resultado,
            'motivo' => $motivo,
            'usuario' => $usuario,
        ], fn ($valor) => $valor !== null), $resultado === 'bloqueado' ? 'warning' : 'info');
    }

    /**
     * Evento ia.prueba: una línea por llamada enviada a Cloudflare. Solo los campos del contrato
     * (nunca textos de pregunta o respuesta, claves, cuenta ni mensajes de error).
     *
     * @param  array<string, mixed>  $campos
     */
    public static function iaPrueba(array $campos, string $nivel = 'info'): void
    {
        self::evento('ia.prueba', ['solicitud' => Contexto::solicitud()] + $campos, $nivel);
    }

    /**
     * Evento ia.prueba_rechazada. La variante solo sale si es A, B o C.
     */
    public static function iaPruebaRechazada(mixed $variante, string $motivo): void
    {
        self::evento('ia.prueba_rechazada', [
            'solicitud' => Contexto::solicitud(),
            'variante' => in_array($variante, ['A', 'B', 'C'], true) ? $variante : null,
            'motivo' => $motivo,
        ], 'warning');
    }

    /**
     * Evento asistente.consulta: una línea por consulta enviada a Cloudflare (contrato, 11.3).
     * El nivel es info si terminó en una respuesta del proveedor y warning si fue un error.
     *
     * @param  array<string, mixed>  $campos
     */
    public static function asistenteConsulta(array $campos, string $nivel): void
    {
        self::evento('asistente.consulta', ['solicitud' => Contexto::solicitud()] + $campos, $nivel);
    }

    /**
     * Evento asistente.consulta_rechazada: rechazo antes de llamar, o consulta repetida.
     * Motivos de protección: filtro_datos_personales, filtro_instrucciones y filtro_fuera_de_alcance.
     * `causa` (apagado_manual, apagado_por_clave o disyuntor_abierto) solo con motivo no_disponible.
     */
    public static function asistenteRechazada(string $motivo, int $http, ?string $causa = null): void
    {
        $campos = [
            'solicitud' => Contexto::solicitud(),
            'motivo' => $motivo,
            'http' => $http,
        ];
        if ($causa !== null) {
            $campos['causa'] = $causa;
        }

        self::evento('asistente.consulta_rechazada', $campos, 'warning');
    }

    /**
     * Evento asistente.interruptor: cada POST aceptado de /admin/asistente/{apagar,encender}.
     * Sin usuario (contrato asistente-proteccion.md, sección 6).
     *
     * @param  string  $accion  apagar o encender.
     * @param  bool  $cambio  false si ya estaba así.
     */
    public static function asistenteInterruptor(string $accion, bool $cambio): void
    {
        self::evento('asistente.interruptor', [
            'solicitud' => Contexto::solicitud(),
            'accion' => $accion,
            'cambio' => $cambio,
        ], 'info');
    }

    /**
     * Evento asistente.consentimiento. Sin usuario.
     */
    public static function asistenteConsentimiento(string $resultado, string $version): void
    {
        self::evento('asistente.consentimiento', [
            'solicitud' => Contexto::solicitud(),
            'resultado' => $resultado,
            'version' => $version,
        ], 'info');
    }

    /**
     * Excepción no controlada: solo clase, archivo y línea. Nunca el mensaje, la consulta
     * SQL, los valores ni la traza.
     */
    public static function excepcion(Throwable $e): void
    {
        self::evento('error.excepcion', [
            'clase' => strtok($e::class, "\0"),
            'archivo' => basename($e->getFile()),
            'linea' => $e->getLine(),
        ], 'error');
    }
}
