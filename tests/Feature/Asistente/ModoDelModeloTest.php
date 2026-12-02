<?php

namespace Tests\Feature\Asistente;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Criterio automático 19 (modo del modelo, sección 8.3) y 62 (modo por consulta del administrador, D-067).
 * La IA se simula siempre.
 */
class ModoDelModeloTest extends CasoDeAsistente
{
    private const MSG_ESQUEMA_MARCADOR = "JSON Mode couldn't be met MARCADOR-ESQUEMA-5512";

    /**
     * Afirma el pedido simulado de un modo (8.3).
     *
     * @param  array<string, mixed>  $cuerpo
     */
    private function afirmarModo(string $modo, array $cuerpo): void
    {
        if ($modo === 'A') {
            $this->assertArrayNotHasKey('chat_template_kwargs', $cuerpo, 'El modo A no lleva chat_template_kwargs');
            $this->assertArrayNotHasKey('response_format', $cuerpo, 'El modo A no lleva response_format');

            return;
        }

        $this->assertSame(['enable_thinking' => false], $cuerpo['chat_template_kwargs'] ?? null, "Modo {$modo}: enable_thinking en false");
        if ($modo === 'B') {
            $this->assertArrayNotHasKey('response_format', $cuerpo, 'El modo B no lleva response_format');

            return;
        }

        $formato = $cuerpo['response_format'] ?? null;
        $this->assertIsArray($formato, 'El modo C lleva response_format');
        $this->assertSame('json_schema', $formato['type'] ?? null);
        $this->assertSame('respuesta_asistente', $formato['json_schema']['name'] ?? null);
        $this->assertTrue($formato['json_schema']['strict'] ?? null, 'strict: true');
        $esquema = $formato['json_schema']['schema'] ?? [];
        $this->assertSame('object', $esquema['type'] ?? null);
        $this->assertSame('string', $esquema['properties']['respuesta']['type'] ?? null);
        $this->assertSame('array', $esquema['properties']['articulos']['type'] ?? null);
        $this->assertSame('integer', $esquema['properties']['articulos']['items']['type'] ?? null, 'articulos es una lista de enteros');
        $this->assertSame('boolean', $esquema['properties']['no_se']['type'] ?? null);
        $this->assertEqualsCanonicalizing(['respuesta', 'articulos', 'no_se'], array_keys($esquema['properties']), 'Sin campos extra');
        $this->assertEqualsCanonicalizing(['respuesta', 'articulos', 'no_se'], $esquema['required'] ?? [], 'Todos obligatorios');
        $this->assertFalse($esquema['additionalProperties'] ?? null, 'Sin campos extra');
        foreach (['minItems', 'maxItems', 'uniqueItems'] as $limite) {
            $this->assertArrayNotHasKey($limite, $esquema['properties']['articulos'], "{$limite} no va en el esquema: los límites los exige Laravel");
        }
    }

    // ---- Criterio 19 ----

    public function test_criterio_19_sin_la_variable_el_modo_es_c(): void
    {
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario)->assertOk();

        $this->afirmarModo('C', $this->cuerpoEnviado());
        $this->assertSame('C', $this->ultimaFila()->modo);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function modosValidosDeLaVariable(): array
    {
        return [
            'C' => ['C', 'C'],
            'B' => ['B', 'B'],
            'A' => ['A', 'A'],
            'c minuscula' => ['c', 'C'],
            'b minuscula' => ['b', 'B'],
            'a minuscula' => ['a', 'A'],
        ];
    }

