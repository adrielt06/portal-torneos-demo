<?php

namespace Tests\Feature\Publicaciones;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 21 a 26 y 37 de publicaciones.md (sección 14): calendario y hora de Argentina (secciones 7 y 10).
 * Las horas se escriben, guardan (instante UTC) y muestran en America/Argentina/Buenos_Aires (UTC-3).
 * El reloj se controla con travelTo; las filas se siembran con instantes UTC exactos.
 */
class CalendarioTest extends CasoDePublicaciones
{
    private const EJEMPLOS = [
        'copa-shooter-tactico-5v5' => '01/03/2027',
        'liga-futbol-virtual-1v1' => '12/04/2027',
        'torneo-cartas-digital' => '10/05/2027',
        'duelo-dupla-2v2' => '06/06/2027',
    ];

    // ---- 21 y 22 ----

    public function test_criterio_21_con_los_torneos_de_ejemplo_publicados_el_calendario_muestra_su_inicio_sin_hora_y_con_enlace_a_la_ficha(): void
    {
        $this->ejemplos();
        DB::table('torneos')->whereIn('slug', array_keys(self::EJEMPLOS))->update(['estado' => 'activo', 'publicado_en' => $this->ahora()->subDays(30)]);
        $this->anonimo();
        $html = $this->pagina200('/calendario');
        [$proximos] = $this->secciones($this->textoVisible($html));

        foreach (self::EJEMPLOS as $slug => $fecha) {
            $this->assertMatchesRegularExpression('#href\s*=\s*["\'][^"\']*/torneos/'.preg_quote($slug, '#').'["\']#', $html, "Enlace a la ficha de {$slug}");
            $this->assertStringContainsString($fecha, $proximos, "Inicio de {$slug}");
            $this->assertDoesNotMatchRegularExpression('/'.preg_quote($fecha, '/').'\s*\d{1,2}:\d{2}/', $proximos, "El inicio de {$slug} es de todo el día, sin hora");
        }
        $this->assertSame(4, $this->contar('/Inicio del torneo /u', $proximos), 'Un ítem "Inicio del torneo X" por torneo');
        $this->assertStringNotContainsString('28/02/2027', $proximos, 'La fecha (sin hora) no se corre un día por la zona horaria');
    }

    public function test_criterio_22_un_borrador_y_un_cancelado_no_aparecen_y_un_activo_si(): void
    {
        $this->torneoPub('activo', ['inicio' => '2027-05-03'], 'Calendario Activo');
        $this->torneoPub('borrador', ['inicio' => '2027-05-01'], 'Calendario Borrador');
        $cancelado = $this->torneoPub('cancelado', ['inicio' => '2027-05-02'], 'Calendario Cancelado');
        DB::table('torneos')->where('id', $cancelado->id)->update(['publicado_en' => $this->ahora()->subDays(5)]);

        [$proximos] = $this->calendario();

        $this->assertStringContainsString('Inicio del torneo Calendario Activo', $proximos);
        $this->assertStringNotContainsString('Calendario Borrador', $proximos);
        $this->assertStringNotContainsString('Calendario Cancelado', $proximos, 'Un cancelado (aunque se haya publicado) no se anuncia');
    }

    public function test_criterio_22_editar_la_fecha_de_inicio_de_un_torneo_cambia_su_fecha_en_el_calendario_sin_otra_accion(): void
    {
        $torneo = $this->torneoPub('activo', ['inicio' => '2027-05-03'], 'Calendario Editable');
        [$antes] = $this->calendario();
        $this->assertStringContainsString('03/05/2027', $antes);

        $this->como($this->admin());
        $this->assertSame(302, $this->editar($torneo, ['fecha_inicio' => '2027-09-15'])->getStatusCode(), 'El panel guardó la nueva fecha');

        [$despues] = $this->calendario();
        $this->assertStringContainsString('15/09/2027', $despues);
        $this->assertStringNotContainsString('03/05/2027', $despues);
        $this->assertSame(0, $this->pubCantidad(), 'No se copia nada a publicaciones');
    }

