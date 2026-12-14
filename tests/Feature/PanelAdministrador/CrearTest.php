<?php

namespace Tests\Feature\PanelAdministrador;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 9 a 21 de panel-administrador.md: crear un torneo (R-PA-02 y R-PA-03, secciones 4.1, 6.2 y RN-PA-02).
 * El reloj está congelado en 2026-12-07 12:00 UTC: "hoy" es 2026-12-07.
 */
class CrearTest extends CasoDePanel
{
    private const AVISO_CREADO = 'Torneo creado como borrador. Cargá el reglamento y publicalo para que reciba inscripciones.';

    private function cantidadDeTorneos(): int
    {
        return DB::table('torneos')->count();
    }

    /**
     * Un pedido válido con un campo cambiado: devuelve la respuesta (el nombre se cambia solo si no viene en $cambios).
     *
     * @param  array<string, mixed>  $cambios
     */
    private function crearUnico(array $cambios): \Illuminate\Testing\TestResponse
    {
        return $this->crear($cambios + ['nombre' => $this->nombrePanel()]);
    }

    public function test_criterio_09_un_pedido_valido_crea_un_borrador_sin_reglamento_y_lleva_a_la_pagina_del_reglamento(): void
    {
        $admin = $this->entrarAdmin();
        $clave = $this->uuidV4();

        $respuesta = $this->crear(['clave_envio' => $clave]);

        $this->assertExito($respuesta, '/admin/torneos/copa-primavera-demo/reglamento', self::AVISO_CREADO);
        $f = $this->filaTorneo('copa-primavera-demo');
        $this->assertNotNull($f);
        $this->assertSame('borrador', $f->estado);
        $this->assertNull($f->publicado_en);
        $this->assertNull($f->cancelado_en);
        $this->assertSame('Copa Primavera Demo', $f->nombre);
        $this->assertSame('Videojuegos de prueba', $f->disciplina);
        $this->assertSame('Torneo ficticio de ejemplo para la demo.', $f->descripcion);
        $this->assertSame('2027-09-15', substr((string) $f->fecha_inicio, 0, 10));
        $this->assertSame(2, (int) $f->titulares_por_equipo);
        $this->assertTrue((bool) $f->permite_suplente);
        $this->assertSame(8, (int) $f->cupo_equipos);
        $this->assertSame('2027-09-10 21:00:00', \Carbon\Carbon::parse((string) $f->cierre_inscripcion)->utc()->format('Y-m-d H:i:s'), 'El formulario trae hora de Argentina: 18:00 se guarda como 21:00 UTC');
        $this->assertSame($clave, (string) $f->clave_envio);
        $this->assertSame(0, DB::table('reglamentos')->where('torneo_id', $f->id)->count(), 'Sin reglamento');
        $this->assertSame(0, DB::table('inscripciones')->where('torneo_id', $f->id)->count());
        $this->assertNotNull($admin);
    }

