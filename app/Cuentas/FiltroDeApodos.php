<?php

namespace App\Cuentas;

/**
 * Filtro básico de apodos ofensivos (contrato sesion.md, sección 14.3). Función pura: sin base,
 * sin red y sin estado. La forma comparable no se guarda ni se registra.
 */
final class FiltroDeApodos
{
    public const MENSAJE = 'Ese apodo no está permitido. Elegí otro.';

    /** Símbolos que cortan palabras y se sacan del apodo completo (los espacios van aparte). */
    private const SEPARADORES = '._\-!?*+&~^';

    /** @var array{0: list<string>, 1: list<string>}|null */
    private static ?array $listas = null;

    public static function prohibido(string $apodo): bool
    {
        [$entradas, $sinReducir] = self::listas();

        // 1. Cada palabra: se corta sobre el texto original (espacio, símbolos y minúscula a mayúscula).
        $palabras = preg_split(
            '/[ '.self::SEPARADORES.']+|(?<=\p{Ll})(?=\p{Lu})/u',
            $apodo,
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        // 2. El apodo completo sin separadores.
        $completo = preg_replace('/[ '.self::SEPARADORES.']+/u', '', $apodo);

        $candidatos = $palabras === false ? [] : $palabras;
        if (is_string($completo) && $completo !== '') {
            $candidatos[] = $completo;
        }

        foreach ($candidatos as $texto) {
            if (in_array(self::comparable($texto, true), $entradas, true)
                || in_array(self::comparable($texto, false), $sinReducir, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Forma comparable: minúsculas, sin tildes (ñ a n), 0/1/3/4/5/7/@/$ a letras, se borran los demás
     * dígitos y, si $reducir, las repeticiones de una misma letra pasan a una sola.
     * Las letras de otros alfabetos no se tocan.
     */
    public static function comparable(string $texto, bool $reducir): string
    {
        $texto = mb_strtolower($texto, 'UTF-8');
        $texto = strtr($texto, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n',
            '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's',
        ]);
        $texto = preg_replace('/\d/u', '', $texto) ?? '';

        return $reducir ? (preg_replace('/(\p{L})\1+/u', '$1', $texto) ?? '') : $texto;
    }

    /**
     * Cada entrada pasa por la misma forma al cargarse.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function listas(): array
    {
        return self::$listas ??= [
            array_map(fn ($e) => self::comparable((string) $e, true), (array) config('apodos.entradas', [])),
            array_map(fn ($e) => self::comparable((string) $e, false), (array) config('apodos.sin_reducir', [])),
        ];
    }
}
