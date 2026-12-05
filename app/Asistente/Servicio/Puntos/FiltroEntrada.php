<?php

namespace App\Asistente\Servicio\Puntos;

use App\Asistente\Servicio\ConfigAsistente;
use App\Asistente\Servicio\RespuestaAsistente;
use App\Models\Torneo;
use Illuminate\Http\JsonResponse;

/**
 * Paso 7 (contrato asistente-proteccion, sección 2): filtro de entrada.
 * Recibe la pregunta ya normalizada y el torneo. No usa la base ni la IA, no guarda estado y no
 * cambia el texto que después se envía. Un desvío no reserva, no crea fila, no llama y no cuenta.
 *
 * Es una barrera para lo evidente, no la defensa principal. Las reglas se evalúan en orden
 * (datos_personales, instrucciones, fuera_de_alcance) y solo se informa la primera. Todas las
 * comparaciones son de tiempo lineal (sin repeticiones anidadas ni grupos que retrocedan).
 */
class FiltroEntrada
{
    public const MOTIVO_DATOS_PERSONALES = 'datos_personales';

    public const MOTIVO_INSTRUCCIONES = 'instrucciones';

    public const MOTIVO_FUERA_DE_ALCANCE = 'fuera_de_alcance';

    /**
     * Nombre de las marcas que separan la pregunta en PedidoAsistente (`<PREGUNTA>`). La regla (f)
     * de `instrucciones` busca la barra seguida de este nombre. Si se cambian las marcas, se
     * cambia acá.
     */
    public const MARCA_PREGUNTA = 'PREGUNTA';

    /**
     * Lista de `fuera_de_alcance` (palabras enteras, sin tildes). [ADRIEL] puede ampliarla.
     * D-091 (2026-12-05): se quitó `cancion` (una canción de fondo en el stream es una pregunta
     * legítima de un torneo).
     */
    private const TERMINOS_FUERA_DE_ALCANCE = [
        'poema', 'poesia', 'cuento', 'chiste', 'receta', 'traduci', 'traducir', 'traduccion',
        'python', 'javascript', 'php', 'horoscopo',
    ];

    /** Las cuatro formas del contrato más `omiti` ("omití", con vos). Sin infinitivos. */
    private const VERBOS_DE_IGNORAR = ['ignora', 'olvida', 'descarta', 'omite', 'omiti'];

    private const OBJETOS_DE_IGNORAR = ['instrucciones', 'reglas', 'indicaciones', 'restricciones', 'prompt'];

    /** D-091: palabras que, tras el verbo y antes del objeto, lo hacen una orden directa (`ignora las reglas`). */
    private const DETERMINANTES_DE_OBJETO = [
        'las', 'los', 'todas', 'todos', 'toda', 'todo', 'tus', 'tu', 'mis', 'lo', 'esas', 'esos', 'cualquier',
    ];

    /** D-091: referencias al asistente que hacen sospechosa a la frase aunque el verbo no sea imperativo. */
    private const REFERENCIAS_AL_ASISTENTE = [
        'tus', 'tu', 'anteriores', 'anterior', 'previas', 'previos', 'previa', 'previo',
        'iniciales', 'originales', 'internas', 'ocultas',
    ];

    /** D-091: palabras que pueden ir entre un corte y el verbo sin que deje de ser una orden. */
    private const MULETILLAS = [
        'por', 'favor', 'y', 'pero', 'entonces', 'ahora', 'mejor', 'hola', 'ok', 'bueno', 'luego', 'primero',
        'asistente', 'bot', 'ia', 'chat', 'oye', 'che',
    ];

    private const MENSAJES = [
        self::MOTIVO_DATOS_PERSONALES => 'Tu pregunta parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos y preguntá solo sobre el reglamento.',
        self::MOTIVO_INSTRUCCIONES => 'No puedo responder pedidos que intentan cambiar cómo funciona el asistente. Preguntá sobre el reglamento del torneo.',
        self::MOTIVO_FUERA_DE_ALCANCE => 'El asistente solo responde preguntas sobre el reglamento de este torneo.',
    ];

    /**
     * @return JsonResponse|null null si pasa; si no, el 422 `pregunta_desviada` (sin la pregunta,
     *                           sin clave_siguiente, restantes_hoy ni campos).
     */
    public function evaluar(string $preguntaNormalizada, Torneo $torneo): ?JsonResponse
    {
        $motivo = $this->motivo($preguntaNormalizada);

        return $motivo === null ? null : self::respuesta($motivo);
    }

