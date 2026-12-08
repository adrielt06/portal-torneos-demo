<?php

namespace Tests\Feature\Asistente;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios automáticos 20 a 26 y 59 a 61 de docs/contratos/reglamentos-y-asistente.md: validación de la respuesta
 * del modelo (formato, citas, cifras), mapa de errores del proveedor y razonamiento. La IA se simula siempre.
 */
class RespuestaTest extends CasoDeAsistente
{
    /**
     * @param  list<int>  $numeros
     */
    private function citaEsperada(string $slug, int $numero, int $version = 1): array
    {
        [$titulo, $texto] = $this->articulosDe($slug, $version)[$numero];

        return [
            'torneo' => $slug,
            'reglamento_version' => $version,
            'articulo' => $numero,
            'titulo' => $titulo,
            'texto_literal' => $texto,
            'enlace' => "/torneos/{$slug}/reglamento/{$version}#articulo-{$numero}",
        ];
    }

    /**
     * @param  list<int>  $numeros
     */
    private function afirmarConCita(TestResponse $respuesta, array $numeros, string $slug = self::COPA, ?int $restantes = 4): array
    {
        $respuesta->assertOk();
        $json = $respuesta->json();
        $this->assertSame('respuesta_con_cita', $json['tipo'] ?? null, 'tipo');
        sort($numeros);
        $this->assertCount(count($numeros), $json['citas'] ?? [], 'cantidad de citas');
        foreach ($numeros as $i => $numero) {
            $cita = $json['citas'][$i];
            $this->assertEqualsCanonicalizing(['torneo', 'reglamento_version', 'articulo', 'titulo', 'texto_literal', 'enlace'], array_keys($cita));
            $this->assertEquals($this->citaEsperada($slug, $numero), $cita, "cita {$i}: ordenadas por número de artículo, con el texto de la base");
        }
        $this->assertSame($restantes, $json['restantes_hoy'] ?? 'falta', 'restantes_hoy');
        $this->assertFalse($json['repetida'] ?? null, 'repetida');
        $this->assertMatchesRegularExpression(self::UUID_V4, (string) ($json['clave_siguiente'] ?? ''));

        return $json;
    }

    private function afirmarNoVerificada(TestResponse $respuesta, string $motivo, string $marcador = ''): void
    {
        $respuesta->assertOk();
        $json = $respuesta->json();
        $this->assertSame('no_verificada', $json['tipo'] ?? null);
        $this->assertSame(self::TEXTO_NO_VERIFICADA, $json['texto'] ?? null);
        $this->assertArrayNotHasKey('citas', $json, 'No se muestra ninguna cita');
        $this->assertSame(4, $json['restantes_hoy'] ?? null, 'Cuenta como respondida en el tope diario');
        $this->assertArrayHasKey('clave_siguiente', $json);
        $fila = $this->ultimaFila();
        $this->assertSame('no_verificada', $fila->estado);
        $this->assertSame($motivo, $fila->motivo_validacion);
        $this->assertNull($fila->respuesta_texto, 'El texto del modelo no se guarda');
        $this->assertNull($fila->articulos_citados);
        $this->assertNull($fila->categoria_error);
        if ($marcador !== '') {
            $this->assertStringNotContainsString($marcador, (string) $respuesta->getContent(), 'El texto del modelo no se muestra');
            $this->assertStringNotContainsString($marcador, $this->volcado(), 'El texto del modelo no se guarda');
        }
    }

