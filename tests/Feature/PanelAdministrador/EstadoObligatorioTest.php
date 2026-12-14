<?php

namespace Tests\Feature\PanelAdministrador;

use App\Models\Torneo;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterio 101 de panel-administrador.md: una creación con el modelo Torneo que no indique `estado` (o indique uno fuera de
 * borrador, activo y cancelado), o que no indique la clave `publicado_en` (aunque sea nula), da una excepción antes de escribir.
 * Con `estado` válido y `publicado_en` presente (nulo o con fecha), la creación sigue normal.
 *
 * Cada caso primero crea un torneo con los mismos atributos y un estado válido (control: el resto de los atributos es
 * correcto, así la excepción solo puede venir de lo que falta o de lo que sobra) y recién después prueba el defecto.
 */
class EstadoObligatorioTest extends CasoDePanel
{
    private static int $secuencia = 0;

    /**
     * Atributos de un torneo ficticio (los de la fábrica), con estado y publicado_en explícitos salvo que se pidan quitar.
     *
     * @param  array<string, mixed>  $cambios
     * @param  list<string>  $quitar
     * @return array<string, mixed>
     */
    private function atributos(array $cambios = [], array $quitar = []): array
    {
        // slug y nombre propios y distintos en cada llamada: así una excepción nunca puede venir de un choque de claves únicas.
        $n = ++self::$secuencia;
        $unicos = ['slug' => "torneo-estado-obligatorio-{$n}", 'nombre' => "Torneo Estado Obligatorio {$n}"];
        $atributos = array_merge(Torneo::factory()->make()->getAttributes(), $unicos, ['estado' => 'borrador', 'publicado_en' => null], $cambios);
        foreach ($quitar as $clave) {
            unset($atributos[$clave]);
        }

        return $atributos;
    }

    private function crearConModelo(array $atributos): void
    {
        $torneo = new Torneo;
        $torneo->forceFill($atributos);
        $torneo->save();
    }

    private function assertNoSeCreaNada(callable $creacion, int $filasAntes, string $que): void
    {
        $lanzo = false;
        try {
            $creacion();
        } catch (\Throwable) {
            $lanzo = true;
        }
        $this->assertTrue($lanzo, "Debía dar una excepción: {$que}");
        $this->assertSame($filasAntes, DB::table('torneos')->count(), "No se escribió ninguna fila: {$que}");
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
     */
    public static function creacionesInvalidas(): array
    {
        return [
            'sin estado' => [[], ['estado']],
            'sin la clave publicado_en' => [[], ['publicado_en']],
            'sin estado ni publicado_en' => [[], ['estado', 'publicado_en']],
            'estado finalizado' => [['estado' => 'finalizado'], []],
            'estado otro' => [['estado' => 'otro'], []],
            'estado vacío' => [['estado' => ''], []],
            'estado con otra capitalización' => [['estado' => 'Activo'], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  list<string>  $quitar
     */
    #[DataProvider('creacionesInvalidas')]
    public function test_criterio_101_una_creacion_sin_estado_o_con_estado_invalido_o_sin_la_clave_publicado_en_da_excepcion_y_no_escribe(array $cambios, array $quitar): void
    {
        $this->crearConModelo($this->atributos()); // control: con estado y publicado_en válidos se crea
        $this->assertSame(1, DB::table('torneos')->count());

        $this->assertNoSeCreaNada(fn () => $this->crearConModelo($this->atributos($cambios, $quitar)), 1, json_encode([$cambios, $quitar]));
    }

    public function test_criterio_101_tambien_vale_con_forceCreate_y_con_la_fabrica_de_torneos(): void
    {
        $this->crearConModelo($this->atributos());
        $this->assertSame(1, DB::table('torneos')->count());

        $this->assertNoSeCreaNada(fn () => Torneo::forceCreate($this->atributos([], ['estado'])), 1, 'forceCreate sin estado');
        $this->assertNoSeCreaNada(fn () => Torneo::forceCreate($this->atributos([], ['publicado_en'])), 1, 'forceCreate sin publicado_en');
        $this->assertNoSeCreaNada(fn () => Torneo::factory()->create(['estado' => 'finalizado']), 1, 'la fábrica con un estado fuera de la lista');
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function creacionesValidas(): array
    {
        return [
            'borrador sin publicar' => ['borrador', false],
            'activo con fecha de publicación' => ['activo', true],
            'cancelado sin publicar' => ['cancelado', false],
        ];
    }

    #[DataProvider('creacionesValidas')]
    public function test_criterio_101_con_estado_valido_y_publicado_en_presente_nulo_o_con_fecha_la_creacion_sigue_normal(string $estado, bool $conFecha): void
    {
        $publicado = $conFecha ? $this->ahora()->subDay()->format('Y-m-d H:i:sP') : null;

        $cambios = ['estado' => $estado, 'publicado_en' => $publicado];
        if ($estado === 'cancelado') {
            // torneos_cancelado_check: un torneo cancelado exige su fecha de cancelación.
            $cambios['cancelado_en'] = $this->ahora()->subHour()->format('Y-m-d H:i:sP');
        }

        $this->crearConModelo($this->atributos($cambios));

        $fila = DB::table('torneos')->first();
        $this->assertNotNull($fila, 'Se creó la fila');
        $this->assertSame(1, DB::table('torneos')->count());
        $this->assertSame($estado, $fila->estado);
        $conFecha ? $this->assertNotNull($fila->publicado_en) : $this->assertNull($fila->publicado_en, 'publicado_en nulo se respeta (no se completa solo)');
    }
}