    // ---- 23 ----

    public function test_criterio_23_el_orden_de_proximos_va_de_lo_mas_cercano_a_lo_mas_lejano_y_en_un_empate_el_evento_con_hora_va_antes_que_el_torneo(): void
    {
        $this->pubEvento('2027-04-10T15:00:00Z', ['titulo' => 'Evento Posterior']);
        $this->pubEvento('2027-03-01T15:00:00Z', ['titulo' => 'Evento Doce Horas']); // 12:00 del 01/03 en Argentina
        $this->pubEvento('2027-03-01T03:30:00Z', ['titulo' => 'Evento Madrugada']); // 00:30 del 01/03 en Argentina
        $this->pubEvento('2027-02-10T13:00:00Z', ['titulo' => 'Evento Anterior']);
        $this->torneoPub('activo', ['inicio' => '2027-03-01'], 'Torneo Beta Orden');
        $this->torneoPub('activo', ['inicio' => '2027-03-01'], 'Torneo Alfa Orden');

        [$proximos] = $this->calendario();

        $orden = ['Evento Anterior', 'Evento Madrugada', 'Evento Doce Horas', 'Torneo Alfa Orden', 'Torneo Beta Orden', 'Evento Posterior'];
        for ($i = 0; $i < count($orden) - 1; $i++) {
            $this->assertAntes($proximos, $orden[$i], $orden[$i + 1], 'en Próximos');
        }
    }

    public function test_criterio_23_ya_pasaron_va_de_la_fecha_mas_reciente_a_la_mas_vieja_y_se_separa_de_proximos(): void
    {
        $this->pubEvento('2026-09-01T15:00:00Z', ['titulo' => 'Pasado Viejo']);
        $this->pubEvento('2026-11-01T15:00:00Z', ['titulo' => 'Pasado Reciente']);
        $this->pubEvento('2026-10-01T15:00:00Z', ['titulo' => 'Pasado Medio']);
        $this->pubEvento('2027-01-15T15:00:00Z', ['titulo' => 'Futuro Cercano']);

        [$proximos, $pasados] = $this->calendario();

        $this->assertAntes($pasados, 'Pasado Reciente', 'Pasado Medio');
        $this->assertAntes($pasados, 'Pasado Medio', 'Pasado Viejo');
        $this->assertStringContainsString('Futuro Cercano', $proximos);
        $this->assertStringNotContainsString('Pasado', $proximos);
        $this->assertStringNotContainsString('Futuro Cercano', $pasados);
    }

    public function test_criterio_23_los_proximos_se_agrupan_por_mes_con_el_nombre_del_mes_y_el_anio(): void
    {
        $this->pubEvento('2027-02-10T15:00:00Z', ['titulo' => 'Evento de febrero']);
        $this->pubEvento('2026-12-20T15:00:00Z', ['titulo' => 'Evento de diciembre']);
        $this->pubEvento('2027-01-10T15:00:00Z', ['titulo' => 'Evento de enero']);

        [$proximos] = $this->calendario();

        $this->assertAntes($proximos, 'Diciembre 2026', 'Evento de diciembre');
        $this->assertAntes($proximos, 'Evento de diciembre', 'Enero 2027');
        $this->assertAntes($proximos, 'Enero 2027', 'Evento de enero');
        $this->assertAntes($proximos, 'Evento de enero', 'Febrero 2027');
        $this->assertAntes($proximos, 'Febrero 2027', 'Evento de febrero');
    }

    // ---- 24 ----

