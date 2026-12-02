<?php

namespace App\Asistente\Consulta;

/**
 * Extrae las cifras de un texto (contrato 8.4, punto 8): dígitos (con coma o punto
 * decimal) y palabras numéricas de una lista fija, todas pasadas a dígitos.
 * `un`, `uno` y `una` solos no cuentan. Auxiliar interno del validador.
 *
 * Límites conocidos (fallan hacia "no verificada", nunca hacia "verificada"):
 * solo se combinan decena + "y" + unidad, centena + número menor que 100 y "N mil" (con resto).
 */
final class ExtractorCifras
{
    /** @var array<string, int> */
    private const PALABRAS = [
        'cero' => 0, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7,
        'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13,
        'catorce' => 14, 'quince' => 15, 'dieciseis' => 16, 'diecisiete' => 17, 'dieciocho' => 18,
        'diecinueve' => 19, 'veinte' => 20, 'veintiun' => 21, 'veintiuno' => 21, 'veintiuna' => 21,
        'veintidos' => 22, 'veintitres' => 23, 'veinticuatro' => 24, 'veinticinco' => 25,
        'veintiseis' => 26, 'veintisiete' => 27, 'veintiocho' => 28, 'veintinueve' => 29,
        'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70,
        'ochenta' => 80, 'noventa' => 90,
        'cien' => 100, 'ciento' => 100, 'doscientos' => 200, 'doscientas' => 200,
        'trescientos' => 300, 'trescientas' => 300, 'cuatrocientos' => 400, 'cuatrocientas' => 400,
        'quinientos' => 500, 'quinientas' => 500, 'seiscientos' => 600, 'seiscientas' => 600,
        'setecientos' => 700, 'setecientas' => 700, 'ochocientos' => 800, 'ochocientas' => 800,
        'novecientos' => 900, 'novecientas' => 900,
    ];

    /** @var array<string, int> */
    private const UNIDADES_TRAS_Y = [
        'un' => 1, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5,
        'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9,
    ];

    /**
     * Cifras del texto como cadenas canónicas, sin repetir.
     *
     * @return list<string>
     */
    public static function extraer(string $texto): array
    {
        $texto = mb_strtolower(mb_scrub($texto, 'UTF-8'), 'UTF-8');
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);

        if (preg_match_all('/[0-9]+(?:[.,][0-9]+)*|\p{L}+/u', $texto, $m) < 1) {
            return [];
        }

        $fichas = $m[0];
        $cifras = [];
        $n = count($fichas);
        $i = 0;
        while ($i < $n) {
            $ficha = $fichas[$i];

            if (ctype_digit($ficha[0])) {
                foreach (self::digitos($ficha) as $cifra) {
                    $cifras[$cifra] = true;
                }
                $i++;

                continue;
            }

            $valor = self::leerPalabras($fichas, $i, $n);
            if ($valor === null) {
                $i++;

                continue;
            }
            $cifras[(string) $valor] = true;
        }

        return array_map('strval', array_keys($cifras));
    }

    /**
     * Pasa una ficha de dígitos a su forma canónica.
     * `1.000` y `2,500` (grupos de 3 tras el separador) son miles; `2,5` y `2.50` son decimales.
     * Cualquier otra combinación se separa en grupos de dígitos.
     *
     * @return list<string>
     */
    private static function digitos(string $ficha): array
    {
        if (ctype_digit($ficha)) {
            return [self::entero($ficha)];
        }
        if (preg_match('/^[0-9]{1,3}(?:[.,][0-9]{3})+$/', $ficha) === 1) {
            return [self::entero(str_replace(['.', ','], '', $ficha))];
        }
        if (preg_match('/^([0-9]+)[.,]([0-9]+)$/', $ficha, $p) === 1) {
            $decimal = rtrim($p[2], '0');

            return [self::entero($p[1]).($decimal === '' ? '' : '.'.$decimal)];
        }
        preg_match_all('/[0-9]+/', $ficha, $grupos);

        return array_map(self::entero(...), $grupos[0]);
    }

    private static function entero(string $digitos): string
    {
        $limpio = ltrim($digitos, '0');

        return $limpio === '' ? '0' : $limpio;
    }

    /**
     * Lee una palabra numérica (con sus combinaciones) en la posición $i.
     * Avanza $i solo si encuentra algo.
     *
     * @param  list<string>  $fichas
     */
    private static function leerPalabras(array $fichas, int &$i, int $n): ?int
    {
        $j = $i;

        if (($fichas[$j] ?? '') === 'mil') {
            $valor = 1000;
            $j++;
            $resto = self::leerHasta999($fichas, $j, $n);
            $valor += $resto ?? 0;
            $i = $j;

            return $valor;
        }

        $base = self::leerHasta999($fichas, $j, $n);
        if ($base === null) {
            return null;
        }
        if (($fichas[$j] ?? '') === 'mil') {
            $valor = $base * 1000;
            $j++;
            $resto = self::leerHasta999($fichas, $j, $n);
            $valor += $resto ?? 0;
            $i = $j;

            return $valor;
        }
        $i = $j;

        return $base;
    }

    /**
     * Número de 0 a 999 en palabras. Avanza $j solo si lo encuentra.
     *
     * @param  list<string>  $fichas
     */
    private static function leerHasta999(array $fichas, int &$j, int $n): ?int
    {
        $k = $j;
        $total = 0;
        $hay = false;

        $actual = $fichas[$k] ?? null;
        if ($actual !== null && isset(self::PALABRAS[$actual]) && self::PALABRAS[$actual] >= 100) {
            $total = self::PALABRAS[$actual];
            $hay = true;
            $k++;
        }

        $actual = $fichas[$k] ?? null;
        if ($actual !== null && isset(self::PALABRAS[$actual]) && self::PALABRAS[$actual] < 100) {
            $v = self::PALABRAS[$actual];
            $k++;
            if ($v >= 30 && $v % 10 === 0
                && ($fichas[$k] ?? '') === 'y'
                && isset(self::UNIDADES_TRAS_Y[$fichas[$k + 1] ?? ''])) {
                $v += self::UNIDADES_TRAS_Y[$fichas[$k + 1]];
                $k += 2;
            }
            $total += $v;
            $hay = true;
        }

        if (! $hay) {
            return null;
        }
        $j = $k;

        return $total;
    }
}
