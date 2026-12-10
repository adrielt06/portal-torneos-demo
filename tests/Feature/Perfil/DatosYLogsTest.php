<?php

namespace Tests\Feature\Perfil;

use Illuminate\Support\Facades\DB;

/**
 * Criterios 26 y 39 (y la parte de base del 40) de perfil-e-historial.md.
 */
class DatosYLogsTest extends CasoDePerfil
{
    public function test_criterio_39_la_base_acepta_plazo_vacio_1_y_365_y_rechaza_0_366_y_negativos(): void
    {
        $torneo = $this->torneo();
        $poner = fn (?int $dias) => DB::table('torneos')->where('id', $torneo->id)->update(['dias_limite_apodo' => $dias]);

        foreach ([1, 365, null] as $valido) {
            $poner($valido);
            $this->assertSame($valido, DB::table('torneos')->where('id', $torneo->id)->value('dias_limite_apodo'));
        }
        foreach ([0, 366, -1] as $invalido) {
            $this->afirmarQueLaBaseRechaza(fn () => $poner($invalido), "plazo {$invalido}");
        }
        $this->assertNull(DB::table('torneos')->where('id', $torneo->id)->value('dias_limite_apodo'));
    }

    public function test_seccion_04_2_la_columna_de_la_fecha_es_timestamptz_nula_y_sin_valor_por_defecto(): void
    {
        $columna = DB::selectOne("select data_type, is_nullable, column_default from information_schema.columns where table_schema = current_schema() and table_name = 'users' and column_name = 'apodo_cambiado_en'");

        $this->assertNotNull($columna);
        $this->assertSame(['timestamp with time zone', 'YES', null], [$columna->data_type, $columna->is_nullable, $columna->column_default]);
    }

    public function test_criterio_39_40_la_migracion_pone_3_a_la_liga_7_a_cartas_deja_vacios_los_otros_y_no_toca_reglamentos_ni_inscripciones(): void
    {
        foreach (['*_cargar_torneos_de_ejemplo.php', '*_completar_valores_de_torneos_de_ejemplo.php', '*_cargar_torneo_duelo_dupla_2v2.php'] as $patron) {
            $archivos = glob(base_path('database/migrations/'.$patron)) ?: [];
            $this->assertNotEmpty($archivos, "Falta {$patron}");
            sort($archivos);
            (require $archivos[0])->up();
        }
        $persona = $this->persona('Cuenta Anterior');
        $liga = DB::table('torneos')->where('slug', 'liga-futbol-virtual-1v1')->value('id');
        $reglamento = DB::table('reglamentos')->where('torneo_id', $liga)->where('vigente', true)->value('id');
        DB::table('inscripciones')->insert([
            'torneo_id' => $liga, 'capitan_id' => $persona->id, 'estado' => 'activa', 'reglamento_id' => $reglamento,
            'reglamento_aceptado_en' => $this->ahora(), 'clave_envio' => $this->uuidV4(), 'creada_en' => $this->ahora(),
        ]);
        $foto = fn (): string => (string) json_encode(array_map(
            fn (string $tabla) => DB::table($tabla)->orderBy('id')->get()->all(),
            ['reglamentos', 'articulos', 'inscripciones']
        ));
        $antes = $foto();
        $nuevas = glob(base_path('database/migrations/2026_12_10_*.php')) ?: [];
        $this->assertNotEmpty($nuevas, 'Faltan las migraciones nuevas');
        sort($nuevas);

        // Dentro de una transacción que se deshace: se vuelve al estado anterior a las migraciones y se aplican.
        DB::beginTransaction();
        try {
            DB::statement('ALTER TABLE torneos DROP COLUMN dias_limite_apodo');
            DB::statement('ALTER TABLE users DROP COLUMN apodo_cambiado_en');
            foreach ($nuevas as $archivo) {
                (require $archivo)->up();
            }

            $plazos = DB::table('torneos')->pluck('dias_limite_apodo', 'slug')->all();
            ksort($plazos);
            $this->assertSame([
                'copa-shooter-tactico-5v5' => null,
                'duelo-dupla-2v2' => null,
                'liga-futbol-virtual-1v1' => 3,
                'torneo-cartas-digital' => 7,
            ], $plazos);
            $this->assertNull(DB::table('users')->where('id', $persona->id)->value('apodo_cambiado_en'), 'Una cuenta anterior queda sin fecha');
            $this->assertSame($antes, $foto());
        } finally {
            DB::rollBack();
        }
    }

    public function test_criterio_26_cada_pedido_genera_un_evento_perfil_apodo_con_solo_los_campos_permitidos_y_sin_apodos_ni_correos(): void
    {
        $logs = $this->capturarLogs();
        $ajena = $this->persona('Mateo Registro');
        $a = $this->persona('Lucia Registro');
        $bloqueada = $this->persona('Bloqueada Registro');
        $insistente = $this->persona('Insistente Registro');
        $this->equipoDirecto($this->torneoConPlazo(3, $this->dentroDe(2), 'Liga Plazo Tres'), $bloqueada);

        $this->assertErrorEn($this->cambiar($a, 'Malo<Registro>'), '/perfil', 'apodo_invalido');
        $this->assertErrorEn($this->cambiar($a, 'Mateo Registro'), '/perfil', 'apodo_tomado');
        $this->assertExito($this->cambiar($a, 'Lucia Registro'), '/perfil', self::SIN_CAMBIOS);
        $this->assertExito($this->cambiar($a, 'Cometa Registro'), '/perfil', self::OK);
        $this->assertConflicto($this->cambiar($a, 'Tercero Registro'), 'apodo_espera');
        $this->assertConflicto($this->cambiar($bloqueada, 'Escape Registro'), 'apodo_bloqueado');
        for ($i = 0; $i < 10; $i++) {
            $this->cambiar($insistente, 'ab');
        }
        $this->assertLimite($this->cambiar($insistente, 'Once Registro'));

        $eventos = $this->eventos($logs, 'perfil.apodo');
        $this->assertCount(17, $eventos, 'Un evento por cada POST que llega al límite');
        foreach ($eventos as $evento) {
            $this->assertEmpty(array_diff(array_keys($evento), ['ts', 'nivel', 'evento', 'solicitud', 'resultado', 'motivo', 'usuario']), 'Solo los campos permitidos');
        }
        $resumen = array_map(fn ($e) => [$e['resultado'] ?? null, $e['motivo'] ?? null, $e['usuario'] ?? null], $eventos);
        $this->assertSame([
            ['rechazado', 'apodo_invalido', $a->id],
            ['rechazado', 'apodo_tomado', $a->id],
            ['ok', 'sin_cambios', $a->id],
            ['ok', null, $a->id],
            ['rechazado', 'apodo_espera', $a->id],
            ['rechazado', 'apodo_bloqueado', $bloqueada->id],
        ], array_slice($resumen, 0, 6));
        $this->assertSame(array_fill(0, 10, ['rechazado', 'apodo_invalido', $insistente->id]), array_slice($resumen, 6, 10));
        $this->assertSame(['bloqueado', 'limite_usuario', $insistente->id], $resumen[16]);

        $registro = (string) file_get_contents($logs);
        foreach (['Registro', $a->correo, $ajena->correo, $bloqueada->correo, $insistente->correo] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $registro);
        }
    }

    public function test_seccion_06_ver_el_perfil_no_genera_el_evento_perfil_apodo(): void
    {
        $logs = $this->capturarLogs();

        $this->perfilDe($this->persona('Lucia Registro'));

        $this->assertSame([], $this->eventos($logs, 'perfil.apodo'));
    }
}
