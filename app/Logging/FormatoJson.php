<?php

namespace App\Logging;

use DateTimeZone;
use Monolog\Formatter\FormatterInterface;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Una línea JSON por evento, solo con los campos permitidos de cada evento.
 * El mensaje del registro es el nombre del evento; lo demás del contexto se descarta.
 */
final class FormatoJson implements FormatterInterface
{
    private const PERMITIDOS = [
        'app.arranque' => ['cuentas_prueba', 'ms'],
        'http.solicitud' => ['metodo', 'ruta', 'http', 'ms'],
        'sesion.registro' => ['resultado', 'motivo', 'usuario'],
        'sesion.ingreso' => ['resultado', 'motivo', 'usuario'],
        'sesion.salida' => ['resultado', 'motivo', 'usuario'],
        'amistad.enviar' => ['resultado', 'motivo', 'usuario'],
        'amistad.aceptar' => ['resultado', 'motivo', 'usuario'],
        'amistad.rechazar' => ['resultado', 'motivo', 'usuario'],
        'amistad.cancelar' => ['resultado', 'motivo', 'usuario'],
        'amistad.eliminar' => ['resultado', 'motivo', 'usuario'],
        'amistad.bloquear' => ['resultado', 'motivo', 'usuario'],
        'amistad.desbloquear' => ['resultado', 'motivo', 'usuario'],
        'inscripcion.crear' => ['resultado', 'motivo', 'usuario', 'torneo'],
        'inscripcion.baja' => ['resultado', 'motivo', 'usuario', 'torneo'],
        'inscripcion.salir' => ['resultado', 'motivo', 'usuario', 'torneo'],
        // Contrato panel-administrador.md, sección 9. Nunca textos de torneos, reglamentos ni motivos.
        'admin.torneo' => ['accion', 'resultado', 'motivo', 'usuario', 'torneo'],
        // Contrato publicaciones.md, sección 11. Nunca título, texto, fecha, torneo, clave ni número de la publicación.
        'admin.publicacion' => ['accion', 'resultado', 'motivo', 'usuario', 'tipo'],
        // Contrato perfil-e-historial.md, sección 6. Nunca apodos ni correos.
        'perfil.apodo' => ['resultado', 'motivo', 'usuario'],
        'estado.consulta' => ['base', 'ms', 'reutilizado'],
        'error.excepcion' => ['clase', 'archivo', 'linea'],
        'ia.prueba' => [
            'origen', 'modelo', 'variante', 'payload', 'estado', 'http', 'ms', 'forma_respuesta',
            'finish_reason', 'json_valido', 'esquema_ok', 'cita_esperada', 'tokens_entrada',
            'tokens_salida', 'tokens_total', 'tokens_razonamiento', 'estructura_respuesta',
            'llamadas_usadas', 'tope',
        ],
        'ia.prueba_rechazada' => ['variante', 'motivo'],
        // Contrato reglamentos-y-asistente.md, sección 11.3. Nunca: pregunta, respuesta, usuario, IP, claves.
        'asistente.consulta' => [
            'origen', 'modelo', 'torneo', 'reglamento_version', 'modo', 'por_admin', 'payload', 'estado',
            'resultado', 'motivo_validacion', 'llamadas', 'reintento', 'http', 'ms', 'forma_respuesta',
            'finish_reason', 'json_valido', 'esquema_ok', 'cita_valida', 'cifras_ok', 'citas',
            'tokens_entrada', 'tokens_salida', 'tokens_total', 'tokens_razonamiento', 'neuronas',
            'estructura_respuesta', 'usadas_cuenta_dia', 'usadas_sitio_dia', 'usadas_sitio_mes',
        ],
        // `causa` solo con motivo `no_disponible` (contrato asistente-proteccion.md, sección 6).
        'asistente.consulta_rechazada' => ['motivo', 'http', 'causa'],
        'asistente.consentimiento' => ['resultado', 'version'],
        // Contrato asistente-proteccion.md, sección 6. Nunca un usuario, la pregunta ni mensajes de excepción.
        'asistente.estado' => ['de', 'a', 'motivo', 'fallas'],
        'asistente.apagado' => ['motivo'],
        // D-092: primer rechazo de clave.
        'asistente.clave_rechazada' => ['ventana_segundos'],
        'asistente.encendido' => ['motivo'],
        'asistente.interruptor' => ['accion', 'cambio'],
    ];

    public function format(LogRecord $record): string
    {
        $evento = $record->message;
        $campos = self::PERMITIDOS[$evento] ?? null;

        $solicitud = $record->context['solicitud'] ?? null;
        $linea = [
            'ts' => $record->datetime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'nivel' => self::nivel($record->level),
            // Un mensaje que no es un evento conocido se reduce a una línea sin datos.
            'evento' => $campos === null ? 'app.otro' : $evento,
            'solicitud' => is_string($solicitud) && preg_match('/\A[A-Za-z0-9-]{1,40}\z/', $solicitud) === 1
                ? $solicitud
                : Contexto::solicitud(),
        ];

        foreach ($campos ?? [] as $campo) {
            if (array_key_exists($campo, $record->context)) {
                $linea[$campo] = self::limpiar($record->context[$campo]);
            }
        }

        $json = json_encode(
            $linea,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        return ($json === false ? '{"evento":"app.otro"}' : $json)."\n";
    }

    public function formatBatch(array $records): string
    {
        return implode('', array_map($this->format(...), $records));
    }

    private static function nivel(Level $nivel): string
    {
        return match (true) {
            $nivel->value >= Level::Error->value => 'error',
            $nivel->value >= Level::Warning->value => 'warning',
            default => 'info',
        };
    }

    /**
     * Solo valores simples (o listas de ellos, hasta cuatro niveles). Un objeto nunca pasa.
     */
    private static function limpiar(mixed $valor, int $nivel = 0): mixed
    {
        if (is_string($valor)) {
            return mb_substr($valor, 0, 200);
        }

        if (is_int($valor) || is_float($valor) || is_bool($valor) || $valor === null) {
            return $valor;
        }

        if (is_array($valor) && $nivel < 4) {
            $limpio = [];
            foreach ($valor as $clave => $item) {
                $limpio[is_int($clave) ? $clave : mb_substr((string) $clave, 0, 60)] = self::limpiar($item, $nivel + 1);
            }

            return $limpio;
        }

        return null;
    }
}
