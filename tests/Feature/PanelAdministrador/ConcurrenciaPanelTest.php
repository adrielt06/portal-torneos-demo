<?php

namespace Tests\Feature\PanelAdministrador;

use App\Models\Torneo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\Mensajes;

/**
 * Criterios simultáneos de panel-administrador.md: 11, 19, 31, 45, 53, 57, 67, 82, 83, 84 y 87.
 *
 * Igual que ConcurrenciaAmistadesTest: cada proceso hijo (hijo_amistades.php, con el Lanzador de amistades) tiene su propia
 * conexión a PostgreSQL, ingresa con cuentas ficticias y todos disparan a la vez. Dos pedidos seguidos no prueban la
 * concurrencia: aquí nunca se usan (salvo el 82, que bloquea la fila desde una segunda conexión). El reloj es el real.
 */
class ConcurrenciaPanelTest extends CasoDePanel
{
    protected bool $relojCongelado = false;

    /**
     * @param  list<User>  $usuarios
     * @return list<array{correo: string, contrasena: string}>
     */
    private function cuentas(array $usuarios): array
    {
        return array_map(fn (User $u) => $this->cuentaDe($u), $usuarios);
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return list<int>
     */
    private function estados(array $resultados): array
    {
        $estados = array_map(fn ($r) => (int) $r['estado'], $resultados);
        sort($estados);

        return $estados;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     * @return array<string, list<array<string, mixed>>>
     */
    private function porEtiqueta(array $resultados): array
    {
        $agrupados = [];
        foreach ($resultados as $r) {
            $agrupados[(string) $r['etiqueta']][] = $r;
        }

        return $agrupados;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function cuantosDicen(array $resultados, string $texto): int
    {
        return count(array_filter($resultados, fn ($r) => in_array($texto, $r['hallados'], true)));
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function assertSin503(array $resultados): void
    {
        foreach ($resultados as $r) {
            $this->assertNotSame(503, $r['estado'], 'Ningún pedido se queda sin atender por un bloqueo o un interbloqueo ('.json_encode($r['etiqueta']).')');
        }
    }

    /**
     * Un proceso por pedido, todos con la misma cuenta administradora.
     *
     * @param  list<array<string, mixed>>  $pedidos  un pedido por proceso
     * @return list<array<string, mixed>>
     */
    private function disparar(User $admin, array $pedidos): array
    {
        $trabajos = [];
        foreach ($pedidos as $pedido) {
            $trabajos[] = ['cuentas' => $this->cuentas([$admin]), 'pedidos' => [$pedido]];
        }

        return $this->lanzar($trabajos);
    }

    // ---- 11 ----

    public function test_criterio_11_cuatro_creaciones_a_la_vez_con_la_misma_clave_dejan_una_sola_fila_y_las_demas_dicen_que_ya_estaba_creado(): void
    {
        $admin = $this->admin();
        $datos = $this->datosTorneo(['clave_envio' => $this->uuidV4(), 'fecha_inicio' => $this->ahora()->addDays(60)->toDateString(), 'cierre_inscripcion' => $this->ahora()->addDays(30)->format('Y-m-d\TH:i')]);
        $pedido = $this->pedidoPost('/admin/torneos', $datos, 'crear', 0, ['Torneo creado como borrador.', 'El torneo ya estaba creado.']);

        $resultados = $this->disparar($admin, array_fill(0, 4, $pedido));

        $this->assertSame([302, 302, 302, 302], $this->estados($resultados), 'Ninguna responde slug_repetido ni 500');
        $this->assertSame(1, $this->cuantosDicen($resultados, 'Torneo creado como borrador.'), 'Una sola crea');
        $this->assertSame(3, $this->cuantosDicen($resultados, 'El torneo ya estaba creado.'));
        $this->assertSame(1, DB::table('torneos')->count(), 'Una sola fila');
        $this->assertSame('borrador', DB::table('torneos')->value('estado'));
    }

    // ---- 19 ----

    public function test_criterio_19_con_28_torneos_y_cuatro_creaciones_distintas_a_la_vez_quedan_exactamente_30_y_dos_reciben_tope_torneos(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 28; $i++) {
            $this->torneoPanel(['reglamento' => false]);
        }
        $pedidos = [];
        foreach (['Alfa', 'Beta', 'Gamma', 'Delta'] as $nombre) {
            $pedidos[] = $this->pedidoPost('/admin/torneos', $this->datosTorneo(['nombre' => "Torneo {$nombre} Simultaneo", 'fecha_inicio' => $this->ahora()->addDays(60)->toDateString(), 'cierre_inscripcion' => '']), 'crear');
        }

        $resultados = $this->disparar($admin, $pedidos);

        $this->assertSame([302 => 2, 409 => 2], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('tope_torneos', $r['errores']);
        }
        $this->assertSame(30, DB::table('torneos')->count(), 'Nunca pasa de 30');
    }

    public function test_criterio_19_con_29_torneos_dos_creaciones_a_la_vez_dejan_exactamente_30(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 29; $i++) {
            $this->torneoPanel(['reglamento' => false]);
        }
        $pedidos = [];
        foreach (['Uno', 'Dos'] as $nombre) {
            $pedidos[] = $this->pedidoPost('/admin/torneos', $this->datosTorneo(['nombre' => "Torneo {$nombre} Carrera", 'fecha_inicio' => $this->ahora()->addDays(60)->toDateString(), 'cierre_inscripcion' => '']), 'crear');
        }

        $resultados = $this->disparar($admin, $pedidos);

        $this->assertSame([302 => 1, 409 => 1], $this->contarEstados($resultados));
        $this->assertContains('tope_torneos', $this->conEstado($resultados, 409)[0]['errores']);
        $this->assertSame(30, DB::table('torneos')->count());
    }

    // ---- 31 ----

    public function test_criterio_31_una_edicion_del_cupo_y_cinco_inscripciones_a_la_vez_nunca_dejan_mas_lugares_ocupados_que_el_cupo_final(): void
    {
        $rondas = 3;
        $admin = $this->admin();
        $torneos = [];
        $edicion = [];
        $porProceso = array_fill(0, 5, ['cuentas' => [], 'pedidos' => []]);
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 6]);
            $this->equipoDirecto($torneo, $this->usuario());
            $this->equipoDirecto($torneo, $this->usuario());
            $torneos[] = $torneo;
            $edicion[] = $this->pedidoPost("/admin/torneos/{$torneo->slug}/editar", $this->datosEdicion($torneo, ['cupo_equipos' => '3']), "edicion{$i}", 0);
            for ($p = 0; $p < 5; $p++) {
                $capitan = $this->usuario();
                $porProceso[$p]['cuentas'][] = $this->cuentaDe($capitan);
                $porProceso[$p]['pedidos'][] = $this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo), "alta{$i}", $i);
            }
        }
        $trabajos = [['cuentas' => $this->cuentas([$admin]), 'pedidos' => $edicion]];
        foreach ($porProceso as $proceso) {
            $trabajos[] = $proceso;
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSin503($resultados);
        $porRonda = $this->porEtiqueta($resultados);
        foreach ($torneos as $i => $torneo) {
            $f = $this->filaTorneo($torneo);
            $ocupados = $this->ocupados($torneo);
            $this->assertLessThanOrEqual((int) $f->cupo_equipos, $ocupados, "Ronda {$i}: ocupados {$ocupados} contra cupo final {$f->cupo_equipos}");
            $ed = $porRonda["edicion{$i}"][0];
            if ($ed['estado'] === 302) {
                $this->assertSame(3, (int) $f->cupo_equipos, "Ronda {$i}: la edición se aplicó");
            } else {
                $this->assertSame(409, $ed['estado']);
                $this->assertContains('cupo_menor_a_inscriptos', $ed['errores']);
                $this->assertSame(6, (int) $f->cupo_equipos, "Ronda {$i}: la edición rechazada no cambió el cupo");
            }
            $this->assertSame($ocupados, $this->activas($torneo), 'Sin descalificadas: ocupados = activas');
            foreach ($porRonda["alta{$i}"] as $alta) {
                $this->assertContains($alta['estado'], [302, 409], "Ronda {$i}: cada alta entra o recibe cupo completo");
                if ($alta['estado'] === 409) {
                    $this->assertContains('cupo_completo', $alta['errores']);
                }
            }
        }
    }

    // ---- 45 ----

    public function test_criterio_45_dos_guardados_del_mismo_texto_a_la_vez_dejan_una_sola_version_y_el_otro_dice_no_hay_cambios(): void
    {
        $admin = $this->admin();
        $torneo = $this->torneoPanel(['reglamento' => false], 'borrador');
        $pedido = $this->pedidoPost("/admin/torneos/{$torneo->slug}/reglamento", ['reglamento_texto' => self::TEXTO_VALIDO, 'version_base' => '0'], 'guardar', 0, ['Reglamento guardado como versión 1. Es la vigente.', 'No hay cambios para guardar.']);

        $resultados = $this->disparar($admin, array_fill(0, 3, $pedido));

        $this->assertSame([302, 302, 302], $this->estados($resultados));
        $this->assertSame(1, $this->cuantosDicen($resultados, 'Reglamento guardado como versión 1. Es la vigente.'));
        $this->assertSame(2, $this->cuantosDicen($resultados, 'No hay cambios para guardar.'));
        $this->assertCount(1, $this->versionesDe($torneo));
        $this->assertSame(1, $this->cantidadDeVigentes($torneo));
    }

    // ---- 84 ----

    public function test_criterio_84_dos_guardados_distintos_con_el_mismo_version_base_crean_una_version_y_el_otro_recibe_reglamento_desactualizado(): void
    {
        $rondas = 3;
        $admin = $this->admin();
        $torneos = [];
        $a = [];
        $b = [];
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneoPanel(['reglamento' => false], 'borrador');
            $torneos[] = $torneo;
            $a[] = $this->pedidoPost("/admin/torneos/{$torneo->slug}/reglamento", ['reglamento_texto' => self::TEXTO_VALIDO, 'version_base' => '0'], "ronda{$i}", 0);
            $b[] = $this->pedidoPost("/admin/torneos/{$torneo->slug}/reglamento", ['reglamento_texto' => self::TEXTO_OTRO, 'version_base' => '0'], "ronda{$i}", 0);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas([$admin]), 'pedidos' => $a],
            ['cuentas' => $this->cuentas([$admin]), 'pedidos' => $b],
        ]);

        $this->assertSin503($resultados);
        $porRonda = $this->porEtiqueta($resultados);
        foreach ($torneos as $i => $torneo) {
            $this->assertSame([302, 409], $this->estados($porRonda["ronda{$i}"]), "Ronda {$i}: una crea y la otra se desactualiza");
            $this->assertContains('reglamento_desactualizado', $this->conEstado($porRonda["ronda{$i}"], 409)[0]['errores']);
            $versiones = $this->versionesDe($torneo);
            $this->assertCount(1, $versiones, "Ronda {$i}: una sola versión");
            $this->assertSame(1, (int) $versiones[0]->version);
            $this->assertSame(1, $this->cantidadDeVigentes($torneo), 'Nunca dos vigentes');
            $this->assertCount(2, $this->articulosDeVersion((int) $versiones[0]->id));
        }
    }

    // ---- 53 ----

    public function test_criterio_53_tres_publicaciones_a_la_vez_publican_una_vez_y_las_otras_dicen_que_ya_estaba_publicado(): void
    {
        $admin = $this->admin();
        $torneo = $this->torneoPanel(['reglamento' => true], 'borrador');
        $pedido = $this->pedidoPost("/admin/torneos/{$torneo->slug}/publicar", ['confirmar' => '1'], 'publicar', 0, ['Torneo publicado. Ya es visible en el sitio.', 'El torneo ya estaba publicado.']);

        $resultados = $this->disparar($admin, array_fill(0, 3, $pedido));

        $this->assertSame([302, 302, 302], $this->estados($resultados));
        $this->assertSame(1, $this->cuantosDicen($resultados, 'Torneo publicado. Ya es visible en el sitio.'));
        $this->assertSame(2, $this->cuantosDicen($resultados, 'El torneo ya estaba publicado.'));
        $f = $this->filaTorneo($torneo);
        $this->assertSame('activo', $f->estado);
        $this->assertNotNull($f->publicado_en);
    }

    // ---- 57 ----

    public function test_criterio_57_dos_cancelaciones_a_la_vez_con_distinto_motivo_cancelan_una_vez_y_el_motivo_guardado_es_el_del_que_gano(): void
    {
        $admin = $this->admin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $this->equipoDirecto($torneo, $this->usuario());
        $uno = $this->pedidoPost("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Primer motivo ficticio de prueba.', 'confirmar' => '1'], 'uno', 0, ['Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.', 'El torneo ya estaba cancelado.']);
        $dos = $this->pedidoPost("/admin/torneos/{$torneo->slug}/cancelar", ['motivo' => 'Segundo motivo ficticio de prueba.', 'confirmar' => '1'], 'dos', 0, ['Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.', 'El torneo ya estaba cancelado.']);

        $resultados = $this->disparar($admin, [$uno, $dos]);

        $this->assertSame([302, 302], $this->estados($resultados));
        $this->assertSame(1, $this->cuantosDicen($resultados, 'Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.'));
        $this->assertSame(1, $this->cuantosDicen($resultados, 'El torneo ya estaba cancelado.'));
        $gano = array_values(array_filter($resultados, fn ($r) => in_array('Torneo cancelado. Las inscripciones no se modificaron y no se aceptan movimientos nuevos.', $r['hallados'], true)))[0];
        $esperado = $gano['etiqueta'] === 'uno' ? 'Primer motivo ficticio de prueba.' : 'Segundo motivo ficticio de prueba.';
        $f = $this->filaTorneo($torneo);
        $this->assertSame('cancelado', $f->estado);
        $this->assertSame($esperado, $f->cancelado_motivo, 'Quedó el motivo del primero, no se pisó');
        $this->assertSame($admin->id, (int) $f->cancelado_por);
        $this->assertSame(1, $this->activas($torneo), 'La inscripción no se tocó');
    }

    // ---- 67 ----

    public function test_criterio_67_dos_descalificaciones_a_la_vez_descalifican_una_vez_y_la_otra_dice_que_ya_estaba_descalificado(): void
    {
        $admin = $this->admin();
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 4]);
        $id = $this->equipoDirecto($torneo, $this->usuario());
        $ruta = "/admin/torneos/{$torneo->slug}/inscripciones/{$id}/descalificar";
        $buscar = ['Equipo descalificado. Su lugar en el cupo quedó libre.', 'El equipo ya estaba descalificado.'];
        $uno = $this->pedidoPost($ruta, ['motivo' => 'Primer motivo ficticio de prueba.', 'confirmar' => '1'], 'uno', 0, $buscar);
        $dos = $this->pedidoPost($ruta, ['motivo' => 'Segundo motivo ficticio de prueba.', 'confirmar' => '1'], 'dos', 0, $buscar);

        $resultados = $this->disparar($admin, [$uno, $dos]);

        $this->assertSame([302, 302], $this->estados($resultados));
        $this->assertSame(1, $this->cuantosDicen($resultados, $buscar[0]));
        $this->assertSame(1, $this->cuantosDicen($resultados, $buscar[1]));
        $gano = array_values(array_filter($resultados, fn ($r) => in_array($buscar[0], $r['hallados'], true)))[0];
        $f = $this->inscripcion($id);
        $this->assertSame('descalificada', $f->estado);
        $this->assertSame($gano['etiqueta'] === 'uno' ? 'Primer motivo ficticio de prueba.' : 'Segundo motivo ficticio de prueba.', $f->descalificada_motivo);
        $this->assertTrue((bool) $f->descalificada_libera_cupo);
        $this->assertSame(1, DB::table('integrantes')->where('inscripcion_id', $id)->count(), 'Los integrantes se conservan');
    }

    // ---- 83 ----

    public function test_criterio_83_una_descalificacion_y_una_baja_del_mismo_equipo_a_la_vez_terminan_en_un_solo_estado_coherente_sin_interbloqueo(): void
    {
        $rondas = 5;
        $admin = $this->admin();
        $equipos = [];
        $torneos = [];
        $capitanes = [];
        $descalificaciones = [];
        $bajas = [];
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneoPanel(['titulares' => 2, 'cupo' => 8]);
            $equipo = $this->equipoCompleto($torneo, false);
            $torneos[] = $torneo;
            $equipos[] = $equipo;
            $capitanes[] = $equipo['capitan'];
            $descalificaciones[] = $this->pedidoPost("/admin/torneos/{$torneo->slug}/inscripciones/{$equipo['inscripcion']}/descalificar", ['motivo' => 'Usó una cuenta compartida durante la fase 1.', 'confirmar' => '1'], "descalificar{$i}", 0);
            $bajas[] = $this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1'], "baja{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas([$admin]), 'pedidos' => $descalificaciones],
            ['cuentas' => $this->cuentas($capitanes), 'pedidos' => $bajas],
        ]);

        $this->assertSin503($resultados);
        $porEtiqueta = $this->porEtiqueta($resultados);
        foreach ($equipos as $i => $equipo) {
            $fila = $this->inscripcion($equipo['inscripcion']);
            $integrantes = $this->integrantesDe($equipo['inscripcion']);
            $desc = $porEtiqueta["descalificar{$i}"][0];
            $baja = $porEtiqueta["baja{$i}"][0];
            if ($fila->estado === 'descalificada') {
                $this->assertCount(2, $integrantes, "Ronda {$i}: descalificada con sus integrantes");
                $this->assertNotNull($fila->descalificada_en);
                $this->assertSame(302, $desc['estado']);
                $this->assertSame(409, $baja['estado'], "Ronda {$i}: la baja llegó tarde");
                $this->assertContains('inscripcion_descalificada', $baja['errores']);
            } else {
                $this->assertSame('baja', $fila->estado, "Ronda {$i}: o descalificada o baja, nunca otra cosa");
                $this->assertSame([], $integrantes, "Ronda {$i}: de baja y sin integrantes");
                $this->assertNull($fila->descalificada_en);
                $this->assertSame(302, $baja['estado']);
                $this->assertSame(409, $desc['estado'], "Ronda {$i}: la descalificación llegó tarde");
                $this->assertContains('inscripcion_en_baja', $desc['errores']);
            }
        }
    }

    // ---- 87 ----

    public function test_criterio_87_tres_aperturas_a_la_vez_del_reglamento_vigente_dejan_una_sola_fila_y_ninguna_da_error(): void
    {
        $torneo = $this->torneoPanel(['titulares' => 1, 'cupo' => 8, 'reglamento' => false]);
        $this->versionNueva($torneo, 1);
        $capitan = $this->usuario();
        $this->equipoDirecto($torneo, $capitan);
        $v2 = $this->versionNueva($torneo, 2);
        $trabajos = [];
        for ($p = 0; $p < 3; $p++) {
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'sin_token' => true, 'pedidos' => [['metodo' => 'GET', 'ruta' => "/torneos/{$torneo->slug}/reglamento/2", 'etiqueta' => 'lectura', 'cuenta' => 0]]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([200, 200, 200], $this->estados($resultados));
        $filas = DB::table('reglamento_lecturas')->get();
        $this->assertCount(1, $filas);
        $this->assertSame($capitan->id, (int) $filas[0]->usuario_id);
        $this->assertSame($v2, (int) $filas[0]->reglamento_id);
    }

    // ---- 82 (una segunda conexión mantiene bloqueada la fila del torneo) ----

    public function test_criterio_82_con_el_torneo_bloqueado_mas_de_3_segundos_editar_y_cancelar_dan_503_ocupado_con_retry_after_5_y_sin_cambios(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel();
        $antes = $this->fotoDelPanel();

        $otra = $this->bloquearTorneo((int) $torneo->id);
        try {
            $edicion = $this->editar($torneo, ['descripcion' => 'Descripción mientras está bloqueado.']);
            $cancelacion = $this->cancelar($torneo);
        } finally {
            $otra->rollBack();
        }

        foreach ([$edicion, $cancelacion] as $respuesta) {
            $this->assertConflicto($respuesta, 'ocupado', 503);
            $this->assertSame('5', $respuesta->headers->get('Retry-After'));
            $this->assertStringContainsString('Hay mucha demanda en este momento. Probá de nuevo en unos segundos.', $this->textoVisible((string) $respuesta->getContent()));
        }
        $this->assertSame($antes, $this->fotoDelPanel(), 'Sin cambios');
        $this->assertSame(302, $this->editar($torneo, ['descripcion' => 'Descripción ya sin bloqueo.'])->getStatusCode(), 'Soltado el bloqueo, el pedido funciona');
    }

    public function test_criterio_82_con_el_torneo_bloqueado_guardar_el_reglamento_y_descalificar_tambien_dan_503_ocupado(): void
    {
        $this->entrarAdmin();
        $torneo = $this->torneoPanel(['titulares' => 1]);
        $id = $this->equipoDirecto($torneo, $this->usuario());
        $antes = $this->fotoDelPanel();

        $otra = $this->bloquearTorneo((int) $torneo->id);
        try {
            $reglamento = $this->guardarReglamento($torneo, self::TEXTO_OTRO, 1);
            $descalificacion = $this->descalificar($torneo, $id);
        } finally {
            $otra->rollBack();
        }

        foreach ([$reglamento, $descalificacion] as $respuesta) {
            $this->assertConflicto($respuesta, 'ocupado', 503);
            $this->assertSame('5', $respuesta->headers->get('Retry-After'));
        }
        $this->assertSame($antes, $this->fotoDelPanel());
    }
}
