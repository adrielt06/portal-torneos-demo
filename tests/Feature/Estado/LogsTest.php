<?php

namespace Tests\Feature\Estado;

use App\Models\User;
use Database\Factories\UserFactory;
use Tests\Concerns\ConNavegador;
use Tests\TestCase;

/**
 * Criterio 11 de estado-y-logs.md (formato) y sección 10 de sesion.md (eventos de sesión).
 */
class LogsTest extends TestCase
{
    use ConNavegador;

    /**
     * Campos propios permitidos por evento (además de ts, nivel, evento y solicitud).
     *
     * @return array<string, list<string>>
     */
    private function permitidos(): array
    {
        return [
            'http.solicitud' => ['metodo', 'ruta', 'http', 'ms'],
            'sesion.registro' => ['resultado', 'motivo', 'usuario'],
            'sesion.ingreso' => ['resultado', 'motivo', 'usuario'],
            'sesion.salida' => ['resultado', 'motivo', 'usuario'],
            'estado.consulta' => ['base', 'ms', 'reutilizado'],
            'error.excepcion' => ['clase', 'archivo', 'linea'],
            'app.arranque' => ['cuentas_prueba', 'ms'],
        ];
    }

    public function test_estado_11_cada_linea_de_log_es_json_de_una_sola_linea_con_los_campos_comunes(): void
    {
        $this->archivoDeEstado();
        $logs = $this->capturarLogs();
        $cabeceras = ['X-Request-Id' => 'cabecera-del-cliente-99', 'X-Solicitud' => 'cabecera-del-cliente-98'];

        foreach (['/', '/registro', '/ingreso', '/reglas-de-uso', '/estado'] as $ruta) {
            $this->withHeaders($cabeceras)->get($ruta);
        }
        $this->get('/ruta-que-no-existe/valor-real-777?clave=VALOR-SECRETO-DE-CONSULTA');
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']), [], $cabeceras);
        $this->enviar('/ingreso', ['correo' => 'nadie@ejemplo.test', 'contrasena' => 'clave-equivocada-1'], [], $cabeceras);

        $crudo = (string) file_get_contents($logs);
        $lineas = $this->lineasDeLog($logs);
        $this->assertNotEmpty($lineas);
        $this->assertTrue(mb_check_encoding($crudo, 'UTF-8'), 'UTF-8 válido');

        foreach ($lineas as $linea) {
            foreach (['ts', 'nivel', 'evento', 'solicitud'] as $campo) {
                $this->assertArrayHasKey($campo, $linea, "Falta {$campo} en ".json_encode($linea['evento'] ?? '?'));
            }
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|\+00:00)$/', $linea['ts'], 'ts en UTC, ISO 8601');
            $this->assertContains($linea['nivel'], ['info', 'warning', 'error']);
            $this->assertIsString($linea['solicitud']);
            $this->assertNotSame('', $linea['solicitud']);

            $evento = $linea['evento'];
            if (str_starts_with($evento, 'ia.')) {
                continue;
            }
            $this->assertArrayHasKey($evento, $this->permitidos(), "Evento desconocido: {$evento}");
            $this->assertEmpty(
                array_diff(array_keys($linea), ['ts', 'nivel', 'evento', 'solicitud'], $this->permitidos()[$evento]),
                "Campos fuera de la lista permitida en {$evento}"
            );
        }

