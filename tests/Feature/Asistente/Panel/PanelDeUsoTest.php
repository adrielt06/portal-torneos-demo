<?php

namespace Tests\Feature\Asistente\Panel;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Asistente\Proteccion\CasoDeProteccion;
use Tests\Support\BaseDePruebas;
use Tests\Support\Textos;

/**
 * Criterios 1 a 16 de docs/contratos/panel-de-uso.md (sección 8): panel de uso dentro de GET /admin/asistente.
 *
 * - PostgreSQL real, IA simulada (cero llamadas esperadas) y reloj congelado en HORA_BASE (2026-12-03 15:30 UTC).
 * - Las cifras se buscan por texto visible: etiqueta del contrato + primer número que la sigue. Neuronas con coma
 *   decimal y 2 decimales (3,75). El contrato no fija el diseño de las tablas: si una etiqueta cambia, se informa.
 * - Las alertas se buscan dentro de los bloques role="alert" (críticas) y role="status" (avisos).
 */
class PanelDeUsoTest extends CasoDeProteccion
{
    private const PANEL = '/admin/asistente';

    private ?User $otro = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->otro = null;
    }

    // ---- Ayudas ----

    /** Usuario ficticio dueño de las filas que no son de quien mira. */
    private function otro(): User
    {
        return $this->otro ??= $this->jugador(['apodo' => 'OtraPersonaPanel', 'correo' => 'otra.persona.panel@ejemplo.test']);
    }

    /**
     * Inserta una fila de consultas_asistente. Las claves son nombres de columna (usuario_id, estado, categoria_error,
     * llamadas_enviadas, ms, neuronas, tokens_entrada, tokens_salida, creada_en, respuesta_texto, pregunta_hmac).
     *
     * @param  array<string, mixed>  $c
     */
    private function fila(array $c = []): void
    {
        $estado = $c['estado'] ?? 'respuesta_con_cita';
        $reservada = $estado === 'reservada';
        $creada = Carbon::parse($c['creada_en'] ?? now(), 'UTC')->utc()->format('Y-m-d H:i:sP');
        $fila = [
            'clave_idempotencia' => $this->uuid(),
            'usuario_id' => $c['usuario_id'] ?? $this->otro()->id,
            'torneo_id' => $this->torneoId(self::COPA),
            'reglamento_id' => $this->reglamentoVigenteId(self::COPA),
            'pregunta_hmac' => hash('sha256', $this->uuid()),
            'pregunta_largo' => 20,
            'estado' => $estado,
            'categoria_error' => $estado === 'error' ? 'http_5xx' : null,
            'motivo_validacion' => $estado === 'no_verificada' ? 'cifra_no_respaldada' : null,
            'articulos_citados' => $estado === 'respuesta_con_cita' ? '[2]' : null,
            'modo' => 'C',
            'respuesta_texto' => $estado === 'respuesta_con_cita' ? 'Texto sembrado.' : null,
            'llamadas_enviadas' => 1,
            'http' => $reservada ? null : 200,
            'ms' => $reservada ? null : 100,
            'creada_en' => $creada,
            'terminada_en' => $reservada ? null : $creada,
        ];
        unset($c['creada_en']);
        DB::table('consultas_asistente')->insert(array_merge($fila, $c));
    }

    private function html(TestResponse $respuesta): string
    {
        return (string) $respuesta->getContent();
    }

    /** Abre el panel como administrador (OK esperado) y devuelve el HTML. */
    private function abrir(?User $admin = null): string
    {
        $respuesta = $this->verPagina(self::PANEL, $admin ?? $this->administrador());
        $respuesta->assertOk();

        return $this->html($respuesta);
    }

    /** Primer número (tal como se ve) que sigue a la etiqueta, o null si la etiqueta no está. */
    private function cifra(string $html, string $etiqueta): ?string
    {
        $texto = $this->textoVisible($html);
        if (preg_match('/'.preg_quote($etiqueta, '/').'\D{0,40}?(\d[\d.]*(?:,\d+)?)/iu', $texto, $m) !== 1) {
            return null;
        }

        return rtrim($m[1], '.,');
    }

    /** Hasta $largo caracteres de texto visible desde la etiqueta. */
    private function ventana(string $html, string $etiqueta, int $largo = 160): string
    {
        $texto = $this->textoVisible($html);
        $pos = mb_stripos($texto, $etiqueta);
        $this->assertNotFalse($pos, "El panel no muestra «{$etiqueta}».");

        return mb_substr($texto, (int) $pos, $largo);
    }

    private function afirmarCifra(string $esperada, string $html, string $etiqueta): void
    {
        $this->assertSame($esperada, $this->cifra($html, $etiqueta), "Cifra de «{$etiqueta}»");
    }

    /**
     * Texto de cada bloque con el rol dado (tiene en cuenta etiquetas anidadas del mismo tipo).
     *
     * @return list<string>
     */
    private function bloquesConRol(string $html, string $rol): array
    {
        $textos = [];
        preg_match_all('#<([a-z][a-z0-9]*)\b[^>]*\brole=["\']'.preg_quote($rol, '#').'["\'][^>]*>#i', $html, $aperturas, PREG_OFFSET_CAPTURE);
        foreach ($aperturas[0] as $i => [$apertura, $inicio]) {
            $etiqueta = $aperturas[1][$i][0];
            $desde = $inicio + strlen($apertura);
            $profundidad = 1;
            $fin = strlen($html);
            if (preg_match_all('#<(/?)'.preg_quote($etiqueta, '#').'\b[^>]*>#i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $desde) !== false) {
                foreach ($tags as $tag) {
                    $profundidad += $tag[1][0] === '/' ? -1 : 1;
                    if ($profundidad === 0) {
                        $fin = $tag[0][1];
                        break;
                    }
                }
            }
            $textos[] = $this->textoVisible(substr($html, $desde, $fin - $desde));
        }

        return $textos;
    }

    /**
     * Alertas con contenido real (se descartan bloques vacíos y mensajes del tipo "Sin alertas").
     *
     * @return list<string>
     */
    private function alertas(string $html, string $rol): array
    {
        return array_values(array_filter(
            $this->bloquesConRol($html, $rol),
            fn (string $t) => $t !== '' && preg_match('/^(sin|no hay|ninguna)\b/iu', $t) !== 1
        ));
    }

    private function criticas(string $html): string
    {
        return implode(' | ', $this->alertas($html, 'alert'));
    }

    private function avisos(string $html): string
    {
        return implode(' | ', $this->alertas($html, 'status'));
    }

    /** Contenido de un bloque de título <h2> hasta el siguiente <h2>. */
    private function seccion(string $html, string $titulo): string
    {
        $patron = '#<h2\b[^>]*>(?:(?!</h2>).)*'.preg_quote($titulo, '#').'(?:(?!</h2>).)*</h2>(.*?)(?=<h2\b|\z)#is';
        $this->assertSame(1, preg_match($patron, $html, $m), "Falta el <h2> «{$titulo}».");

        return $m[1];
    }

    /** Datos de una clave de variable con un valor que el contrato fija, en un solo paso. */
    private function conTope(string $variable, string $valor): void
    {
        $this->conVariables([$variable => $valor]);
        $this->congelar(self::HORA_BASE);
    }

    // ---- Criterio 1: acceso y estructura ----

    public function test_criterio_1_sin_sesion_redirige_a_ingreso_y_con_jugador_da_403_sin_cifras(): void
    {
        $this->fila();
        $sinSesion = $this->verPagina(self::PANEL);
        $jugador = $this->verPagina(self::PANEL, $this->jugador());

        $sinSesion->assertStatus(302);
        $this->assertSame('/ingreso', $this->rutaDe($sinSesion));
        $jugador->assertForbidden();
        $texto = $this->textoVisible($this->html($jugador));
        $this->assertStringContainsString(self::MSG_SIN_PERMISO, $texto);
        $this->assertStringNotContainsString('Llamadas del sitio', $texto);
        $this->assertStringNotContainsString('Uso de hoy', $texto);
    }

    public function test_criterio_1_el_administrador_ve_el_panel_y_los_dos_botones_de_siempre(): void
    {
        $html = $this->abrir();

        foreach (['Uso de hoy', 'Uso del mes', 'Fallas de hoy', 'Alertas'] as $titulo) {
            $this->assertMatchesRegularExpression('#<h2\b[^>]*>(?:(?!</h2>).)*'.preg_quote($titulo, '#').'#is', $html, "Falta el <h2> «{$titulo}».");
        }
        $this->assertMatchesRegularExpression('#<form\b[^>]*action=["\'][^"\']*/admin/asistente/apagar["\']#i', $html, 'Botón de apagar');
        $this->assertMatchesRegularExpression('#<form\b[^>]*action=["\'][^"\']*/admin/asistente/encender["\']#i', $html, 'Botón de encender');
        $this->assertGreaterThanOrEqual(2, preg_match_all('#name=["\']_token["\']#i', $html), 'Los formularios llevan CSRF.');
    }

    public function test_criterio_1_el_panel_va_encima_del_estado_y_de_los_botones(): void
    {
        $html = $this->abrir();

        $panel = stripos($html, 'Uso de hoy');
        $apagar = stripos($html, '/admin/asistente/apagar');
        $this->assertNotFalse($panel);
        $this->assertNotFalse($apagar);
        $this->assertLessThan($apagar, $panel, 'El panel va encima de los botones existentes.');
    }

    // ---- Criterio 2: solo lectura ----

    public function test_criterio_2_abrir_diez_veces_no_cambia_ninguna_tabla_ni_llama_al_simulado_ni_genera_consulta(): void
    {
        $logs = $this->capturarLogs();
        $admin = $this->administrador();
        $this->fijarEstado(['fallas_seguidas' => 1, 'ultima_categoria_error' => 'timeout']);
        $this->fila(['neuronas' => '1.2500', 'tokens_entrada' => 100, 'tokens_salida' => 10]);
        $this->fila(['estado' => 'reservada', 'usuario_id' => $admin->id]);
        $this->simular();
        $tablas = ['consultas_asistente', 'estado_asistente', 'asistente_cerrojo', 'respuestas_guardadas'];
        $antes = BaseDePruebas::volcar($this->app, $tablas);
        $conteoAntes = $this->conteo();

        for ($i = 0; $i < 10; $i++) {
            $this->verPagina(self::PANEL, $admin)->assertOk();
        }

        $this->assertSame($antes, BaseDePruebas::volcar($this->app, $tablas), 'Abrir el panel no escribe en ninguna tabla.');
        $this->assertSame($conteoAntes, $this->conteo());
        $this->assertCount(0, $this->llamadas, 'Abrir el panel no llama a la IA.');
        $this->assertSame([], $this->eventos($logs, 'asistente.consulta'), 'No genera asistente.consulta.');
    }

    public function test_criterio_2_sin_fila_de_estado_abrir_el_panel_no_la_crea(): void
    {
        $admin = $this->administrador();
        $this->assertSame(0, $this->filasDeEstado());

        for ($i = 0; $i < 3; $i++) {
            $this->verPagina(self::PANEL, $admin)->assertOk();
        }

        $this->assertSame(0, $this->filasDeEstado(), 'Solo lectura: no crea estado_asistente.');
        $this->assertSame(0, DB::table('consultas_asistente')->count());
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 3: llamadas y consultas ----

    public function test_criterio_3_cinco_filas_con_un_reintento_muestran_6_llamadas_5_consultas_y_el_tope_100(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fila();
        }
        $this->fila(['llamadas_enviadas' => 2]);

        $html = $this->abrir();

        $this->afirmarCifra('6', $html, 'Llamadas del sitio hoy');
        $this->afirmarCifra('5', $html, 'Consultas hoy');
        $this->assertMatchesRegularExpression('/Llamadas del sitio hoy\D{0,40}?6\s+de\s+100\b/iu', $this->textoVisible($html));
    }

    public function test_criterio_3_con_el_tope_diario_del_sitio_en_8_el_panel_muestra_de_8(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fila();
        }
        $this->fila(['llamadas_enviadas' => 2]);
        $this->conTope('ASISTENTE_TOPE_SITIO_DIA', '8');

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/Llamadas del sitio hoy\D{0,40}?6\s+de\s+8\b/iu', $this->textoVisible($html));
        $this->assertDoesNotMatchRegularExpression('/Llamadas del sitio hoy\D{0,40}?6\s+de\s+100\b/iu', $this->textoVisible($html));
    }

    public function test_criterio_3_las_reservadas_interrumpidas_cuentan_como_llamadas_y_como_consultas(): void
    {
        $this->fila();
        $this->fila(['estado' => 'reservada']);
        $this->fila(['estado' => 'error', 'categoria_error' => 'timeout', 'llamadas_enviadas' => 2]);

        $html = $this->abrir();

        $this->afirmarCifra('4', $html, 'Llamadas del sitio hoy');
        $this->afirmarCifra('3', $html, 'Consultas hoy');
    }

    // ---- Criterio 4: cortes del día y del mes en UTC ----

    public function test_criterio_4_una_fila_de_las_20_59_59_de_argentina_cuenta_en_el_dia_que_termina(): void
    {
        $this->fila(['creada_en' => '2026-12-03 23:59:59', 'llamadas_enviadas' => 1]);
        $this->congelar('2026-12-03 23:59:59');

        $html = $this->abrir();

        $this->afirmarCifra('1', $html, 'Llamadas del sitio hoy');
        $this->afirmarCifra('1', $html, 'Consultas hoy');
    }

    public function test_criterio_4_a_las_21_00_00_de_argentina_esa_fila_ya_es_del_dia_anterior_y_la_nueva_cuenta_en_el_dia_nuevo(): void
    {
        $this->fila(['creada_en' => '2026-12-03 23:59:59', 'llamadas_enviadas' => 2]);
        $this->fila(['creada_en' => '2026-12-04 00:00:00', 'llamadas_enviadas' => 1]);
        $this->congelar('2026-12-04 00:00:00');

        $html = $this->abrir();

        $this->afirmarCifra('1', $html, 'Llamadas del sitio hoy');
        $this->afirmarCifra('1', $html, 'Consultas hoy');
    }

    public function test_criterio_4_el_dia_nuevo_empieza_en_cero_cuando_solo_hay_filas_del_dia_anterior(): void
    {
        $this->fila(['creada_en' => '2026-12-03 23:59:59']);
        $this->congelar('2026-12-04 00:00:00');

        $html = $this->abrir();

        $this->afirmarCifra('0', $html, 'Llamadas del sitio hoy');
        $this->afirmarCifra('0', $html, 'Consultas hoy');
    }

    public function test_criterio_4_el_mes_cambia_a_las_21_00_de_argentina_del_ultimo_dia_del_mes_anterior(): void
    {
        $this->fila(['creada_en' => '2026-11-30 23:59:59', 'llamadas_enviadas' => 2]);
        $this->fila(['creada_en' => '2026-11-15 10:00:00', 'llamadas_enviadas' => 1]);
        $this->congelar('2026-11-30 23:59:59');
        $antes = $this->abrir();

        $this->congelar('2026-12-01 00:00:00');
        $despues = $this->abrir();

        $this->afirmarCifra('3', $antes, 'Llamadas del sitio este mes');
        $this->afirmarCifra('0', $despues, 'Llamadas del sitio este mes');
    }

    public function test_criterio_4_una_fila_de_las_21_00_00_de_argentina_del_ultimo_dia_cuenta_en_el_mes_nuevo(): void
    {
        $this->fila(['creada_en' => '2026-11-30 23:59:59', 'llamadas_enviadas' => 2]);
        $this->fila(['creada_en' => '2026-12-01 00:00:00', 'llamadas_enviadas' => 1]);
        $this->congelar('2026-12-01 00:00:00');

        $html = $this->abrir();

        $this->afirmarCifra('1', $html, 'Llamadas del sitio este mes');
        $this->afirmarCifra('1', $html, 'Llamadas del sitio hoy');
    }

    public function test_criterio_4_cada_titulo_de_hoy_dice_cuando_empieza_y_cuando_se_reinicia_en_hora_argentina(): void
    {
        $html = $this->abrir();
        $texto = $this->textoVisible($html);

        $this->assertStringContainsString('Desde las últimas 21:00 (hora de Argentina). Se reinicia a las 21:00 (hora de Argentina).', $texto);
        $this->assertStringContainsString('Cifras de hoy (desde las últimas 21:00, hora de Argentina)', $texto);
        $this->assertStringContainsString('El mes del asistente empieza a las 21:00 (hora de Argentina) del último día del mes anterior.', $texto);
        $this->assertStringNotContainsString('UTC', $texto, 'La página no muestra UTC');
    }

    // ---- Criterio 5: Mi cuenta ----

    public function test_criterio_5_mi_cuenta_cuenta_solo_las_filas_de_quien_mira_y_las_respondidas_solo_tres_estados(): void
    {
        $admin = $this->administrador();
        $mia = ['usuario_id' => $admin->id];
        $this->fila($mia + ['estado' => 'respuesta_con_cita']);
        $this->fila($mia + ['estado' => 'respuesta_con_cita']);
        $this->fila($mia + ['estado' => 'no_se']);
        $this->fila($mia + ['estado' => 'no_verificada']);
        $this->fila($mia + ['estado' => 'error', 'categoria_error' => 'timeout']);
        $this->fila($mia + ['estado' => 'reservada']);
        $this->fila($mia + ['estado' => 'respuesta_con_cita', 'creada_en' => '2026-12-03 12:00:00']);
        for ($i = 0; $i < 7; $i++) {
            $this->fila(['estado' => 'respuesta_con_cita']);
        }

        $html = $this->abrir($admin);

        $this->afirmarCifra('6', $html, 'Mi cuenta: intentos esta hora');
        $this->afirmarCifra('5', $html, 'Mi cuenta: respondidas hoy');
        $this->assertMatchesRegularExpression('/Mi cuenta: intentos esta hora\D{0,40}?6\s+de\s+30\b/iu', $this->textoVisible($html));
        $this->assertMatchesRegularExpression('/Mi cuenta: respondidas hoy\D{0,40}?5\s+de\s+30\b/iu', $this->textoVisible($html));
    }

    public function test_criterio_5_las_filas_de_otra_cuenta_no_cambian_las_cifras_de_quien_mira(): void
    {
        $admin = $this->administrador();
        $this->fila(['usuario_id' => $admin->id]);
        $antes = $this->abrir($admin);

        for ($i = 0; $i < 5; $i++) {
            $this->fila();
        }
        $despues = $this->abrir($admin);

        $this->assertSame($this->cifra($antes, 'Mi cuenta: intentos esta hora'), $this->cifra($despues, 'Mi cuenta: intentos esta hora'));
        $this->assertSame($this->cifra($antes, 'Mi cuenta: respondidas hoy'), $this->cifra($despues, 'Mi cuenta: respondidas hoy'));
        $this->afirmarCifra('1', $despues, 'Mi cuenta: intentos esta hora');
        $this->afirmarCifra('6', $despues, 'Llamadas del sitio hoy');
    }

    public function test_criterio_5_otro_administrador_ve_sus_propias_cifras_y_no_las_de_la_otra_cuenta(): void
    {
        $uno = $this->administrador();
        $dos = $this->administrador();
        $this->fila(['usuario_id' => $uno->id]);
        $this->fila(['usuario_id' => $uno->id]);
        $this->fila(['usuario_id' => $dos->id]);

        $this->afirmarCifra('2', $this->abrir($uno), 'Mi cuenta: intentos esta hora');
        $this->afirmarCifra('1', $this->abrir($dos), 'Mi cuenta: intentos esta hora');
    }

    public function test_criterio_5_los_intentos_cuentan_la_hora_utc_actual_14_59_59_no_y_15_00_00_si(): void
    {
        $admin = $this->administrador();
        $this->fila(['usuario_id' => $admin->id, 'creada_en' => '2026-12-03 14:59:59']);
        $this->fila(['usuario_id' => $admin->id, 'creada_en' => '2026-12-03 15:00:00']);

        $html = $this->abrir($admin);

        $this->afirmarCifra('1', $html, 'Mi cuenta: intentos esta hora');
        $this->afirmarCifra('2', $html, 'Mi cuenta: respondidas hoy');
    }

    // ---- Criterio 6: neuronas y tokens ----

    public function test_criterio_6_neuronas_1_25_y_2_5_suman_3_75_con_coma_decimal_y_las_nulas_no_cambian_la_suma(): void
    {
        $this->fila(['neuronas' => '1.2500', 'tokens_entrada' => 120, 'tokens_salida' => 11]);
        $this->fila(['neuronas' => '2.5000', 'tokens_entrada' => 230, 'tokens_salida' => 22]);
        $sinNulas = $this->abrir();

        $this->fila(['neuronas' => null, 'tokens_entrada' => null, 'tokens_salida' => null]);
        $this->fila(['neuronas' => null, 'tokens_entrada' => 0, 'tokens_salida' => 0]);
        $this->fila(['neuronas' => '0', 'tokens_entrada' => null, 'tokens_salida' => null]);
        $conNulas = $this->abrir();

        foreach ([$sinNulas, $conNulas] as $html) {
            $ventana = $this->ventana($html, 'Neuronas hoy', 60);
            $this->assertStringContainsString('3,75', $ventana, 'Total de neuronas con coma decimal.');
            $this->assertStringNotContainsString('3.75', $ventana);
        }
        $this->assertStringContainsString('3 consultas sin dato', $this->textoVisible($conNulas));
        $this->afirmarCifra('5', $conNulas, 'Consultas hoy');
    }

    public function test_criterio_6_los_tokens_suman_entrada_y_salida_de_hoy_sin_contar_los_nulos_ni_los_de_ayer(): void
    {
        $this->fila(['tokens_entrada' => 120, 'tokens_salida' => 11]);
        $this->fila(['tokens_entrada' => 230, 'tokens_salida' => 22]);
        $this->fila(['tokens_entrada' => null, 'tokens_salida' => null]);
        $this->fila(['tokens_entrada' => 5000, 'tokens_salida' => 777, 'creada_en' => '2026-12-02 12:00:00']);

        $ventana = $this->ventana($this->abrir(), 'Tokens hoy', 200);

        $this->assertMatchesRegularExpression('/(?<![\d.,])350(?![\d.,]?\d)/', $ventana, 'Tokens de entrada: 350');
        $this->assertMatchesRegularExpression('/(?<![\d.,])33(?![\d.,]?\d)/', $ventana, 'Tokens de salida: 33');
        $this->assertDoesNotMatchRegularExpression('/5\.?350|777/', $ventana, 'Lo de ayer no cuenta.');
    }

    public function test_criterio_6_las_neuronas_de_ayer_no_cuentan_y_se_muestran_dos_decimales(): void
    {
        $this->fila(['neuronas' => '4321.2500']);
        $this->fila(['neuronas' => '999.0000', 'creada_en' => '2026-12-02 12:00:00']);

        $ventana = $this->ventana($this->abrir(), 'Neuronas hoy', 60);

        $this->assertMatchesRegularExpression('/4\.321,25/', $ventana, 'Miles con punto y 2 decimales (es-AR).');
        $this->assertStringNotContainsString('999', $ventana);
    }

    public function test_criterio_6_sin_datos_las_neuronas_son_cero_y_no_hay_error(): void
    {
        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/Neuronas hoy\D{0,40}?0(,00)?(?![\d.,]*\d)/iu', $this->textoVisible($html));
    }

    public function test_criterio_6_se_muestra_la_comparacion_con_el_cupo_de_referencia_de_10000(): void
    {
        $this->fila(['neuronas' => '3.7500']);

        $ventana = $this->ventana($this->abrir(), 'Neuronas hoy', 250);

        $this->assertStringContainsString('10.000', $ventana);
    }

    // ---- Criterio 7: latencia mediana ----

    public function test_criterio_7_la_mediana_de_100_200_y_900_es_200(): void
    {
        foreach ([100, 200, 900] as $ms) {
            $this->fila(['ms' => $ms]);
        }

        $ventana = $this->ventana($this->abrir(), 'Latencia mediana hoy', 60);

        $this->assertMatchesRegularExpression('/Latencia mediana hoy\D{0,30}?200(?![\d.,]*\d)/iu', $ventana);
    }

    public function test_criterio_7_un_valor_nulo_en_el_medio_se_ignora_y_no_se_toma_como_cero(): void
    {
        $this->fila(['ms' => 100]);
        $this->fila(['estado' => 'reservada', 'ms' => null]);
        $this->fila(['ms' => 200]);
        $this->fila(['estado' => 'reservada', 'ms' => null]);
        $this->fila(['ms' => 900]);

        $ventana = $this->ventana($this->abrir(), 'Latencia mediana hoy', 60);

        $this->assertMatchesRegularExpression('/Latencia mediana hoy\D{0,30}?200(?![\d.,]*\d)/iu', $ventana, 'Con ceros se vería 150.');
    }

    public function test_criterio_7_la_mediana_de_cantidad_par_toma_la_media_de_los_dos_del_medio(): void
    {
        foreach ([100, 200, 300, 500] as $ms) {
            $this->fila(['ms' => $ms]);
        }

        $ventana = $this->ventana($this->abrir(), 'Latencia mediana hoy', 60);

        $this->assertMatchesRegularExpression('/Latencia mediana hoy\D{0,30}?250(?![\d.,]*\d)/iu', $ventana);
    }

    public function test_criterio_7_sin_ninguna_muestra_dice_sin_datos_y_no_cero(): void
    {
        $this->fila(['estado' => 'reservada', 'ms' => null]);

        $ventana = $this->ventana($this->abrir(), 'Latencia mediana hoy', 60);

        $this->assertStringContainsString('Sin datos', $ventana);
        $this->assertDoesNotMatchRegularExpression('/Latencia mediana hoy\D{0,10}?0\s*ms/iu', $ventana);
    }

    public function test_criterio_7_la_latencia_de_ayer_no_cuenta(): void
    {
        $this->fila(['ms' => 9000, 'creada_en' => '2026-12-02 12:00:00']);

        $this->assertStringContainsString('Sin datos', $this->ventana($this->abrir(), 'Latencia mediana hoy', 60));
    }

    // ---- Criterio 8: fallas por categoría ----

    /**
     * Cantidad que muestra cada fila de la primera tabla del bloque "Fallas de hoy".
     *
     * @return list<array{0: string, 1: int}> texto de la fila y su cantidad
     */
    private function filasDeFallas(string $html): array
    {
        $seccion = $this->seccion($html, 'Fallas de hoy');
        $this->assertSame(1, preg_match('#<table\b.*?</table>#is', $seccion, $tabla), 'Fallas de hoy va en una tabla.');
        preg_match_all('#<tr\b.*?</tr>#is', $tabla[0], $filas);
        $resultado = [];
        foreach ($filas[0] as $fila) {
            if (stripos($fila, '<td') === false) {
                continue;
            }
            $texto = $this->textoVisible($fila);
            $this->assertSame(1, preg_match('/(\d+)\s*$/u', $texto, $n) ?: preg_match('/(\d+)/u', $texto, $n), "Cada categoría muestra una cantidad: {$texto}");
            $resultado[] = [$texto, (int) $n[1]];
        }

        return $resultado;
    }

    public function test_criterio_8_dos_timeout_y_una_clave_muestran_2_y_1_y_las_otras_seis_categorias_en_cero(): void
    {
        foreach (['timeout', 'timeout', 'clave'] as $categoria) {
            $this->fila(['estado' => 'error', 'categoria_error' => $categoria]);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->fila(['estado' => 'error', 'categoria_error' => 'conexion', 'creada_en' => '2026-12-02 20:00:00']);
        }

        $filas = $this->filasDeFallas($this->abrir());

        $this->assertCount(8, $filas, 'Se muestran las 8 categorías.');
        $cantidades = array_column($filas, 1);
        sort($cantidades);
        $this->assertSame([0, 0, 0, 0, 0, 0, 1, 2], $cantidades, 'Las filas de ayer no cuentan.');
        foreach ($filas as [$texto, $n]) {
            if (preg_match('/timeout|tiempo/iu', $texto) === 1) {
                $this->assertSame(2, $n, "Fila de tiempo agotado: {$texto}");
            }
            if (preg_match('/clave/iu', $texto) === 1) {
                $this->assertSame(1, $n, "Fila de clave: {$texto}");
            }
        }
    }

    public function test_criterio_8_sin_fallas_las_ocho_categorias_muestran_cero(): void
    {
        $this->fila();

        $filas = $this->filasDeFallas($this->abrir());

        $this->assertCount(8, $filas);
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0], array_column($filas, 1));
    }

    public function test_criterio_8_cada_una_de_las_ocho_categorias_del_contrato_se_cuenta_aparte(): void
    {
        $categorias = ['timeout', 'conexion', 'clave', 'limite_cloudflare', 'json_mode_no_cumplido', 'http_4xx', 'http_5xx', 'respuesta_invalida'];
        foreach ($categorias as $i => $categoria) {
            for ($j = 0; $j <= $i; $j++) {
                $this->fila(['estado' => 'error', 'categoria_error' => $categoria]);
            }
        }

        $filas = $this->filasDeFallas($this->abrir());

        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8], array_column($filas, 1), 'Una fila por categoría, sin mezclar.');
    }

    // ---- Criterio 9: umbrales de 80 % y 100 % ----

    /** @return array<string, array{0: int, 1: string}> */
    public static function umbralesDelSitioPorDia(): array
    {
        return ['79 de 100: sin alerta' => [79, 'ninguna'], '80 de 100: aviso' => [80, 'aviso'], '100 de 100: critica' => [100, 'critica']];
    }

    #[DataProvider('umbralesDelSitioPorDia')]
    public function test_criterio_9_el_cupo_diario_del_sitio_avisa_al_80_y_es_critico_al_100(int $llamadas, string $esperado): void
    {
        $this->sembrar($llamadas, ['usuario_id' => $this->otro()->id]);

        $html = $this->abrir();

        $this->afirmarNivel($html, $esperado, "{$llamadas} de 100", $llamadas.'\s*%');
    }

    /** @return array<string, array{0: int, 1: string}> */
    public static function umbralesDelSitioPorMes(): array
    {
        return ['799 de 1.000: sin alerta' => [799, 'ninguna'], '800 de 1.000: aviso' => [800, 'aviso'], '1.000 de 1.000: critica' => [1000, 'critica']];
    }

    #[DataProvider('umbralesDelSitioPorMes')]
    public function test_criterio_9_el_cupo_mensual_del_sitio_avisa_al_80_y_es_critico_al_100(int $llamadas, string $esperado): void
    {
        $this->sembrar($llamadas, ['usuario_id' => $this->otro()->id, 'creada_en' => '2026-12-01 10:00:00']);

        $html = $this->abrir();

        $this->afirmarCifra('0', $html, 'Llamadas del sitio hoy');
        $this->afirmarNivel($html, $esperado, $llamadas === 1000 ? '1\.?000 de 1\.?000' : "{$llamadas} de 1\\.?000", ($llamadas / 10).'\s*%');
    }

    /** @return array<string, array{0: int, 1: string}> */
    public static function umbralesDeLaCuenta(): array
    {
        return ['23 de 30: sin alerta' => [23, 'ninguna'], '24 de 30: aviso' => [24, 'aviso'], '30 de 30: critica' => [30, 'critica']];
    }

    #[DataProvider('umbralesDeLaCuenta')]
    public function test_criterio_9_el_tope_por_hora_de_la_cuenta_administrador_avisa_al_80_y_es_critico_al_100(int $intentos, string $esperado): void
    {
        $admin = $this->administrador();
        $this->sembrar($intentos, ['usuario_id' => $admin->id, 'estado' => 'error']);

        $html = $this->abrir($admin);

        $this->afirmarCifra((string) $intentos, $html, 'Mi cuenta: intentos esta hora');
        $this->afirmarNivel($html, $esperado, "{$intentos} de 30", ($intentos * 100 / 30 >= 100 ? '100' : '80').'\s*%');
    }

    #[DataProvider('umbralesDeLaCuenta')]
    public function test_criterio_9_el_tope_por_dia_de_la_cuenta_administrador_avisa_al_80_y_es_critico_al_100(int $respondidas, string $esperado): void
    {
        $admin = $this->administrador();
        // Antes de la hora actual para que cuenten solo en el día.
        $this->sembrar($respondidas, ['usuario_id' => $admin->id, 'estado' => 'no_se', 'creada_en' => '2026-12-03 12:00:00']);

        $html = $this->abrir($admin);

        $this->afirmarCifra('0', $html, 'Mi cuenta: intentos esta hora');
        $this->afirmarCifra((string) $respondidas, $html, 'Mi cuenta: respondidas hoy');
        $this->afirmarNivel($html, $esperado, "{$respondidas} de 30", ($respondidas * 100 / 30 >= 100 ? '100' : '80').'\s*%');
    }

    /**
     * @param  string  $cifraRegex  fragmento de expresión regular del texto "N de TOPE"
     * @param  string  $porcentajeRegex  fragmento de expresión regular del texto "N %"
     */
    private function afirmarNivel(string $html, string $esperado, string $cifraRegex, string $porcentajeRegex): void
    {
        $criticas = $this->criticas($html);
        $avisos = $this->avisos($html);

        if ($esperado === 'ninguna') {
            $this->assertStringNotContainsString('%', $criticas.$avisos, "No debía haber alertas de cupo. Críticas: {$criticas} Avisos: {$avisos}");

            return;
        }
        $donde = $esperado === 'critica' ? $criticas : $avisos;
        $otro = $esperado === 'critica' ? $avisos : $criticas;
        $this->assertMatchesRegularExpression('/'.$cifraRegex.'/u', $donde, "La alerta {$esperado} dice la cifra.");
        $this->assertMatchesRegularExpression('/'.$porcentajeRegex.'/u', $donde, "La alerta {$esperado} dice el porcentaje.");
        $this->assertDoesNotMatchRegularExpression('/'.$cifraRegex.'/u', $otro, 'La alerta no se repite en el otro nivel.');
    }

    // ---- Criterio 10: tope efectivo 0 ----

    /** @return array<string, array{0: string}> */
    public static function topesNegativos(): array
    {
        return [
            'sitio por dia' => ['ASISTENTE_TOPE_SITIO_DIA'],
            'sitio por mes' => ['ASISTENTE_TOPE_SITIO_MES'],
            'administrador por hora' => ['ASISTENTE_TOPE_ADMIN_HORA'],
            'administrador por dia' => ['ASISTENTE_TOPE_ADMIN_DIA'],
        ];
    }

    #[DataProvider('topesNegativos')]
    public function test_criterio_10_con_un_tope_efectivo_de_0_hay_alerta_critica_de_100_por_ciento_y_la_pagina_no_falla(string $variable): void
    {
        $this->conTope($variable, '-5');

        $respuesta = $this->verPagina(self::PANEL, $this->administrador());

        $respuesta->assertOk();
        $criticas = $this->criticas($this->html($respuesta));
        $this->assertMatchesRegularExpression('/100\s*%/u', $criticas, "Con {$variable} negativa, el cupo cuenta como alcanzado.");
    }

    public function test_criterio_10_con_el_tope_en_0_el_panel_muestra_el_tope_y_ninguna_cifra_es_infinita_ni_nan(): void
    {
        $this->conTope('ASISTENTE_TOPE_SITIO_DIA', '-5');

        $texto = $this->textoVisible($this->abrir());

        $this->assertDoesNotMatchRegularExpression('/\b(INF|Infinity|NaN)\b/u', $texto);
        $this->assertMatchesRegularExpression('/Llamadas del sitio hoy\D{0,40}?0\s+de\s+0\b/iu', $texto);
    }

    // ---- Criterio 11: alertas de estado ----

    public function test_criterio_11_con_el_disyuntor_abierto_hay_alerta_critica(): void
    {
        $this->abrirDisyuntor();

        $this->assertMatchesRegularExpression('/disyuntor/iu', $this->criticas($this->abrir()));
    }

    public function test_criterio_11_con_el_disyuntor_en_prueba_hay_alerta_critica(): void
    {
        $this->fijarEstado([
            'estado' => 'prueba', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(10),
            'abierto_hasta' => now()->subSeconds(30), 'prueba_vence_en' => now()->addSeconds(self::RESERVA_PRUEBA),
        ]);

        $this->assertMatchesRegularExpression('/disyuntor/iu', $this->criticas($this->abrir()));
    }

    public function test_criterio_11_con_el_disyuntor_cerrado_no_hay_alerta_de_disyuntor(): void
    {
        $this->fijarEstado(['estado' => 'cerrado', 'fallas_seguidas' => 1, 'primera_falla_en' => now()->subMinutes(1)]);

        $html = $this->abrir();

        $this->assertDoesNotMatchRegularExpression('/disyuntor/iu', $this->criticas($html).$this->avisos($html));
    }

    public function test_criterio_11_el_apagado_por_clave_muestra_la_causa_real_en_una_alerta_critica(): void
    {
        $this->fijarEstado(['apagado_por_clave' => true, 'ultima_categoria_error' => 'clave']);

        $criticas = $this->criticas($this->abrir());

        $this->assertStringContainsString('La clave de Cloudflare no funciona. Reemplazala en Render y encendé el asistente.', $criticas);
    }

    public function test_criterio_11_el_apagado_manual_es_un_aviso_y_no_una_alerta_critica(): void
    {
        $this->fijarEstado(['apagado_manual' => true]);

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/apag/iu', $this->avisos($html));
        $this->assertDoesNotMatchRegularExpression('/apag|disyuntor|clave/iu', $this->criticas($html), 'Apagado manual no es crítico.');
    }

    public function test_criterio_11_con_la_variable_del_despliegue_apagada_hay_un_aviso(): void
    {
        $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
        $this->congelar(self::HORA_BASE);

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/despliegue|ASISTENTE_HABILITADO|variable|habilitad/iu', $this->avisos($html));
        $this->assertDoesNotMatchRegularExpression('/despliegue|ASISTENTE_HABILITADO|variable|habilitad/iu', $this->criticas($html));
    }

    public function test_criterio_11_todas_las_alertas_de_estado_aparecen_juntas_sin_recortarse(): void
    {
        $this->conVariables(['ASISTENTE_HABILITADO' => 'false']);
        $this->congelar(self::HORA_BASE);
        $this->fijarEstado([
            'estado' => 'abierto', 'fallas_seguidas' => 3, 'primera_falla_en' => now()->subMinutes(5),
            'abierto_hasta' => now()->addSeconds(120), 'apagado_manual' => true, 'apagado_por_clave' => true,
        ]);
        $this->sembrar(100, ['usuario_id' => $this->otro()->id]);

        $html = $this->abrir();
        $criticas = $this->criticas($html);
        $avisos = $this->avisos($html);

        $this->assertMatchesRegularExpression('/disyuntor/iu', $criticas);
        $this->assertStringContainsString('La clave de Cloudflare no funciona. Reemplazala en Render y encendé el asistente.', $criticas);
        $this->assertMatchesRegularExpression('/100 de 100/u', $criticas);
        $this->assertMatchesRegularExpression('/apag/iu', $avisos);
        $this->assertMatchesRegularExpression('/despliegue|ASISTENTE_HABILITADO|variable|habilitad/iu', $avisos);
    }

    public function test_criterio_11_el_aviso_de_cupo_del_proveedor_aparece_solo_con_limite_cloudflare_de_hoy(): void
    {
        $this->fila(['estado' => 'error', 'categoria_error' => 'limite_cloudflare', 'creada_en' => '2026-12-02 20:00:00']);
        $ayer = $this->abrir();

        $this->fila(['estado' => 'error', 'categoria_error' => 'limite_cloudflare']);
        $hoy = $this->abrir();

        $this->assertDoesNotMatchRegularExpression('/proveedor|cloudflare/iu', $this->avisos($ayer).$this->criticas($ayer), 'Una falla de ayer no avisa.');
        $this->assertMatchesRegularExpression('/proveedor|cloudflare/iu', $this->avisos($hoy));
    }

    // ---- Criterio 12: neuronas altas ----

    public function test_criterio_12_con_4000_neuronas_hoy_aparece_el_aviso_de_neuronas_altas(): void
    {
        $this->fila(['neuronas' => '4000.0000']); // D-094: umbral "4.000 o más"

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/neurona/iu', $this->avisos($html));
        $this->assertDoesNotMatchRegularExpression('/neurona/iu', $this->criticas($html));
    }

    public function test_criterio_12_con_3999_99_neuronas_hoy_no_hay_aviso_de_neuronas(): void
    {
        $this->fila(['neuronas' => '3999.9900']);

        $html = $this->abrir();

        $this->assertDoesNotMatchRegularExpression('/neurona/iu', $this->avisos($html).$this->criticas($html));
        $this->assertStringContainsString('3.999,99', $this->ventana($html, 'Neuronas hoy', 60), 'Se muestra con 2 decimales.');
    }

    public function test_criterio_12_las_neuronas_de_ayer_no_disparan_el_aviso(): void
    {
        $this->fila(['neuronas' => '9000.0000', 'creada_en' => '2026-12-02 12:00:00']);

        $html = $this->abrir();

        $this->assertDoesNotMatchRegularExpression('/neurona/iu', $this->avisos($html).$this->criticas($html));
    }

    // ---- Criterio 13: base caída ----

    public function test_criterio_13_con_la_base_caida_da_503_con_el_mensaje_fijo_y_sin_cifras_ni_detalles(): void
    {
        config(['app.debug' => false]);
        $logs = $this->capturarLogs();
        $this->fila(['neuronas' => '4321.2500', 'tokens_entrada' => 777, 'tokens_salida' => 3]);
        $admin = $this->administrador(['correo' => 'admin.base.caida@ejemplo.test']);
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        $this->actingAs($admin);
        $this->romperBase();

        $respuesta = $this->get(self::PANEL);

        $respuesta->assertStatus(503);
        $html = $this->html($respuesta);
        $texto = $this->textoVisible($html);
        $this->assertStringContainsString(Textos::BASE_CAIDA, $texto);
        foreach (['Llamadas del sitio', 'Consultas hoy', 'Neuronas', 'Tokens', 'Latencia', '4.321', '4321', 'Uso de hoy'] as $cifra) {
            $this->assertStringNotContainsString($cifra, $texto, "El panel no se muestra a medias: «{$cifra}».");
        }
        $registro = (string) file_get_contents($logs);
        foreach (['SQLSTATE', 'Connection refused', 'could not connect', 'Stack trace', '127.0.0.1', '4321', 'admin.base.caida'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $html, "La página muestra «{$prohibido}».");
            $this->assertStringNotContainsString($prohibido, $registro, "El log contiene «{$prohibido}».");
        }
        $this->assertSame([], $this->eventos($logs, 'asistente.consulta'));
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 14: privacidad ----

    public function test_criterio_14_ni_la_pagina_ni_el_log_muestran_preguntas_respuestas_hmac_correos_ni_ip(): void
    {
        $logs = $this->capturarLogs();
        $hmac = hash('sha256', 'marcador-hmac-panel');
        $ip = '203.0.113.77';
        $admin = $this->administrador(['correo' => 'admin.panel.marcador@ejemplo.test', 'apodo' => 'AdminPanelMarcador']);
        $this->fila([
            'pregunta_hmac' => $hmac, 'respuesta_texto' => 'MARCADOR-RESPUESTA-PANEL-5521',
            'neuronas' => '4321.2500', 'tokens_entrada' => 98765, 'tokens_salida' => 4321, 'ms' => 8642,
        ]);
        $this->fila(['usuario_id' => $admin->id, 'respuesta_texto' => 'MARCADOR-PROPIA-PANEL-5522']);

        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        $this->actingAs($admin);
        $respuesta = $this->call('GET', self::PANEL, [], [], [], $this->transformHeadersToServerVars(['CF-Connecting-IP' => $ip]) + ['REMOTE_ADDR' => $ip]);

        $respuesta->assertOk();
        $html = $this->html($respuesta);
        $registro = (string) file_get_contents($logs);
        $prohibidos = [
            $hmac, 'MARCADOR-RESPUESTA-PANEL-5521', 'MARCADOR-PROPIA-PANEL-5522', 'otra.persona.panel@ejemplo.test',
            'OtraPersonaPanel', 'admin.panel.marcador@ejemplo.test', $ip,
        ];
        $this->otro();
        foreach ($prohibidos as $texto) {
            $this->assertStringNotContainsString($texto, $html, "La página muestra «{$texto}».");
            $this->assertStringNotContainsString($texto, $registro, "El log contiene «{$texto}».");
        }
        $this->assertDoesNotMatchRegularExpression('/[0-9a-f]{64}/i', $this->textoVisible($html), 'Ninguna huella larga visible.');
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $this->textoVisible($html), 'Ninguna dirección IP visible.');
        foreach (['4321', '98765', '8642'] as $cifra) {
            $this->assertStringNotContainsString($cifra, $registro, "El log no lleva las cifras del panel ({$cifra}).");
        }
        $this->assertSame([], $this->eventos($logs, 'asistente.consulta'));
    }

    public function test_criterio_14_otra_cuenta_no_aparece_ni_siquiera_por_numero_de_usuario(): void
    {
        $otro = $this->otro();
        $this->fila(['usuario_id' => $otro->id]);

        $html = $this->abrir();

        $this->assertStringNotContainsString($otro->correo, $html);
        $this->assertStringNotContainsString('OtraPersonaPanel', $html);
        $this->assertDoesNotMatchRegularExpression('/usuario[_ ]?id|usuario\s*#?\s*'.$otro->id.'\b/iu', $this->textoVisible($html));
    }

    // ---- Criterio 15: accesibilidad, porcentajes en texto, sin JavaScript ----

    public function test_criterio_15_las_alertas_criticas_van_en_un_bloque_con_role_alert_y_los_avisos_en_role_status(): void
    {
        $this->sembrar(100, ['usuario_id' => $this->otro()->id]);
        $this->fijarEstado(['apagado_manual' => true]);

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('/100 de 100/u', $this->criticas($html), 'Cupo al 100 % en role="alert".');
        $this->assertMatchesRegularExpression('/apag/iu', $this->avisos($html), 'Apagado manual en role="status".');
        $this->assertDoesNotMatchRegularExpression('/apag/iu', $this->criticas($html));
    }

    public function test_criterio_15_cada_cifra_con_tope_dice_su_porcentaje_en_texto(): void
    {
        $admin = $this->administrador();
        $this->sembrar(82, ['usuario_id' => $this->otro()->id]);
        $this->sembrar(3, ['usuario_id' => $admin->id]);

        $texto = $this->textoVisible($this->abrir($admin));

        $this->assertMatchesRegularExpression('/Llamadas del sitio hoy\D{0,40}?85\s+de\s+100\D{0,15}?85\s*%/iu', $texto);
        $this->assertMatchesRegularExpression('/Llamadas del sitio este mes\D{0,40}?85\s+de\s+1\.?000\D{0,15}?8(?:[,.]5)?\s*%/iu', $texto);
        $this->assertMatchesRegularExpression('/Mi cuenta: intentos esta hora\D{0,40}?3\s+de\s+30\D{0,15}?10\s*%/iu', $texto);
        $this->assertMatchesRegularExpression('/Mi cuenta: respondidas hoy\D{0,40}?3\s+de\s+30\D{0,15}?10\s*%/iu', $texto);
    }

    public function test_criterio_15_el_nivel_de_cada_tope_se_dice_con_palabras_no_solo_con_color(): void
    {
        $this->sembrar(82, ['usuario_id' => $this->otro()->id]);

        $html = $this->abrir();

        preg_match_all('#<tr\b.*?</tr>#is', $html, $filas);
        $fila = '';
        foreach ($filas[0] as $candidata) {
            if (stripos($this->textoVisible($candidata), 'Llamadas del sitio hoy') !== false) {
                $fila = $this->textoVisible($candidata);
                break;
            }
        }
        $this->assertNotSame('', $fila, 'Hay una fila de tabla para "Llamadas del sitio hoy".');
        $this->assertMatchesRegularExpression('/82 de 100\D{0,15}?82\s*%\D{0,10}aviso/iu', $fila, 'La fila dice el nivel con palabras.');
    }

    public function test_criterio_15_las_tablas_tienen_th_con_scope_y_las_barras_si_existen_son_accesibles(): void
    {
        $this->fila();

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('#<th\b[^>]*\bscope=["\'](row|col)["\']#i', $html, 'Tablas con <th scope>.');
        preg_match_all('#<[^>]*role=["\']progressbar["\'][^>]*>#i', $html, $barras);
        foreach ($barras[0] as $barra) {
            $this->assertMatchesRegularExpression('#aria-valuenow=#i', $barra);
            $this->assertMatchesRegularExpression('#aria-valuemax=#i', $barra);
            $this->assertMatchesRegularExpression('#aria-label(ledby)?=#i', $barra, 'La barra tiene etiqueta.');
        }
    }

    public function test_criterio_15_funciona_sin_javascript_y_sin_recarga_automatica_y_muestra_la_hora_solo_en_argentina_y_no_dice_utc(): void
    {
        $this->sembrar(5, ['usuario_id' => $this->otro()->id]);

        $html = $this->abrir();
        $texto = $this->textoVisible($html);

        $this->assertDoesNotMatchRegularExpression('#<meta[^>]*http-equiv=["\']refresh#i', $html, 'Sin recarga automática.');
        $this->assertDoesNotMatchRegularExpression('#\b(fetch|XMLHttpRequest|setInterval)\b#', $html, 'Las cifras no se cargan con JavaScript.');
        $this->afirmarCifra('5', $html, 'Llamadas del sitio hoy');
        $this->assertStringNotContainsString('UTC', $texto, 'La página no dice UTC.');
        $this->assertStringContainsString('hora de Argentina', $texto);
        $this->assertMatchesRegularExpression('/12:30/', $texto, 'La hora de cálculo es 12:30 de Argentina (15:30 UTC, UTC-3).');
        $this->assertDoesNotMatchRegularExpression('/15:30/', $texto, 'La hora de cálculo no aparece en UTC.');
    }

    // ---- Criterio 16: 360 px ----

    /**
     * No se puede medir el ancho real con PHPUnit: se comprueba que el marcado no fije anchos mayores a 360 px
     * y que declare la vista adaptable. Queda sin probar el desplazamiento real en un navegador.
     */
    public function test_criterio_16_el_marcado_no_usa_anchos_fijos_mayores_a_360_px_y_declara_el_viewport(): void
    {
        $this->fila(['neuronas' => '1.2500']);

        $html = $this->abrir();

        $this->assertMatchesRegularExpression('#<meta[^>]*name=["\']viewport["\'][^>]*width=device-width#i', $html, 'La página se adapta al teléfono.');
        preg_match_all('#(?<![-\w])(?:min-)?width\s*:\s*(\d+(?:\.\d+)?)px#i', $html, $css);
        foreach ($css[1] as $px) {
            $this->assertLessThanOrEqual(360, (float) $px, "Ancho fijo de {$px}px en el marcado.");
        }
        preg_match_all('#<(?:table|div|section|td|th|img|svg|canvas|iframe|input|pre)\b[^>]*\bwidth=["\']?(\d+)(?!%)#i', $html, $atributos);
        foreach ($atributos[1] as $px) {
            $this->assertLessThanOrEqual(360, (int) $px, "Atributo width de {$px} en el marcado.");
        }
    }
}
