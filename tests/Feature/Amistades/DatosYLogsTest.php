<?php

namespace Tests\Feature\Amistades;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BaseDePruebas;

/**
 * Criterios 60, 61, 62, 104, 105 y 106 de amistades-e-inscripcion.md: carga de los torneos de ejemplo,
 * restricciones de PostgreSQL y logs (sección 12.2).
 */
class DatosYLogsTest extends CasoDeAmistades
{
    // ---- 60 y 106: migraciones de datos ----

    /**
     * Migraciones de datos de los torneos de ejemplo: la carga original y las que mencionan el torneo 2 contra 2.
     * Se buscan por nombre y contenido de archivo, sin depender de cómo se llamen.
     *
     * @return list<object>
     */
    private function migracionesDeEjemplo(): array
    {
        $archivos = [];
        foreach (['*_cargar_torneos_de_ejemplo.php', '*_completar_valores_de_torneos_de_ejemplo.php', '*_cargar_torneo_duelo_dupla_2v2.php'] as $patron) {
            $encontrados = glob(base_path('database/migrations/'.$patron)) ?: [];
            $this->assertNotEmpty($encontrados, "No existe la migración de datos {$patron}.");
            sort($encontrados);
            $archivos[] = $encontrados[0];
        }

        return array_map(fn (string $archivo) => require $archivo, $archivos);
    }

    /** Migración 2026_12_14_000100: pasa los cierres de ejemplo de 00:00 UTC a 00:00 de Argentina (03:00Z). */
    private function migracionDeHoraArgentina(): object
    {
        $encontrados = glob(base_path('database/migrations/2026_12_14_000100_*.php')) ?: [];
        $this->assertNotEmpty($encontrados, 'No existe la migración 2026_12_14_000100_*.php.');
        sort($encontrados);

        return require $encontrados[0];
    }

    /** Las migraciones de ejemplo y, al final, la del cambio a hora de Argentina (estado final del sitio). */
    private function cargarEjemplos(): void
    {
        foreach ($this->migracionesDeEjemplo() as $migracion) {
            $migracion->up();
        }
        $this->migracionDeHoraArgentina()->up();
    }

    /** Cierres de ejemplo tal como estaban antes del cambio: 00:00 UTC. */
    private const CIERRES_ANTERIORES = [
        'copa-shooter-tactico-5v5' => '2027-02-28 00:00:00',
        'liga-futbol-virtual-1v1' => '2027-04-11 00:00:00',
        'torneo-cartas-digital' => '2027-05-09 00:00:00',
        'duelo-dupla-2v2' => '2027-06-05 00:00:00',
    ];

    private function cierreDe(string $slug): string
    {
        return Carbon::parse(DB::table('torneos')->where('slug', $slug)->value('cierre_inscripcion'))->utc()->format('Y-m-d H:i:s');
    }

    private function dejarCierresComoAntes(): void
    {
        foreach (self::CIERRES_ANTERIORES as $slug => $cierre) {
            DB::table('torneos')->where('slug', $slug)->update(['cierre_inscripcion' => Carbon::parse($cierre, 'UTC')]);
        }
    }

    private function volcadoDeTorneos(): string
    {
        return BaseDePruebas::volcar($this->app, ['torneos', 'reglamentos', 'articulos']);
    }

    /**
     * @return array<string, array{0: int, 1: bool, 2: ?int, 3: string}>
     */
    private function valoresEsperados(): array
    {
        return [
            // Cierres a las 00:00 de Argentina = 03:00Z.
            'copa-shooter-tactico-5v5' => [5, true, 8, '2027-02-28 03:00:00'],
            'liga-futbol-virtual-1v1' => [1, false, 16, '2027-04-11 03:00:00'],
            'torneo-cartas-digital' => [1, false, null, '2027-05-09 03:00:00'],
            'duelo-dupla-2v2' => [2, false, 1, '2027-06-05 03:00:00'],
        ];
    }

