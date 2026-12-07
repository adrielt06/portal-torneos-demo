<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Criterios de simultaneidad de amistades-e-inscripcion.md: 24 (30 pedidos), 27, 28, 48 a 52, 76, 92, 94, 101 y 108.
 *
 * Cada proceso hijo (hijo_amistades.php) tiene su propia conexión a PostgreSQL, ingresa con cuentas ficticias y
 * todos disparan a la vez. Cuando hay varias "rondas" (pares de cuentas), un proceso hace el pedido de un lado de cada
 * ronda y el otro proceso el del otro lado, en el mismo orden, para repetir la carrera varias veces con un solo arranque.
 * Dos pedidos seguidos no prueban la concurrencia: aquí nunca se usan.
 */
class ConcurrenciaAmistadesTest extends CasoDeAmistades
{
    protected bool $relojCongelado = false;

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
    private function estadosOrdenados(array $resultados): array
    {
        $estados = array_map(fn ($r) => (int) $r['estado'], $resultados);
        sort($estados);

        return $estados;
    }

    private function cantidadDeAceptadasDe(User $usuario): int
    {
        return DB::table('amistades')->where('estado', 'aceptada')->where(fn ($q) => $q->where('solicitante_id', $usuario->id)->orWhere('destinatario_id', $usuario->id))->count();
    }

    // ---- 24 ----

    public function test_criterio_24_con_30_pedidos_simultaneos_de_envio_de_la_misma_cuenta_pasan_exactamente_10(): void
    {
        $remitente = $this->persona('Remitente Ficticia');
        $destinos = $this->usuarios(30);
        $trabajos = [];
        for ($p = 0; $p < 6; $p++) {
            $pedidos = [];
            for ($i = 0; $i < 5; $i++) {
                $pedidos[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $destinos[$p * 5 + $i]->apodo], 'envio');
            }
            $trabajos[] = ['cuentas' => $this->cuentas([$remitente]), 'pedidos' => $pedidos];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertCount(30, $resultados);
        $this->assertSame([302 => 10, 429 => 20], $this->contarEstados($resultados), 'Exactamente 10 pasan');
        foreach ($this->conEstado($resultados, 429) as $r) {
            $this->assertGreaterThanOrEqual(1, (int) $r['reintento']);
            $this->assertLessThanOrEqual(3600, (int) $r['reintento']);
            $this->assertContains('limite_usuario', $r['errores']);
        }
        $this->assertSame(10, DB::table('amistades')->where('solicitante_id', $remitente->id)->count(), 'Los 429 no crean filas');
    }

    // ---- 27 ----

