<?php

namespace App\Support\Panel;

use IntlChar;
use Normalizer;

/**
 * Separa y valida el texto pegado de un reglamento (contrato panel-administrador.md, 4.3.1 y RN-PA-09).
 * Todo es local y de tiempo lineal: sin red, sin base y sin expresiones que retrocedan sobre líneas largas.
 * Se informan todos los errores, no solo el primero. No registra nada.
 */
final class AnalizadorReglamento
{
    public const MAX_CARACTERES = 40000;

    public const MAX_ARTICULOS = 25;

    public const MAX_PALABRAS = 2500;

    private const MAX_TITULO = 100;

    private const MAX_TEXTO = 1000;

    /** `artículo`, número, `:` y título. El título es lo que queda de la línea (se recorta después). */
    private const ENCABEZADO = '/\A\p{Zs}{0,3}art(?:i\p{Mn}*|í)culo\p{Zs}+(\p{Nd}+)\p{Zs}*:(.*)\z/iu';

    public static function analizar(string $crudo): AnalisisReglamento
    {
        // Tope de entrada: sin analizar nada más. Un carácter ocupa hasta 4 bytes.
        if (strlen($crudo) > self::MAX_CARACTERES * 4 || mb_strlen($crudo, 'UTF-8') > self::MAX_CARACTERES) {
            return self::soloGlobal('reglamento_muy_largo', MensajesPanel::REGLAMENTO_MUY_LARGO);
        }

        $texto = mb_scrub($crudo, 'UTF-8');
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        // Fuera la marca de orden de bytes y los caracteres invisibles de formato; tabulaciones a espacio.
        $texto = preg_replace('/\p{Cf}+/u', '', $texto) ?? $texto;
        $texto = str_replace("\t", ' ', $texto);

        if (self::enBlanco($texto)) {
            return self::soloGlobal('reglamento_vacio', MensajesPanel::REGLAMENTO_VACIO);
        }

        // Separación en artículos.
        $crudos = [];
        $actual = null;
        $textoAntes = false;
        foreach (explode("\n", $texto) as $linea) {
            $encabezado = self::encabezado($linea);
            if ($encabezado !== null) {
                if ($actual !== null) {
                    $crudos[] = $actual;
                }
                $actual = ['escrito' => $encabezado[0], 'titulo' => $encabezado[1], 'lineas' => []];

                continue;
            }

            if ($actual === null) {
                $textoAntes = $textoAntes || ! self::enBlanco($linea);
            } else {
                $actual['lineas'][] = mb_trim($linea);
            }
        }
        if ($actual !== null) {
            $crudos[] = $actual;
        }

        $globales = [];
        if ($textoAntes) {
            $globales[] = ['codigo' => 'sin_encabezado', 'mensaje' => MensajesPanel::SIN_ENCABEZADO];
        }
        if ($crudos === []) {
            $globales[] = ['codigo' => 'sin_articulos', 'mensaje' => MensajesPanel::SIN_ARTICULOS];

            return new AnalisisReglamento($globales, [], 0);
        }
        if (count($crudos) > self::MAX_ARTICULOS) {
            $globales[] = ['codigo' => 'demasiados_articulos', 'mensaje' => MensajesPanel::demasiadosArticulos(count($crudos))];
        }

        $articulos = [];
        $palabras = 0;
        foreach ($crudos as $indice => $c) {
            $posicion = $indice + 1;

            // Pasado el tope no se analiza ni se filtra más: se muestran unos pocos como "sobran" y se corta.
            if ($posicion > self::MAX_ARTICULOS) {
                if ($posicion <= self::MAX_ARTICULOS + 5) {
                    $articulos[] = [
                        'posicion' => $posicion,
                        'numero' => $c['escrito'],
                        'titulo' => mb_substr(preg_replace('/[\s\p{Z}]+/u', ' ', mb_trim($c['titulo'])) ?? '', 0, self::MAX_TITULO),
                        'texto' => '',
                        'sobra' => true,
                        'errores' => [],
                    ];

                    continue;
                }

                break;
            }

            $titulo = preg_replace('/[\s\p{Z}]+/u', ' ', mb_trim($c['titulo'])) ?? '';
            $cuerpo = self::cuerpo($c['lineas']);
            $n = $c['escrito'];

            $codigos = [];
            if ($n !== $posicion) {
                $codigos[] = 'numeracion';
            }
            if ($titulo === '') {
                $codigos[] = 'titulo_vacio';
            } elseif (mb_strlen($titulo) > self::MAX_TITULO) {
                $codigos[] = 'titulo_largo';
            }
            if ($cuerpo === '') {
                $codigos[] = 'texto_vacio';
            } elseif (mb_strlen($cuerpo) > self::MAX_TEXTO) {
                $codigos[] = 'texto_largo';
            }
            if (preg_match('/[<>]|\p{Cc}|[\p{Zl}\p{Zp}]/u', $titulo) === 1
                || preg_match('/[<>]|(?!\n)\p{Cc}|[\p{Zl}\p{Zp}]/u', $cuerpo) === 1) {
                $codigos[] = 'caracteres_no_permitidos';
            }

            // Cada filtro por separado sobre el título y sobre el texto.
            $enTitulo = FiltrosDeTexto::evaluar($titulo);
            $enTexto = FiltrosDeTexto::evaluar($cuerpo);
            if ($enTitulo['instrucciones'] || $enTexto['instrucciones']) {
                $codigos[] = 'instrucciones';
            }
            if ($enTitulo['datos_personales'] || $enTexto['datos_personales']) {
                $codigos[] = 'datos_personales';
            }

            $errores = array_map(fn (string $codigo) => [
                'codigo' => $codigo,
                'mensaje' => $codigo === 'numeracion'
                    ? MensajesPanel::numeracion($n, $posicion)
                    : MensajesPanel::porArticulo($codigo, $n),
            ], $codigos);

            $palabras += count(preg_split('/[\s\p{Z}]+/u', $titulo.' '.$cuerpo, -1, PREG_SPLIT_NO_EMPTY) ?: []);

            $articulos[] = [
                'posicion' => $posicion,
                'numero' => $n,
                'titulo' => $titulo,
                'texto' => $cuerpo,
                'sobra' => $posicion > self::MAX_ARTICULOS,
                'errores' => $errores,
            ];
        }

        if ($palabras > self::MAX_PALABRAS) {
            $globales[] = ['codigo' => 'demasiadas_palabras', 'mensaje' => MensajesPanel::demasiadasPalabras($palabras)];
        }

        return new AnalisisReglamento($globales, $articulos, $palabras);
    }

