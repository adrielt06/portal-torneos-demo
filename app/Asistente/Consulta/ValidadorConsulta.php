<?php

namespace App\Asistente\Consulta;

/**
 * Clasifica y valida lo que devolvió Cloudflare (contrato, sección 8.4).
 * No hace llamadas, no escribe logs y no guarda texto del modelo salvo la respuesta
 * validada de `respuesta_con_cita`. El razonamiento se descarta: solo se ve el nombre del campo.
 */
final class ValidadorConsulta
{
    private const MAX_NOMBRES = 30;

    private const MAX_RESPUESTA = 400;

    /** Evalúa una respuesta HTTP ya recibida. */
    public static function evaluar(int $http, string $cuerpo, int $ms, PedidoAsistente $pedido): ResultadoConsulta
    {
        $base = ['modo' => $pedido->modo->value, 'payloadLog' => $pedido->payloadParaLog(), 'http' => $http, 'ms' => $ms];

        // Sin seguir redirecciones: cualquier 3xx es una respuesta inválida.
        if ($http >= 300 && $http < 400) {
            return self::error('respuesta_invalida', $base);
        }

        $datos = self::decodificar($cuerpo);

        if ($http >= 400) {
            return self::error(self::categoriaDeError($http, $cuerpo), $base + [
                'estructuraRespuesta' => is_array($datos) ? self::nombres(array_keys($datos)) : [],
            ]);
        }

        if ($http < 200 || $http >= 300) {
            return self::error('respuesta_invalida', $base);
        }

        return self::evaluarExito($cuerpo, $datos, $base, $pedido->reglamento);
    }

    /**
     * @param  array<string, mixed>  $campos
     */
    public static function error(string $categoria, array $campos, ?string $motivo = null): ResultadoConsulta
    {
        return new ResultadoConsulta(...['tipo' => ResultadoConsulta::ERROR, 'categoriaError' => $categoria, 'motivoValidacion' => $motivo] + $campos);
    }

    private static function categoriaDeError(int $http, string $cuerpo): string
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

    /** Detección reconocible del error de JSON Mode; el mensaje no se guarda ni se registra. */
    private static function indicaJsonModeNoCumplido(string $cuerpo): bool
    {
        $texto = str_replace(["\u{2019}", "\u{2018}", '`'], "'", mb_substr(mb_scrub($cuerpo, 'UTF-8'), 0, 20000));

        return preg_match("/json\s*mode.{0,40}?(couldn'?t|could\s+not|can'?t|cannot|unable).{0,20}?met/isu", $texto) === 1;
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private static function evaluarExito(string $cuerpo, mixed $datos, array $base, ReglamentoEnviado $reglamento): ResultadoConsulta
    {
        if (! is_array($datos)) {
            return self::error('respuesta_invalida', $base + ['formaRespuesta' => 'ninguna']);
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
            $categoria = self::indicaJsonModeNoCumplido($cuerpo) ? 'json_mode_no_cumplido' : 'respuesta_invalida';

            return self::error($categoria, $base + [
                'formaRespuesta' => $forma,
                'estructuraRespuesta' => self::nombres(array_keys($datos)),
            ]);
        }

        $primera = (is_array($contenedor['choices']) && isset($contenedor['choices'][0]) && is_array($contenedor['choices'][0]))
            ? $contenedor['choices'][0] : null;
        $mensaje = ($primera !== null && isset($primera['message']) && is_array($primera['message'])) ? $primera['message'] : null;
        $usage = (isset($contenedor['usage']) && is_array($contenedor['usage'])) ? $contenedor['usage'] : [];

        $comunes = $base + [
            'formaRespuesta' => $forma,
            'finishReason' => self::finishReason($primera['finish_reason'] ?? null),
            'tokensEntrada' => self::entero($usage['prompt_tokens'] ?? null),
            'tokensSalida' => self::entero($usage['completion_tokens'] ?? null),
            'tokensTotal' => self::entero($usage['total_tokens'] ?? null),
            'tokensRazonamiento' => self::entero(
                is_array($usage['completion_tokens_details'] ?? null) ? ($usage['completion_tokens_details']['reasoning_tokens'] ?? null) : null
            ),
            'neuronas' => self::neuronas($usage['neurons'] ?? null),
            'estructuraRespuesta' => self::estructura($datos, $forma === 'result' ? $contenedor : null, $mensaje, $usage),
        ];

        // reasoning_content y similares no se leen: solo cuenta message.content.
        $contenido = $mensaje['content'] ?? null;
        if (! is_string($contenido) || trim($contenido) === '') {
            return self::error('respuesta_invalida', $comunes);
        }

        return self::evaluarContenido($contenido, $comunes, $reglamento);
    }

    /**
     * @param  array<string, mixed>  $comunes
     */
    private static function evaluarContenido(string $contenido, array $comunes, ReglamentoEnviado $reglamento): ResultadoConsulta
    {
        $objeto = json_decode($contenido, false, 32);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return self::error('respuesta_invalida', $comunes + ['jsonValido' => false, 'esquemaOk' => false], 'esquema');
        }

        $formato = self::validarFormato($objeto);
        if ($formato === null) {
            return self::error('respuesta_invalida', $comunes + ['jsonValido' => true, 'esquemaOk' => false], 'esquema');
        }
        $comunes += ['jsonValido' => true, 'esquemaOk' => true];

        // Con no_se verdadero se ignoran la respuesta y los artículos; no se devuelve texto del modelo.
        if ($formato['no_se']) {
            return new ResultadoConsulta(...['tipo' => ResultadoConsulta::NO_SE] + $comunes);
        }

        $articulos = $formato['articulos'];

        // 1. Lista de 1 a 3 sin repetir. No se recorta ni se corrige.
        if (count($articulos) < 1 || count($articulos) > 3 || count(array_unique($articulos)) !== count($articulos)) {
            return new ResultadoConsulta(...[
                'tipo' => ResultadoConsulta::NO_VERIFICADA, 'motivoValidacion' => 'citas_invalidas', 'citaValida' => false,
            ] + $comunes);
        }

        // 2. Todos existen en el reglamento enviado.
        $existentes = $reglamento->numeros();
        foreach ($articulos as $numero) {
            if (! in_array($numero, $existentes, true)) {
                return new ResultadoConsulta(...[
                    'tipo' => ResultadoConsulta::NO_VERIFICADA, 'motivoValidacion' => 'cita_inexistente', 'citaValida' => false,
                ] + $comunes);
            }
        }
        sort($articulos);

        // 3. Cifras respaldadas por alguno de los artículos citados.
        if (! self::cifrasRespaldadas($formato['respuesta'], $articulos, $reglamento)) {
            return new ResultadoConsulta(...[
                'tipo' => ResultadoConsulta::NO_VERIFICADA, 'motivoValidacion' => 'cifra_no_respaldada',
                'citaValida' => true, 'cifrasOk' => false,
            ] + $comunes);
        }

        return new ResultadoConsulta(...[
            'tipo' => ResultadoConsulta::RESPUESTA_CON_CITA,
            'respuestaTexto' => $formato['respuesta'],
            'articulosCitados' => $articulos,
            'cantidadCitas' => count($articulos),
            'citaValida' => true,
            'cifrasOk' => true,
        ] + $comunes);
    }

