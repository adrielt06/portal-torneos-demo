<?php

namespace App\Asistente\PruebaIa;

use App\Models\PruebaIa;

/**
 * Clasifica y valida lo que devolvió Cloudflare (contrato, secciones 6 y 7).
 * Auxiliar interno de ClienteCloudflare: no hace llamadas ni escribe logs.
 */
final class ValidadorRespuesta
{
    private const MAX_TEXTO = 4000;

    private const MAX_NOMBRES = 30;

    /** Evalúa una respuesta HTTP ya recibida. */
    public static function evaluar(int $http, string $cuerpo, int $ms): ResultadoPrueba
    {
        // Sin seguir redirecciones: cualquier 3xx es una respuesta inválida.
        if ($http >= 300 && $http < 400) {
            return new ResultadoPrueba('respuesta_invalida', $http, $ms);
        }

        $datos = self::decodificar($cuerpo);

        if ($http >= 400) {
            return new ResultadoPrueba(
                self::estadoDeError($http, $cuerpo),
                $http,
                $ms,
                estructuraRespuesta: is_array($datos) ? self::nombres(array_keys($datos)) : [],
            );
        }

        if ($http < 200 || $http >= 300) {
            return new ResultadoPrueba('respuesta_invalida', $http, $ms);
        }

        return self::evaluarExito($http, $cuerpo, $datos, $ms);
    }

    private static function estadoDeError(int $http, string $cuerpo): string
    {
        if ($http === 401 || $http === 403) {
            return 'clave';
        }
        if (self::indicaJsonModeNoCumplido($cuerpo)) {
            return 'json_mode_no_cumplido';
        }
        if ($http === 429) {
            return 'limite_cloudflare';
        }

        return $http >= 500 ? 'http_5xx' : 'http_4xx';
    }

    /** Detección reconocible del error de JSON Mode; el mensaje no se guarda. */
    private static function indicaJsonModeNoCumplido(string $cuerpo): bool
    {
        $texto = str_replace(["\u{2019}", "\u{2018}", '`'], "'", mb_substr($cuerpo, 0, 20000));

        return preg_match("/json\s*mode.{0,40}?(couldn'?t|could\s+not|can'?t|cannot|unable).{0,20}?met/isu", $texto) === 1;
    }

    private static function evaluarExito(int $http, string $cuerpo, mixed $datos, int $ms): ResultadoPrueba
    {
        if (! is_array($datos)) {
            // Cuerpo no JSON (o JSON que no es objeto): no hay forma que registrar.
            return new ResultadoPrueba('respuesta_invalida', $http, $ms, $datos === null ? null : 'ninguna');
        }

        // Solo dos formas: choices en la raíz o dentro de result.
        $contenedor = null;
        $forma = 'ninguna';
        if (array_key_exists('choices', $datos)) {
            $forma = 'raiz';
            $contenedor = $datos;
        } elseif (isset($datos['result']) && is_array($datos['result']) && array_key_exists('choices', $datos['result'])) {
            $forma = 'result';
            $contenedor = $datos['result'];
        }

        if ($contenedor === null) {
            $estado = self::indicaJsonModeNoCumplido($cuerpo) ? 'json_mode_no_cumplido' : 'respuesta_invalida';

            return new ResultadoPrueba($estado, $http, $ms, $forma, estructuraRespuesta: self::nombres(array_keys($datos)));
        }

        $primera = (is_array($contenedor['choices']) && isset($contenedor['choices'][0]) && is_array($contenedor['choices'][0]))
            ? $contenedor['choices'][0] : null;
        $mensaje = ($primera !== null && isset($primera['message']) && is_array($primera['message'])) ? $primera['message'] : null;
        $usage = (isset($contenedor['usage']) && is_array($contenedor['usage'])) ? $contenedor['usage'] : [];

        $comunes = [
            'http' => $http,
            'ms' => $ms,
            'formaRespuesta' => $forma,
            'finishReason' => self::finishReason($primera['finish_reason'] ?? null),
            'tokensEntrada' => self::entero($usage['prompt_tokens'] ?? null),
            'tokensSalida' => self::entero($usage['completion_tokens'] ?? null),
            'tokensTotal' => self::entero($usage['total_tokens'] ?? null),
            'tokensRazonamiento' => self::entero(
                is_array($usage['completion_tokens_details'] ?? null) ? ($usage['completion_tokens_details']['reasoning_tokens'] ?? null) : null
            ),
            'estructuraRespuesta' => self::estructura($datos, $forma === 'result' ? $contenedor : null, $mensaje, $usage),
        ];

        $contenido = $mensaje['content'] ?? null;
        if (! is_string($contenido) || trim($contenido) === '') {
            return new ResultadoPrueba(...['estado' => 'respuesta_invalida'] + $comunes);
        }

        [$jsonValido, $esquemaOk, $cita] = self::validarContenido($contenido);
        $ok = $jsonValido && $esquemaOk;

        return new ResultadoPrueba(...[
            'estado' => $ok ? PruebaIa::ESTADO_OK : 'respuesta_invalida',
            'jsonValido' => $jsonValido,
            'esquemaOk' => $esquemaOk,
            'citaEsperada' => $cita,
            'textoRespuesta' => mb_substr($contenido, 0, self::MAX_TEXTO),
        ] + $comunes);
    }