    public function test_criterio_24_un_evento_pasa_de_proximo_a_pasado_cuando_su_instante_queda_atras_con_el_reloj_controlado(): void
    {
        // El evento es 2027-02-20 18:00 de Argentina = 21:00:00Z. Se prueba un instante antes y uno después del momento exacto
        // (el momento exacto es ambiguo en el contrato: ver el informe).
        $this->pubEvento('2027-02-20T21:00:00Z', ['titulo' => 'Evento de las seis']);

        $this->congelar('2027-02-20 20:59:00');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Evento de las seis', $proximos, 'Un minuto antes todavía es próximo');
        $this->assertStringNotContainsString('Evento de las seis', $pasados);

        $this->congelar('2027-02-20 21:00:01');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Evento de las seis', $pasados, 'Pasada la hora ya es pasado');
        $this->assertStringNotContainsString('Evento de las seis', $proximos);
    }

    public function test_criterio_24_en_el_instante_exacto_del_evento_todavia_es_proximo_y_un_segundo_despues_es_pasado(): void
    {
        $this->pubEvento('2027-02-20T21:00:00Z', ['titulo' => 'Evento de las seis']);

        $this->congelar('2027-02-20 21:00:00');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Evento de las seis', $proximos, 'En el instante exacto (18:00 de Argentina) todavía es próximo');
        $this->assertStringNotContainsString('Evento de las seis', $pasados);

        $this->congelar('2027-02-20 21:00:01');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Evento de las seis', $pasados, 'Un segundo después ya es pasado');
        $this->assertStringNotContainsString('Evento de las seis', $proximos);
    }

    public function test_criterio_24_un_evento_de_hoy_a_la_noche_sigue_siendo_proximo_aunque_en_utc_ya_sea_otro_dia(): void
    {
        // 22:30 de Argentina del 20/02 es 01:30Z del 21/02. A las 22:00 de Argentina (01:00Z) todavía no pasó.
        $this->pubEvento('2027-02-21T01:30:00Z', ['titulo' => 'Evento de la noche']);

        $this->congelar('2027-02-21 01:00:00');
        [$proximos] = $this->calendario();

        $this->assertStringContainsString('Evento de la noche', $proximos);
        $this->assertMatchesRegularExpression('/20\/02\/2027 22:30 \(hora de Argentina\)/', $proximos);
    }

    public function test_criterio_24_el_inicio_de_un_torneo_de_hoy_es_proximo_y_el_de_ayer_es_pasado_segun_el_dia_de_argentina(): void
    {
        $this->torneoPub('activo', ['inicio' => '2027-02-20'], 'Torneo Inicia Hoy');
        $this->torneoPub('activo', ['inicio' => '2027-02-19'], 'Torneo Inicio Ayer');

        $this->congelar('2027-02-20 21:00:00'); // 18:00 del 20/02 en Argentina
        [$proximos, $pasados] = $this->calendario();

        $this->assertStringContainsString('Inicio del torneo Torneo Inicia Hoy', $proximos);
        $this->assertStringContainsString('Inicio del torneo Torneo Inicio Ayer', $pasados);
        $this->assertStringNotContainsString('Torneo Inicio Ayer', $proximos);
        $this->assertStringNotContainsString('Torneo Inicia Hoy', $pasados);
    }

    public function test_criterio_24_el_dia_de_argentina_cambia_a_las_00_00_de_argentina_y_no_a_las_00_00_utc(): void
    {
        $this->torneoPub('activo', ['inicio' => '2027-02-20'], 'Torneo Del Veinte');

        // 23:59 del 20/02 en Argentina = 02:59Z del 21/02: "hoy" todavía es el 20 (con el día UTC ya sería pasado).
        $this->congelar('2027-02-21 02:59:00');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Torneo Del Veinte', $proximos, 'A las 23:59 de Argentina el inicio del 20 sigue siendo de hoy');
        $this->assertStringNotContainsString('Torneo Del Veinte', $pasados);

        // 00:00 del 21/02 en Argentina = 03:00Z: ahora el 20 es ayer.
        $this->congelar('2027-02-21 03:00:00');
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringContainsString('Torneo Del Veinte', $pasados, 'A las 00:00 de Argentina el inicio del 20 ya es pasado');
        $this->assertStringNotContainsString('Torneo Del Veinte', $proximos);
    }