    /**
     * Texto de la versión vigente reconstruido en el formato de 4.3.1.
     *
     * @param  iterable<object{numero: int, titulo: string, texto: string}>  $articulos
     */
    public static function reconstruir(iterable $articulos): string
    {
        $partes = [];
        foreach ($articulos as $a) {
            $partes[] = 'Artículo '.$a->numero.': '.$a->titulo."\n".$a->texto;
        }

        return implode("\n\n", $partes);
    }

    private static function soloGlobal(string $codigo, string $mensaje): AnalisisReglamento
    {
        return new AnalisisReglamento([['codigo' => $codigo, 'mensaje' => $mensaje]], [], 0);
    }

    private static function enBlanco(string $texto): bool
    {
        return mb_trim($texto) === '';
    }

    /**
     * @return array{0: int, 1: string}|null número escrito y título (sin recortar)
     */
    private static function encabezado(string $linea): ?array
    {
        if (preg_match(self::ENCABEZADO, $linea, $m) !== 1) {
            return null;
        }

        return [self::aEntero($m[1]), $m[2]];
    }

    /** Dígitos de cualquier alfabeto (por ejemplo, de ancho completo) a un entero; los muy grandes se topan. */
    private static function aEntero(string $digitos): int
    {
        $ascii = '';
        foreach (preg_split('//u', $digitos, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caracter) {
            $valor = class_exists(IntlChar::class) ? IntlChar::charDigitValue($caracter) : (ctype_digit($caracter) ? (int) $caracter : -1);
            if ($valor < 0 && class_exists(Normalizer::class)) {
                $n = Normalizer::normalize($caracter, Normalizer::FORM_KC);
                $valor = is_string($n) && ctype_digit($n) ? (int) $n : -1;
            }
            if ($valor >= 0 && $valor <= 9) {
                $ascii .= $valor;
            }
        }

        $ascii = ltrim($ascii, '0');
        if ($ascii === '') {
            return 0;
        }

        return strlen($ascii) > 9 ? 999999999 : (int) $ascii;
    }

    /**
     * Líneas recortadas, vacías consecutivas reducidas a una y sin vacías al principio ni al final.
     *
     * @param  list<string>  $lineas
     */
    private static function cuerpo(array $lineas): string
    {
        $salida = [];
        $anteriorVacia = true;
        foreach ($lineas as $linea) {
            $vacia = $linea === '';
            if ($vacia && $anteriorVacia) {
                continue;
            }
            $salida[] = $linea;
            $anteriorVacia = $vacia;
        }
        while ($salida !== [] && end($salida) === '') {
            array_pop($salida);
        }

        return implode("\n", $salida);
    }
}