    public function test_criterio_27_envios_cruzados_a_la_vez_dejan_una_sola_fila_y_exactamente_una_respuesta_solicitud_recibida(): void
    {
        $lado1 = [];
        $lado2 = [];
        for ($i = 0; $i < 12; $i++) {
            $lado1[] = $this->usuario();
            $lado2[] = $this->usuario();
        }
        $pedidos1 = [];
        $pedidos2 = [];
        foreach ($lado1 as $i => $a) {
            $pedidos1[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $lado2[$i]->apodo], "par{$i}", $i);
            $pedidos2[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $a->apodo], "par{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($lado1), 'pedidos' => $pedidos1],
            ['cuentas' => $this->cuentas($lado2), 'pedidos' => $pedidos2],
        ]);

        $porPar = $this->porEtiqueta($resultados);
        foreach ($lado1 as $i => $a) {
            $this->assertSame(1, DB::table('amistades')->whereRaw('LEAST(solicitante_id, destinatario_id) = ? AND GREATEST(solicitante_id, destinatario_id) = ?', [min($a->id, $lado2[$i]->id), max($a->id, $lado2[$i]->id)])->count(), "Par {$i}: una sola fila");
            $this->assertSame([302, 409], $this->estadosOrdenados($porPar["par{$i}"]), "Par {$i}: un éxito y un 409");
            $perdedor = $this->conEstado($porPar["par{$i}"], 409);
            $this->assertContains('solicitud_recibida', $perdedor[0]['errores'], "Par {$i}: el 409 es solicitud_recibida");
        }
        $this->assertSame(12, $this->cantidadAmistades());
    }

    public function test_criterio_27_dos_pedidos_a_la_vez_de_a_hacia_b_dejan_una_fila_y_dos_exitos(): void
    {
        $a = $this->usuario();
        $b = $this->usuario();
        $trabajos = [];
        for ($p = 0; $p < 4; $p++) {
            $trabajos[] = ['cuentas' => $this->cuentas([$a]), 'pedidos' => [$this->pedidoPost('/amigos/solicitudes', ['apodo' => $b->apodo], 'envio', 0, [Mensajes::ENVIADA])]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302, 302, 302, 302], $this->estadosOrdenados($resultados));
        foreach ($resultados as $r) {
            $this->assertSame(['Solicitud enviada.'], $r['hallados']);
        }
        $this->assertSame(1, $this->cantidadAmistades());
    }

    // ---- 28 ----

    public function test_criterio_28_con_49_amigos_y_dos_aceptaciones_a_la_vez_termina_con_exactamente_50_y_un_409(): void
    {
        $rondas = 4;
        $cuentas = [];
        $aceptar1 = [];
        $aceptar2 = [];
        $duenios = [];
        for ($i = 0; $i < $rondas; $i++) {
            $x = $this->usuario();
            $this->hacerAmigos($x, 49);
            [$p, $q] = $this->usuarios(2);
            $duenios[] = $x;
            $cuentas[] = $x;
            $aceptar1[] = $this->pedidoPost("/amigos/solicitudes/{$this->amistad($p, $x, 'pendiente')}/aceptar", [], "ronda{$i}", $i);
            $aceptar2[] = $this->pedidoPost("/amigos/solicitudes/{$this->amistad($q, $x, 'pendiente')}/aceptar", [], "ronda{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $aceptar1],
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $aceptar2],
        ]);

        $porRonda = $this->porEtiqueta($resultados);
        foreach ($duenios as $i => $x) {
            $this->assertSame(50, $this->cantidadDeAceptadasDe($x), "Ronda {$i}: exactamente 50 amigos");
            $this->assertSame([302, 409], $this->estadosOrdenados($porRonda["ronda{$i}"]));
            $this->assertContains('tope_amigos', $this->conEstado($porRonda["ronda{$i}"], 409)[0]['errores']);
        }
    }

    public function test_criterio_28_con_19_pendientes_y_dos_envios_a_la_vez_termina_con_20_y_un_409(): void
    {
        $rondas = 4;
        $cuentas = [];
        $envios1 = [];
        $envios2 = [];
        $remitentes = [];
        for ($i = 0; $i < $rondas; $i++) {
            $x = $this->usuario();
            foreach ($this->usuarios(19) as $destino) {
                $this->amistad($x, $destino, 'pendiente');
            }
            [$p, $q] = $this->usuarios(2);
            $remitentes[] = $x;
            $cuentas[] = $x;
            $envios1[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $p->apodo], "ronda{$i}", $i);
            $envios2[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $q->apodo], "ronda{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $envios1],
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $envios2],
        ]);

        $porRonda = $this->porEtiqueta($resultados);
        foreach ($remitentes as $i => $x) {
            $this->assertSame(20, DB::table('amistades')->where('solicitante_id', $x->id)->where('estado', 'pendiente')->count(), "Ronda {$i}: exactamente 20 pendientes");
            $this->assertSame([302, 409], $this->estadosOrdenados($porRonda["ronda{$i}"]));
            $this->assertContains('tope_solicitudes', $this->conEstado($porRonda["ronda{$i}"], 409)[0]['errores']);
        }
    }

    // ---- 118 ----

    public function test_criterio_118_con_49_pendientes_recibidas_y_dos_envios_de_personas_distintas_a_la_vez_termina_con_exactamente_50_y_un_409(): void
    {
        $rondas = 4;
        $destinatarios = [];
        $cuentasC = [];
        $cuentasD = [];
        $envios1 = [];
        $envios2 = [];
        for ($i = 0; $i < $rondas; $i++) {
            $b = $this->usuario();
            foreach ($this->usuarios(49) as $remitente) {
                $this->amistad($remitente, $b, 'pendiente');
            }
            [$c, $d] = $this->usuarios(2);
            $destinatarios[] = $b;
            $cuentasC[] = $c;
            $cuentasD[] = $d;
            $envios1[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $b->apodo], "ronda{$i}", $i);
            $envios2[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $b->apodo], "ronda{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($cuentasC), 'pedidos' => $envios1],
            ['cuentas' => $this->cuentas($cuentasD), 'pedidos' => $envios2],
        ]);

        $porRonda = $this->porEtiqueta($resultados);
        foreach ($destinatarios as $i => $b) {
            $this->assertSame(50, DB::table('amistades')->where('destinatario_id', $b->id)->where('estado', 'pendiente')->count(), "Ronda {$i}: exactamente 50 pendientes recibidas");
            $this->assertSame([302, 409], $this->estadosOrdenados($porRonda["ronda{$i}"]), "Ronda {$i}: un éxito y un 409");
            $this->assertContains('tope_recibidas_otra_persona', $this->conEstado($porRonda["ronda{$i}"], 409)[0]['errores'], "Ronda {$i}: el 409 es tope_recibidas_otra_persona");
            $perdedor = $cuentasD[$i];
            $ganador = $cuentasC[$i];
            $quedaron = DB::table('amistades')->where('destinatario_id', $b->id)->whereIn('solicitante_id', [$ganador->id, $perdedor->id])->count();
            $this->assertSame(1, $quedaron, "Ronda {$i}: solo una de las dos solicitudes quedó creada");
        }
    }

    // ---- 76 ----

    public function test_criterio_76_varias_cuentas_que_abren_amigos_por_primera_vez_a_la_vez_obtienen_codigos_distintos(): void
    {
        $personas = $this->usuarios(6);
        $trabajos = [];
        foreach ($personas as $persona) {
            $trabajos[] = [
                'cuentas' => $this->cuentas([$persona]),
                'sin_token' => true,
                'pedidos' => [['metodo' => 'GET', 'ruta' => '/amigos', 'etiqueta' => 'primer_uso', 'cuenta' => 0]],
            ];
        }
        foreach ($personas as $persona) {
            $this->assertNull($this->codigoDe($persona), 'Antes del primer uso no hay código');
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([200, 200, 200, 200, 200, 200], $this->estadosOrdenados($resultados));
        $codigos = array_map(fn (User $u) => $this->codigoDe($u), $personas);
        foreach ($codigos as $codigo) {
            $this->assertNotNull($codigo);
            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $codigo);
        }
        $this->assertCount(6, array_unique($codigos), 'Códigos distintos');
    }

    // ---- 92 ----

    public function test_criterio_92_con_99_bloqueados_y_dos_bloqueos_a_la_vez_termina_con_exactamente_100_y_un_409(): void
    {
        $rondas = 3;
        $cuentas = [];
        $bloquear1 = [];
        $bloquear2 = [];
        $duenios = [];
        for ($i = 0; $i < $rondas; $i++) {
            $x = $this->usuario();
            foreach ($this->usuarios(99) as $bloqueado) {
                $this->bloqueo($x, $bloqueado);
            }
            [$p, $q] = $this->usuarios(2);
            $duenios[] = $x;
            $cuentas[] = $x;
            $bloquear1[] = $this->pedidoPost("/amigos/solicitudes/{$this->amistad($p, $x, 'pendiente')}/bloquear", [], "ronda{$i}", $i);
            $bloquear2[] = $this->pedidoPost("/amigos/solicitudes/{$this->amistad($q, $x, 'pendiente')}/bloquear", [], "ronda{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $bloquear1],
            ['cuentas' => $this->cuentas($cuentas), 'pedidos' => $bloquear2],
        ]);

        $porRonda = $this->porEtiqueta($resultados);
        foreach ($duenios as $i => $x) {
            $this->assertSame(100, DB::table('bloqueos')->where('bloqueador_id', $x->id)->count(), "Ronda {$i}: exactamente 100 bloqueados");
            $this->assertSame([302, 409], $this->estadosOrdenados($porRonda["ronda{$i}"]));
            $this->assertContains('tope_bloqueos', $this->conEstado($porRonda["ronda{$i}"], 409)[0]['errores']);
        }
    }

    // ---- 94 ----

    public function test_criterio_94_un_envio_y_un_bloqueo_a_la_vez_repetido_20_veces_nunca_deja_una_amistad_si_hay_bloqueo(): void
    {
        $remitentes = [];
        $bloqueadores = [];
        $envios = [];
        $bloqueos = [];
        for ($i = 0; $i < 20; $i++) {
            $a = $this->usuario();
            $b = $this->usuario();
            $remitentes[] = $a;
            $bloqueadores[] = $b;
            $solicitud = $this->amistad($a, $b, 'pendiente');
            $envios[] = $this->pedidoPost('/amigos/solicitudes', ['apodo' => $b->apodo], "envio{$i}", $i);
            $bloqueos[] = $this->pedidoPost("/amigos/solicitudes/{$solicitud}/bloquear", [], "bloqueo{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($remitentes), 'pedidos' => $envios],
            ['cuentas' => $this->cuentas($bloqueadores), 'pedidos' => $bloqueos],
        ]);

        $porEtiqueta = $this->porEtiqueta($resultados);
        foreach ($remitentes as $i => $a) {
            $b = $bloqueadores[$i];
            $this->assertNull($this->filaAmistad($a, $b), "Par {$i}: con el bloqueo no queda ninguna amistad");
            $this->assertSame(1, DB::table('bloqueos')->where('bloqueador_id', $b->id)->where('bloqueado_id', $a->id)->count(), "Par {$i}: el bloqueo existe");
            $this->assertSame(302, $porEtiqueta["bloqueo{$i}"][0]['estado'], "Par {$i}: el bloqueo responde bien");
            $this->assertSame(302, $porEtiqueta["envio{$i}"][0]['estado'], "Par {$i}: el envío da el mismo éxito antes o después del bloqueo");
        }
    }

    public function test_criterio_94_dos_bloqueos_mutuos_a_la_vez_dejan_ninguna_amistad_al_menos_un_bloqueo_y_cada_respuesta_es_302_con_su_fila_o_404_sin_fila(): void
    {
        $lado1 = [];
        $lado2 = [];
        $pedidos1 = [];
        $pedidos2 = [];
        for ($i = 0; $i < 6; $i++) {
            $a = $this->usuario();
            $b = $this->usuario();
            $lado1[] = $a;
            $lado2[] = $b;
            $amistad = $this->amistad($a, $b);
            $pedidos1[] = $this->pedidoPost("/amigos/{$amistad}/bloquear", [], "par{$i}", $i);
            $pedidos2[] = $this->pedidoPost("/amigos/{$amistad}/bloquear", [], "par{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($lado1), 'pedidos' => $pedidos1],
            ['cuentas' => $this->cuentas($lado2), 'pedidos' => $pedidos2],
        ]);

        $porPar = $this->porEtiqueta($resultados);
        foreach ($lado1 as $i => $a) {
            $b = $lado2[$i];
            $this->assertNull($this->filaAmistad($a, $b), "Par {$i}: ninguna amistad");
            $deAaB = DB::table('bloqueos')->where('bloqueador_id', $a->id)->where('bloqueado_id', $b->id)->count();
            $deBaA = DB::table('bloqueos')->where('bloqueador_id', $b->id)->where('bloqueado_id', $a->id)->count();
            $this->assertLessThanOrEqual(1, $deAaB, "Par {$i}: a lo sumo un bloqueo A hacia B");
            $this->assertLessThanOrEqual(1, $deBaA, "Par {$i}: a lo sumo un bloqueo B hacia A");
            $this->assertGreaterThanOrEqual(1, $deAaB + $deBaA, "Par {$i}: al menos una fila de bloqueos");
            // El proceso 0 pide como A y el proceso 1 como B: cada respuesta es 302 con su fila o 404 sin fila.
            $this->assertCount(2, $porPar["par{$i}"]);
            foreach ($porPar["par{$i}"] as $r) {
                $propia = $r['proceso'] === 0 ? $deAaB : $deBaA;
                if ($r['estado'] === 302) {
                    $this->assertSame(1, $propia, "Par {$i}: un 302 deja su fila de bloqueo");
                } else {
                    $this->assertSame(404, $r['estado'], "Par {$i}: la otra respuesta es 404, nunca un error de servidor");
                    $this->assertSame(0, $propia, "Par {$i}: un 404 no deja fila");
                }
            }
        }
    }

    // ---- 48 ----

    public function test_criterio_48_cuatro_envios_a_la_vez_con_la_misma_clave_dejan_una_inscripcion_y_todas_las_respuestas_son_exitos(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 1]);
        [$capitan, $amigos] = $this->capitanConAmigos(1);
        $datos = $this->datosInscripcion($torneo, $amigos);
        $trabajos = [];
        for ($p = 0; $p < 4; $p++) {
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'pedidos' => [$this->pedidoPost($this->rutaInscripcion($torneo), $datos, 'doble', 0, [Mensajes::INSCRIPCION_OK, Mensajes::INSCRIPCION_REPETIDA])]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302, 302, 302, 302], $this->estadosOrdenados($resultados), 'Ninguna responde cupo_completo al capitán que ya ocupó el lugar');
        $confirmadas = array_filter($resultados, fn ($r) => in_array(Mensajes::INSCRIPCION_OK, $r['hallados'], true));
        $repetidas = array_filter($resultados, fn ($r) => in_array(Mensajes::INSCRIPCION_REPETIDA, $r['hallados'], true));
        $this->assertCount(1, $confirmadas, 'Una sola confirma');
        $this->assertCount(3, $repetidas, 'Las demás dicen que ya estaba registrada');
        $this->assertSame(1, DB::table('inscripciones')->count());
        $this->assertSame(2, DB::table('integrantes')->count(), 'Un solo juego de integrantes');
    }

    // ---- 49 ----

    public function test_criterio_49_con_cupo_1_y_8_capitanes_a_la_vez_queda_exactamente_una_activa_y_los_otros_7_reciben_cupo_completo(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1]);
        $trabajos = [];
        foreach ($this->usuarios(8) as $capitan) {
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'pedidos' => [$this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo), 'ultimo')]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302 => 1, 409 => 7], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('cupo_completo', $r['errores']);
        }
        $this->assertSame(1, $this->activas($torneo));
        $this->assertSame(1, DB::table('integrantes')->count());
    }

    public function test_criterio_49_con_cupo_n_y_3n_capitanes_a_la_vez_quedan_exactamente_n_activas(): void
    {
        $torneo = $this->torneo(['titulares' => 1, 'cupo' => 2]);
        $trabajos = [];
        foreach ($this->usuarios(6) as $capitan) {
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'pedidos' => [$this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo), 'cupo')]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302 => 2, 409 => 4], $this->contarEstados($resultados));
        $this->assertSame(2, $this->activas($torneo));
        $this->assertSame(2, DB::table('integrantes')->count());
    }

    // ---- 50 y 51 ----

    public function test_criterio_50_cuatro_capitanes_eligen_a_la_vez_al_mismo_amigo_y_solo_uno_lo_logra_sin_filas_parciales(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $compartido = $this->persona('Amigo Compartido');
        $trabajos = [];
        foreach ($this->usuarios(4) as $capitan) {
            $this->amistad($capitan, $compartido);
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'pedidos' => [$this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, [$compartido]), 'mismo_amigo')]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302 => 1, 409 => 3], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('integrante_ocupado', $r['errores']);
        }
        $this->assertSame(1, DB::table('inscripciones')->count(), 'Sin inscripciones parciales');
        $this->assertSame(2, DB::table('integrantes')->count(), 'Sin integrantes parciales');
        $this->assertSame(1, DB::table('integrantes')->where('cuenta_id', $compartido->id)->count());
    }

    public function test_criterio_51_cuatro_capitanes_envian_el_mismo_nombre_a_la_vez_y_solo_una_inscripcion_queda_activa(): void
    {
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $nombres = ['Rayo Veloz', 'RAYO VELOZ', 'rayo   veloz', 'Rayo Veloz'];
        $trabajos = [];
        foreach ($nombres as $nombre) {
            [$capitan, $amigos] = $this->capitanConAmigos(1);
            $trabajos[] = ['cuentas' => $this->cuentas([$capitan]), 'pedidos' => [$this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo, $amigos, ['nombre_equipo' => $nombre]), 'mismo_nombre')]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302 => 1, 409 => 3], $this->contarEstados($resultados));
        foreach ($this->conEstado($resultados, 409) as $r) {
            $this->assertContains('nombre_repetido', $r['errores']);
        }
        $this->assertSame(1, $this->activas($torneo));
        $this->assertSame(2, DB::table('integrantes')->count());
    }

    public function test_criterio_51_una_baja_y_una_alta_a_la_vez_con_cupo_1_lleno_terminan_siempre_en_un_estado_coherente(): void
    {
        $rondas = 6;
        $torneos = [];
        $viejos = [];
        $nuevos = [];
        $bajas = [];
        $altas = [];
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneo(['titulares' => 1, 'cupo' => 1]);
            $viejo = $this->usuario();
            $nuevo = $this->usuario();
            $inscripcion = $this->equipoDirecto($torneo, $viejo);
            $torneos[] = $torneo;
            $viejos[] = $viejo;
            $nuevos[] = $nuevo;
            $bajas[] = $this->pedidoPost("/inscripciones/{$inscripcion}/baja", ['confirmar' => '1'], "baja{$i}", $i);
            $altas[] = $this->pedidoPost($this->rutaInscripcion($torneo), $this->datosInscripcion($torneo), "alta{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($viejos), 'pedidos' => $bajas],
            ['cuentas' => $this->cuentas($nuevos), 'pedidos' => $altas],
        ]);

        $porEtiqueta = $this->porEtiqueta($resultados);
        foreach ($torneos as $i => $torneo) {
            $this->assertSame(302, $porEtiqueta["baja{$i}"][0]['estado'], "Ronda {$i}: la baja siempre se acepta");
            $activas = $this->activas($torneo);
            $this->assertLessThanOrEqual(1, $activas, "Ronda {$i}: nunca más de 1 activa");
            $alta = $porEtiqueta["alta{$i}"][0];
            $delNuevo = DB::table('inscripciones')->where('torneo_id', $torneo->id)->where('capitan_id', $nuevos[$i]->id)->where('estado', 'activa')->count();
            if ($alta['estado'] === 302) {
                $this->assertSame([1, 1], [$activas, $delNuevo], "Ronda {$i}: la alta que se ejecutó después de la baja queda activa");
            } else {
                $this->assertSame(409, $alta['estado']);
                $this->assertContains('cupo_completo', $alta['errores']);
                $this->assertSame([0, 0], [$activas, $delNuevo], "Ronda {$i}: la alta que se ejecutó antes quedó rechazada y la baja libera el lugar");
            }
        }
    }

    // ---- 101 y 108 ----

    public function test_criterio_101_el_suplente_sale_dos_veces_a_la_vez_y_una_sola_salida_se_aplica(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        $equipo = $this->equipoCompleto($torneo, true);
        $trabajos = [];
        for ($p = 0; $p < 2; $p++) {
            $trabajos[] = ['cuentas' => $this->cuentas([$equipo['suplente']]), 'pedidos' => [$this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1'], 'doble_salida')]];
        }

        $resultados = $this->lanzar($trabajos);

        $this->assertSame([302, 404], $this->estadosOrdenados($resultados), 'Una sola salida; la otra responde 404');
        $this->assertSame(
            [$equipo['capitan']->id => 'capitan', $equipo['titulares'][0]->id => 'titular', $equipo['titulares'][1]->id => 'titular'],
            $this->rolesDe($equipo['inscripcion'])
        );
    }

    public function test_criterio_101_y_108_dos_titulares_salen_a_la_vez_con_un_solo_suplente_el_primero_sale_el_suplente_asciende_y_el_segundo_da_de_baja_el_equipo(): void
    {
        $rondas = 4;
        $equipos = [];
        $salidas1 = [];
        $salidas2 = [];
        $cuentas1 = [];
        $cuentas2 = [];
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
            $equipo = $this->equipoCompleto($torneo, true);
            $equipos[] = $equipo;
            $cuentas1[] = $equipo['titulares'][0];
            $cuentas2[] = $equipo['titulares'][1];
            $salidas1[] = $this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1'], "ronda{$i}", $i);
            $salidas2[] = $this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1'], "ronda{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($cuentas1), 'pedidos' => $salidas1],
            ['cuentas' => $this->cuentas($cuentas2), 'pedidos' => $salidas2],
        ]);

        $porRonda = $this->porEtiqueta($resultados);
        foreach ($equipos as $i => $equipo) {
            $this->assertSame([302, 302], $this->estadosOrdenados($porRonda["ronda{$i}"]), "Ronda {$i}: ambas salidas se aplican en serie, sin 409 ni 500");
            $fila = $this->inscripcion($equipo['inscripcion']);
            $this->assertSame('baja', $fila->estado, "Ronda {$i}: el segundo titular salió sin suplente y el equipo quedó de baja");
            $this->assertNotNull($fila->baja_en);
            $this->assertSame([], $this->integrantesDe($equipo['inscripcion']), "Ronda {$i}: sin filas de integrantes, nunca un equipo activo con menos de 3 titulares");
            $this->assertSame(0, \Illuminate\Support\Facades\DB::table('inscripciones')->where('torneo_id', $fila->torneo_id)->where('estado', 'activa')->count(), "Ronda {$i}: el cupo se liberó");
        }
    }

    public function test_criterio_101_la_salida_del_suplente_contra_la_baja_del_capitan_a_la_vez_deja_un_estado_coherente(): void
    {
        $rondas = 4;
        $equipos = [];
        $salidas = [];
        $bajas = [];
        $suplentes = [];
        $capitanes = [];
        for ($i = 0; $i < $rondas; $i++) {
            $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
            $equipo = $this->equipoCompleto($torneo, true);
            $equipos[] = $equipo;
            $suplentes[] = $equipo['suplente'];
            $capitanes[] = $equipo['capitan'];
            $salidas[] = $this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1'], "salida{$i}", $i);
            $bajas[] = $this->pedidoPost("/inscripciones/{$equipo['inscripcion']}/baja", ['confirmar' => '1'], "baja{$i}", $i);
        }

        $resultados = $this->lanzar([
            ['cuentas' => $this->cuentas($suplentes), 'pedidos' => $salidas],
            ['cuentas' => $this->cuentas($capitanes), 'pedidos' => $bajas],
        ]);

        $porEtiqueta = $this->porEtiqueta($resultados);
        foreach ($equipos as $i => $equipo) {
            $this->assertSame(302, $porEtiqueta["baja{$i}"][0]['estado'], "Ronda {$i}: la baja del capitán siempre se aplica");
            $this->assertContains($porEtiqueta["salida{$i}"][0]['estado'], [302, 404], "Ronda {$i}: la salida se aplicó o ya no participaba");
            $this->assertSame('baja', $this->inscripcion($equipo['inscripcion'])->estado);
            $this->assertSame([], $this->integrantesDe($equipo['inscripcion']), "Ronda {$i}: ningún equipo activo con menos titulares");
        }
    }
}
