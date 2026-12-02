<?php

namespace App\Asistente\Consulta;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente de la consulta al asistente (contrato reglamentos-y-asistente.md, secciones 8 y 9).
 *
 * - Una sola llamada por invocación, sin reintentos internos y sin redirecciones.
 *   El único reintento del contrato (9.2) lo decide backend con `conexionRapida()`.
 * - Dirección, modelo, instrucciones, máximo de salida y razonamiento son fijos acá o en config;
 *   la persona solo aporta la pregunta.
 * - Nunca lanza excepciones: todo fallo se vuelve un ResultadoConsulta.
 * - No toca la base, no abre transacciones, no escribe logs.
 */
final class ClienteAsistente
{
    public const MODELO = '@cf/google/gemma-4-26b-a4b-it';

    /** Espera total de toda la operación en el servidor, en segundos (9.1). */
    public const TIEMPO_TOTAL = 20;

    public const TIEMPO_CONEXION = 5;

    private const BASE = 'https://api.cloudflare.com/client/v4/accounts/';

    /**
     * Hace la llamada y devuelve siempre un resultado.
     *
     * @param  Modo|string  $modo  Modo efectivo (ya resuelto por backend). Un texto inválido no llama.
     * @param  float  $tiempoDisponible  Segundos que quedan de los 20 s de la operación (para el 2.º intento, lo que reste). Nunca supera 20.
     */
    public function consultar(
        Modo|string $modo,
        ReglamentoEnviado $reglamento,
        string $pregunta,
        float $tiempoDisponible = self::TIEMPO_TOTAL,
    ): ResultadoConsulta {
        $inicio = hrtime(true);
        $ms = static fn (): int => (int) round((hrtime(true) - $inicio) / 1_000_000);
        $modoValido = Modo::desde($modo) ?? Modo::C;
        $pedido = null;

        try {
            if (Modo::desde($modo) === null) {
                return self::local(ResultadoConsulta::CAUSA_SIN_CONFIGURACION, 'conexion', $modoValido, [], $ms());
            }
            $pedido = new PedidoAsistente($modoValido, $reglamento, $pregunta);
            $payload = $pedido->payloadParaLog();

            $cuenta = config('services.workers_ai.account_id');
            $token = config('services.workers_ai.token');
            if (! is_string($cuenta) || $cuenta === '' || ! is_string($token) || $token === '') {
                return self::local(ResultadoConsulta::CAUSA_SIN_CONFIGURACION, 'conexion', $modoValido, $payload, $ms());
            }

            $tiempo = min((float) self::TIEMPO_TOTAL, $tiempoDisponible);
            if ($tiempo < 0.5) {
                return self::local(ResultadoConsulta::CAUSA_SIN_TIEMPO, 'timeout', $modoValido, $payload, $ms());
            }

            $url = self::BASE.rawurlencode($cuenta).'/ai/run/'.self::MODELO;

            try {
                $respuesta = Http::withToken($token)
                    ->acceptJson()
                    ->timeout($tiempo)
                    ->connectTimeout(min((float) self::TIEMPO_CONEXION, $tiempo))
                    ->withOptions(['allow_redirects' => false])
                    ->post($url, $pedido->cuerpo());
            } catch (Throwable $e) {
                // El mensaje se usa solo para distinguir tiempo de conexión y nunca sale de acá.
                $categoria = self::esTiempo($e, $ms(), $tiempo) ? 'timeout' : 'conexion';

                return ValidadorConsulta::error($categoria, [
                    'modo' => $modoValido->value, 'payloadLog' => $payload, 'ms' => $ms(),
                ]);
            }

            return ValidadorConsulta::evaluar($respuesta->status(), (string) $respuesta->body(), $ms(), $pedido);
        } catch (Throwable) {
            // Fallo interno después de enviar (o al armar): sin texto de la excepción.
            return self::local(
                ResultadoConsulta::CAUSA_ERROR_INTERNO,
                'respuesta_invalida',
                $modoValido,
                $pedido?->payloadParaLog() ?? [],
                $ms(),
                $pedido !== null,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function local(string $causa, string $categoria, Modo $modo, array $payload, int $ms, bool $enviada = false): ResultadoConsulta
    {
        return ValidadorConsulta::error($categoria, [
            'modo' => $modo->value,
            'payloadLog' => $payload,
            'ms' => $ms,
            'llamadasEnviadas' => $enviada ? 1 : 0,
            'causaLocal' => $causa,
        ]);
    }

    private static function esTiempo(Throwable $e, int $ms, float $tiempo): bool
    {
        if (! $e instanceof ConnectionException) {
            return false;
        }

        return $ms >= (int) floor($tiempo * 1000)
            || preg_match('/cURL error 28|timed out|timeout/i', $e->getMessage()) === 1;
    }
}