    /**
     * JSON puro con exactamente respuesta, articulo y no_se.
     *
     * @return array{0: bool, 1: bool, 2: bool}  json_valido, esquema_ok, cita_esperada
     */
    private static function validarContenido(string $contenido): array
    {
        $objeto = json_decode($contenido, false, 32);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [false, false, false];
        }
        if (! $objeto instanceof \stdClass) {
            return [true, false, false];
        }

        $campos = get_object_vars($objeto);
        $articulo = $campos['articulo'] ?? null;
        $cita = is_int($articulo) && $articulo === 2;

        $claves = array_keys($campos);
        sort($claves);
        $esquema = $claves === ['articulo', 'no_se', 'respuesta']
            && is_string($campos['respuesta'])
            && trim($campos['respuesta']) !== ''
            && mb_strlen($campos['respuesta']) <= 400
            && is_int($articulo)
            && is_bool($campos['no_se']);

        return [true, $esquema, $cita];
    }

    private static function finishReason(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (is_string($valor) && in_array($valor, PruebaIa::FINISH_REASONS, true)) {
            return $valor;
        }

        return 'otro';
    }

    /** Solo enteros no negativos; nunca se estima. */
    private static function entero(mixed $valor): ?int
    {
        return is_int($valor) && $valor >= 0 ? $valor : null;
    }

    private static function decodificar(string $cuerpo): mixed
    {
        $datos = json_decode($cuerpo, true, 32);

        return json_last_error() === JSON_ERROR_NONE ? $datos : null;
    }

    /**
     * Nombres de claves: primer nivel, message y usage (dos niveles). Nunca valores.
     *
     * @param  array<mixed>  $datos
     * @param  array<mixed>|null  $result
     * @param  array<mixed>|null  $mensaje
     * @param  array<mixed>  $usage
     * @return list<string>
     */
    private static function estructura(array $datos, ?array $result, ?array $mensaje, array $usage): array
    {
        $claves = array_keys($datos);
        if ($result !== null) {
            array_push($claves, ...array_keys($result));
        }
        if ($mensaje !== null) {
            array_push($claves, ...array_keys($mensaje));
        }
        array_push($claves, ...array_keys($usage));
        foreach ($usage as $sub) {
            if (is_array($sub)) {
                array_push($claves, ...array_keys($sub));
            }
        }

        return self::nombres($claves);
    }

    /**
     * Solo letras, números y guiones bajos, hasta 40 caracteres y 30 nombres, sin repetir.
     *
     * @param  array<mixed>  $claves
     * @return list<string>
     */
    private static function nombres(array $claves): array
    {
        $salida = [];
        foreach ($claves as $clave) {
            if (is_string($clave) && preg_match('/^[A-Za-z0-9_]{1,40}$/', $clave) === 1 && ! in_array($clave, $salida, true)) {
                $salida[] = $clave;
                if (count($salida) >= self::MAX_NOMBRES) {
                    break;
                }
            }
        }

        return $salida;
    }
}