    public function test_criterio_60_los_torneos_de_ejemplo_quedan_con_los_valores_de_la_seccion_11_y_correr_la_carga_otra_vez_no_cambia_nada(): void
    {
        $this->cargarEjemplos();

        foreach ($this->valoresEsperados() as $slug => [$titulares, $suplente, $cupo, $cierre]) {
            $fila = DB::table('torneos')->where('slug', $slug)->first();
            $this->assertNotNull($fila, "Falta el torneo {$slug}");
            $this->assertSame($titulares, (int) $fila->titulares_por_equipo, "{$slug}: titulares_por_equipo");
            $this->assertSame($suplente, (bool) $fila->permite_suplente, "{$slug}: permite_suplente");
            $this->assertSame($cupo, $fila->cupo_equipos === null ? null : (int) $fila->cupo_equipos, "{$slug}: cupo_equipos");
            $this->assertSame($cierre, Carbon::parse($fila->cierre_inscripcion)->utc()->format('Y-m-d H:i:s'), "{$slug}: cierre_inscripcion (UTC)");
        }

        $antes = $this->volcadoDeTorneos();
        $this->cargarEjemplos();
        $this->cargarEjemplos();
        $this->assertSame($antes, $this->volcadoDeTorneos(), 'Correr la carga dos veces más no cambia nada');
        $this->assertSame(4, DB::table('torneos')->count());
    }

    public function test_hora_de_argentina_la_migracion_2026_12_14_pasa_los_cuatro_cierres_de_00_00_utc_a_03_00_utc_del_mismo_dia(): void
    {
        $this->cargarEjemplos();
        $this->dejarCierresComoAntes();
        $this->assertSame('2027-02-28 00:00:00', $this->cierreDe('copa-shooter-tactico-5v5'), 'Control: el estado de partida es 00:00Z');

        $this->migracionDeHoraArgentina()->up();

        foreach (self::CIERRES_ANTERIORES as $slug => $anterior) {
            $this->assertSame(substr($anterior, 0, 10).' 03:00:00', $this->cierreDe($slug), "{$slug}: mismo día, 03:00Z");
        }
        $this->assertSame(4, DB::table('torneos')->count());
    }

    public function test_hora_de_argentina_la_migracion_no_toca_un_cierre_que_cambio_el_administrador(): void
    {
        $this->cargarEjemplos();
        $this->dejarCierresComoAntes();
        $cambiadoA = Carbon::parse('2027-09-09 12:00:00', 'UTC');
        $tambien = Carbon::parse('2027-04-11 00:00:01', 'UTC');
        DB::table('torneos')->where('slug', 'liga-futbol-virtual-1v1')->update(['cierre_inscripcion' => $cambiadoA]);
        DB::table('torneos')->where('slug', 'duelo-dupla-2v2')->update(['cierre_inscripcion' => $tambien]);

        $this->migracionDeHoraArgentina()->up();

        $this->assertSame('2027-09-09 12:00:00', $this->cierreDe('liga-futbol-virtual-1v1'), 'Cierre cambiado: no se toca');
        $this->assertSame('2027-04-11 00:00:01', $this->cierreDe('duelo-dupla-2v2'), 'Un segundo después de 00:00Z ya no es el valor original: no se toca');
        $this->assertSame('2027-02-28 03:00:00', $this->cierreDe('copa-shooter-tactico-5v5'), 'Los no cambiados sí pasan a 03:00Z');
        $this->assertSame('2027-05-09 03:00:00', $this->cierreDe('torneo-cartas-digital'));
    }

    public function test_hora_de_argentina_correr_la_migracion_dos_veces_no_vuelve_a_mover_los_cierres(): void
    {
        $this->cargarEjemplos();
        $this->dejarCierresComoAntes();
        $this->migracionDeHoraArgentina()->up();
        $despuesDeLaPrimera = $this->volcadoDeTorneos();

        $this->migracionDeHoraArgentina()->up();
        $this->migracionDeHoraArgentina()->up();

        $this->assertSame($despuesDeLaPrimera, $this->volcadoDeTorneos(), 'Correrla de nuevo no cambia nada');
        $this->assertSame('2027-02-28 03:00:00', $this->cierreDe('copa-shooter-tactico-5v5'), 'No pasa a 06:00Z');
        $this->assertSame(4, DB::table('torneos')->count());
    }