        $this->assertStringNotContainsString('VALOR-SECRETO-DE-CONSULTA', $crudo, 'Sin cadenas de consulta');
        $this->assertStringNotContainsString('valor-real-777', $crudo, 'Sin rutas con valores reales');
        $this->assertStringNotContainsString('cabecera-del-cliente', $crudo, 'La solicitud nunca sale de un encabezado del cliente');
    }

    public function test_estado_11_http_solicitud_trae_metodo_ruta_plantilla_codigo_y_duracion(): void
    {
        $this->archivoDeEstado();
        $logs = $this->capturarLogs();

        $this->get('/registro?x=1');
        $this->get('/ruta-que-no-existe/12345');
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']));

        $eventos = $this->eventos($logs, 'http.solicitud');
        $this->assertCount(3, $eventos);
        $this->assertSame(['GET', '/registro', 200], [$eventos[0]['metodo'], $eventos[0]['ruta'], $eventos[0]['http']]);
        $this->assertSame(['GET', 'desconocida', 404], [$eventos[1]['metodo'], $eventos[1]['ruta'], $eventos[1]['http']]);
        $this->assertSame(['POST', '/registro', 302], [$eventos[2]['metodo'], $eventos[2]['ruta'], $eventos[2]['http']]);
        foreach ($eventos as $evento) {
            $this->assertIsNumeric($evento['ms']);
            $this->assertGreaterThanOrEqual(0, $evento['ms']);
        }
    }

    public function test_estado_11_cada_pedido_tiene_su_propio_identificador_compartido_por_sus_eventos(): void
    {
        $logs = $this->capturarLogs();

        $this->get('/reglas-de-uso');
        $this->get('/reglas-de-uso');
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']));

        $http = $this->eventos($logs, 'http.solicitud');
        $this->assertCount(3, $http);
        $this->assertCount(3, array_unique(array_column($http, 'solicitud')), 'Un identificador distinto por pedido');
        $registro = $this->eventos($logs, 'sesion.registro');
        $this->assertCount(1, $registro);
        $this->assertSame($http[2]['solicitud'], $registro[0]['solicitud'], 'Los eventos del mismo pedido comparten el identificador');
    }

    public function test_estado_03_los_pedidos_a_salud_no_agregan_lineas_al_log(): void
    {
        $logs = $this->capturarLogs();
        $this->get('/reglas-de-uso');
        $antes = (string) file_get_contents($logs);
        $this->assertNotSame('', $antes, 'Los demás pedidos sí dejan su línea');

        $this->get('/salud')->assertOk();
        $this->get('/salud')->assertOk();

        $this->assertSame($antes, (string) file_get_contents($logs));
    }

    public function test_sesion_10_los_eventos_de_registro_traen_resultado_motivo_y_usuario_solo_con_exito(): void
    {
        $this->congelar('2026-12-01 12:00:00');
        $logs = $this->capturarLogs();

        $this->enviar('/registro', $this->datosRegistro())->assertRedirect('/');
        $this->enviar('/registro', $this->datosRegistro(['correo' => 'menor@ejemplo.test', 'apodo' => 'Persona Menor', 'fecha_nacimiento' => '2015-01-01']));
        $this->enviar('/registro', $this->datosRegistro(['correo' => 'otro@example.com', 'apodo' => 'Persona Otro Dominio']));
        $this->enviar('/registro', $this->datosRegistro(['correo' => 'corto@ejemplo.test', 'apodo' => 'x']));
        $this->enviar('/registro', $this->datosRegistro(['apodo' => 'Repetida']));

        $eventos = $this->eventos($logs, 'sesion.registro');
        $this->assertCount(5, $eventos);
        $usuario = User::where('correo', 'jugadora.ficticia@ejemplo.test')->firstOrFail();

        $this->assertSame('ok', $eventos[0]['resultado']);
        $this->assertSame($usuario->id, $eventos[0]['usuario']);
        $this->assertSame(['rechazado', 'edad'], [$eventos[1]['resultado'], $eventos[1]['motivo']]);
        $this->assertSame(['rechazado', 'dominio'], [$eventos[2]['resultado'], $eventos[2]['motivo']]);
        $this->assertSame(['rechazado', 'validacion'], [$eventos[3]['resultado'], $eventos[3]['motivo']]);
        $this->assertSame('duplicado', $eventos[4]['motivo']);
        $this->assertContains($eventos[4]['resultado'], ['rechazado', 'fallido']);
        foreach (array_slice($eventos, 1) as $evento) {
            $this->assertArrayNotHasKey('usuario', $evento, 'El número de usuario solo va con éxito');
        }
    }

    public function test_sesion_10_los_eventos_de_ingreso_y_salida_traen_resultado_motivo_y_usuario(): void
    {
        $logs = $this->capturarLogs();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => 'clave-equivocada-1']);
        $this->enviar('/ingreso', ['correo' => 'persona@ejemplo.test', 'contrasena' => UserFactory::CLAVE_DE_PRUEBA])->assertRedirect('/');
        $this->enviar('/salida')->assertRedirect('/');

        $ingresos = $this->eventos($logs, 'sesion.ingreso');
        $this->assertCount(2, $ingresos);
        $this->assertSame(['fallido', 'credenciales'], [$ingresos[0]['resultado'], $ingresos[0]['motivo']]);
        $this->assertArrayNotHasKey('usuario', $ingresos[0]);
        $this->assertSame('ok', $ingresos[1]['resultado']);
        $this->assertSame($usuario->id, $ingresos[1]['usuario']);
        $this->assertCount(1, $this->eventos($logs, 'sesion.salida'));
    }

    public function test_sesion_10_los_bloqueos_se_registran_con_su_motivo(): void
    {
        $this->congelar();
        $logs = $this->capturarLogs();
        $usuario = $this->usuario(['correo' => 'persona@ejemplo.test']);

        for ($i = 0; $i < 11; $i++) {
            $this->enviar('/ingreso', ['correo' => $usuario->correo, 'contrasena' => 'clave-equivocada-1']);
        }
        for ($i = 0; $i < 31; $i++) {
            $this->enviar('/registro', $this->datosRegistro(['apodo' => 'x']));
        }

        $bloqueos = array_values(array_filter(
            [...$this->eventos($logs, 'sesion.ingreso'), ...$this->eventos($logs, 'sesion.registro')],
            fn ($e) => ($e['resultado'] ?? null) === 'bloqueado'
        ));
        $this->assertEqualsCanonicalizing(
            ['limite_ingreso_correo', 'limite_registro'],
            array_column($bloqueos, 'motivo')
        );
        foreach ($bloqueos as $bloqueo) {
            $this->assertArrayNotHasKey('usuario', $bloqueo);
        }
    }

    public function test_sesion_10_el_bloqueo_del_tope_global_de_ingresos_se_registra(): void
    {
        $this->congelar();
        $logs = $this->capturarLogs();

        for ($i = 0; $i < 101; $i++) {
            $this->enviar('/ingreso', ['correo' => "nadie{$i}@ejemplo.test", 'contrasena' => 'clave-equivocada-1']);
        }

        $bloqueados = array_filter($this->eventos($logs, 'sesion.ingreso'), fn ($e) => $e['resultado'] === 'bloqueado');
        $this->assertCount(1, $bloqueados);
        $this->assertSame('limite_ingreso_global', array_values($bloqueados)[0]['motivo']);
    }
}
