<?php

namespace Tests\Feature\Asistente;

use App\Models\Articulo;
use App\Models\Reglamento;
use App\Models\Torneo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BaseDePruebas;
use Tests\Support\Textos;

/**
 * Criterios automáticos 1 a 8 de docs/contratos/reglamentos-y-asistente.md (torneos y reglamentos).
 * PostgreSQL real; la IA se simula (criterio 8: ninguna página GET la llama).
 */
class TorneosTest extends CasoDeAsistente
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function torneos(): array
    {
        return ['copa' => [self::COPA], 'liga' => [self::LIGA], 'cartas' => [self::CARTAS]];
    }

    private function textoDeElemento(string $html, string $id): ?string
    {
        $documento = new \DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);
        $nodo = (new \DOMXPath($documento))->query("//*[@id='{$id}']")->item(0);

        return $nodo === null ? null : trim((string) preg_replace('/\s+/u', ' ', $nodo->textContent));
    }

    private function normalizar(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    private function afirmarQueLaBaseRechaza(callable $accion, string $que): void
    {
        try {
            $accion();
        } catch (QueryException|\PDOException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail("La base debía rechazar: {$que}");
    }

    // ---- Criterio 1 ----

    public function test_criterio_01_la_lista_de_torneos_responde_200_sin_sesion_con_los_3_torneos_su_version_vigente_y_el_aviso(): void
    {
        $respuesta = $this->verPagina('/torneos');

        $respuesta->assertOk();
        $this->assertGuest();
        $texto = $this->textoVisible((string) $respuesta->getContent());

        $this->assertStringContainsString(Textos::AVISO, $texto, 'Falta el aviso de datos ficticios');
        $nombres = [
            'Copa de shooter táctico 5 contra 5 (ficticia)' => ['Shooter táctico', 'Reglamento versión 1'],
            'Liga de fútbol virtual 1 contra 1 (ficticia)' => ['Fútbol virtual', 'Reglamento versión 2'],
            'Torneo de juego de cartas digital (ficticio)' => ['Juego de cartas digital', 'Reglamento versión 1'],
        ];
        $posiciones = [];
        foreach ($nombres as $nombre => [$disciplina, $version]) {
            $posicion = mb_strpos($texto, $nombre);
            $this->assertNotFalse($posicion, "Falta el torneo {$nombre}");
            $posiciones[] = $posicion;
        }
        $ordenadas = $posiciones;
        sort($ordenadas);
        $this->assertSame($ordenadas, $posiciones, 'Orden por nombre');

        // Cada torneo, con su disciplina y su versión vigente, entre su nombre y el siguiente.
        $inicios = array_values($posiciones);
        $inicios[] = mb_strlen($texto);
        $i = 0;
        foreach ($nombres as $nombre => [$disciplina, $version]) {
            $fila = mb_substr($texto, $inicios[$i], $inicios[$i + 1] - $inicios[$i]);
            $this->assertStringContainsString($disciplina, $fila, "{$nombre}: disciplina");
            $this->assertStringContainsString($version, $fila, "{$nombre}: versión vigente");
            if (str_starts_with($nombre, 'Liga')) {
                // La liga tiene v1 anterior y v2 vigente: la lista muestra solo la vigente.
                $this->assertStringNotContainsString('Reglamento versión 1', $fila, 'La liga muestra solo su versión vigente');
            }
            $i++;
        }
        $this->assertSame(3, substr_count($texto, 'Reglamento versión'), 'Una fila por torneo');
    }

    public function test_criterio_01_los_enlaces_de_la_lista_llevan_a_la_ficha_de_cada_torneo(): void
    {
        $html = (string) $this->verPagina('/torneos')->getContent();

        foreach ([self::COPA, self::LIGA, self::CARTAS] as $slug) {
            $this->assertMatchesRegularExpression('#href=["\'][^"\']*/torneos/'.preg_quote($slug, '#').'["\']#', $html, "Falta el enlace a {$slug}");
        }
    }

    // ---- Criterio 2 ----

    #[DataProvider('torneos')]
    public function test_criterio_02_la_ficha_muestra_todos_los_articulos_vigentes_numerados_y_con_el_texto_guardado(string $slug): void
    {
        $respuesta = $this->verPagina("/torneos/{$slug}");

        $respuesta->assertOk();
        $html = (string) $respuesta->getContent();
        $torneo = DB::table('torneos')->where('slug', $slug)->first();
        $reglamento = DB::table('reglamentos')->where('torneo_id', $torneo->id)->where('vigente', true)->first();
        $articulos = $this->articulosDe($slug);
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString($torneo->nombre, $texto);
        $this->assertStringContainsString($torneo->disciplina, $texto);
        $this->assertStringContainsString($torneo->descripcion, $texto);
        $this->assertStringContainsString(Carbon::parse($torneo->fecha_inicio)->format('Y-m-d'), $texto, 'Fecha ficticia del torneo');
        $publicado = Carbon::parse($reglamento->publicado_en)->utc()->format('Y-m-d');
        $this->assertStringContainsString("Reglamento, versión {$reglamento->version}, publicado el {$publicado}", $texto);

        preg_match_all('/id=["\']articulo-(\d+)["\']/', $html, $coincidencias);
        $this->assertSame(array_keys($articulos), array_map('intval', $coincidencias[1]), 'Un elemento id="articulo-N" por artículo, en orden');

        foreach ($articulos as $numero => [$titulo, $contenido]) {
            $elemento = $this->textoDeElemento($html, "articulo-{$numero}");
            $this->assertNotNull($elemento, "Falta el elemento articulo-{$numero}");
            $this->assertStringContainsString("Artículo {$numero}. {$titulo}", $elemento);
            $this->assertStringContainsString($this->normalizar($contenido), $elemento, "El texto del artículo {$numero} es idéntico al guardado");
        }
    }

    public function test_criterio_02_la_ficha_de_la_liga_muestra_solo_la_version_vigente(): void
    {
        $html = (string) $this->verPagina('/torneos/'.self::LIGA)->getContent();
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString('2 tiempos de 6 minutos', $texto);
        $this->assertStringNotContainsString('2 tiempos de 4 minutos', $texto);
        $this->assertStringNotContainsString('versión anterior', $texto);
    }

    public function test_criterio_02_un_slug_inexistente_devuelve_404_con_el_mensaje_del_contrato(): void
    {
        foreach (['no-existe', 'copa-shooter-tactico-5v5-x', 'COPA-SHOOTER-TACTICO-5V5x', '..%2Fetc'] as $slug) {
            $respuesta = $this->verPagina("/torneos/{$slug}");

            $respuesta->assertNotFound();
            $this->assertStringContainsString(Textos::ERROR_404, $this->textoVisible((string) $respuesta->getContent()), $slug);
        }
    }

    // ---- Criterio 3 ----

    public function test_criterio_03_la_version_anterior_muestra_el_cartel_el_texto_de_la_v1_y_no_la_caja_del_asistente(): void
    {
        $jugador = $this->jugadorConsentido();

        foreach ([null, $jugador] as $usuario) {
            $respuesta = $this->verPagina('/torneos/'.self::LIGA.'/reglamento/1', $usuario);

            $respuesta->assertOk();
            $html = (string) $respuesta->getContent();
            $texto = $this->textoVisible($html);
            $this->assertStringContainsString('Esta es una versión anterior del reglamento (versión 1). El asistente usa solo la versión vigente.', $texto);
            $this->assertStringContainsString('2 tiempos de 4 minutos', $texto);
            $this->assertStringNotContainsString('2 tiempos de 6 minutos', $texto);
            $this->assertStringContainsString('Reglamento, versión 1', $texto);
            foreach (['Ingresá para preguntarle al asistente', 'primero tenés que leer y aceptar', 'Te quedan', 'Preguntar', 'Consultando'] as $cajaDelAsistente) {
                $this->assertStringNotContainsString($cajaDelAsistente, $texto, 'La versión anterior no trae la caja del asistente');
            }
            $this->assertStringNotContainsString('<textarea', $html);
            $this->assertSame(10, preg_match_all('/id=["\']articulo-\d+["\']/', $html), 'Los 10 artículos de la v1');
        }
    }

    public function test_criterio_03_la_version_2_es_la_vigente_y_no_lleva_el_cartel_de_version_anterior(): void
    {
        $respuesta = $this->verPagina('/torneos/'.self::LIGA.'/reglamento/2');

        $respuesta->assertOk();
        $texto = $this->textoVisible((string) $respuesta->getContent());
        $this->assertStringContainsString('2 tiempos de 6 minutos', $texto);
        $this->assertStringNotContainsString('2 tiempos de 4 minutos', $texto);
        $this->assertStringNotContainsString('versión anterior', $texto);
    }

    public function test_criterio_03_la_ficha_del_torneo_con_una_sola_version_la_trae_tambien_por_su_numero_sin_cartel(): void
    {
        $texto = $this->textoVisible((string) $this->verPagina('/torneos/'.self::COPA.'/reglamento/1')->getContent());

        $this->assertStringContainsString('Reglamento, versión 1', $texto);
        $this->assertStringNotContainsString('versión anterior', $texto);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function versionesInvalidas(): array
    {
        return [
            'inexistente' => ['3'],
            'cero' => ['0'],
            'negativa' => ['-1'],
            'no numerica' => ['abc'],
            'numero con letras' => ['2abc'],
            'decimal' => ['1.5'],
            'enorme' => ['99999999999999999999999'],
            'vacia con barra' => [' '],
        ];
    }

    #[DataProvider('versionesInvalidas')]
    public function test_criterio_03_una_version_inexistente_cero_negativa_o_no_numerica_devuelve_404(string $version): void
    {
        $this->verPagina('/torneos/'.self::LIGA.'/reglamento/'.rawurlencode($version))->assertNotFound();
    }

    public function test_criterio_03_la_version_de_un_torneo_inexistente_devuelve_404(): void
    {
        $this->verPagina('/torneos/no-existe/reglamento/1')->assertNotFound();
    }

    // ---- Criterio 4 ----

    public function test_criterio_04_un_articulo_con_script_o_html_se_muestra_como_texto_y_no_se_ejecuta(): void
    {
        $torneo = Torneo::factory()->create(['slug' => 'torneo-con-script']);
        $reglamento = Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => 1, 'vigente' => true]);
        $peligroso = "<script>alert('xss-4242')</script> y <b>negrita</b> & <img src=x onerror=alert(1)>";
        Articulo::factory()->create(['reglamento_id' => $reglamento->id, 'numero' => 1, 'titulo' => '<i>Título</i> <script>alert("t")</script>', 'texto' => $peligroso]);

        foreach (['/torneos/torneo-con-script', '/torneos/torneo-con-script/reglamento/1'] as $ruta) {
            $html = (string) $this->verPagina($ruta)->getContent();

            $this->assertStringNotContainsString("<script>alert('xss-4242')</script>", $html, "{$ruta}: el script del artículo no puede salir sin escapar");
            $this->assertStringNotContainsString('<script>alert("t")</script>', $html, "{$ruta}: ni el del título");
            $this->assertStringNotContainsString('<b>negrita</b>', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('<i>Título</i>', $html);
            $this->assertStringContainsString('&lt;script&gt;', $html, 'Se escapa en vez de borrarse');
            $elemento = $this->textoDeElemento($html, 'articulo-1');
            $this->assertNotNull($elemento);
            $this->assertStringContainsString($this->normalizar($peligroso), $elemento, 'El texto aparece idéntico, como texto');
        }
    }

    // ---- Criterio 5 ----

    public function test_criterio_05_los_datos_de_ejemplo_cumplen_los_limites_y_la_numeracion(): void
    {
        $this->assertSame(3, Torneo::query()->count());
        $this->assertEqualsCanonicalizing([self::COPA, self::LIGA, self::CARTAS], DB::table('torneos')->pluck('slug')->all());
        $esperados = [self::COPA => [10, 1], self::LIGA => [10, 2], self::CARTAS => [9, 1]];

        foreach (DB::table('reglamentos')->get() as $reglamento) {
            $articulos = DB::table('articulos')->where('reglamento_id', $reglamento->id)->orderBy('numero')->get();
            $numeros = $articulos->pluck('numero')->map(fn ($n) => (int) $n)->all();
            $this->assertSame(range(1, count($numeros)), $numeros, "Reglamento {$reglamento->id}: números consecutivos desde 1");
            $this->assertGreaterThanOrEqual(1, count($numeros));
            $this->assertLessThanOrEqual(25, count($numeros));
            $palabras = 0;
            foreach ($articulos as $a) {
                $palabras += count(preg_split('/\s+/u', trim($a->titulo.' '.$a->texto), -1, PREG_SPLIT_NO_EMPTY));
                $this->assertLessThanOrEqual(100, mb_strlen($a->titulo));
                $this->assertLessThanOrEqual(1000, mb_strlen($a->texto));
                $this->assertSame($a->texto, strip_tags($a->texto), 'Texto plano: sin HTML');
            }
            $this->assertLessThanOrEqual(2500, $palabras);
            $this->assertSame($palabras, (int) $reglamento->palabras, 'palabras = palabras de títulos y textos');
        }

        foreach ($esperados as $slug => [$cantidad, $versionVigente]) {
            $torneoId = $this->torneoId($slug);
            $this->assertSame($cantidad, count($this->articulosDe($slug)), "{$slug}: cantidad de artículos");
            $vigentes = DB::table('reglamentos')->where('torneo_id', $torneoId)->where('vigente', true)->pluck('version')->map(fn ($v) => (int) $v)->all();
            $this->assertSame([$versionVigente], $vigentes, "{$slug}: un solo reglamento vigente");
        }
        $this->assertSame([1, 2], DB::table('reglamentos')->where('torneo_id', $this->torneoId(self::LIGA))->orderBy('version')->pluck('version')->map(fn ($v) => (int) $v)->all());
    }

    public function test_criterio_05_la_liga_difiere_entre_v1_y_v2_solo_en_el_articulo_3(): void
    {
        $v1 = $this->articulosDe(self::LIGA, 1);
        $v2 = $this->articulosDe(self::LIGA, 2);

        $this->assertStringContainsString('2 tiempos de 4 minutos', $v1[3][1]);
        $this->assertStringContainsString('2 tiempos de 6 minutos', $v2[3][1]);
        $this->assertStringNotContainsString('6 minutos', $v1[3][1]);
        $this->assertStringNotContainsString('4 minutos', $v2[3][1]);
        unset($v1[3], $v2[3]);
        $this->assertSame($v1, $v2, 'Los demás artículos son iguales en las dos versiones');
    }

    public function test_criterio_05_las_cifras_clave_de_los_reglamentos_de_ejemplo(): void
    {
        $copa = $this->articulosDe(self::COPA);
        $this->assertStringContainsString('8 personas', $copa[2][1], 'Es el artículo de la prueba real: 8 personas como máximo');
        $this->assertSame('Lista del equipo', $copa[2][0]);
        $this->assertStringContainsString('4 jugadores', $copa[3][1]);
        $this->assertStringContainsString('13 rondas', $copa[4][1]);
        $this->assertStringContainsString('3 puntos', $copa[6][1]);

        $cartas = implode(' ', array_column($this->articulosDe(self::CARTAS), 1));
        foreach (['30 cartas', '2 copias', '60 segundos', '5 rondas', '24 horas'] as $cifra) {
            $this->assertStringContainsString($cifra, $cartas);
        }

        $liga = implode(' ', array_column($this->articulosDe(self::LIGA), 1));
        foreach (['16 participantes', '3 puntos', '1 punto', '5 minutos', '3 minutos', '3 a 0', '24 horas'] as $cifra) {
            $this->assertStringContainsString($cifra, $liga);
        }
    }

    public function test_criterio_05_los_textos_de_ejemplo_van_en_digitos_sin_costos_premios_edades_ni_seguros(): void
    {
        $palabrasNumericas = '/\b(cero|dos|tres|cuatro|cinco|seis|siete|ocho|nueve|diez|once|doce|trece|catorce|quince|veinte|treinta|cuarenta|cincuenta|sesenta|setenta|ochenta|noventa|cien|ciento|mil)\b/iu';
        $temasProhibidos = '/\b(costos?|precios?|premios?|edad(es)?|seguros?|pesos|dólares|dolares|inscripci[oó]n paga|gratis)\b/iu';

        foreach (DB::table('articulos')->get() as $articulo) {
            foreach ([$articulo->titulo, $articulo->texto] as $texto) {
                $this->assertDoesNotMatchRegularExpression($palabrasNumericas, $texto, "Cifra escrita con palabras en el artículo {$articulo->numero} del reglamento {$articulo->reglamento_id}");
                $this->assertDoesNotMatchRegularExpression($temasProhibidos, $texto, "Tema que ningún reglamento de ejemplo debe tratar (artículo {$articulo->numero}, reglamento {$articulo->reglamento_id})");
            }
        }
    }

    public function test_criterio_05_los_nombres_slugs_y_textos_son_de_videojuegos_por_genero_generico_sin_marcas_reales(): void
    {
        $reales = '/\b(counter[- ]?strike|cs:?go|cs2|valorant|fifa|ea sports|efootball|pes 20|fortnite|call of duty|overwatch|league of legends|dota|rocket league|apex|pubg|rainbow six|siege|magic|hearthstone|yu-?gi-?oh|pok[eé]mon|gwent|marvel snap|uefa|conmebol|afa|fifpro|esl|riot|blizzard|activision|valve|epic games|konami|nintendo|sony|playstation|xbox|steam|twitch|mundial|champions|libertadores|premier|laliga|bundesliga)\b/iu';

        $texto = '';
        foreach (DB::table('torneos')->get() as $torneo) {
            $this->assertMatchesRegularExpression('/\(fictici[oa]\)$/u', $torneo->nombre, 'El nombre dice que es ficticio');
            $texto .= " {$torneo->slug} {$torneo->nombre} {$torneo->disciplina} {$torneo->descripcion}";
        }
        foreach (DB::table('articulos')->get() as $articulo) {
            $texto .= " {$articulo->titulo} {$articulo->texto}";
        }

        $this->assertDoesNotMatchRegularExpression($reales, $texto, 'Marca, título, liga u organización real en los datos de ejemplo (D-070)');
        $this->assertStringContainsString('ficticio', mb_strtolower($texto));
    }

    public function test_criterio_05_la_base_rechaza_un_segundo_reglamento_vigente_por_torneo(): void
    {
        $liga = $this->torneoId(self::LIGA);
        $copa = $this->torneoId(self::COPA);

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 2, 'vigente' => true, 'palabras' => 10]), 'insertar un segundo vigente');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->where('torneo_id', $liga)->where('version', 1)->update(['vigente' => true]), 'marcar vigente la v1 con la v2 vigente');
        $this->assertSame(1, DB::table('reglamentos')->where('torneo_id', $liga)->where('vigente', true)->count());
        $this->assertSame(2, DB::table('reglamentos')->where('torneo_id', $liga)->count());
    }

    public function test_criterio_05_la_base_rechaza_versiones_repetidas_o_menores_que_1_y_palabras_fuera_de_limite(): void
    {
        $copa = $this->torneoId(self::COPA);

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 1, 'vigente' => false, 'palabras' => 10]), 'versión repetida');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 0, 'vigente' => false, 'palabras' => 10]), 'versión 0');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 5, 'vigente' => false, 'palabras' => 2501]), 'más de 2.500 palabras');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 6, 'vigente' => false, 'palabras' => 0]), 'cero palabras');
        DB::table('reglamentos')->insert(['torneo_id' => $copa, 'version' => 7, 'vigente' => false, 'palabras' => 2500]);
        $this->assertSame(1, DB::table('reglamentos')->where('torneo_id', $copa)->where('version', 7)->count(), '2.500 palabras exactas se aceptan');
    }

    public function test_criterio_05_la_base_rechaza_articulos_fuera_de_limite_o_sin_numeracion_consecutiva(): void
    {
        $copa = $this->torneoId(self::COPA);
        $nuevo = DB::table('reglamentos')->insertGetId(['torneo_id' => $copa, 'version' => 8, 'vigente' => false, 'palabras' => 10]);
        $articulo = fn (int $numero, string $titulo = 'Título', string $texto = 'Texto.') => ['reglamento_id' => $nuevo, 'numero' => $numero, 'titulo' => $titulo, 'texto' => $texto];

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(26)), 'artículo 26');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(0)), 'artículo 0');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(1, str_repeat('t', 101))), 'título de 101 caracteres');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(1, 'Título', str_repeat('x', 1001))), 'texto de 1.001 caracteres');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(1, '   ')), 'título vacío');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(1, 'Título', '')), 'texto vacío');
        $this->assertSame(0, DB::table('articulos')->where('reglamento_id', $nuevo)->count(), 'Ninguno de los rechazados quedó guardado');

        // Numeración con un salto: se rechaza al confirmar.
        $this->afirmarQueLaBaseRechaza(function () use ($articulo): void {
            DB::transaction(function () use ($articulo): void {
                DB::table('articulos')->insert($articulo(1));
                DB::table('articulos')->insert($articulo(3));
            });
        }, 'numeración 1 y 3');
        // Numeración que no empieza en 1.
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(2)), 'un reglamento que empieza en el artículo 2');
        $this->assertSame(0, DB::table('articulos')->where('reglamento_id', $nuevo)->count());

        // Tampoco se repite un número, y de 25 se llega a 25 exactos.
        DB::transaction(function () use ($articulo): void {
            for ($n = 25; $n >= 1; $n--) {
                DB::table('articulos')->insert($articulo($n));
            }
        });
        $this->assertSame(25, DB::table('articulos')->where('reglamento_id', $nuevo)->count(), '25 artículos, insertados en cualquier orden dentro de la transacción');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->insert($articulo(25)), 'número repetido');
    }

    public function test_criterio_05_la_base_rechaza_slugs_invalidos(): void
    {
        // Desde el panel del administrador (11/12/2026) el estado es una columna propia: se indica explícito (el servidor nunca depende del valor por defecto).
        $torneo = fn (string $slug) => ['slug' => $slug, 'nombre' => 'N', 'disciplina' => 'D', 'descripcion' => 'Desc', 'fecha_inicio' => '2027-01-01', 'estado' => 'activo', 'publicado_en' => now()];

        foreach (['Con-Mayusculas', 'con espacio', 'con_guion_bajo', 'ñandú', '', str_repeat('a', 61), self::COPA] as $slug) {
            $this->afirmarQueLaBaseRechaza(fn () => DB::table('torneos')->insert($torneo($slug)), "slug «{$slug}»");
        }
        DB::table('torneos')->insert($torneo(str_repeat('a', 60)));
        $this->assertSame(4, Torneo::query()->count(), 'Un slug de 60 caracteres exactos se acepta');
    }

    // ---- Criterio 6 ----

    private function migracionDeEjemplo(): object
    {
        $archivos = glob(base_path('database/migrations/*_cargar_torneos_de_ejemplo.php')) ?: [];
        $this->assertNotEmpty($archivos);

        return require $archivos[0];
    }

    public function test_criterio_06_correr_de_nuevo_la_carga_con_la_base_migrada_no_duplica_ni_cambia_nada(): void
    {
        $antes = $this->volcado();
        $this->assertNotSame('', $antes);

        $this->migracionDeEjemplo()->up();
        $this->migracionDeEjemplo()->up();

        $this->assertSame($antes, $this->volcado(), 'Mismos datos, mismos ids, nada duplicado');
        $this->assertSame(3, Torneo::query()->count());
        $this->assertSame(4, Reglamento::query()->count());
        $this->assertSame(39, Articulo::query()->count());
    }

    public function test_criterio_06_con_un_torneo_y_una_version_ya_existentes_aunque_con_texto_distinto_no_los_cambia_ni_los_borra(): void
    {
        BaseDePruebas::vaciar($this->app);
        $torneo = Torneo::factory()->create(['slug' => self::COPA, 'nombre' => 'Nombre distinto (ficticio)']);
        $reglamento = Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => 1, 'vigente' => true, 'palabras' => 5]);
        Articulo::factory()->create(['reglamento_id' => $reglamento->id, 'numero' => 1, 'titulo' => 'Título distinto', 'texto' => 'Texto distinto que no debe pisarse.']);

        $this->migracionDeEjemplo()->up();

        $this->assertSame('Nombre distinto (ficticio)', Torneo::query()->where('slug', self::COPA)->value('nombre'), 'El torneo existente no se actualiza');
        $this->assertSame(1, Reglamento::query()->where('torneo_id', $torneo->id)->count(), 'La versión existente no se duplica ni se recrea');
        $articulos = Articulo::query()->where('reglamento_id', $reglamento->id)->get();
        $this->assertCount(1, $articulos, 'Los artículos de la versión existente no se reemplazan');
        $this->assertSame('Texto distinto que no debe pisarse.', $articulos[0]->texto);
        $this->assertSame($reglamento->id, Reglamento::query()->where('torneo_id', $torneo->id)->value('id'));
        // Lo que no existía sí se carga.
        $this->assertSame(3, Torneo::query()->count());
        $this->assertSame(2, Reglamento::query()->where('torneo_id', $this->torneoId(self::LIGA))->count());
    }

    public function test_criterio_06_la_carga_rechaza_un_reglamento_de_mas_de_25_articulos_o_de_mas_de_2500_palabras(): void
    {
        // La validación es privada de la migración (validar): se la invoca directamente porque los datos son fijos.
        $migracion = $this->migracionDeEjemplo();
        $validar = new \ReflectionMethod($migracion, 'validar');

        $articulos = fn (int $cantidad, string $texto = 'Texto corto.') => array_map(fn ($n) => ["Título {$n}", $texto], range(1, $cantidad));

        $validar->invoke($migracion, 'prueba', ['version' => 1, 'articulos' => $articulos(25)]);
        $this->addToAssertionCount(1); // 25 artículos se aceptan

        $rechaza = function (array $version, string $que) use ($validar, $migracion): void {
            try {
                $validar->invoke($migracion, 'prueba', $version);
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);

                return;
            }
            $this->fail("La carga debía rechazar: {$que}");
        };
        $rechaza(['version' => 1, 'articulos' => $articulos(26)], '26 artículos');
        $rechaza(['version' => 1, 'articulos' => []], 'ningún artículo');
        // 25 artículos con 100 palabras de texto más 2 de título cada uno = 2.550 palabras.
        $rechaza(['version' => 1, 'articulos' => $articulos(25, trim(str_repeat('palabra ', 100)))], 'más de 2.500 palabras');
        // Justo en 2.500: 25 artículos de 98 palabras de texto más 2 de título.
        $validar->invoke($migracion, 'prueba', ['version' => 1, 'articulos' => $articulos(25, trim(str_repeat('palabra ', 98)))]);
        $this->addToAssertionCount(1);
    }

    public function test_criterio_06_demo_preparar_no_carga_torneos(): void
    {
        BaseDePruebas::vaciar($this->app);
        config(['demo.cuentas_prueba' => [
            ['apodo' => 'Jugador de prueba 1', 'rol' => 'jugador', 'correo' => 'jugador.uno@ejemplo.test', 'clave' => 'clave-uno-ficticia-1'],
            ['apodo' => 'Jugador de prueba 2', 'rol' => 'jugador', 'correo' => 'jugador.dos@ejemplo.test', 'clave' => 'clave-dos-ficticia-2'],
            ['apodo' => 'Administrador de prueba', 'rol' => 'administrador', 'correo' => 'admin.prueba@ejemplo.test', 'clave' => 'clave-admin-ficticia-3'],
        ]]);

        Artisan::call('demo:preparar');

        $this->assertSame(0, Torneo::query()->count(), 'demo:preparar no carga torneos');
        $this->assertSame(0, Reglamento::query()->count());
        $this->assertSame(0, Articulo::query()->count());
    }

    // ---- Criterio 7 ----

    public function test_criterio_07_ninguna_ruta_de_torneos_reglamentos_o_articulos_acepta_metodos_que_modifiquen(): void
    {
        $revisadas = 0;
        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (! preg_match('#^torneos|reglamento|articulo#i', $uri)) {
                continue;
            }
            // Excepción aprobada: el panel del administrador (docs/contratos/panel-administrador.md, grupo auth +
            // SoloAdministrador + prefijo admin) crea, edita y cancela torneos y carga reglamentos nuevos por POST.
            // Los pedidos de personas sin rol administrador siguen sin poder modificar nada (criterio 3 del panel).
            if (str_starts_with($uri, 'admin/')) {
                continue;
            }
            // Excepción aprobada: docs/contratos/amistades-e-inscripcion.md (D-097, R-AI-08) agrega
            // POST /torneos/{slug}/inscripcion. No modifica torneos, reglamentos ni artículos: crea inscripciones.
            if ($uri === 'torneos/{slug}/inscripcion') {
                continue;
            }
            $revisadas++;
            $this->assertSame([], array_values(array_diff($ruta->methods(), ['GET', 'HEAD'])), "La ruta /{$uri} solo puede ser de lectura");
        }
        $this->assertGreaterThanOrEqual(3, $revisadas, 'Las 3 rutas de torneos existen');
    }

    public function test_criterio_07_pedidos_que_intentan_modificar_o_borrar_no_cambian_torneos_reglamentos_ni_articulos(): void
    {
        $admin = $this->administradorConsentido();
        $antes = BaseDePruebas::volcar($this->app, ['torneos', 'reglamentos', 'articulos']);
        $rutas = [
            '/torneos/'.self::COPA,
            '/torneos/'.self::COPA.'/reglamento/1',
            '/torneos/'.self::LIGA.'/reglamento/2',
            '/torneos/'.self::COPA.'/reglamento/1/articulos/2',
            '/torneos/'.self::COPA.'/articulos/2',
            '/torneos',
        ];

        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $metodo) {
            foreach ($rutas as $ruta) {
                $this->reiniciarSolicitud();
                $this->actingAs($admin);
                $this->withSession(['_token' => self::TOKEN_CSRF]);
                $respuesta = $this->call($metodo, $ruta, ['_token' => self::TOKEN_CSRF, 'texto' => 'TEXTO-INTRUSO-9981', 'vigente' => 0]);

                $this->assertGreaterThanOrEqual(400, $respuesta->getStatusCode(), "{$metodo} {$ruta} no puede responder como éxito");
            }
        }

        $this->assertSame($antes, BaseDePruebas::volcar($this->app, ['torneos', 'reglamentos', 'articulos']), 'Ningún pedido cambió los datos');
        $this->assertStringNotContainsString('TEXTO-INTRUSO-9981', $this->volcado());
    }

    public function test_criterio_07_la_base_no_deja_modificar_ni_borrar_articulos_ni_reglamentos_publicados(): void
    {
        $copa = $this->torneoId(self::COPA);
        $reglamento = $this->reglamentoVigenteId(self::COPA);
        $antes = BaseDePruebas::volcar($this->app, ['torneos', 'reglamentos', 'articulos']);

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->where('reglamento_id', $reglamento)->where('numero', 2)->update(['texto' => 'Cambio no permitido']), 'editar un artículo');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->where('reglamento_id', $reglamento)->where('numero', 2)->update(['numero' => 20]), 'renumerar un artículo');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('articulos')->where('reglamento_id', $reglamento)->where('numero', 10)->delete(), 'borrar un artículo');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->where('id', $reglamento)->update(['palabras' => 9]), 'cambiar las palabras');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->where('id', $reglamento)->update(['version' => 9]), 'cambiar la versión');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('reglamentos')->where('id', $reglamento)->delete(), 'borrar un reglamento');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('torneos')->where('id', $copa)->delete(), 'borrar un torneo con reglamentos');

        $this->assertSame($antes, BaseDePruebas::volcar($this->app, ['torneos', 'reglamentos', 'articulos']));
    }

    // ---- Criterio 8 ----

    public function test_criterio_08_ninguna_pagina_get_llama_al_cliente_de_ia(): void
    {
        $jugador = $this->jugadorConsentido();
        $admin = $this->administradorConsentido();
        $sinConsentimiento = $this->jugador();
        $rutas = [
            '/torneos',
            '/torneos/'.self::COPA,
            '/torneos/'.self::LIGA,
            '/torneos/'.self::CARTAS,
            '/torneos/'.self::LIGA.'/reglamento/1',
            '/torneos/'.self::LIGA.'/reglamento/2',
            '/torneos/no-existe',
            '/asistente/consentimiento',
        ];

        foreach ([null, $jugador, $admin, $sinConsentimiento] as $usuario) {
            foreach ($rutas as $ruta) {
                $this->verPagina($ruta, $usuario);
            }
        }

        $this->assertCount(0, $this->llamadas, 'El simulado no recibió ninguna llamada');
        $this->assertSame(['filas' => 0, 'llamadas' => 0], $this->conteo(), 'Leer páginas no reserva ni cuenta nada');
    }
}
