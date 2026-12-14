<?php

namespace Tests\Feature\Publicaciones;

use App\Models\Publicacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BaseDePruebas;

/**
 * Criterios 35 y 36 de publicaciones.md (sección 14): migración con datos ficticios (sección 12) y restricciones de la
 * tabla (sección 3.1). Reloj congelado en 2026-12-07 12:00 UTC.
 *
 * Para correr la migración sin dañar la tabla que usan las demás pruebas, cada caso borra y vuelve a crear la tabla dentro de
 * una transacción de PostgreSQL (el DDL es transaccional) y la deshace al final.
 */
class MigracionTest extends CasoDePublicaciones
{
    private const FIJOS = [
        'Bienvenidos al Portal de Torneos de demostración' => 'noticia',
        'Cómo usar el asistente de reglamentos' => 'noticia',
        'Nuevas reglas de cupo para los torneos de la demo' => 'noticia',
        'Charla abierta de reglamentos (ficticia)' => 'evento',
        'Prueba general de la plataforma (ficticia)' => 'evento',
        'Sorteo de grupos de demostración' => 'evento',
        'Horario de la primera ronda: 18:00 (hora de Argentina)' => 'aviso',
        'Recordatorio: revisá el reglamento vigente' => 'aviso',
    ];

    private const OTRAS_TABLAS = ['torneos', 'users', 'inscripciones', 'integrantes', 'reglamentos', 'articulos'];

    private function migracion(): object
    {
        static $migracion = null;
        if ($migracion === null) {
            $archivos = glob(base_path('database/migrations/*_crear_publicaciones.php')) ?: [];
            sort($archivos);
            $this->assertNotEmpty($archivos, 'No existe la migración *_crear_publicaciones.php.');
            $migracion = require $archivos[0];
        }

        return $migracion;
    }