    #[DataProvider('modosValidosDeLaVariable')]
    public function test_criterio_19_con_la_variable_el_pedido_simulado_lleva_las_opciones_de_ese_modo(string $variable, string $modo): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => $variable]);
        $usuario = $this->jugadorConsentido();

        $this->preguntar($usuario)->assertOk();

        $this->assertCount(1, $this->llamadas);
        $this->afirmarModo($modo, $this->cuerpoEnviado());
        $this->assertSame($modo, $this->ultimaFila()->modo, 'Toda fila guarda el modo con que se hizo la llamada');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function modosInvalidosDeLaVariable(): array
    {
        return [
            'X' => ['X'],
            'D' => ['D'],
            'solo un espacio' => [' '],
            'varios espacios' => ['   '],
            'dos letras' => ['AB'],
            'numero' => ['1'],
            'palabra' => ['modo-c'],
        ];
    }

    #[DataProvider('modosInvalidosDeLaVariable')]
    public function test_criterio_19_con_un_valor_invalido_el_resultado_es_503_no_configurado_sin_fila_ni_llamada_y_no_cae_en_otro_modo(string $variable): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => $variable]);
        $usuario = $this->jugadorConsentido();

        $respuesta = $this->consultar($usuario);

        $json = $this->afirmarError($respuesta, 503, 'no_configurado', self::MSG_NO_CONFIGURADO);
        $this->afirmarSinClaveSiguiente($json);
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0], 'Un modo inválido nunca cae solo en otro modo.');
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function codigosDeEsquemaNoCumplido(): array
    {
        return ['400' => [400], '422' => [422]];
    }

    #[DataProvider('codigosDeEsquemaNoCumplido')]
    public function test_criterio_19_un_error_de_esquema_no_cumplido_en_modo_c_da_502_respuesta_invalida_cuenta_y_no_hay_segundo_pedido(int $codigo): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->jugadorConsentido();
        $clave = $this->uuid();
        $cuerpoDeError = ['result' => null, 'success' => false, 'errors' => [['message' => self::MSG_ESQUEMA_MARCADOR]], 'messages' => []];

        $respuesta = $this->preguntar($usuario, Http::response($cuerpoDeError, $codigo), ['clave_idempotencia' => $clave]);

        $json = $this->afirmarError($respuesta, 502, 'respuesta_invalida', self::MSG_INVALIDA);
        $this->afirmarConClaveSiguiente($json, $clave);
        $this->assertCount(1, $this->llamadas, 'No hay un segundo pedido en otro modo ni un reintento');
        $this->afirmarModo('C', $this->cuerpoEnviado());
        $fila = $this->ultimaFila();
        $this->assertSame('error', $fila->estado);
        $this->assertSame('json_mode_no_cumplido', $fila->categoria_error);
        $this->assertSame(1, (int) $fila->llamadas_enviadas);
        $this->assertSame('C', $fila->modo);
        $this->assertSame(['filas' => 1, 'llamadas' => 1], $this->conteo(), 'Cuenta en los topes');
        foreach ([(string) $respuesta->getContent(), $this->volcado(), (string) file_get_contents($logs)] as $donde) {
            $this->assertStringNotContainsString('MARCADOR-ESQUEMA-5512', $donde, 'El mensaje literal del proveedor no se guarda ni se muestra');
            $this->assertStringNotContainsString("JSON Mode couldn't be met", $donde);
        }

        // Y cuenta en los topes: con el tope del sitio en 1 no se puede volver a llamar.
        $this->conVariables(['ASISTENTE_TOPE_SITIO_DIA' => '1']);
        $this->simular();
        $this->afirmarError($this->consultar($usuario), 429, 'limite_sitio_dia');
        $this->assertCount(0, $this->llamadas);
    }

    // ---- Criterio 62 ----

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function modosDelAdministrador(): array
    {
        return [
            'A' => ['A', 'A'],
            'B' => ['B', 'B'],
            'C' => ['C', 'C'],
            'a minuscula' => ['a', 'A'],
            'b minuscula' => ['b', 'B'],
            'c minuscula' => ['c', 'C'],
        ];
    }

    #[DataProvider('modosDelAdministrador')]
    public function test_criterio_62_el_administrador_elige_el_modo_y_queda_en_la_fila_y_en_el_log(string $enviado, string $efectivo): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => $efectivo === 'A' ? 'C' : 'A']); // la variable dice otra cosa
        $logs = $this->capturarLogs();
        $admin = $this->administradorConsentido();

        $this->preguntar($admin, null, ['modo' => $enviado])->assertOk();

        $this->assertCount(1, $this->llamadas);
        $this->afirmarModo($efectivo, $this->cuerpoEnviado());
        $this->assertSame($efectivo, $this->ultimaFila()->modo);
        $eventos = $this->eventos($logs, 'asistente.consulta');
        $this->assertCount(1, $eventos);
        $this->assertSame($efectivo, $eventos[0]['modo']);
        $this->assertSame($efectivo, $eventos[0]['payload']['modo']);
        $this->assertTrue($eventos[0]['por_admin']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function modosInvalidosDelAdministrador(): array
    {
        return [
            'D' => ['D'],
            'vacio' => [''],
            'AB' => ['AB'],
            'numero' => ['1'],
            'lista' => [['A']],
        ];
    }

    #[DataProvider('modosInvalidosDelAdministrador')]
    public function test_criterio_62_un_modo_invalido_del_administrador_da_422_en_campos_modo_sin_fila_ni_llamada(mixed $modo): void
    {
        $admin = $this->administradorConsentido();

        $respuesta = $this->consultar($admin, $this->cuerpo(['modo' => $modo]));

        $json = $this->afirmarError($respuesta, 422, 'pedido_invalido');
        $this->assertSame(self::MSG_MODO, $json['campos']['modo'] ?? null);
        $this->afirmarSinClaveSiguiente($json);
        $this->afirmarNadaReservado(['filas' => 0, 'llamadas' => 0]);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function valoresDeModoDeUnJugador(): array
    {
        return [
            'B' => ['B'],
            'A' => ['A'],
            'D invalido' => ['D'],
            'vacio' => [''],
            'lista' => [['B']],
            'nulo' => [null],
        ];
    }

    #[DataProvider('valoresDeModoDeUnJugador')]
    public function test_criterio_62_para_un_jugador_el_modo_se_ignora_con_cualquier_valor_y_se_usa_la_variable(mixed $modo): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => 'C']);
        $logs = $this->capturarLogs();
        $jugador = $this->jugadorConsentido();

        $respuesta = $this->preguntar($jugador, null, ['modo' => $modo]);

        $respuesta->assertOk();
        $this->assertCount(1, $this->llamadas);
        $this->afirmarModo('C', $this->cuerpoEnviado());
        $this->assertSame('C', $this->ultimaFila()->modo);
        $this->assertFalse($this->eventos($logs, 'asistente.consulta')[0]['por_admin']);
    }

    public function test_criterio_62_un_jugador_con_la_variable_en_a_usa_a_aunque_pida_c(): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => 'A']);
        $jugador = $this->jugadorConsentido();

        $this->preguntar($jugador, null, ['modo' => 'C'])->assertOk();

        $this->afirmarModo('A', $this->cuerpoEnviado());
        $this->assertSame('A', $this->ultimaFila()->modo);
    }

    public function test_criterio_62_el_rol_sale_de_la_sesion_y_no_del_pedido(): void
    {
        $jugador = $this->jugadorConsentido();

        $respuesta = $this->preguntar($jugador, null, ['modo' => 'A', 'rol' => 'administrador', 'administrador' => true, 'por_admin' => true]);

        $respuesta->assertOk();
        $this->afirmarModo('C', $this->cuerpoEnviado());
    }

    public function test_criterio_62_un_administrador_con_modo_valido_funciona_aunque_la_variable_sea_invalida(): void
    {
        $this->conVariables(['ASISTENTE_MODO_MODELO' => 'X']);
        $admin = $this->administradorConsentido();
        $jugador = $this->jugadorConsentido();

        $this->preguntar($admin, null, ['modo' => 'B'])->assertOk();
        $this->afirmarModo('B', $this->cuerpoEnviado());
        $this->assertSame('B', $this->ultimaFila()->modo);

        // Sin modo en el pedido, el administrador depende de la variable inválida (503), igual que un jugador.
        $this->simular();
        $this->afirmarError($this->consultar($admin), 503, 'no_configurado');
        $this->afirmarError($this->consultar($jugador, $this->cuerpo(['modo' => 'B'])), 503, 'no_configurado');
        $this->assertCount(0, $this->llamadas);
        $this->assertSame(1, DB::table('consultas_asistente')->count(), 'Solo la consulta válida del administrador dejó fila');
    }

    public function test_criterio_62_el_modo_del_administrador_no_cambia_lo_que_se_valida_de_la_respuesta(): void
    {
        $admin = $this->administradorConsentido();

        // En cualquier modo, una cita inexistente es no_verificada.
        foreach (['A', 'B', 'C'] as $modo) {
            $respuesta = $this->preguntar($admin, self::cloudflare(self::contenido(self::RESPUESTA_ARTICULO_2, [2, 99])), ['modo' => $modo]);

            $respuesta->assertOk();
            $this->assertSame('no_verificada', $respuesta->json('tipo'), "Modo {$modo}");
        }
    }
}
