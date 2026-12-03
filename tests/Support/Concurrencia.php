<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Lanza procesos PHP separados (cada uno con su conexión a PostgreSQL) y los suelta a la vez.
 *
 * Cada hijo (tests/Support/hijo.php) arma la aplicación, prepara sus pedidos, avisa "LISTO" y
 * espera "IR" por la entrada estándar. Cuando todos están listos, se les manda "IR" juntos.
 * Los datos de la base viajan solo por variables de entorno del hijo: no se escriben en archivos
 * ni salen en mensajes.
 */
final class Concurrencia
{
    /**
     * @param  'http'|'artisan'  $modo
     * @param  list<array<string, mixed>>  $trabajos  Un trabajo por proceso.
     * @param  array<string, string|false>  $entornoExtra  false quita la variable del hijo.
     * @return list<array{salida: array<string, mixed>, errores: string, codigo: int|null}>
     */
    public static function ejecutar(Application $app, string $modo, array $trabajos, array $entornoExtra = [], int $limite = 150): array
    {
        // Lo que pide la prueba (por ejemplo CACHE_STORE=database para el límite por IP) gana sobre la base.
        $entorno = $entornoExtra + self::entorno($app);
        $script = __DIR__.'/hijo.php';
        $raiz = dirname(__DIR__, 2);
        $clave = (string) ($app->make('db')->connection()->getConfig('password') ?? '');

        /** @var list<array{0: Process, 1: InputStream}> $procesos */
        $procesos = [];
        foreach ($trabajos as $trabajo) {
            $entrada = new InputStream;
            $proceso = new Process([PHP_BINARY, '-d', 'display_errors=0', '-d', 'memory_limit=256M', $script, $modo], $raiz, $entorno, null, $limite);
            $proceso->setInput($entrada);
            $proceso->start();
            $entrada->write(json_encode($trabajo, JSON_UNESCAPED_UNICODE)."\n");
            $procesos[] = [$proceso, $entrada];
        }

        // Esperar a que todos estén listos (sin pausas fijas largas).
        $vence = microtime(true) + 90;
        while (true) {
            $listos = 0;
            foreach ($procesos as $indice => [$proceso]) {
                if (str_contains($proceso->getOutput(), 'LISTO')) {
                    $listos++;
                } elseif (! $proceso->isRunning()) {
                    self::detener($procesos);
                    throw new RuntimeException("El proceso {$indice} terminó antes de estar listo (código {$proceso->getExitCode()}). ".self::resumen($proceso, $clave));
                }
            }
            if ($listos === count($procesos)) {
                break;
            }
            if (microtime(true) > $vence) {
                self::detener($procesos);
                throw new RuntimeException('Los procesos no estuvieron listos a tiempo.');
            }
            usleep(10_000);
        }

        // Soltar todos juntos.
        foreach ($procesos as [, $entrada]) {
            $entrada->write("IR\n");
        }
        foreach ($procesos as [, $entrada]) {
            $entrada->close();
        }

        $resultados = [];
        foreach ($procesos as [$proceso]) {
            $proceso->wait();
            $salida = [];
            foreach (array_reverse(preg_split('/\R/', trim($proceso->getOutput())) ?: []) as $linea) {
                if (str_starts_with($linea, '{')) {
                    $salida = json_decode($linea, true) ?: [];
                    break;
                }
            }
            $resultados[] = ['salida' => $salida, 'errores' => $proceso->getErrorOutput(), 'codigo' => $proceso->getExitCode()];
        }

        return $resultados;
    }

    /**
     * @return array<string, string>
     */
    private static function entorno(Application $app): array
    {
        $config = $app->make('db')->connection()->getConfig();
        $host = is_array($config['host'] ?? null) ? $config['host'][0] : ($config['host'] ?? '127.0.0.1');

        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_KEY' => (string) $app->make('config')->get('app.key'),
            'DB_CONNECTION' => (string) $app->make('config')->get('database.default'),
            'DB_URL' => '',
            'DB_HOST' => (string) $host,
            'DB_PORT' => (string) ($config['port'] ?? 5432),
            'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => (string) ($config['username'] ?? ''),
            'DB_PASSWORD' => (string) ($config['password'] ?? ''),
            'PT_ESQUEMA' => BaseDePruebas::esquemaActual(),
            'SESSION_DRIVER' => 'database',
            'SESSION_SECURE_COOKIE' => 'false',
            'CACHE_STORE' => 'array',
            'BCRYPT_ROUNDS' => '4',
            'LOG_CHANNEL' => 'stderr',
            'LOG_LEVEL' => 'info',
            'QUEUE_CONNECTION' => 'sync',
            'SESION_TOPE_IP_MINUTO' => '10',
            'MAIL_MAILER' => 'array',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
            'NIGHTWATCH_ENABLED' => 'false',
        ];
    }

    /**
     * @param  list<array{0: Process, 1: InputStream}>  $procesos
     */
    private static function detener(array $procesos): void
    {
        foreach ($procesos as [$proceso]) {
            $proceso->stop(0);
        }
    }

    /**
     * Resumen corto del error de un hijo, sin la clave de la base.
     */
    private static function resumen(Process $proceso, string $clave): string
    {
        $texto = substr($proceso->getErrorOutput().$proceso->getOutput(), 0, 300);

        return $clave === '' ? $texto : str_replace($clave, '***', $texto);
    }
}