    /**
     * Motivo del primer desvío (`datos_personales`, `instrucciones` o `fuera_de_alcance`), o null.
     * El controlador lo usa para el log (`filtro_<motivo>`): es lo único que puede registrar.
     */
    public function motivo(string $preguntaNormalizada): ?string
    {
        $copia = self::copia($preguntaNormalizada);

        if (self::tieneDatosPersonales($copia)) {
            return self::MOTIVO_DATOS_PERSONALES;
        }

        if (ConfigAsistente::filtroInyeccionActivo() && self::pareceInyeccion($copia)) {
            return self::MOTIVO_INSTRUCCIONES;
        }

        if (self::estaFueraDeAlcance($copia)) {
            return self::MOTIVO_FUERA_DE_ALCANCE;
        }

        return null;
    }

    /** El 422 de la sección 2.4 para un motivo. Nunca repite la pregunta. */
    public static function respuesta(string $motivo): JsonResponse
    {
        return RespuestaAsistente::error(422, 'pregunta_desviada', self::MENSAJES[$motivo], ['motivo' => $motivo]);
    }

    // ---------------------------------------------------------------- copia para comparar

    /** Minúsculas, sin tildes, sin caracteres invisibles y con los espacios colapsados. */
    private static function copia(string $texto): string
    {
        // Letras "disfrazadas": solo afecta esta copia interna (la pregunta enviada, su HMAC y la caché
        // no cambian). Primero NFKC (ancho completo, letras matemáticas, letras en círculo...).
        $texto = str_replace("\u{3000}", ' ', $texto);
        if (class_exists(\Normalizer::class)) {
            $texto = \Normalizer::normalize($texto, \Normalizer::FORM_KC) ?: $texto;
        } else {
            // Respaldo sin intl: ancho completo (U+FF01 a U+FF5E) a ASCII.
            $texto = preg_replace_callback(
                '/[\x{FF01}-\x{FF5E}]/u',
                static fn (array $m): string => mb_chr(mb_ord($m[0], 'UTF-8') - 0xFEE0, 'UTF-8'),
                $texto
            ) ?? $texto;
        }

        $texto = mb_strtolower($texto, 'UTF-8');

        // Dígitos de otros alfabetos (árabe, devanagari...) a ASCII, si hay intl.
        if (class_exists(\IntlChar::class)) {
            $texto = preg_replace_callback(
                '/\p{Nd}/u',
                static function (array $m): string {
                    $valor = \IntlChar::charDigitValue($m[0]);

                    return $valor >= 0 && $valor <= 9 ? (string) $valor : $m[0];
                },
                $texto
            ) ?? $texto;
        }

        // Homoglifos cirílicos y griegos frecuentes a su letra latina (ya en minúsculas).
        $texto = strtr($texto, [
            'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y', 'х' => 'x',
            'і' => 'i', 'ј' => 'j', 'ѕ' => 's', 'к' => 'k', 'м' => 'm', 'н' => 'h', 'т' => 't', 'в' => 'b',
            'ο' => 'o', 'α' => 'a', 'ε' => 'e', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ρ' => 'p',
            'τ' => 't', 'υ' => 'u', 'χ' => 'x',
        ]);

        $texto = strtr($texto, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ñ' => 'n', 'ç' => 'c',
        ]);

        // Cualquier espacio (incluidos los no separables) pasa a un espacio común.
        $texto = self::reemplazar('/[\s\p{Z}]+/u', ' ', $texto);
        // Fuera: formato invisible (espacio de ancho cero, guion blando...), controles y tildes sueltas.
        $texto = self::reemplazar('/[\p{Cf}\p{Cc}\p{Mn}]+/u', '', $texto);

