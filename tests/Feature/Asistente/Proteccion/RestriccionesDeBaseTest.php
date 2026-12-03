<?php

namespace Tests\Feature\Asistente\Proteccion;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterios 53 y 54 de docs/contratos/asistente-proteccion.md (restricciones de la base, con PostgreSQL real), más
 * las restricciones de `estado_asistente` de 3.1 (una sola fila, valores de `estado`).
 * Las sentencias se ejecutan directamente en SQL: la protección vale en la base, no solo en el código.
 */
class RestriccionesDeBaseTest extends CasoDeProteccion
{
    /**
     * Ejecuta algo que la base tiene que rechazar. Falla la prueba si no lanza una excepción de la base.
     */
    private function afirmarRechazo(callable $sentencia, string $que): void
    {
        try {
            $sentencia();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail("La base debía rechazar: {$que}.");
    }

    /**
     * @return list<object>
     */
    private function filasGuardadas(): array
    {
        return DB::table('respuestas_guardadas')->orderBy('id')->get()->all();
    }

    // ---- Criterio 53: respuestas_guardadas solo admite inserciones ----

    /**
     * @return array<string, array{0: string}> La sentencia lleva %d donde va el id de la fila.
     */
    public static function sentenciasProhibidas(): array
    {
        return [
            'UPDATE de la respuesta' => ["update respuestas_guardadas set respuesta = 'texto cambiado' where id = %d"],
            'UPDATE del modelo' => ["update respuestas_guardadas set modelo = '@cf/ficticio/otro' where id = %d"],
            'UPDATE de la pregunta' => ["update respuestas_guardadas set pregunta = 'Pregunta cambiada' where id = %d"],
            'UPDATE que no cambia ningún valor' => ['update respuestas_guardadas set pregunta = pregunta where id = %d'],
            'UPDATE de todas las filas' => ['update respuestas_guardadas set orden = orden'],
            'DELETE de una fila' => ['delete from respuestas_guardadas where id = %d'],
            'DELETE de todas las filas' => ['delete from respuestas_guardadas'],
        ];
    }

    #[DataProvider('sentenciasProhibidas')]
    public function test_criterio_53_la_base_rechaza_cualquier_update_y_delete_sobre_respuestas_guardadas_y_la_fila_queda_igual(string $sentencia): void
    {
        $id = $this->guardada(self::COPA, ['orden' => 1]);
        $this->guardada(self::COPA, ['orden' => 2, 'pregunta' => 'Otra pregunta ficticia']);
        $antes = $this->filasGuardadas();

        $this->afirmarRechazo(fn () => DB::statement(sprintf($sentencia, $id)), $sentencia);

        $this->assertEquals($antes, $this->filasGuardadas(), 'Las filas quedaron iguales.');
    }

    public function test_criterio_53_los_cambios_hechos_con_el_constructor_de_consultas_tambien_se_rechazan(): void
    {
        $id = $this->guardada(self::COPA);
        $antes = $this->filasGuardadas();

        $this->afirmarRechazo(fn () => DB::table('respuestas_guardadas')->where('id', $id)->update(['respuesta' => 'texto cambiado']), 'update desde el constructor de consultas');
        $this->afirmarRechazo(fn () => DB::table('respuestas_guardadas')->where('id', $id)->delete(), 'delete desde el constructor de consultas');

        $this->assertEquals($antes, $this->filasGuardadas());
    }

    public function test_criterio_53_las_inserciones_validas_siguen_funcionando_despues_de_un_rechazo(): void
    {
        $id = $this->guardada(self::COPA, ['orden' => 1]);
        $this->afirmarRechazo(fn () => DB::statement("update respuestas_guardadas set respuesta = 'x' where id = {$id}"), 'update');

        $segunda = $this->guardada(self::COPA, ['orden' => 2, 'pregunta' => 'Segunda pregunta ficticia']);
        $otroTorneo = $this->guardada(self::LIGA, ['orden' => 1, 'pregunta' => 'Pregunta de la liga ficticia']);

        $this->assertGreaterThan($id, $segunda);
        $this->assertSame(3, DB::table('respuestas_guardadas')->count());
        $this->assertNotNull($otroTorneo);
    }

    // ---- Criterio 54: motivo_cambio de estado_asistente ----

    /**
     * @return array<string, array{0: string}>
     */
    public static function motivosPermitidos(): array
    {
        $lista = ['fallas_seguidas', 'prueba_iniciada', 'prueba_vencida', 'prueba_ok', 'prueba_fallida', 'prueba_liberada', 'apagado_manual', 'encendido_manual', 'apagado_clave', 'cupo'];

        return array_combine($lista, array_map(fn (string $m) => [$m], $lista));
    }

    #[DataProvider('motivosPermitidos')]
    public function test_criterio_54_la_base_acepta_cada_uno_de_los_diez_motivos_de_cambio(string $motivo): void
    {
        $this->fijarEstado(['motivo_cambio' => $motivo]);

        $this->assertSame($motivo, $this->estado()['motivo_cambio']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function motivosNoPermitidos(): array
    {
        return [
            'un valor cualquiera' => ['otro_motivo'],
            'vacío' => [''],
            'con un espacio al final' => ['prueba_ok '],
            'en mayúsculas' => ['FALLAS_SEGUIDAS'],
            'un estado, no un motivo' => ['abierto'],
            'apagado por clave con el nombre del dato' => ['apagado_por_clave'],
            'un usuario' => ['usuario_7'],
            'parecido a uno permitido' => ['cupo2'],
        ];
    }

    #[DataProvider('motivosNoPermitidos')]
    public function test_criterio_54_la_base_rechaza_un_motivo_de_cambio_fuera_de_la_lista_cerrada(string $motivo): void
    {
        $this->fijarEstado(['motivo_cambio' => 'prueba_ok']);

        $this->afirmarRechazo(fn () => DB::table('estado_asistente')->where('id', 1)->update(['motivo_cambio' => $motivo]), "motivo_cambio = «{$motivo}»");

        $this->assertSame('prueba_ok', $this->estado()['motivo_cambio'], 'El valor anterior queda.');
    }

    public function test_criterio_54_un_insert_con_un_motivo_fuera_de_la_lista_tambien_se_rechaza(): void
    {
        $this->assertSame(0, $this->filasDeEstado());

        $this->afirmarRechazo(fn () => DB::table('estado_asistente')->insert([
            'id' => 1, 'estado' => 'cerrado', 'fallas_seguidas' => 0, 'apagado_manual' => false, 'apagado_por_clave' => false,
            'cambiado_en' => $this->sql(now()), 'motivo_cambio' => 'otro_motivo',
        ]), 'insert con motivo inválido');

        $this->assertSame(0, $this->filasDeEstado());
    }

    // ---- 3.1: una sola fila y estados del disyuntor ----

    public function test_estado_asistente_no_admite_otra_fila_que_la_de_id_1(): void
    {
        $this->fijarEstado();

        $this->afirmarRechazo(fn () => DB::table('estado_asistente')->insert([
            'id' => 2, 'estado' => 'cerrado', 'fallas_seguidas' => 0, 'apagado_manual' => false, 'apagado_por_clave' => false,
            'cambiado_en' => $this->sql(now()),
        ]), 'una fila con id distinto de 1');

        $this->assertSame(1, $this->filasDeEstado());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function estadosDelDisyuntor(): array
    {
        return ['cerrado' => ['cerrado'], 'abierto' => ['abierto'], 'prueba' => ['prueba']];
    }

    /**
     * Campos de un estado con las horas que exige la restricción de 3.1: abierto lleva abierto_hasta; prueba lleva
     * abierto_hasta y prueba_vence_en; cerrado no lleva ninguna.
     *
     * @return array<string, mixed>
     */
    private function conHorasDe(string $estado): array
    {
        return match ($estado) {
            'abierto' => ['estado' => 'abierto', 'abierto_hasta' => now()->addSeconds(180)],
            'prueba' => ['estado' => 'prueba', 'abierto_hasta' => now()->subSeconds(30), 'prueba_vence_en' => now()->addSeconds(60)],
            default => ['estado' => $estado],
        };
    }

    #[DataProvider('estadosDelDisyuntor')]
    public function test_estado_asistente_acepta_cerrado_abierto_y_prueba(string $estado): void
    {
        $this->fijarEstado($this->conHorasDe($estado));

        $this->assertSame($estado, $this->estado()['estado']);
    }

    public function test_estado_asistente_rechaza_un_estado_fuera_de_cerrado_abierto_y_prueba(): void
    {
        $this->fijarEstado($this->conHorasDe('abierto'));

        $this->afirmarRechazo(fn () => DB::table('estado_asistente')->where('id', 1)->update(['estado' => 'medio_abierto']), 'estado = medio_abierto');
        $this->afirmarRechazo(fn () => DB::table('estado_asistente')->where('id', 1)->update(['estado' => 'ABIERTO']), 'estado = ABIERTO');

        $this->assertSame('abierto', $this->estado()['estado']);
    }
}