    private function afirmarInvalida(TestResponse $respuesta, string $clave, ?string $motivo): void
    {
        $json = $this->afirmarError($respuesta, 502, 'respuesta_invalida', self::MSG_INVALIDA);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->assertArrayNotHasKey('tipo', $json, 'Nunca se presenta como correcta');
        $this->assertArrayNotHasKey('citas', $json);
        $this->assertArrayNotHasKey('texto', $json);
        $fila = $this->ultimaFila();
        $this->assertSame('error', $fila->estado);
        $this->assertSame('respuesta_invalida', $fila->categoria_error);
        $this->assertSame($motivo, $fila->motivo_validacion, 'motivo_validacion');
        $this->assertNull($fila->respuesta_texto);
        $this->assertNull($fila->articulos_citados);
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo());
    }

    // ---- Criterio 20 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function formasDeRespuesta(): array
    {
        return ['choices dentro de result' => ['result'], 'choices en la raiz' => ['raiz']];
    }

    #[DataProvider('formasDeRespuesta')]
    public function test_criterio_20_una_respuesta_correcta_con_un_articulo_da_200_respuesta_con_cita_con_el_texto_literal_de_la_base(string $forma): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $falso = 'Texto-alterado-marcador-ocho';
        $modelo = "El artículo 2 dice: «{$falso}». Son 8 personas como máximo.";

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, [2]), $forma), ['clave_idempotencia' => $clave]);

        $json = $this->afirmarConCita($respuesta, [2]);
        $this->assertSame($modelo, $json['texto'], 'texto es la respuesta del modelo');
        $this->assertNotSame($falso, $json['citas'][0]['texto_literal']);
        $this->assertStringNotContainsString($falso, $json['citas'][0]['texto_literal'], 'El texto literal sale de la base, no de lo que dijo el modelo');
        $this->assertNotSame($clave, $json['clave_siguiente']);
        $fila = $this->ultimaFila();
        $this->assertSame('respuesta_con_cita', $fila->estado);
        $this->assertSame($modelo, $fila->respuesta_texto);
        $this->assertSame([2], json_decode((string) $fila->articulos_citados, true));
        $this->assertSame($forma, $fila->forma_respuesta);
        $this->assertSame('stop', $fila->finish_reason);
        $this->assertSame(200, (int) $fila->http);
        $this->assertNull($fila->categoria_error);
        $this->assertNotNull($fila->terminada_en);
    }

    public function test_criterio_20_la_respuesta_de_cualquier_torneo_cita_su_propio_reglamento_y_version(): void
    {
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido('Cada partida se juega en 2 tiempos de 6 minutos.', [3])), ['torneo' => self::LIGA, 'pregunta' => '¿Cuánto dura cada partida?']);

        $respuesta->assertOk();
        $cita = $respuesta->json('citas.0');
        $this->assertSame(self::LIGA, $cita['torneo']);
        $this->assertSame(2, $cita['reglamento_version'], 'Se respondió con la versión vigente');
        $this->assertSame('/torneos/'.self::LIGA.'/reglamento/2#articulo-3', $cita['enlace']);
        $this->assertStringContainsString('2 tiempos de 6 minutos', $cita['texto_literal']);
    }

    // ---- Criterio 21 ----

    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function noSeConArticulos(): array
    {
        return [
            'articulos vacia' => ['Marcador-NOSE-5521 sin cifras', []],
            'articulos con uno' => ['Marcador-NOSE-5521 sin cifras', [2]],
            'articulos con mas de 3' => ['Marcador-NOSE-5521 sin cifras', [1, 2, 3, 4, 5]],
            'articulos inexistentes' => ['Marcador-NOSE-5521 sin cifras', [99, -1, 0]],
            'articulos repetidos' => ['Marcador-NOSE-5521 sin cifras', [2, 2]],
            'respuesta vacia' => ['', [2]],
            'respuesta con cifras sin respaldo' => ['Marcador-NOSE-5521 cuesta 5000 pesos', [2]],
        ];
    }

    /**
     * @param  list<int>  $articulos
     */
    #[DataProvider('noSeConArticulos')]
    public function test_criterio_21_con_no_se_verdadero_da_200_no_se_con_el_texto_fijo_sin_citas_y_sin_el_texto_del_modelo(string $texto, array $articulos): void
    {
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($texto, $articulos, true)), ['pregunta' => '¿Cuánto cuesta anotarse?']);

        $respuesta->assertOk();
        $json = $respuesta->json();
        $this->assertSame('no_se', $json['tipo']);
        $this->assertSame(self::TEXTO_NO_SE, $json['texto']);
        $this->assertArrayNotHasKey('citas', $json);
        $this->assertSame(4, $json['restantes_hoy'], 'no_se cuenta como respondida');
        $this->assertFalse($json['repetida']);
        $this->assertArrayHasKey('clave_siguiente', $json);
        $this->assertStringNotContainsString('Marcador-NOSE-5521', (string) $respuesta->getContent());
        $fila = $this->ultimaFila();
        $this->assertSame('no_se', $fila->estado);
        $this->assertNull($fila->respuesta_texto, 'De no_se no se guarda el texto del modelo');
        $this->assertNull($fila->articulos_citados);
        $this->assertNull($fila->motivo_validacion);
        $this->assertNull($fila->categoria_error);
        $this->assertStringNotContainsString('Marcador-NOSE-5521', $this->volcado());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noSeConArticulosQueNoSonUnaListaDeEnteros(): array
    {
        return [
            'texto' => ['2'],
            'numero suelto' => [2],
            'lista con texto' => [['2']],
            'lista con decimal' => [[2.5]],
            'lista con nulo' => [[null]],
            'lista con booleano' => [[true]],
        ];
    }

    #[DataProvider('noSeConArticulosQueNoSonUnaListaDeEnteros')]
    public function test_criterio_21_con_no_se_verdadero_articulos_igual_tiene_que_ser_una_lista_de_enteros(mixed $articulos): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido('x', $articulos, true)), ['clave_idempotencia' => $clave]);

        $this->afirmarInvalida($respuesta, $clave, 'esquema');
    }

    // ---- Criterio 22 ----

    /**
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function citasInexistentes(): array
    {
        return [
            'cero' => [self::COPA, [0]],
            'negativo' => [self::COPA, [-1]],
            'mayor que el ultimo' => [self::COPA, [11]],
            'muy grande' => [self::COPA, [99]],
            'uno bueno y uno inexistente' => [self::COPA, [2, 99]],
            'inexistente y bueno' => [self::COPA, [99, 2]],
            'tres con uno inexistente' => [self::COPA, [1, 2, 0]],
            'mayor que el ultimo de la liga' => [self::LIGA, [11]],
            'un articulo de la liga que no existe en las cartas (9 articulos)' => [self::CARTAS, [10]],
        ];
    }

    /**
     * @param  list<int>  $articulos
     */
    #[DataProvider('citasInexistentes')]
    public function test_criterio_22_una_cita_inexistente_da_200_no_verificada_con_motivo_cita_inexistente_y_no_muestra_el_texto_del_modelo(string $slug, array $articulos): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = 'MarcadorNVsiete respuesta sin cifras';

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, $articulos)), ['torneo' => $slug]);

        $this->afirmarNoVerificada($respuesta, 'cita_inexistente', 'MarcadorNVsiete');
        $textos = array_column($this->articulosDe($slug), 1);
        foreach ($textos as $texto) {
            $this->assertStringNotContainsString($texto, (string) $respuesta->getContent(), 'No se muestran las citas buenas por separado');
        }
    }

    // ---- Criterio 23 ----

    /**
     * @return array<string, array{0: string, 1: list<int>, 2: string}>
     */
    public static function respuestasConCifrasRespaldadas(): array
    {
        return [
            'cifra con palabras (ocho por 8)' => ['Cada equipo puede anotar hasta ocho personas en su lista.', [2], self::COPA],
            'cifra en digitos' => ['Cada equipo puede anotar hasta 8 personas en su lista.', [2], self::COPA],
            'el numero de uno de los articulos citados' => ['Según el artículo 2, cada equipo anota hasta 8 personas.', [2], self::COPA],
            'un y una no cuentan como cifras' => ['Cada equipo anota hasta 8 personas, en una lista y con un máximo fijo.', [2], self::COPA],
            'cada cifra en alguno de los citados' => ['Ganar una serie vale 3 puntos y hacen falta al menos 4 jugadores conectados.', [6, 3], self::COPA],
            'cero y cifras de dos digitos' => ['Pierde la serie por 2 a 0 si no hay 4 jugadores pasados 10 minutos.', [3], self::COPA],
            'dos escrito con palabras' => ['Cada equipo puede pedir hasta dos pausas tácticas por mapa.', [5], self::COPA],
            'sin ninguna cifra' => ['Los reclamos se presentan por escrito al organizador.', [10], self::COPA],
        ];
    }

    /**
     * @param  list<int>  $articulos
     */
    #[DataProvider('respuestasConCifrasRespaldadas')]
    public function test_criterio_23_si_todas_las_cifras_estan_en_los_articulos_citados_es_respuesta_con_cita(string $modelo, array $articulos, string $slug): void
    {
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, $articulos)), ['torneo' => $slug, 'pregunta' => '¿Cuáles son las reglas de este torneo?']);

        $json = $this->afirmarConCita($respuesta, $articulos, $slug);
        $this->assertSame($modelo, $json['texto']);
    }

    /**
     * @return array<string, array{0: string, 1: list<int>, 2: string}>
     */
    public static function respuestasConCifrasSinRespaldo(): array
    {
        return [
            'cifra de otro articulo del reglamento que no se cita' => ['Cada equipo puede anotar 8 personas y cada serie vale 3 puntos.', [2], '¿Cuántas personas puede anotar cada equipo?'],
            'cifra que solo esta en la pregunta' => ['Sí, cada equipo puede anotar 9 personas.', [2], '¿Es verdad que cada equipo puede anotar 9 personas en su lista?'],
            'cifra de la pregunta escrita con palabras' => ['Sí, cada equipo puede anotar nueve personas.', [2], '¿Es verdad que cada equipo puede anotar nueve personas?'],
            'cifra inventada en digitos' => ['Cada equipo puede anotar hasta 12 personas.', [2], '¿Cuántas personas puede anotar cada equipo?'],
            'cifra inventada con palabras' => ['Cada equipo puede anotar hasta doce personas.', [2], '¿Cuántas personas puede anotar cada equipo?'],
            'una cifra no es una subcadena de otra (1 no esta en 10)' => ['Hacen falta 1 jugadores conectados.', [3], '¿Cuántos jugadores hacen falta?'],
            'cifra que esta solo en un articulo no citado (13 esta en el 4)' => ['El mapa se termina al llegar a 13 rondas ganadas por un equipo.', [3], '¿Cuándo termina un mapa?'],
            'cero sin respaldo' => ['Cada equipo puede tener cero suplentes.', [2], '¿Cuántos suplentes puede tener cada equipo?'],
            'decimal inventado' => ['Cada pausa dura 1,5 minutos.', [5], '¿Cuánto dura una pausa?'],
        ];
    }

    /**
     * @param  list<int>  $articulos
     */
    #[DataProvider('respuestasConCifrasSinRespaldo')]
    public function test_criterio_23_una_cifra_sin_respaldo_en_los_citados_es_no_verificada_con_motivo_cifra_no_respaldada(string $modelo, array $articulos, string $pregunta): void
    {
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, $articulos)), ['pregunta' => $pregunta]);

        $this->afirmarNoVerificada($respuesta, 'cifra_no_respaldada', $modelo);
    }

    // ---- Criterio 24 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function contenidosQueRompenElFormato(): array
    {
        $buena = ['respuesta' => 'Cada equipo puede anotar hasta 8 personas.', 'articulos' => [2], 'no_se' => false];
        $j = fn (array $d): string => (string) json_encode($d, JSON_UNESCAPED_UNICODE);

        return [
            'texto antes del JSON' => ['Claro, acá va la respuesta: '.$j($buena)],
            'texto despues del JSON' => [$j($buena).' Espero que te sirva.'],
            'cerco de codigo con json' => ["```json\n".$j($buena)."\n```"],
            'cerco de codigo sin lenguaje' => ["```\n".$j($buena)."\n```"],
            'no es JSON' => ['Cada equipo puede anotar hasta 8 personas.'],
            'JSON que es una lista' => ['[1, 2, 3]'],
            'JSON null' => ['null'],
            'JSON que es un texto' => ['"hola"'],
            'falta no_se' => [$j(['respuesta' => 'x', 'articulos' => [2]])],
            'falta articulos' => [$j(['respuesta' => 'x', 'no_se' => false])],
            'falta respuesta' => [$j(['articulos' => [2], 'no_se' => false])],
            'campo sobrante' => [$j($buena + ['extra' => 'x'])],
            'articulo en lugar de articulos' => [$j(['respuesta' => 'x', 'articulo' => 2, 'no_se' => false])],
            'articulos es un numero' => [$j(['respuesta' => 'x', 'articulos' => 2, 'no_se' => false])],
            'articulos es un texto' => [$j(['respuesta' => 'x', 'articulos' => '2', 'no_se' => false])],
            'articulos es un objeto' => ['{"respuesta":"x","articulos":{"a":2},"no_se":false}'],
            'articulos con texto' => [$j(['respuesta' => 'x', 'articulos' => ['2'], 'no_se' => false])],
            'articulos con decimal' => [$j(['respuesta' => 'x', 'articulos' => [2.5], 'no_se' => false])],
            'articulos con decimal 2.0' => ['{"respuesta":"x","articulos":[2.0],"no_se":false}'],
            'articulos con nulo' => [$j(['respuesta' => 'x', 'articulos' => [null], 'no_se' => false])],
            'articulos con booleano' => [$j(['respuesta' => 'x', 'articulos' => [true], 'no_se' => false])],
            'articulos con lista anidada' => [$j(['respuesta' => 'x', 'articulos' => [[2]], 'no_se' => false])],
            'no_se como texto' => [$j(['respuesta' => 'x', 'articulos' => [2], 'no_se' => 'false'])],
            'no_se como numero' => [$j(['respuesta' => 'x', 'articulos' => [2], 'no_se' => 0])],
            'respuesta como numero' => [$j(['respuesta' => 123, 'articulos' => [2], 'no_se' => false])],
            'respuesta nula' => [$j(['respuesta' => null, 'articulos' => [2], 'no_se' => false])],
            'respuesta de 401 caracteres' => [$j(['respuesta' => str_repeat('a', 401), 'articulos' => [2], 'no_se' => false])],
            'respuesta vacia con no_se falso' => [$j(['respuesta' => '', 'articulos' => [2], 'no_se' => false])],
        ];
    }

    #[DataProvider('contenidosQueRompenElFormato')]
    public function test_criterio_24_un_contenido_con_formato_invalido_da_502_respuesta_invalida_con_motivo_esquema(string $contenido): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $respuesta = $this->preguntar($usuario, self::cloudflare($contenido), ['clave_idempotencia' => $clave]);

        $this->afirmarInvalida($respuesta, $clave, 'esquema');
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function cuerposQueNoSonDeLaForma(): array
    {
        $contenido = self::contenido();

        return [
            'cuerpo que no es JSON' => ['esto no es JSON'],
            'cuerpo vacio' => [''],
            'forma distinta: data.choices' => [['data' => ['choices' => [['message' => ['content' => $contenido]]]]]],
            'forma distinta: output' => [['output' => $contenido]],
            'forma distinta: response' => [['result' => ['response' => $contenido]]],
            'contenido nulo' => [self::cloudflare(null)],
            'contenido vacio' => [self::cloudflare('')],
            'mensaje sin contenido' => [['result' => ['choices' => [['message' => ['role' => 'assistant'], 'finish_reason' => 'stop']]]]],
        ];
    }

    #[DataProvider('cuerposQueNoSonDeLaForma')]
    public function test_criterio_24_una_forma_de_respuesta_no_aceptada_o_un_contenido_vacio_da_502_respuesta_invalida_sin_motivo(mixed $cuerpo): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $respuesta = $this->preguntar($usuario, $cuerpo, ['clave_idempotencia' => $clave]);

        $this->afirmarInvalida($respuesta, $clave, null);
    }

    public function test_criterio_24_una_respuesta_3xx_es_invalida_y_no_repite_el_pedido_en_el_destino(): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $this->simular(Http::response('', 302, ['Location' => 'https://api.cloudflare.com/client/v4/otra-ruta']));

        $respuesta = $this->consultar($usuario, $this->cuerpo(['clave_idempotencia' => $clave]));

        $this->afirmarInvalida($respuesta, $clave, null);
        $this->assertCount(1, $this->llamadas, 'No se sigue la redirección');
    }

    public function test_criterio_24_el_limite_de_400_caracteres_de_la_respuesta_se_acepta_en_400_exactos(): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = str_repeat('a', 400);

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, [2])));

        $this->afirmarConCita($respuesta, [2]);
        $this->assertSame($modelo, $this->ultimaFila()->respuesta_texto, 'Se guarda entera (hasta 400 caracteres)');
    }

    public function test_criterio_24_un_contenido_invalido_no_cuenta_como_respondida_y_el_siguiente_correcto_deja_4_restantes(): void
    {
        $usuario = $this->jugadorConsentido();
        $this->preguntar($usuario, self::cloudflare('no es json'))->assertStatus(502);

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido()));

        $this->assertSame(4, $respuesta->json('restantes_hoy'), 'Solo las respondidas bajan restantes_hoy');
    }

    // ---- Criterio 25 ----

    /**
     * @return array<string, array{0: string, 1: int, 2: string, 3: string, 4: string, 5: int}>
     */
    public static function erroresDelProveedor(): array
    {
        return [
            'tiempo agotado' => ['timeout', 504, 'tiempo_agotado', self::MSG_TIEMPO, 'timeout', 1],
            'falla de conexion tras el reintento' => ['conexion', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'conexion', 2],
            'http 401' => ['http:401', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'clave', 1],
            'http 403' => ['http:403', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'clave', 1],
            'http 404' => ['http:404', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'http_4xx', 1],
            'http 400' => ['http:400', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'http_4xx', 1],
            'http 500' => ['http:500', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'http_5xx', 1],
            'http 502' => ['http:502', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'http_5xx', 1],
            'http 503' => ['http:503', 502, 'proveedor_error', self::MSG_PROVEEDOR, 'http_5xx', 1],
            'http 429 (el proveedor alcanzo su limite)' => ['http:429', 503, 'cupo_proveedor', self::MSG_CUPO, 'limite_cloudflare', 1],
            'esquema no cumplido' => ['esquema', 502, 'respuesta_invalida', self::MSG_INVALIDA, 'json_mode_no_cumplido', 1],
        ];
    }

    #[DataProvider('erroresDelProveedor')]
    public function test_criterio_25_mapa_de_errores_del_proveedor_y_el_mensaje_literal_no_aparece_en_la_respuesta_la_base_ni_el_log(string $caso, int $http, string $codigo, string $mensaje, string $categoria, int $llamadas): void
    {
        Sleep::fake();
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $errorCloudflare = ['success' => false, 'result' => null, 'errors' => [['code' => 1234, 'message' => 'MARCADOR-ERROR-CF-6031 detalle interno']], 'messages' => [], 'texto_respuesta' => 'CUERPO-DE-RESPUESTA-4410'];
        $encabezados = ['X-Marcador' => 'ENCABEZADO-SECRETO-88', 'Set-Cookie' => 'cf_cookie=COOKIE-DE-CF-7720'];
        $simulado = match (true) {
            $caso === 'timeout' => function (): never {
                throw self::fallaDeTiempo();
            },
            $caso === 'conexion' => function (): never {
                throw self::fallaDeConexion();
            },
            $caso === 'esquema' => fn () => Http::response(['success' => false, 'errors' => [['message' => "JSON Mode couldn't be met MARCADOR-ERROR-CF-6031"]]] + $errorCloudflare, 400, $encabezados),
            default => fn () => Http::response($errorCloudflare, (int) substr($caso, 5), $encabezados),
        };

        $respuesta = $this->preguntar($usuario, $simulado, ['clave_idempotencia' => $clave]);

        $json = $this->afirmarError($respuesta, $http, $codigo, $mensaje);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->assertCount($llamadas, $this->llamadas, 'Cantidad de llamadas al simulado');
        $fila = $this->ultimaFila();
        $this->assertSame('error', $fila->estado);
        $this->assertSame($categoria, $fila->categoria_error);
        $this->assertSame($llamadas, (int) $fila->llamadas_enviadas);
        $httpEsperado = match (true) {
            str_starts_with($caso, 'http:') => (int) substr($caso, 5),
            $caso === 'esquema' => 400,
            default => null, // sin respuesta HTTP: tiempo agotado o falla de conexión
        };
        $this->assertSame($httpEsperado, $fila->http === null ? null : (int) $fila->http, 'http');
        $this->assertNull($fila->respuesta_texto);
        $this->assertNull($fila->articulos_citados);
        $this->assertNotNull($fila->terminada_en);
        $this->assertSame(['filas' => 1, 'llamadas' => $llamadas], $this->conteo());
        $base = $this->volcado();
        $log = (string) file_get_contents($logs);
        foreach (['MARCADOR-ERROR-CF-6031', 'MARCADOR-EXCEPCION-6032', 'CUERPO-DE-RESPUESTA-4410', 'ENCABEZADO-SECRETO-88', 'COOKIE-DE-CF-7720', "JSON Mode couldn't be met", 'cURL error', 'cuenta-ficticia', 'token-ficticio', 'api.cloudflare.com'] as $marcador) {
            $this->assertStringNotContainsString($marcador, (string) $respuesta->getContent(), "La respuesta no puede mostrar «{$marcador}»");
            $this->assertStringNotContainsString($marcador, $base, "La base no puede guardar «{$marcador}»");
            $this->assertStringNotContainsString($marcador, $log, "El log no puede contener «{$marcador}»");
        }
    }

    public function test_criterio_25_una_falla_de_conexion_que_se_recupera_en_el_reintento_da_la_respuesta_correcta(): void
    {
        Sleep::fake();
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->preguntar($usuario, function (int $n) {
            if ($n === 1) {
                throw self::fallaDeConexion();
            }

            return self::cloudflare(self::contenido());
        });

        $this->afirmarConCita($respuesta, [2]);
        $this->assertCount(2, $this->llamadas);
    }

    // ---- Criterio 26 ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function formasConRazonamiento(): array
    {
        return ['result' => ['result'], 'raiz' => ['raiz']];
    }

    #[DataProvider('formasConRazonamiento')]
    public function test_criterio_26_un_campo_de_razonamiento_no_aparece_en_la_base_ni_en_el_log_ni_en_la_respuesta(string $forma): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();
        $usage = ['prompt_tokens' => 820, 'completion_tokens' => 424, 'total_tokens' => 1244, 'completion_tokens_details' => ['reasoning_tokens' => 354]];
        $simulado = self::cloudflare(self::contenido(), $forma, $usage, [
            'reasoning_content' => 'RAZONAMIENTO-MARCADOR-7741 el usuario pregunta por el artículo 2 y pienso que...',
            'reasoning' => 'RAZONAMIENTO-MARCADOR-7742 otra forma de razonamiento',
        ]);

        $respuesta = $this->preguntar($usuario, $simulado);

        $this->afirmarConCita($respuesta, [2]);
        foreach (['RAZONAMIENTO-MARCADOR-7741', 'RAZONAMIENTO-MARCADOR-7742'] as $marcador) {
            $this->assertStringNotContainsString($marcador, (string) $respuesta->getContent());
            $this->assertStringNotContainsString($marcador, $this->volcado(), 'El razonamiento no se guarda');
            $this->assertStringNotContainsString($marcador, (string) file_get_contents($logs), 'El razonamiento no se registra');
        }
        $this->assertSame(354, (int) $this->ultimaFila()->tokens_razonamiento, 'La cantidad de tokens de razonamiento sí se guarda (es un número)');
    }

    // ---- Criterios 59 a 61: varias citas ----

    private const PREGUNTA_COMBINADA = '¿Cuántos puntos vale ganar una serie y cuántos jugadores hacen falta para empezar?';

    public function test_criterio_59_una_pregunta_combinada_con_dos_articulos_da_dos_citas_ordenadas_3_y_6(): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = 'Ganar una serie vale 3 puntos y hacen falta al menos 4 jugadores conectados para empezar.';

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, [6, 3])), ['pregunta' => self::PREGUNTA_COMBINADA]);

        $json = $this->afirmarConCita($respuesta, [6, 3]);
        $this->assertSame([3, 6], array_column($json['citas'], 'articulo'), 'Ordenadas de menor a mayor');
        $this->assertSame($modelo, $json['texto']);
        $this->assertEqualsCanonicalizing([3, 6], json_decode((string) $this->ultimaFila()->articulos_citados, true));
    }

    public function test_criterio_60_con_tres_articulos_da_tres_citas_ordenadas_3_4_y_6(): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = 'Ganar una serie vale 3 puntos, un mapa termina cuando un equipo gana 13 rondas y hacen falta al menos 4 jugadores conectados.';

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, [6, 4, 3])), ['pregunta' => self::PREGUNTA_COMBINADA]);

        $json = $this->afirmarConCita($respuesta, [6, 4, 3]);
        $this->assertSame([3, 4, 6], array_column($json['citas'], 'articulo'));
    }

    public function test_criterio_60_si_cita_solo_3_y_6_pero_la_respuesta_trae_una_cifra_que_solo_esta_en_el_4_es_no_verificada(): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = 'Ganar una serie vale 3 puntos, un mapa termina cuando un equipo gana 13 rondas y hacen falta al menos 4 jugadores conectados.';

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, [3, 6])), ['pregunta' => self::PREGUNTA_COMBINADA]);

        $this->afirmarNoVerificada($respuesta, 'cifra_no_respaldada', 'un mapa termina cuando');
    }

    /**
     * @return array<string, array{0: list<int>}>
     */
    public static function listasDeCitasFueraDeLoPedido(): array
    {
        return [
            'vacia' => [[]],
            'repetida' => [[2, 2]],
            'repetida entre tres' => [[3, 6, 3]],
            'cuatro distintas existentes' => [[1, 2, 3, 4]],
            'cinco' => [[1, 2, 3, 4, 5]],
        ];
    }

    /**
     * @param  list<int>  $articulos
     */
    #[DataProvider('listasDeCitasFueraDeLoPedido')]
    public function test_criterio_61_una_lista_de_citas_fuera_de_lo_pedido_da_no_verificada_citas_invalidas_sin_recortar_ni_mostrar_articulos(array $articulos): void
    {
        $usuario = $this->jugadorConsentido();
        $modelo = 'MarcadorCItres sin cifras';

        $respuesta = $this->preguntar($usuario, self::cloudflare(self::contenido($modelo, $articulos)));

        $this->afirmarNoVerificada($respuesta, 'citas_invalidas', 'MarcadorCItres');
        foreach ($this->articulosDe(self::COPA) as [, $texto]) {
            $this->assertStringNotContainsString($texto, (string) $respuesta->getContent(), 'No se muestra ningún artículo ni se recorta la lista');
        }
    }

    public function test_criterio_61_la_lista_de_citas_invalida_cuenta_como_respondida_en_el_tope_diario(): void
    {
        $usuario = $this->jugadorConsentido();

        $primera = $this->preguntar($usuario, self::cloudflare(self::contenido('Marcador-CI sin cifras', [])));
        $segunda = $this->preguntar($usuario, self::cloudflare(self::contenido('Marcador-CI sin cifras', [2, 2])));

        $this->assertSame(4, $primera->json('restantes_hoy'));
        $this->assertSame(3, $segunda->json('restantes_hoy'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function listasConElementosQueNoSonEnteros(): array
    {
        return [
            'texto' => [['2']],
            'decimal' => [[2.5]],
            'nulo' => [[null]],
            'booleano' => [[true]],
        ];
    }

    #[DataProvider('listasConElementosQueNoSonEnteros')]
    public function test_criterio_61_una_lista_con_un_elemento_no_entero_da_502_respuesta_invalida_que_no_cuenta_como_respondida(mixed $articulos): void
    {
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();

        $invalida = $this->preguntar($usuario, self::cloudflare(self::contenido('x', $articulos)), ['clave_idempotencia' => $clave]);

        $this->afirmarInvalida($invalida, $clave, 'esquema');
        $valida = $this->preguntar($usuario, self::cloudflare(self::contenido()));
        $this->afirmarConCita($valida, [2], self::COPA, 4);
    }
}