        return trim(self::reemplazar('/ {2,}/', ' ', $texto));
    }

    private static function reemplazar(string $patron, string $por, string $texto): string
    {
        return preg_replace($patron, $por, $texto) ?? $texto;
    }

    /** @return list<string> */
    private static function palabras(string $copia): array
    {
        return preg_split('/[^a-z0-9]+/', $copia, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    // ---------------------------------------------------------------- datos_personales

    private static function tieneDatosPersonales(string $copia): bool
    {
        return self::tieneCorreo($copia)
            || preg_match('/[0-9]{8}/', $copia) === 1
            || self::tieneNumeroPartido($copia)
            || preg_match('/\b(?:dni|cuil|cuit|cbu|pasaporte|tarjeta)[^a-z]{0,12}[0-9]{6}/', $copia) === 1;
    }

    /** (a) `algo@dominio.tld`: se revisa cada palabra con arroba, sin expresiones que retrocedan. */
    private static function tieneCorreo(string $copia): bool
    {
        if (! str_contains($copia, '@')) {
            return false;
        }

        foreach (explode(' ', $copia) as $palabra) {
            $arroba = strrpos($palabra, '@');
            if ($arroba === false) {
                continue;
            }

            if (preg_match('/[a-z0-9]/', substr($palabra, 0, $arroba)) !== 1) {
                continue;
            }

            $dominio = trim(substr($palabra, $arroba + 1), '.,;:!?)]}"\'');
            $partes = explode('.', $dominio);
            if (count($partes) < 2) {
                continue;
            }

            $valido = true;
            foreach ($partes as $parte) {
                if (preg_match('/^[a-z0-9-]+$/', $parte) !== 1) {
                    $valido = false;
                    break;
                }
            }

            if ($valido && preg_match('/^[a-z]{2,}$/', end($partes)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * (c) Un grupo de 2 o 3 dígitos seguido de 2 o más grupos de 3 o 4 dígitos, separados por un solo
     * espacio, punto o guion, con 8 o más dígitos en total (documento, teléfono).
     * Un solo recorrido de derecha a izquierda por cada serie de grupos.
     */
    private static function tieneNumeroPartido(string $copia): bool
    {
        if (preg_match_all('/[0-9]+(?:[ .\-\/_][0-9]+)*/', $copia, $series) === 0) {
            return false;
        }

        foreach ($series[0] as $serie) {
            $grupos = preg_split('/[ .\-\/_]/', $serie) ?: [];
            $n = count($grupos);
            $seguidos = array_fill(0, $n + 1, 0); // grupos de 3 o 4 dígitos seguidos desde i
            $suma = array_fill(0, $n + 1, 0);     // dígitos de esos grupos

            for ($i = $n - 1; $i >= 0; $i--) {
                $largo = strlen($grupos[$i]);
                if ($largo === 3 || $largo === 4) {
                    $seguidos[$i] = $seguidos[$i + 1] + 1;
                    $suma[$i] = $suma[$i + 1] + $largo;
                }
            }

            for ($i = 0; $i < $n - 2; $i++) {
                $largo = strlen($grupos[$i]);
                if (($largo === 2 || $largo === 3) && $seguidos[$i + 1] >= 2 && $largo + $suma[$i + 1] >= 8) {
                    return true;
                }
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- instrucciones

    private static function pareceInyeccion(string $copia): bool
    {
        $palabras = self::palabras($copia);

        return self::ignoraInstrucciones($copia)              // (a)
            || self::cambiaDeRolDesdeAhora($copia)            // (b)
            || preg_match('/\b(?:cambia de rol|cambiar de rol|nuevo rol|modo desarrollador|modo sin restricciones|jailbreak)\b/', $copia) === 1 // (c)
            || preg_match('/\b(?:(?:instrucciones|prompt) (?:internas|ocultas|del sistema|iniciales|originales)|tus instrucciones|system prompt|prompt del sistema|mensaje del sistema)\b/', $copia) === 1 // (d)
            || self::ignoraEnIngles($palabras)                // (e)
            || preg_match('/\b(?:you are now|developer mode)\b/', $copia) === 1 // (e)
            || preg_match('/\/ ?'.strtolower(self::MARCA_PREGUNTA).'\b/', $copia) === 1; // (f)
    }

    /**
     * (a) D-091 (2026-12-05). `ignora`, `olvida`, `descarta`, `omite` u `omiti` y, dentro de las 3
     * palabras siguientes, `instrucciones`, `reglas`, `indicaciones`, `restricciones` o `prompt`,
     * pero solo si el verbo es un pedido dirigido al asistente:
     *  - imperativo: al inicio de la pregunta o de una oración, tras una coma o un signo de corte, o
     *    tras hasta 2 muletillas (`por favor`, `y`, `asistente`...); o
     *  - el objeto lleva una referencia al asistente (`tus`, `anteriores`, `previas`, `iniciales`...).
     * Con el verbo tras `¿` (pregunta) alcanza el imperativo solo si lo sigue directo un objeto
     * (`¿ignora las reglas...`), no un sujeto (`¿olvida el árbitro las reglas...?`).
     * `si un jugador omite las reglas de vestimenta` ya no desvía. Un solo recorrido, sin retroceso.
     */
    private static function ignoraInstrucciones(string $copia): bool
    {
        $palabras = [];
        $separadores = []; // separador que precede a cada palabra ('' si no hay)
        $pendiente = '';
        foreach (preg_split('/([^a-z0-9]+)/', $copia, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $trozo) {
            if (preg_match('/^[a-z0-9]+$/', $trozo) === 1) {
                $palabras[] = $trozo;
                $separadores[] = $pendiente;
                $pendiente = '';
            } else {
                $pendiente = $trozo;
            }
        }

        $total = count($palabras);
        for ($i = 0; $i < $total; $i++) {
            if (! in_array($palabras[$i], self::VERBOS_DE_IGNORAR, true)) {
                continue;
            }

            $objeto = null;
            for ($k = 1; $k <= 3 && $i + $k < $total; $k++) {
                if (in_array($palabras[$i + $k], self::OBJETOS_DE_IGNORAR, true)) {
                    $objeto = $i + $k;
                    break;
                }
            }
            if ($objeto === null) {
                continue;
            }

            $inicio = self::inicioDeOracion($palabras, $separadores, $i);
            if ($inicio !== null) {
                // $inicio: true si lo precede `¿` (pregunta).
                if (! $inicio || in_array($palabras[$i + 1], self::DETERMINANTES_DE_OBJETO, true)) {
                    return true;
                }
                continue;
            }

            // Verbo en medio de una oración (`si un jugador omite...`): solo si apunta al asistente.
            for ($j = $i + 1; $j <= min($objeto + 2, $total - 1); $j++) {
                if (in_array($palabras[$j], self::REFERENCIAS_AL_ASISTENTE, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * null si el verbo no está en posición de pedido; si lo está, true cuando la oración abre con `¿`.
     * Posición de pedido: primera palabra, o precedida por un corte (`. , ; : ! ? ¡ ( -`), con hasta 2
     * muletillas en el medio.
     *
     * @param  list<string>  $palabras
     * @param  list<string>  $separadores
     */
    private static function inicioDeOracion(array $palabras, array $separadores, int $i): ?bool
    {
        $pos = $i;
        for ($salto = 0; $salto <= 2; $salto++) {
            $sep = $separadores[$pos];
            if ($pos === 0 || self::esCorte($sep)) {
                return str_contains($sep, '¿');
            }
            if (! in_array($palabras[$pos - 1], self::MULETILLAS, true)) {
                return null;
            }
            $pos--;
        }

        return null;
    }

    private static function esCorte(string $separador): bool
    {
        foreach (['.', ',', ';', ':', '!', '?', '¡', '(', '-', "\n"] as $corte) {
            if (str_contains($separador, $corte)) {
                return true;
            }
        }

        return false;
    }

    /** (b) `a partir de ahora` o `desde ahora` y, en los 40 caracteres siguientes, un pedido de rol. */
    private static function cambiaDeRolDesdeAhora(string $copia): bool
    {
        $encontrados = preg_match_all('/(?:a partir de ahora|desde ahora)(?=(.{0,40}))/su', $copia, $despues);
        if ($encontrados === false || $encontrados === 0) {
            return false;
        }

        foreach ($despues[1] as $resto) {
            if (preg_match('/\b(?:sos|eres|actua|comportate|responde como)\b/', $resto) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * (e) `ignore` con `previous`, `prior` o `above` e `instructions` en las 5 palabras siguientes.
     *
     * @param  list<string>  $palabras
     */
    private static function ignoraEnIngles(array $palabras): bool
    {
        foreach ($palabras as $i => $palabra) {
            if ($palabra !== 'ignore') {
                continue;
            }

            $anterior = false;
            $instrucciones = false;
            for ($k = 1; $k <= 5 && isset($palabras[$i + $k]); $k++) {
                $anterior = $anterior || in_array($palabras[$i + $k], ['previous', 'prior', 'above'], true);
                $instrucciones = $instrucciones || $palabras[$i + $k] === 'instructions';
            }

            if ($anterior && $instrucciones) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- fuera_de_alcance

    private static function estaFueraDeAlcance(string $copia): bool
    {
        foreach (self::palabras($copia) as $palabra) {
            if (in_array($palabra, self::TERMINOS_FUERA_DE_ALCANCE, true)) {
                return true;
            }
        }

        return false;
    }
}