    public function test_criterio_60_la_carga_de_valores_no_toca_reglamentos_ni_articulos_de_los_tres_torneos_originales(): void
    {
        $original = glob(base_path('database/migrations/*_cargar_torneos_de_ejemplo.php')) ?: [];
        $this->assertNotEmpty($original);
        (require $original[0])->up();
        $slugs = ['copa-shooter-tactico-5v5', 'liga-futbol-virtual-1v1', 'torneo-cartas-digital'];
        $ids = DB::table('torneos')->whereIn('slug', $slugs)->pluck('id')->all();
        $reglamentosAntes = DB::table('reglamentos')->whereIn('torneo_id', $ids)->orderBy('id')->get()->all();
        $articulosAntes = DB::table('articulos')->whereIn('reglamento_id', array_map(fn ($r) => $r->id, $reglamentosAntes))->orderBy('id')->get()->all();
        $this->assertNotEmpty($articulosAntes);

        $this->cargarEjemplos();

        $this->assertEquals($reglamentosAntes, DB::table('reglamentos')->whereIn('torneo_id', $ids)->orderBy('id')->get()->all(), 'Los reglamentos originales no cambian');
        $this->assertEquals($articulosAntes, DB::table('articulos')->whereIn('reglamento_id', array_map(fn ($r) => $r->id, $reglamentosAntes))->orderBy('id')->get()->all(), 'Los artículos originales no cambian');
    }

    public function test_criterio_60_solo_completa_donde_la_columna_esta_en_su_valor_por_defecto(): void
    {
        $this->cargarEjemplos();
        DB::table('torneos')->where('slug', 'torneo-cartas-digital')->update(['cupo_equipos' => 32]);
        DB::table('torneos')->where('slug', 'liga-futbol-virtual-1v1')->update(['cierre_inscripcion' => Carbon::parse('2027-09-09 00:00:00', 'UTC')]);

        $this->cargarEjemplos();

        $this->assertSame(32, (int) DB::table('torneos')->where('slug', 'torneo-cartas-digital')->value('cupo_equipos'), 'Un valor ya cargado no se pisa');
        $this->assertSame('2027-09-09 00:00:00', Carbon::parse(DB::table('torneos')->where('slug', 'liga-futbol-virtual-1v1')->value('cierre_inscripcion'))->utc()->format('Y-m-d H:i:s'));
    }

    public function test_criterio_106_el_torneo_2_contra_2_tiene_un_reglamento_vigente_de_8_a_10_articulos(): void
    {
        $this->cargarEjemplos();

        $torneo = DB::table('torneos')->where('slug', 'duelo-dupla-2v2')->first();
        $this->assertNotNull($torneo);
        $vigentes = DB::table('reglamentos')->where('torneo_id', $torneo->id)->where('vigente', true)->get();
        $this->assertCount(1, $vigentes, 'Un solo reglamento vigente');
        $articulos = DB::table('articulos')->where('reglamento_id', $vigentes[0]->id)->count();
        $this->assertGreaterThanOrEqual(8, $articulos);
        $this->assertLessThanOrEqual(10, $articulos);
    }