    /**
     * Borra la tabla y deja que la prueba corra la migración; al terminar deshace todo.
     */
    private function conMigracionNueva(callable $prueba): void
    {
        $migracion = $this->migracion();
        DB::beginTransaction();
        try {
            $migracion->down();
            $prueba($migracion);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @return list<string>
     */
    private function clavesFijas(): array
    {
        return array_map(fn (int $n) => sprintf('00000000-0000-4000-8000-%012d', $n), range(1, 8));
    }

    // ---- 35 ----

    public function test_criterio_35_con_los_torneos_de_ejemplo_la_migracion_crea_3_noticias_3_eventos_y_2_avisos_con_sus_fechas_y_torneos(): void
    {
        $this->ejemplos();
        $this->conMigracionNueva(function ($migracion): void {
            $otras = BaseDePruebas::volcar($this->app, self::OTRAS_TABLAS);

            $migracion->up();

            $filas = DB::table('publicaciones')->get();
            $this->assertCount(8, $filas, '3 noticias + 3 eventos + 2 avisos');
            $this->assertSame(['aviso' => 2, 'evento' => 3, 'noticia' => 3], $filas->countBy('tipo')->sortKeys()->all());
            $porTitulo = $filas->keyBy('titulo');
            foreach (self::FIJOS as $titulo => $tipo) {
                $this->assertTrue($porTitulo->has($titulo), "Falta «{$titulo}»");
                $this->assertSame($tipo, $porTitulo[$titulo]->tipo);
                $this->assertNull($porTitulo[$titulo]->oculta_en, 'Todas quedan visibles');
                $this->assertSame(1, (int) $porTitulo[$titulo]->version);
            }
            $claves = $filas->pluck('clave_envio')->sort()->values()->all();
            $this->assertSame($this->clavesFijas(), $claves, 'Claves fijas 00000000-0000-4000-8000-00000000000N');

            $fechas = ['Charla abierta de reglamentos (ficticia)' => '2027-02-20T21:00:00Z', 'Prueba general de la plataforma (ficticia)' => '2026-11-20T18:00:00Z', 'Sorteo de grupos de demostración' => '2027-02-27T22:00:00Z'];
            foreach ($fechas as $titulo => $esperada) {
                $this->assertSame($esperada, $this->pubFechaUtc((int) $porTitulo[$titulo]->id), "Fecha de «{$titulo}»");
            }
            $duelo = (int) DB::table('torneos')->where('slug', 'duelo-dupla-2v2')->value('id');
            $copa = (int) DB::table('torneos')->where('slug', 'copa-shooter-tactico-5v5')->value('id');
            $this->assertSame($duelo, (int) $porTitulo['Horario de la primera ronda: 18:00 (hora de Argentina)']->torneo_id);
            $this->assertSame($copa, (int) $porTitulo['Recordatorio: revisá el reglamento vigente']->torneo_id);

            $this->assertSame($otras, BaseDePruebas::volcar($this->app, self::OTRAS_TABLAS), 'No cambia ninguna fila de otras tablas');
        });
    }

    public function test_criterio_35_el_evento_del_20_de_noviembre_de_2026_aparece_en_ya_pasaron_y_los_otros_en_proximos(): void
    {
        $this->ejemplos();
        $this->conMigracionNueva(function ($migracion): void {
            $migracion->up();

            [$proximos, $pasados] = $this->calendario();

            $this->assertStringContainsString('Prueba general de la plataforma (ficticia)', $pasados);
            $this->assertStringContainsString('20/11/2026 15:00 (hora de Argentina)', $pasados);
            $this->assertStringContainsString('Charla abierta de reglamentos (ficticia)', $proximos);
            $this->assertStringContainsString('Sorteo de grupos de demostración', $proximos);
            $this->assertStringNotContainsString('Prueba general de la plataforma (ficticia)', $proximos);
            $this->assertStringContainsString('Bienvenidos al Portal de Torneos de demostración', $this->publico('/noticias'));
        });
    }

    public function test_criterio_35_correrla_otra_vez_no_agrega_filas_no_falla_no_toca_otras_filas_y_repone_una_borrada(): void
    {
        $this->ejemplos();
        $this->conMigracionNueva(function ($migracion): void {
            $migracion->up();
            $propia = $this->pub(['titulo' => 'Publicación propia de la prueba']);
            $foto = (array) $this->pubFila($propia);

            $migracion->up();

            $this->assertSame(9, $this->pubCantidad(), 'Las 8 de ejemplo más la propia, sin duplicados');
            $this->assertSame($foto, (array) $this->pubFila($propia), 'No toca otras filas');

            // Con una de las 8 borrada, el insertOrIgnore la repone y no repite las demás.
            DB::table('publicaciones')->where('titulo', 'Sorteo de grupos de demostración')->delete();
            $this->assertSame(8, $this->pubCantidad());
            $migracion->up();
            $this->assertSame(9, $this->pubCantidad());
            $this->assertSame(1, DB::table('publicaciones')->where('titulo', 'Sorteo de grupos de demostración')->count());
        });
    }

    public function test_criterio_35_sin_el_torneo_duelo_dupla_2v2_omite_su_aviso_sin_error_y_sin_ningun_torneo_omite_los_dos(): void
    {
        $this->ejemplos();
        $this->conMigracionNueva(function ($migracion): void {
            DB::table('torneos')->where('slug', 'duelo-dupla-2v2')->update(['slug' => 'duelo-dupla-2v2-renombrado']);

            $migracion->up();

            $this->assertSame(7, $this->pubCantidad(), 'Las 8 menos el aviso del torneo que no está');
            $this->assertSame(0, DB::table('publicaciones')->where('titulo', 'Horario de la primera ronda: 18:00 (hora de Argentina)')->count());
            $this->assertSame(1, DB::table('publicaciones')->where('titulo', 'Recordatorio: revisá el reglamento vigente')->count());

            $migracion->down();
            DB::table('torneos')->update(['slug' => DB::raw("slug || '-renombrado'")]);
            $migracion->up();

            $this->assertSame(6, $this->pubCantidad(), 'Sin torneos quedan las 3 noticias y los 3 eventos');
            $this->assertSame(0, DB::table('publicaciones')->where('tipo', 'aviso')->count());
        });
    }

    public function test_criterio_35_el_down_de_la_migracion_borra_la_tabla_y_el_up_la_vuelve_a_crear(): void
    {
        $this->conMigracionNueva(function ($migracion): void {
            $this->assertFalse(Schema::hasTable('publicaciones'), 'down() borra la tabla');
            $migracion->up();
            $this->assertTrue(Schema::hasTable('publicaciones'));
        });
        $this->assertTrue(Schema::hasTable('publicaciones'), 'Control: la prueba dejó la tabla como estaba');
    }

    // ---- 36 ----

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function filaValida(array $cambios = []): array
    {
        $ahora = $this->ahora()->format('Y-m-d H:i:sP');

        return array_merge([
            'tipo' => 'noticia',
            'titulo' => 'Fila de la prueba de restricciones',
            'texto' => 'Texto ficticio de la fila de restricciones.',
            'fecha_evento' => null,
            'torneo_id' => null,
            'oculta_en' => null,
            'version' => 1,
            'clave_envio' => $this->uuidV4(),
            'creado_por' => null,
            'creado_en' => $ahora,
            'actualizado_en' => $ahora,
        ], $cambios);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function filasRechazadas(): array
    {
        return [
            'evento sin fecha_evento' => [['tipo' => 'evento']],
            'aviso sin torneo' => [['tipo' => 'aviso']],
            'noticia con torneo' => [['torneo_id' => 'TORNEO']],
            'noticia con fecha_evento' => [['fecha_evento' => '2027-03-05T21:00:00Z']],
            'aviso con fecha_evento' => [['tipo' => 'aviso', 'torneo_id' => 'TORNEO', 'fecha_evento' => '2027-03-05T21:00:00Z']],
            'evento con torneo' => [['tipo' => 'evento', 'fecha_evento' => '2027-03-05T21:00:00Z', 'torneo_id' => 'TORNEO']],
            'tipo desconocido' => [['tipo' => 'comunicado']],
            'aviso a un torneo inexistente' => [['tipo' => 'aviso', 'torneo_id' => 'INEXISTENTE']],
            'título de 2 caracteres' => [['titulo' => 'ab']],
            'título de 101 caracteres' => [['titulo' => str_repeat('ñ', 101)]],
            'texto de 9 caracteres' => [['texto' => 'Texto 123']],
            'texto de 2001 caracteres' => [['texto' => str_repeat('ñ', 2001)]],
            'versión 0' => [['version' => 0]],
            'título nulo' => [['titulo' => null]],
            'texto nulo' => [['texto' => null]],
            'tipo nulo' => [['tipo' => null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('filasRechazadas')]
    public function test_criterio_36_las_restricciones_de_la_base_rechazan_la_fila_invalida_y_aceptan_la_valida(array $cambios): void
    {
        $torneo = $this->torneoPub();
        $cambios = array_map(fn ($valor) => match ($valor) {
            'TORNEO' => $torneo->id,
            'INEXISTENTE' => 999999,
            default => $valor,
        }, $cambios);
        DB::table('publicaciones')->insert($this->filaValida(['titulo' => 'Control válido de la restricción'])); // control: el resto de la fila es válido
        $this->assertSame(1, $this->pubCantidad());

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('publicaciones')->insert($this->filaValida($cambios)), json_encode(array_keys($cambios)));

        $this->assertSame(1, $this->pubCantidad(), 'La fila inválida no quedó guardada');
    }

    public function test_criterio_36_dos_filas_con_la_misma_clave_envio_se_rechazan_y_varias_con_clave_nula_no_chocan(): void
    {
        $clave = $this->uuidV4();
        DB::table('publicaciones')->insert($this->filaValida(['clave_envio' => $clave]));

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('publicaciones')->insert($this->filaValida(['clave_envio' => $clave, 'titulo' => 'Repetida'])), 'clave_envio repetida');

        $this->assertSame(1, $this->pubCantidad());
        DB::table('publicaciones')->insert($this->filaValida(['clave_envio' => null, 'titulo' => 'Sin clave uno']));
        DB::table('publicaciones')->insert($this->filaValida(['clave_envio' => null, 'titulo' => 'Sin clave dos']));
        $this->assertSame(3, $this->pubCantidad(), 'Los nulos no chocan');
    }

    public function test_criterio_36_las_filas_validas_de_cada_tipo_entran_con_los_valores_por_defecto(): void
    {
        $torneo = $this->torneoPub();

        $noticia = Publicacion::factory()->create();
        $evento = Publicacion::factory()->evento()->create();
        $aviso = Publicacion::factory()->aviso($torneo)->create();
        $oculta = Publicacion::factory()->oculta()->create();

        $this->assertSame(4, $this->pubCantidad());
        $this->assertSame('noticia', $this->pubFila($noticia->id)->tipo);
        $this->assertNotNull($this->pubFechaUtc($evento->id));
        $this->assertSame((int) $torneo->id, (int) $this->pubFila($aviso->id)->torneo_id);
        $this->assertNotNull($this->pubFila($oculta->id)->oculta_en);
        DB::table('publicaciones')->insert(['tipo' => 'noticia', 'titulo' => 'Sin versión ni fechas', 'texto' => 'Texto ficticio sin versión ni fechas.']);
        $f = DB::table('publicaciones')->where('titulo', 'Sin versión ni fechas')->first();
        $this->assertSame(1, (int) $f->version, 'version vale 1 por defecto');
        $this->assertNotNull($f->creado_en, 'creado_en tiene valor por defecto');
        $this->assertNotNull($f->actualizado_en, 'actualizado_en tiene valor por defecto');
        $this->assertNull($f->oculta_en, 'nulo = visible');
    }

    public function test_criterio_36_no_se_borra_un_torneo_con_avisos_y_al_borrar_la_cuenta_creadora_la_fila_queda_con_creado_por_nulo(): void
    {
        $torneo = $this->torneoPub();
        $admin = $this->admin();
        $aviso = $this->pubAviso($torneo, ['creado_por' => $admin->id]);

        $this->afirmarQueLaBaseRechaza(fn () => DB::table('torneos')->where('id', $torneo->id)->delete(), 'borrar un torneo que tiene avisos (ON DELETE RESTRICT)');
        $this->assertNotNull(DB::table('torneos')->where('id', $torneo->id)->first(), 'El torneo sigue');

        DB::table('users')->where('id', $admin->id)->delete();

        $this->assertNull($this->pubFila($aviso)->creado_por, 'ON DELETE SET NULL');
        $this->assertSame(1, $this->pubCantidad(), 'La publicación no se borra');
    }
}
