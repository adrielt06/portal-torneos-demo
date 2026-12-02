<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Criterio 14 de estado-y-logs.md: configuración del contenedor (docker/). Solo lee archivos.
 * El criterio 15 (migración fallida y arranque sin cuentas) necesita la imagen de Docker:
 * se prueba en el CI (migración fallida) o a mano (cuentas_prueba: error); no se simula acá.
 */
class ContenedorTest extends TestCase
{
    /**
     * Líneas sin comentarios ni vacías.
     *
     * @return list<string>
     */
    private function lineasActivas(string $archivo): array
    {
        $ruta = dirname(__DIR__, 2).'/docker/'.$archivo;
        $this->assertFileExists($ruta);
        $lineas = array_map('trim', file($ruta, FILE_IGNORE_NEW_LINES) ?: []);

        return array_values(array_filter($lineas, fn (string $l) => $l !== '' && $l[0] !== '#' && $l[0] !== ';'));
    }

    public function test_estado_14_apache_no_tiene_registro_de_accesos(): void
    {
        $lineas = $this->lineasActivas('apache.conf');

        $this->assertNotEmpty($lineas);
        foreach ($lineas as $linea) {
            $this->assertDoesNotMatchRegularExpression('/^(CustomLog|TransferLog|AccessLog|LogFormat)\b/i', $linea, 'El registro de accesos guarda IP y cadena de consulta');
        }
    }

    public function test_estado_14_apache_registra_errores_a_stderr_en_nivel_warn_sin_la_ip_del_cliente(): void
    {
        $lineas = $this->lineasActivas('apache.conf');

        $errorLog = array_values(array_filter($lineas, fn (string $l) => preg_match('/^ErrorLog\s/i', $l) === 1));
        $this->assertCount(1, $errorLog);
        $this->assertMatchesRegularExpression('#^ErrorLog\s+"?(/proc/self/fd/2|/dev/stderr)"?$#i', $errorLog[0], 'A stderr');

        $formato = array_values(array_filter($lineas, fn (string $l) => preg_match('/^ErrorLogFormat\s/i', $l) === 1));
        $this->assertCount(1, $formato, 'Formato propio de errores: el de defecto trae [client %a]');
        $this->assertDoesNotMatchRegularExpression('/%(\{[^}]*\})?[aAh]|client/i', $formato[0], 'El formato no incluye la IP del cliente');

        $nivel = array_values(array_filter($lineas, fn (string $l) => preg_match('/^LogLevel\s/i', $l) === 1));
        $this->assertCount(1, $nivel);
        $this->assertMatchesRegularExpression('/^LogLevel\s+warn$/i', $nivel[0]);
    }

    public function test_estado_14_php_no_muestra_errores_en_la_respuesta(): void
    {
        $contenido = implode("\n", $this->lineasActivas('php.ini'));

        $this->assertMatchesRegularExpression('/^display_errors\s*=\s*(Off|0|false)$/mi', $contenido);
        $this->assertMatchesRegularExpression('/^display_startup_errors\s*=\s*(Off|0|false)$/mi', $contenido);
        $this->assertMatchesRegularExpression('/^html_errors\s*=\s*(Off|0|false)$/mi', $contenido);
    }

    public function test_estado_14_los_scripts_de_inicio_no_usan_traza_ni_imprimen_variables(): void
    {
        $lineas = $this->lineasActivas('start.sh');
        $this->assertNotEmpty($lineas);

        foreach ($lineas as $linea) {
            $this->assertDoesNotMatchRegularExpression('/^set\s+(-[a-zA-Z]*x|.*xtrace)|\b(ba)?sh\s+-[a-z]*x|\bPS4=/', $linea, "Modo de traza: {$linea}");
            $this->assertDoesNotMatchRegularExpression('/(^|[;&|(]\s*)(env|printenv)(\s|$|;|\))|export\s+-p|declare\s+-[a-z]*[xp]|^set\s*$/', $linea, "Imprime variables: {$linea}");
            if (preg_match('/^(echo|printf|fail|cat)\b/', $linea) === 1) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\$\{?(DB_URL|APP_KEY|PGPASSWORD|DB_PASSWORD|DB_USERNAME|APP_URL|CUENTA_\w+|WORKERS_AI_\w+)/',
                    $linea,
                    "Imprime una variable secreta: {$linea}"
                );
                if (! str_contains($linea, '|')) {
                    $this->assertDoesNotMatchRegularExpression('/\$\{?out\b/', $linea, "Reenvía la salida de un comando: {$linea}");
                }
            }
        }
    }

    public function test_estado_14_los_scripts_de_inicio_no_reenvian_la_salida_de_artisan(): void
    {
        $artisan = array_values(array_filter($this->lineasActivas('start.sh'), fn (string $l) => str_contains($l, 'artisan')));

        $this->assertNotEmpty($artisan, 'El script ejecuta artisan (migraciones y cuentas de prueba)');
        foreach ($artisan as $linea) {
            $this->assertTrue(
                str_contains($linea, '>/dev/null') || str_contains($linea, '$('),
                "La salida de artisan debe descartarse o capturarse: {$linea}"
            );
        }
    }
}