    public function test_criterio_09_el_formulario_de_creacion_trae_un_uuid_v4_nuevo_por_carga_y_avisa_que_las_horas_son_de_argentina(): void
    {
        $this->entrarAdmin();
        $uno = $this->pagina200('/admin/torneos/nuevo');
        $dos = $this->pagina200('/admin/torneos/nuevo');

        $this->assertSame(1, preg_match('/name\s*=\s*["\']clave_envio["\'][^>]*value\s*=\s*["\']([^"\']+)["\']|value\s*=\s*["\']([^"\']+)["\'][^>]*name\s*=\s*["\']clave_envio["\']/i', $uno, $a));
        preg_match('/name\s*=\s*["\']clave_envio["\'][^>]*value\s*=\s*["\']([^"\']+)["\']|value\s*=\s*["\']([^"\']+)["\'][^>]*name\s*=\s*["\']clave_envio["\']/i', $dos, $b);
        $claveA = $a[1] !== '' ? $a[1] : $a[2];
        $claveB = $b[1] !== '' ? $b[1] : $b[2];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $claveA);
        $this->assertNotSame($claveA, $claveB, 'Una clave por carga de la página');
        $this->assertStringContainsString('hora de Argentina', $this->textoVisible($uno));
        $this->assertStringNotContainsString('UTC', $this->textoVisible($uno), 'El formulario no muestra UTC');
        $this->assertStringContainsString('Usá nombres inventados', $this->textoVisible($uno));
    }

    public function test_criterio_10_el_borrador_no_existe_para_el_publico_ni_para_el_administrador(): void
    {
        $admin = $this->entrarAdmin();
        $this->assertExito($this->crear(), '/admin/torneos/copa-primavera-demo/reglamento', self::AVISO_CREADO);
        $slug = 'copa-primavera-demo';
        $jugador = $this->jugador();
        $nombre = 'Copa Primavera Demo';

        foreach ([$admin, $jugador, null] as $quien) {
            $quien === null ? $this->anonimo() : $this->como($quien);
            $this->assertNoExiste($this->pagina("/torneos/{$slug}"));
            $this->assertNoExisteParaEsta($this->pagina("/torneos/{$slug}/inscripcion"), $quien !== null);
            $this->assertNoExisteParaEsta($this->accion("/torneos/{$slug}/inscripcion", ['reglamento_version' => 1, 'acepta_reglamento' => '1', 'clave_envio' => $this->uuidV4()]), $quien !== null);
            $this->assertStringNotContainsString($nombre, $this->textoDe('/torneos'), 'No aparece en la lista pública');
        }
        $this->assertSame(0, DB::table('inscripciones')->count());
    }

    public function test_criterio_10_las_rutas_del_asistente_de_un_borrador_responden_igual_que_un_slug_inexistente_422_pedido_invalido(): void
    {
        // Con reglamento guardado (el caso que podría filtrar el texto) y sin reglamento: la respuesta (código y cuerpo)
        // es idéntica a la de un slug que no existe, para el jugador y para el administrador.
        $conReglamento = $this->torneoPanel(['reglamento' => true], 'borrador');
        $sinReglamento = $this->torneoPanel([], 'borrador');
        $jugador = $this->jugador();
        $admin = $this->admin();
        $entorno = ['ASISTENTE_HABILITADO' => 'true', 'ASISTENTE_CONSENTIMIENTO_VERSION' => 'v1', 'WORKERS_AI_ACCOUNT_ID' => 'cuenta-ficticia', 'WORKERS_AI_TOKEN' => 'token-ficticio'];

        $this->conEntorno($entorno, function () use ($conReglamento, $sinReglamento, $jugador, $admin): void {
            $this->sesionEnBase();
            DB::statement("SET TIME ZONE 'UTC'");
            $this->olvidarSesiones();
            foreach ([$jugador, $admin] as $quien) {
                \App\Models\ConsentimientoAsistente::factory()->create(['usuario_id' => $quien->id, 'version' => 'v1', 'aceptado_en' => now()]);
                $this->como($quien);
                $pregunta = '¿Cuántas personas puede anotar cada equipo?';
                $inexistente = $this->pedirJson('/asistente/consultas', ['pregunta' => $pregunta, 'torneo' => 'torneo-que-no-existe', 'clave_idempotencia' => $this->uuidV4()]);
                $this->assertSame(422, $inexistente->getStatusCode(), 'Un slug inexistente da 422: '.mb_substr((string) $inexistente->getContent(), 0, 200));
                $this->assertStringContainsString('pedido_invalido', (string) $inexistente->getContent());
                $this->assertStringContainsString('campos', (string) $inexistente->getContent());
                foreach ([$conReglamento, $sinReglamento] as $torneo) {
                    $respuesta = $this->pedirJson('/asistente/consultas', ['pregunta' => $pregunta, 'torneo' => $torneo->slug, 'clave_idempotencia' => $this->uuidV4()]);
                    $this->assertSame($inexistente->getStatusCode(), $respuesta->getStatusCode(), 'Un borrador responde con el mismo código que un slug inexistente, también al administrador');
                    $this->assertSame(json_decode((string) $inexistente->getContent(), true), json_decode((string) $respuesta->getContent(), true), 'Mismo cuerpo que un slug inexistente: no revela que el borrador existe');
                    $this->assertSame(0, DB::table('consultas_asistente')->count(), 'No se reserva ninguna consulta');
                }
            }
        });
    }

    public function test_criterio_11_la_misma_clave_enviada_dos_veces_deja_una_sola_fila_y_el_segundo_dice_que_ya_estaba_creado(): void
    {
        $this->entrarAdmin();
        $clave = $this->uuidV4();

        $this->assertExito($this->crear(['clave_envio' => $clave]), '/admin/torneos/copa-primavera-demo/reglamento', self::AVISO_CREADO);
        $this->assertExito($this->crear(['clave_envio' => $clave]), '/admin/torneos/copa-primavera-demo/reglamento', 'El torneo ya estaba creado.');

        $this->assertSame(1, $this->cantidadDeTorneos());
    }

    public function test_criterio_12_el_mismo_nombre_con_otra_clave_da_409_slug_repetido_y_no_crea_nada(): void
    {
        $this->entrarAdmin();
        $this->crear();

        $this->assertConflicto($this->crear(), 'slug_repetido');
        $this->assertConflicto($this->crear(['nombre' => 'copa   PRIMAVERA demo']), 'slug_repetido');
        $this->assertSame(1, $this->cantidadDeTorneos());
    }

    public function test_criterio_13_un_nombre_de_2_o_de_81_caracteres_con_menor_o_solo_simbolos_da_nombre_invalido(): void
    {
        $this->entrarAdmin();
        foreach (['ab', str_repeat('a', 81), 'Copa <b>', '...', '***', '', '  '] as $nombre) {
            $this->assertErrorRedirigido($this->crear(['nombre' => $nombre]), 'nombre_invalido');
        }
        $this->assertErrorRedirigido($this->crear(['nombre' => null]), 'nombre_invalido');
        $this->assertSame(0, $this->cantidadDeTorneos(), 'Ningún pedido inválido crea nada');
    }

    public function test_criterio_13_un_nombre_de_3_y_de_80_caracteres_es_correcto_y_el_slug_no_pasa_de_60(): void
    {
        $this->entrarAdmin();
        $this->assertSame(302, $this->crear(['nombre' => 'Abc'])->getStatusCode());
        $this->assertSame(302, $this->crear(['nombre' => str_repeat('b', 80)])->getStatusCode());

        $this->assertSame(2, $this->cantidadDeTorneos());
        foreach (DB::table('torneos')->pluck('slug') as $slug) {
            $this->assertLessThanOrEqual(60, strlen((string) $slug));
            $this->assertMatchesRegularExpression('/^[a-z0-9-]{1,60}$/', (string) $slug);
        }
        $this->assertSame('abc', $this->filaTorneo('abc')->slug ?? null);
    }

    public function test_criterio_13_el_slug_sale_del_nombre_sin_tildes_en_minusculas_y_con_guiones(): void
    {
        $this->entrarAdmin();
        $this->crear(['nombre' => 'Copa  Ñandú: Año (2027) _Final_']);

        $slug = (string) DB::table('torneos')->value('slug');
        $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug, 'Sin guiones repetidos ni en los extremos');
        $this->assertStringStartsWith('copa-nandu-ano-2027', $slug);
    }

    public function test_criterio_14_la_disciplina_de_2_o_61_caracteres_da_disciplina_invalida_y_de_3_y_60_es_correcta(): void
    {
        $this->entrarAdmin();
        foreach (['ab', str_repeat('d', 61), '<b>x</b>'] as $disciplina) {
            $this->assertErrorRedirigido($this->crearUnico(['disciplina' => $disciplina]), 'disciplina_invalida');
        }
        $this->assertSame(0, $this->cantidadDeTorneos());
        foreach (['abc', str_repeat('d', 60)] as $disciplina) {
            $this->assertSame(302, $this->crearUnico(['disciplina' => $disciplina])->getStatusCode());
        }
        $this->assertSame(2, $this->cantidadDeTorneos());
    }

    public function test_criterio_14_la_descripcion_de_9_o_301_caracteres_da_descripcion_invalida_y_de_10_y_300_es_correcta(): void
    {
        $this->entrarAdmin();
        foreach ([str_repeat('x', 9), str_repeat('x', 301), '', "Con control\x07 adentro"] as $descripcion) {
            $this->assertErrorRedirigido($this->crearUnico(['descripcion' => $descripcion]), 'descripcion_invalida');
        }
        $this->assertSame(0, $this->cantidadDeTorneos());
        foreach ([str_repeat('x', 10), str_repeat('x', 300)] as $descripcion) {
            $this->assertSame(302, $this->crearUnico(['descripcion' => $descripcion])->getStatusCode());
        }
        $this->assertSame(2, $this->cantidadDeTorneos());
    }

    public function test_criterio_14_la_descripcion_guarda_menor_y_mayor_tal_cual_y_se_escapa_al_mostrar(): void
    {
        $this->entrarAdmin();
        $descripcion = 'Reglas <i>claras</i> & premios > 5';
        $this->assertSame(302, $this->crear(['descripcion' => $descripcion])->getStatusCode());

        $this->assertSame($descripcion, $this->filaTorneo('copa-primavera-demo')->descripcion, 'Se guarda tal cual');
        $html = $this->pagina200('/admin/torneos/copa-primavera-demo/editar');
        $this->assertStringNotContainsString('<i>claras</i>', $html, 'Se escapa al mostrar');
    }

    public function test_criterio_15_la_fecha_de_inicio_de_hoy_ayer_irreal_o_muy_lejana_da_fecha_invalida(): void
    {
        $this->entrarAdmin();
        // Hoy es 2026-12-07 (UTC). El límite es hoy + 730 días = 2028-12-06.
        foreach (['2026-12-07', '2026-12-06', '2027-02-30', 'abc', '', '2028-12-07', '07/12/2027'] as $fecha) {
            $this->assertErrorRedirigido($this->crearUnico(['fecha_inicio' => $fecha, 'cierre_inscripcion' => '']), 'fecha_invalida');
        }
        $this->assertSame(0, $this->cantidadDeTorneos());
    }

    public function test_criterio_15_manana_y_hoy_mas_730_dias_son_fechas_correctas(): void
    {
        $this->entrarAdmin();
        foreach (['2026-12-08', '2028-12-06'] as $fecha) {
            $this->assertSame(302, $this->crearUnico(['fecha_inicio' => $fecha, 'cierre_inscripcion' => ''])->getStatusCode(), "Fecha {$fecha}");
        }
        $this->assertSame(2, $this->cantidadDeTorneos());
    }

    public function test_criterio_16_titulares_fuera_de_1_a_10_dan_titulares_invalido_y_un_titular_con_suplente_da_suplente_no_permitido(): void
    {
        $this->entrarAdmin();
        foreach (['0', '11', 'x', '-1', '2.5', ''] as $titulares) {
            $this->assertErrorRedirigido($this->crearUnico(['titulares_por_equipo' => $titulares]), 'titulares_invalido');
        }
        $this->assertErrorRedirigido($this->crearUnico(['titulares_por_equipo' => '1', 'permite_suplente' => '1']), 'suplente_no_permitido');
        $this->assertSame(0, $this->cantidadDeTorneos());
        foreach (['1', '10'] as $titulares) {
            $this->assertSame(302, $this->crearUnico(['titulares_por_equipo' => $titulares, 'permite_suplente' => null])->getStatusCode());
        }
        $this->assertSame(2, $this->cantidadDeTorneos());
    }

    public function test_criterio_17_el_cupo_de_0_257_o_x_da_cupo_invalido_y_vacio_1_y_256_son_correctos(): void
    {
        $this->entrarAdmin();
        foreach (['0', '257', 'x', '-3'] as $cupo) {
            $this->assertErrorRedirigido($this->crearUnico(['cupo_equipos' => $cupo]), 'cupo_invalido');
        }
        $this->assertSame(0, $this->cantidadDeTorneos());
        foreach (['', '1', '256'] as $cupo) {
            $this->assertSame(302, $this->crearUnico(['cupo_equipos' => $cupo])->getStatusCode(), "Cupo '{$cupo}'");
        }
        $this->assertSame(1, DB::table('torneos')->whereNull('cupo_equipos')->count(), 'Vacío = sin cupo');
        $this->assertSame(1, DB::table('torneos')->where('cupo_equipos', 256)->count());
    }

    public function test_criterio_18_un_cierre_en_el_pasado_o_con_formato_ajeno_da_cierre_invalido(): void
    {
        $this->entrarAdmin();
        // Hora de Argentina (UTC-3): ahora es 2026-12-07 12:00 UTC = 09:00 de Argentina.
        // 08:59 es un minuto antes del instante actual; 09:00 es el instante exacto (no es futuro).
        foreach (['2026-12-06T10:00', '2026-12-07T08:59', '2026-12-07T09:00', '10/09/2027', '2027-09-10 18:00', 'mañana'] as $cierre) {
            $pagina = $this->assertErrorRedirigido($this->crearUnico(['cierre_inscripcion' => $cierre]), 'cierre_invalido');
            $this->assertStringContainsString(
                'El cierre de inscripciones tiene que ser una fecha y hora futuras (hora de Argentina), o quedar vacío.',
                $this->textoVisible((string) $pagina->getContent()),
                "Mensaje de cierre_invalido para '{$cierre}'"
            );
        }
        $this->assertSame(0, $this->cantidadDeTorneos());
    }

    public function test_criterio_18_un_cierre_posterior_al_inicio_da_cierre_posterior_al_inicio_y_el_limite_exacto_es_correcto(): void
    {
        $this->entrarAdmin();
        $this->assertErrorRedirigido($this->crearUnico(['fecha_inicio' => '2027-09-15', 'cierre_inscripcion' => '2027-09-15T00:01']), 'cierre_posterior_al_inicio');
        $this->assertErrorRedirigido($this->crearUnico(['fecha_inicio' => '2027-09-15', 'cierre_inscripcion' => '2027-09-16T10:00']), 'cierre_posterior_al_inicio');
        $this->assertSame(0, $this->cantidadDeTorneos());

        $this->assertSame(302, $this->crearUnico(['fecha_inicio' => '2027-09-15', 'cierre_inscripcion' => '2027-09-15T00:00'])->getStatusCode(), 'Igual al inicio 00:00 de Argentina es correcto');
        $this->assertSame(1, $this->cantidadDeTorneos());
    }

    public function test_criterio_18_un_cierre_vacio_es_correcto_y_deja_las_inscripciones_no_habilitadas(): void
    {
        $this->entrarAdmin();
        $this->assertSame(302, $this->crear(['cierre_inscripcion' => ''])->getStatusCode());

        $this->assertNull($this->filaTorneo('copa-primavera-demo')->cierre_inscripcion);
    }

    public function test_criterio_19_con_30_torneos_que_cuentan_borradores_publicados_y_publicados_cancelados_crear_da_409_tope_torneos(): void
    {
        $this->entrarAdmin();
        for ($i = 0; $i < 10; $i++) {
            $this->torneoPanel(['reglamento' => false], 'borrador');
            $this->torneoPanel(['reglamento' => false], 'cancelado');
            $this->torneoPanel(['reglamento' => false]);
        }
        $this->assertSame(30, $this->cantidadDeTorneos());
        $this->assertSame(10, DB::table('torneos')->where('estado', 'cancelado')->whereNotNull('publicado_en')->count(), 'Los cancelados de esta prueba estuvieron publicados: cuentan');

        $this->assertConflicto($this->crear(), 'tope_torneos');

        $this->assertSame(30, $this->cantidadDeTorneos(), 'No se crea nada');
    }

    public function test_criterio_19_con_29_torneos_todavia_se_puede_crear_uno_y_el_siguiente_da_tope(): void
    {
        $this->entrarAdmin();
        for ($i = 0; $i < 29; $i++) {
            $this->torneoPanel(['reglamento' => false]);
        }

        $this->assertSame(302, $this->crear()->getStatusCode());
        $this->assertSame(30, $this->cantidadDeTorneos());
        $this->assertConflicto($this->crear(['nombre' => 'Otro Torneo Ficticio']), 'tope_torneos');
    }

    public function test_criterio_20_los_campos_slug_estado_publicado_en_cancelado_en_cancelado_por_y_creado_en_se_ignoran(): void
    {
        $admin = $this->entrarAdmin();
        $respuesta = $this->crear([
            'slug' => 'otro-slug-elegido',
            'estado' => 'activo',
            'publicado_en' => '2020-01-01 00:00:00',
            'cancelado_en' => '2020-01-02 00:00:00',
            'cancelado_por' => (string) $admin->id,
            'cancelado_motivo' => 'Un motivo colado en el pedido',
            'creado_en' => '2001-01-01 00:00:00',
        ]);

        $this->assertSame(302, $respuesta->getStatusCode());
        $this->assertNull($this->filaTorneo('otro-slug-elegido'), 'El slug no se elige');
        $f = $this->filaTorneo('copa-primavera-demo');
        $this->assertNotNull($f);
        $this->assertSame('borrador', $f->estado);
        $this->assertNull($f->publicado_en);
        $this->assertNull($f->cancelado_en);
        $this->assertNull($f->cancelado_por);
        $this->assertNull($f->cancelado_motivo);
        $this->assertStringStartsNotWith('2001-', (string) $f->creado_en);
    }

    public function test_criterio_21_el_pedido_61_de_la_misma_cuenta_en_una_hora_da_429_con_retry_after_y_no_cuenta_las_vistas_previas(): void
    {
        $torneo = $this->torneoPanel();
        $this->entrarAdmin();
        for ($i = 1; $i <= 60; $i++) {
            $respuesta = $this->accion("/admin/torneos/{$torneo->slug}/cancelar", []);
            $this->assertNotSame(429, $respuesta->getStatusCode(), "El pedido {$i} todavía entra (válido o no)");
        }

        $this->assertLimite($this->accion("/admin/torneos/{$torneo->slug}/cancelar", []));
        $this->assertSame('activo', $this->filaTorneo($torneo)->estado, 'Ninguno de los pedidos inválidos cambió nada');
        $this->assertSame(200, $this->vistaPrevia($torneo, self::TEXTO_VALIDO)->getStatusCode(), 'La vista previa tiene su propio contador');
    }

    public function test_criterio_21_la_vista_previa_tiene_su_propio_tope_de_120_por_hora_y_no_toca_el_de_los_demas_pedidos(): void
    {
        $torneo = $this->torneoPanel([], 'borrador');
        $this->entrarAdmin();
        for ($i = 1; $i <= 120; $i++) {
            $this->assertSame(200, $this->vistaPrevia($torneo, self::TEXTO_VALIDO)->getStatusCode(), "Vista previa {$i}");
        }

        $this->assertLimite($this->vistaPrevia($torneo, self::TEXTO_VALIDO));
        $this->assertErrorRedirigido($this->accion("/admin/torneos/{$torneo->slug}/publicar", []), 'confirmacion_requerida');
    }

    public function test_criterio_21_el_limite_es_por_cuenta_y_se_renueva_al_pasar_la_hora(): void
    {
        $torneo = $this->torneoPanel();
        $uno = $this->entrarAdmin();
        for ($i = 1; $i <= 60; $i++) {
            $this->accion("/admin/torneos/{$torneo->slug}/cancelar", []);
        }
        $this->assertLimite($this->accion("/admin/torneos/{$torneo->slug}/cancelar", []));

        $otro = $this->admin();
        $this->como($otro);
        $this->assertNotSame(429, $this->accion("/admin/torneos/{$torneo->slug}/cancelar", [])->getStatusCode(), 'Otra cuenta administradora tiene su propio contador');

        $this->travelTo($this->ahora()->addMinutes(61));
        $this->olvidarSesiones();
        $this->como($uno);
        $this->assertNotSame(429, $this->accion("/admin/torneos/{$torneo->slug}/cancelar", [])->getStatusCode(), 'Pasada la ventana de una hora se renueva');
    }
}