    /**
     * JSON puro con exactamente respuesta (texto, hasta 400), articulos (lista de enteros) y no_se (booleano).
     *
     * @return array{respuesta: string, articulos: list<int>, no_se: bool}|null  null si el formato no se cumple.
     */
    private static function validarFormato(mixed $objeto): ?array
    {
        if (! $objeto instanceof \stdClass) {
            return null;
        }

        $campos = get_object_vars($objeto);
        $claves = array_map('strval', array_keys($campos));
        sort($claves);
        if ($claves !== ['articulos', 'no_se', 'respuesta']) {
            return null;
        }

        $respuesta = $campos['respuesta'];
        $articulos = $campos['articulos'];
        $noSe = $campos['no_se'];

        if (! is_string($respuesta) || mb_strlen($respuesta) > self::MAX_RESPUESTA || ! is_bool($noSe) || ! is_array($articulos)) {
            return null;
        }
        foreach ($articulos as $elemento) {
            if (! is_int($elemento)) {
                return null;
            }
        }
        if (! $noSe && trim($respuesta) === '') {
            return null;
        }

        return ['respuesta' => $respuesta, 'articulos' => array_values($articulos), 'no_se' => $noSe];
    }

    /**
     * Cada cifra de la respuesta tiene que estar en el texto de alguno de los artículos
     * citados, o ser el número de uno de ellos.
     *
     * @param  list<int>  $citados
     */
    private static function cifrasRespaldadas(string $respuesta, array $citados, ReglamentoEnviado $reglamento): bool
    {
        $permitidas = [];
        foreach ($citados as $numero) {
            $permitidas[(string) $numero] = true;
            $articulo = $reglamento->articulo($numero);
            if ($articulo !== null) {
                foreach (ExtractorCifras::extraer($articulo['texto']) as $cifra) {
                    $permitidas[$cifra] = true;
                }
            }
        }

        foreach (ExtractorCifras::extraer($respuesta) as $cifra) {
            if (! isset($permitidas[$cifra])) {
                return false;
            }
        }

        return true;
    }

    private static function finishReason(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (is_string($valor) && in_array($valor, ['stop', 'length', 'tool_calls', 'content_filter', 'function_call'], true)) {
            return $valor;
        }

        return 'otro';
    }

    /** Solo enteros no negativos; nunca se estima. */
    private static function entero(mixed $valor): ?int
    {
        return is_int($valor) && $valor >= 0 ? $valor : null;
    }

    /**
     * Neuronas (D-072): solo un número JSON (int o float) finito, >= 0 y < 100.000.000,
     * redondeado una vez a 4 decimales. Texto, booleano, lista, objeto, negativo, NaN,
     * infinito, fuera de rango o ausente dan null. Nunca se estima ni se convierte.
     */
    private static function neuronas(mixed $valor): ?float
    {
        if (! is_int($valor) && ! is_float($valor)) {
            return null;
        }

        $numero = (float) $valor;
        if (! is_finite($numero) || $numero < 0 || $numero >= 100000000) {
            return null;
        }

        $redondeado = round($numero, 4);

        // Un valor que al redondear llega a 100.000.000 tampoco entra en numeric(12,4).
        return $redondeado < 100000000 ? $redondeado : null;
    }

    private static function decodificar(string $cuerpo): mixed
    {
        $datos = json_decode($cuerpo, true, 32);

        return json_last_error() === JSON_ERROR_NONE ? $datos : null;
    }

    /**
     * Nombres de claves: primer nivel, result, message y usage (dos niveles). Nunca valores.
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