    // ---- 25 ----

    public function test_criterio_25_las_horas_de_los_eventos_se_ven_como_dd_mm_aaaa_hh_mm_hora_de_argentina(): void
    {
        $this->pubEvento('2027-01-02T15:00:00Z', ['titulo' => 'Evento con formato']);
        $this->pubEvento('2026-11-20T18:00:00Z', ['titulo' => 'Evento pasado con formato']);

        [$proximos, $pasados] = $this->calendario();

        $this->assertStringContainsString('02/01/2027 12:00 (hora de Argentina)', $proximos);
        $this->assertStringContainsString('20/11/2026 15:00 (hora de Argentina)', $pasados);
        $this->assertStringNotContainsString('15:00 (hora de Argentina)', $proximos, 'No se muestra la hora UTC');
    }

    public function test_criterio_25_con_101_eventos_proximos_se_muestran_100_y_con_21_pasados_se_muestran_20(): void
    {
        $filas = [];
        $creado = $this->ahora()->subDays(3)->format('Y-m-d H:i:sP');
        for ($i = 1; $i <= 101; $i++) {
            $filas[] = $this->filaEvento('Evento masivo proximo '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), $this->ahora()->addDays(10 + $i)->format('Y-m-d\TH:i:s\Z'), $creado);
        }
        for ($i = 1; $i <= 21; $i++) {
            $filas[] = $this->filaEvento('Evento masivo pasado '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), $this->ahora()->subDays($i)->format('Y-m-d\TH:i:s\Z'), $creado);
        }
        foreach (array_chunk($filas, 60) as $trozo) {
            DB::table('publicaciones')->insert($trozo);
        }

        [$proximos, $pasados] = $this->calendario();

        $this->assertSame(100, $this->contar('/Evento masivo proximo \d{3}/u', $proximos));
        $this->assertStringContainsString('Evento masivo proximo 100', $proximos);
        $this->assertStringNotContainsString('Evento masivo proximo 101', $proximos, 'Falta el más lejano');
        $this->assertSame(20, $this->contar('/Evento masivo pasado \d{3}/u', $pasados));
        $this->assertStringContainsString('Evento masivo pasado 001', $pasados);
        $this->assertStringNotContainsString('Evento masivo pasado 021', $pasados, 'Falta el más viejo');
    }

    /**
     * @return array<string, mixed>
     */
    private function filaEvento(string $titulo, string $fechaUtc, string $creado): array
    {
        return [
            'tipo' => 'evento',
            'titulo' => $titulo,
            'texto' => 'Texto ficticio de un evento masivo.',
            'fecha_evento' => $fechaUtc,
            'version' => 1,
            'clave_envio' => $this->uuidV4(),
            'creado_en' => $creado,
            'actualizado_en' => $creado,
        ];
    }

    // ---- 26 ----

    public function test_criterio_26_sin_eventos_ni_torneos_ambas_secciones_muestran_su_texto_vacio(): void
    {
        [$proximos, $pasados] = $this->calendario();

        $this->assertStringContainsString('No hay eventos próximos.', $proximos);
        $this->assertStringContainsString('Todavía no pasó ningún evento.', $pasados);
    }

    public function test_criterio_26_cada_seccion_vacia_se_muestra_sola_y_el_texto_vacio_desaparece_con_un_elemento(): void
    {
        $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Único próximo']);
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringNotContainsString('No hay eventos próximos.', $proximos, 'Control: con un evento el vacío de Próximos desaparece');
        $this->assertStringContainsString('Todavía no pasó ningún evento.', $pasados, 'La sección vacía no se oculta');

        $this->pubEvento('2026-11-20T18:00:00Z', ['titulo' => 'Único pasado']);
        [$proximos, $pasados] = $this->calendario();
        $this->assertStringNotContainsString('Todavía no pasó ningún evento.', $pasados);
        $this->assertStringContainsString('Único pasado', $pasados);
    }

    public function test_los_eventos_ocultos_y_los_de_otros_tipos_no_se_cuelan_en_el_calendario(): void
    {
        $torneo = $this->torneoPub();
        $this->pubEvento('2027-03-05T21:00:00Z', ['titulo' => 'Evento oculto del calendario', 'oculta_en' => '2026-12-06 10:00:00+00']);
        $this->pub(['titulo' => 'Noticia fuera del calendario']);
        $this->pubAviso($torneo, ['titulo' => 'Aviso fuera del calendario']);
        $this->pubEvento('2027-03-06T21:00:00Z', ['titulo' => 'Evento visible del calendario']);

        [$proximos, $pasados] = $this->calendario();

        $this->assertStringContainsString('Evento visible del calendario', $proximos);
        foreach (['Evento oculto del calendario', 'Noticia fuera del calendario', 'Aviso fuera del calendario'] as $titulo) {
            $this->assertStringNotContainsString($titulo, $proximos.$pasados);
        }
    }

    // ---- 37 ----

    public function test_criterio_37_un_evento_cargado_a_las_22_30_de_argentina_se_guarda_como_01_30z_del_dia_siguiente_y_se_muestra_en_el_dia_que_se_escribio(): void
    {
        $this->entrarAdmin();

        $this->assertExitoPub($this->crearPub('evento', ['titulo' => 'Evento de las diez y media', 'fecha_evento' => '2027-02-20T22:30']), self::M_CREADA);

        $id = (int) $this->pubPorTitulo('Evento de las diez y media')->id;
        $this->assertSame('2027-02-21T01:30:00Z', $this->pubFechaUtc($id));
        [$proximos] = $this->calendario();
        $this->assertStringContainsString('20/02/2027 22:30 (hora de Argentina)', $proximos);
        $this->assertStringNotContainsString('21/02/2027 01:30', $proximos, 'No se muestra el día siguiente (UTC)');
    }

    public function test_criterio_37_una_noticia_creada_a_las_22_30_de_argentina_muestra_la_fecha_de_argentina(): void
    {
        $this->congelar('2027-02-21 01:30:00'); // 22:30 del 20/02 en Argentina
        $this->olvidarSesiones();
        $this->entrarAdmin();

        $this->assertExitoPub($this->crearPub('noticia', ['titulo' => 'Noticia de las diez y media']), self::M_CREADA);

        $texto = $this->publico('/noticias');
        $this->assertStringContainsString('Noticia de las diez y media', $texto);
        $this->assertStringContainsString('20/02/2027 (hora de Argentina)', $texto);
        $this->assertStringNotContainsString('21/02/2027', $texto);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function limitesDelDia(): array
    {
        return [
            '23:59:59 de Argentina' => ['2027-02-21T02:59:59Z', '20/02/2027'],
            '00:00 de Argentina' => ['2027-02-21T03:00:00Z', '21/02/2027'],
            '21:00 UTC' => ['2027-02-20T21:00:00Z', '20/02/2027'],
        ];
    }

    #[DataProvider('limitesDelDia')]
    public function test_criterio_37_la_fecha_de_una_noticia_y_de_un_aviso_usa_el_dia_de_argentina_en_los_limites(string $creadoUtc, string $esperada): void
    {
        $torneo = $this->torneoPub();
        $this->pub(['titulo' => 'Noticia del límite', 'creado_en' => $creadoUtc]);
        $this->pubAviso($torneo, ['titulo' => 'Aviso del límite', 'creado_en' => $creadoUtc]);

        $this->assertStringContainsString($esperada.' (hora de Argentina)', $this->publico('/noticias'));
        $this->assertStringContainsString($esperada.' (hora de Argentina)', $this->publico("/torneos/{$torneo->slug}"));
    }
}