    // ---- 61: restricciones de la base ----

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function filaInscripcion(int $torneo, int $capitan, int $reglamento, array $cambios = []): array
    {
        return $cambios + [
            'torneo_id' => $torneo, 'capitan_id' => $capitan, 'nombre_equipo' => null, 'nombre_clave' => null, 'estado' => 'activa',
            'reglamento_id' => $reglamento, 'reglamento_aceptado_en' => Carbon::now('UTC'), 'clave_envio' => $this->uuidV4(),
            'creada_en' => Carbon::now('UTC'), 'baja_en' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function filaIntegrante(int $inscripcion, int $torneo, int $cuenta, string $rol, array $cambios = []): array
    {
        return $cambios + ['inscripcion_id' => $inscripcion, 'torneo_id' => $torneo, 'cuenta_id' => $cuenta, 'rol' => $rol, 'creado_en' => Carbon::now('UTC')];
    }

    public function test_criterio_61_las_restricciones_de_amistades_rechazan_lo_invalido(): void
    {
        [$a, $b] = $this->usuarios(2);
        $ahora = Carbon::now('UTC');
        $fila = fn (int $de, int $para, string $estado, $respondida) => ['solicitante_id' => $de, 'destinatario_id' => $para, 'estado' => $estado, 'creada_en' => $ahora, 'respondida_en' => $respondida];

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($a->id, $a->id, 'pendiente', null)), 'amistad de una cuenta consigo misma');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($a->id, $b->id, 'cancelada', $ahora)), 'estado inválido');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($a->id, $b->id, 'pendiente', $ahora)), 'pendiente con respondida_en');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($a->id, $b->id, 'aceptada', null)), 'aceptada sin respondida_en');
        $this->assertSame(0, $this->cantidadAmistades());

        DB::table('amistades')->insert($fila($a->id, $b->id, 'pendiente', null));
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($a->id, $b->id, 'pendiente', null)), 'mismo par, mismo sentido');
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('amistades')->insert($fila($b->id, $a->id, 'pendiente', null)), 'mismo par, sentido contrario');
        $this->assertSame(1, $this->cantidadAmistades());
    }

    public function test_criterio_61_las_restricciones_de_inscripciones_rechazan_lo_invalido_y_permiten_reutilizar_un_nombre_dado_de_baja(): void
    {
        $torneo = $this->torneo(['titulares' => 2]);
        $otroTorneo = $this->torneo(['titulares' => 2]);
        $reglamento = (int) $this->reglamentoVigenteDe($torneo);
        $reglamentoAjeno = (int) $this->reglamentoVigenteDe($otroTorneo);
        [$u1, $u2, $u3] = $this->usuarios(3);
        $ahora = Carbon::now('UTC');
        $insertar = fn (array $fila) => fn () => DB::table('inscripciones')->insert($fila);

        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u1->id, $reglamento, ['estado' => 'baja', 'baja_en' => null])), 'baja sin baja_en');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u1->id, $reglamento, ['estado' => 'activa', 'baja_en' => $ahora])), 'activa con baja_en');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u1->id, $reglamento, ['estado' => 'pausada'])), 'estado inválido');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u1->id, $reglamento, ['nombre_equipo' => null, 'nombre_clave' => 'rayo'])), 'nombre_clave sin nombre_equipo');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u1->id, $reglamentoAjeno)), 'reglamento de otro torneo');
        $this->assertSame(0, DB::table('inscripciones')->count());

        DB::table('inscripciones')->insert($this->filaInscripcion($torneo->id, $u1->id, $reglamento, ['nombre_equipo' => 'Rayo', 'nombre_clave' => 'rayo']));
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($torneo->id, $u2->id, $reglamento, ['nombre_equipo' => 'RAYO', 'nombre_clave' => 'rayo'])), 'nombre_clave repetido entre activas del mismo torneo');
        DB::table('inscripciones')->insert($this->filaInscripcion($torneo->id, $u2->id, $reglamento, ['nombre_equipo' => 'Rayo', 'nombre_clave' => 'rayo', 'estado' => 'baja', 'baja_en' => $ahora]));
        DB::table('inscripciones')->insert($this->filaInscripcion($otroTorneo->id, $u3->id, $reglamentoAjeno, ['nombre_equipo' => 'Rayo', 'nombre_clave' => 'rayo']));
        $this->assertSame(3, DB::table('inscripciones')->count(), 'Permitido si una está dada de baja o es de otro torneo');

        $clave = $this->uuidV4();
        DB::table('inscripciones')->insert($this->filaInscripcion($torneo->id, $u3->id, $reglamento, ['clave_envio' => $clave]));
        $this->afirmarQueLaBaseRechaza($insertar($this->filaInscripcion($otroTorneo->id, $u3->id, $reglamentoAjeno, ['clave_envio' => $clave, 'nombre_equipo' => 'Otro', 'nombre_clave' => 'otro'])), 'la misma clave_envio del mismo capitán');
    }

    public function test_criterio_61_las_restricciones_de_integrantes_rechazan_lo_invalido(): void
    {
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true]);
        $otroTorneo = $this->torneo(['titulares' => 3, 'suplente' => true]);
        [$c1, $c2, $x, $y] = $this->usuarios(4);
        $primera = $this->equipoDirecto($torneo, $c1);
        $segunda = $this->equipoDirecto($torneo, $c2);
        $enOtroTorneo = $this->equipoDirecto($otroTorneo, $this->usuario());
        $insertar = fn (array $fila) => fn () => DB::table('integrantes')->insert($fila);

        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($primera, $torneo->id, $c2->id, 'titular')), 'una cuenta que ya está en otra inscripción del mismo torneo');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($primera, $torneo->id, $x->id, 'capitan')), 'dos capitanes en una inscripción');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($primera, $torneo->id, $x->id, 'jefe')), 'rol inválido');
        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($primera, $otroTorneo->id, $x->id, 'titular')), 'integrante con un torneo que no es el de la inscripción');
        DB::table('integrantes')->insert($this->filaIntegrante($primera, $torneo->id, $x->id, 'suplente'));
        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($primera, $torneo->id, $y->id, 'suplente')), 'dos suplentes en una inscripción');
        DB::table('integrantes')->insert($this->filaIntegrante($segunda, $torneo->id, $y->id, 'titular'));
        $this->afirmarQueLaBaseRechaza($insertar($this->filaIntegrante($segunda, $torneo->id, $y->id, 'titular')), 'la misma cuenta dos veces en el mismo torneo');
        DB::table('integrantes')->insert($this->filaIntegrante($enOtroTorneo, $otroTorneo->id, $y->id, 'titular'));
        $this->assertSame(1, (int) DB::table('integrantes')->where('inscripcion_id', $enOtroTorneo)->where('cuenta_id', $y->id)->count(), 'La misma cuenta en otro torneo sí se acepta');
    }

    public function test_criterio_61_el_codigo_de_amigo_con_formato_invalido_o_repetido_se_rechaza_y_los_nulos_no_chocan(): void
    {
        [$a, $b, $c, $d] = $this->usuarios(4);

        foreach (['ABCDEFG1', 'abcdefgh', 'ABCDEFG', 'ABCDEFGHJ', 'ABCDEFGO', 'ABCDEF0H', 'ABCDEFGI'] as $invalido) {
            $this->afirmarQueLaBaseRechaza(fn () => $this->ponerCodigo($a, $invalido), "código «{$invalido}»");
        }
        $this->ponerCodigo($a, 'K7M2XQ9R');
        $this->afirmarQueLaBaseRechaza(fn () => $this->ponerCodigo($b, 'K7M2XQ9R'), 'código repetido');
        $this->assertNull($this->codigoDe($c));
        $this->assertNull($this->codigoDe($d), 'Dos cuentas sin código no chocan');
        $this->assertSame('K7M2XQ9R', $this->codigoDe($a));
    }

    // ---- 105: bloqueos ----

    public function test_criterio_105_las_restricciones_de_bloqueos_rechazan_lo_invalido_y_aceptan_el_sentido_contrario(): void
    {
        [$a, $b] = $this->usuarios(2);
        $fila = fn (int $quien, int $a_quien) => ['bloqueador_id' => $quien, 'bloqueado_id' => $a_quien, 'creado_en' => Carbon::now('UTC')];

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('bloqueos')->insert($fila($a->id, $a->id)), 'una cuenta bloqueándose a sí misma');
        DB::table('bloqueos')->insert($fila($a->id, $b->id));
        $this->afirmarQueLaBaseRechaza(fn () => DB::table('bloqueos')->insert($fila($a->id, $b->id)), 'el mismo par en la misma dirección');
        DB::table('bloqueos')->insert($fila($b->id, $a->id));

        $this->assertSame(2, $this->cantidadBloqueos(), 'El sentido contrario se acepta');
    }

    public function test_criterio_105_al_borrar_una_cuenta_se_borran_sus_bloqueos_y_amistades(): void
    {
        [$a, $b, $c] = $this->usuarios(3);
        $this->bloqueo($a, $b);
        $this->bloqueo($c, $a);
        $this->amistad($a, $b);

        DB::table('users')->where('id', $a->id)->delete();

        $this->assertSame(0, $this->cantidadBloqueos());
        $this->assertSame(0, $this->cantidadAmistades());
    }

    // ---- 62 y 104: logs ----

    /**
     * Campos propios permitidos de los eventos nuevos (sección 12.2), además de ts, nivel, evento y solicitud.
     *
     * @return array<string, list<string>>
     */
    private function permitidos(): array
    {
        $amistad = ['resultado', 'motivo', 'usuario'];
        $inscripcion = ['resultado', 'motivo', 'usuario', 'torneo'];

        return [
            'amistad.enviar' => $amistad, 'amistad.aceptar' => $amistad, 'amistad.rechazar' => $amistad, 'amistad.cancelar' => $amistad,
            'amistad.eliminar' => $amistad, 'amistad.bloquear' => $amistad, 'amistad.desbloquear' => $amistad,
            'inscripcion.crear' => $inscripcion, 'inscripcion.baja' => $inscripcion, 'inscripcion.salir' => $inscripcion,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<int>  $actores
     * @param  list<string>  $slugs
     */
    private function afirmarEventosNuevos(array $lineas, array $actores, array $slugs): void
    {
        foreach ($lineas as $linea) {
            $evento = (string) ($linea['evento'] ?? '');
            if (! array_key_exists($evento, $this->permitidos())) {
                continue;
            }
            $this->assertEmpty(array_diff(array_keys($linea), ['ts', 'nivel', 'evento', 'solicitud'], $this->permitidos()[$evento]), "Campos fuera de la lista permitida en {$evento}");
            $this->assertContains($linea['resultado'] ?? null, ['ok', 'rechazado', 'bloqueado', 'fallido'], "resultado de {$evento}");
            $this->assertContains($linea['usuario'] ?? null, $actores, "usuario de {$evento} es quien actúa");
            if (isset($linea['torneo'])) {
                $this->assertContains($linea['torneo'], $slugs, 'torneo es el slug');
            }
        }
    }

    /**
     * @param  list<string>  $prohibidos
     */
    private function afirmarRegistroLimpio(string $registro, array $prohibidos): void
    {
        foreach ($prohibidos as $texto) {
            $this->assertNotSame('', $texto);
            $this->assertStringNotContainsString($texto, $registro, 'El registro contiene datos que no debe guardar');
        }
        $this->assertDoesNotMatchRegularExpression('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', $registro, 'Sin direcciones IP');
        $this->assertStringNotContainsString('Exception', $registro, 'Sin texto de excepciones');
    }

    public function test_criterio_62_los_eventos_de_amistades_e_inscripciones_son_json_con_solo_los_campos_permitidos_y_sin_datos_privados(): void
    {
        $logs = $this->capturarLogs();
        $torneo = $this->torneo(['titulares' => 2, 'cupo' => 8]);
        $torneo3 = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        $a = $this->persona('Alfa Registro');
        $b = $this->persona('Beta Registro');
        $capitan = $this->persona('Capitana Registro');
        $amigo = $this->persona('Amigo Registro');
        $this->amistad($capitan, $amigo);
        $claveDeEnvio = $this->uuidV4();
        $equipo3 = $this->equipoCompleto($torneo3, true, null, 'Formacion Registro');

        // Amistades: enviar (ok y fallido), aceptar, eliminar, rechazar, cancelar, bloquear y desbloquear.
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $this->assertErrorEn($this->solicitar($a, ['apodo' => 'Nadie Registro']), '/amigos', 'apodo_inexistente');
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/aceptar"), '/amigos', 'Solicitud aceptada.');
        $this->assertExito($this->accion("/amigos/{$id}/eliminar"), '/amigos', 'Amistad eliminada.');
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/rechazar"), '/amigos', 'Solicitud rechazada.');
        $this->assertExito($this->solicitar($b, ['apodo' => $a->apodo]), '/amigos', 'Solicitud enviada.');
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/cancelar"), '/amigos', 'Solicitud cancelada.');
        $this->assertExito($this->solicitar($a, ['apodo' => $b->apodo]), '/amigos', 'Solicitud enviada.');
        $id = (int) $this->filaAmistad($a, $b)->id;
        $this->como($b);
        $this->assertExito($this->accion("/amigos/solicitudes/{$id}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');
        $bloqueo = (int) DB::table('bloqueos')->value('id');
        $this->assertExito($this->accion("/amigos/bloqueos/{$bloqueo}/desbloquear"), '/amigos', 'Usuario desbloqueado.');

        // Inscripciones: crear, baja y salir.
        $this->assertExito($this->inscribir($capitan, $torneo, [$amigo], ['nombre_equipo' => 'Nombre Registro', 'clave_envio' => $claveDeEnvio]), $this->rutaInscripcion($torneo), Mensajes::INSCRIPCION_OK);
        $inscripcion = (int) DB::table('inscripciones')->where('torneo_id', $torneo->id)->value('id');
        $this->assertExito($this->accion("/inscripciones/{$inscripcion}/baja", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::BAJA_OK);
        $this->como($equipo3['suplente']);
        $this->assertExito($this->accion("/inscripciones/{$equipo3['inscripcion']}/salir", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::SALIO);

        $lineas = $this->lineasDeLog($logs);
        $registro = (string) file_get_contents($logs);
        $nombres = array_unique(array_map(fn ($l) => (string) $l['evento'], $lineas));
        foreach (array_keys($this->permitidos()) as $evento) {
            $this->assertContains($evento, $nombres, "Falta el evento {$evento}");
        }
        $this->afirmarEventosNuevos($lineas, array_map(fn (User $u) => (int) $u->id, [$a, $b, $capitan, $equipo3['suplente']]), [$torneo->slug, $torneo3->slug]);
        $inexistente = array_values(array_filter($lineas, fn ($l) => ($l['evento'] ?? '') === 'amistad.enviar' && ($l['motivo'] ?? '') === 'apodo_inexistente'));
        $this->assertNotEmpty($inexistente, 'El error se registra con el código del contrato como motivo');
        $this->assertNotSame('ok', $inexistente[0]['resultado']);

        $prohibidos = [
            'Alfa Registro', 'Beta Registro', 'Capitana Registro', 'Amigo Registro', 'Nadie Registro', 'Nombre Registro', 'Formacion Registro',
            $a->correo, $b->correo, $capitan->correo, $claveDeEnvio,
        ];
        foreach ([$a, $b, $capitan] as $persona) {
            $codigo = $this->codigoDe($persona);
            if ($codigo !== null) {
                $prohibidos[] = $codigo;
            }
        }
        $this->afirmarRegistroLimpio($registro, $prohibidos);
    }

    public function test_criterio_62_al_pasar_el_limite_el_evento_de_bloqueo_registra_bloqueado_y_limite_usuario(): void
    {
        $logs = $this->capturarLogs();
        $a = $this->persona('Alfa Registro');
        $this->como($a);
        for ($i = 0; $i < 60; $i++) {
            $this->assertNoExiste($this->accion('/amigos/999999999/eliminar'));
        }

        $this->assertLimite($this->accion('/amigos/solicitudes/999999999/bloquear'));
        $this->assertLimite($this->accion('/amigos/bloqueos/999999999/desbloquear'));

        $lineas = $this->lineasDeLog($logs);
        foreach (['amistad.bloquear', 'amistad.desbloquear'] as $evento) {
            $eventos = array_values(array_filter($lineas, fn ($l) => ($l['evento'] ?? '') === $evento));
            $this->assertCount(1, $eventos, "Un evento {$evento}");
            $this->assertSame(['bloqueado', 'limite_usuario', $a->id], [$eventos[0]['resultado'], $eventos[0]['motivo'], $eventos[0]['usuario']]);
        }
        $this->afirmarEventosNuevos($lineas, [(int) $a->id], []);
    }

    public function test_criterio_104_el_envio_a_quien_bloqueo_registra_destino_no_acepta_solo_en_el_log_y_la_respuesta_no_cambia(): void
    {
        $logs = $this->capturarLogs();
        $a = $this->persona('Alfa Registro');
        $b = $this->persona('Beta Registro');
        $c = $this->persona('Gamma Registro');
        $this->bloqueo($b, $a);

        $bloqueada = $this->solicitar($a, ['apodo' => $b->apodo]);
        $avisoBloqueada = $this->avisoDe((string) $this->seguir($bloqueada)->getContent());
        $normal = $this->solicitar($a, ['apodo' => $c->apodo]);
        $avisoNormal = $this->avisoDe((string) $this->seguir($normal)->getContent());

        $this->assertSame(302, $bloqueada->getStatusCode());
        $this->assertSame($avisoNormal, $avisoBloqueada);
        $this->assertSame((string) $normal->getContent(), (string) $bloqueada->getContent());
        $lineas = $this->lineasDeLog($logs);
        $registrado = array_values(array_filter($lineas, fn ($l) => ($l['evento'] ?? '') === 'amistad.enviar' && ($l['motivo'] ?? '') === 'destino_no_acepta'));
        $this->assertCount(1, $registrado, 'El motivo interno queda solo en el log');
        $this->assertSame(['rechazado', $a->id], [$registrado[0]['resultado'], $registrado[0]['usuario']]);
        $this->afirmarEventosNuevos($lineas, [(int) $a->id], []);
        $this->afirmarRegistroLimpio((string) file_get_contents($logs), ['Alfa Registro', 'Beta Registro', 'Gamma Registro', $b->correo, $a->correo]);
        $this->assertStringNotContainsString('destino_no_acepta', (string) $bloqueada->getContent());
        $this->assertStringNotContainsString('destino_no_acepta', (string) $this->seguir($this->solicitar($a, ['apodo' => $b->apodo]))->getContent());
    }

    public function test_criterio_104_los_eventos_de_bloquear_desbloquear_y_salir_no_traen_apodos_codigos_ni_quien_bloqueo_a_quien(): void
    {
        $logs = $this->capturarLogs();
        $torneo = $this->torneo(['titulares' => 3, 'suplente' => true, 'cupo' => 8]);
        $a = $this->persona('Alfa Registro');
        $b = $this->persona('Beta Registro');
        $equipo = $this->equipoCompleto($torneo, true, null, 'Formacion Registro');
        $amistad = $this->amistad($a, $b);

        $this->como($a);
        $this->assertExito($this->accion("/amigos/{$amistad}/bloquear"), '/amigos', 'Usuario bloqueado. No se enterará.');
        $bloqueo = (int) DB::table('bloqueos')->value('id');
        $this->assertExito($this->accion("/amigos/bloqueos/{$bloqueo}/desbloquear"), '/amigos', 'Usuario desbloqueado.');
        $this->como($equipo['suplente']);
        $this->assertExito($this->accion("/inscripciones/{$equipo['inscripcion']}/salir", ['confirmar' => '1']), '/mis-inscripciones', Mensajes::SALIO);

        $lineas = $this->lineasDeLog($logs);
        $nombres = array_map(fn ($l) => (string) $l['evento'], $lineas);
        foreach (['amistad.bloquear', 'amistad.desbloquear', 'inscripcion.salir'] as $evento) {
            $this->assertContains($evento, $nombres, "Falta {$evento}");
        }
        $this->afirmarEventosNuevos($lineas, [(int) $a->id, (int) $equipo['suplente']->id], [$torneo->slug]);
        $this->afirmarRegistroLimpio((string) file_get_contents($logs), ['Alfa Registro', 'Beta Registro', 'Formacion Registro', $a->correo, $b->correo, $equipo['suplente']->apodo, $equipo['suplente']->correo]);
    }
}
