<?php

namespace Tests\Feature\PruebaIa;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\BaseDePruebas;

/**
 * Lanza procesos PHP separados (cada uno con su propia conexión a PostgreSQL) para probar la simultaneidad
 * de la prueba de IA. Es el mismo protocolo que Tests\Support\Concurrencia (LISTO / IR), pero con
 * hijo_prueba_ia.php, que simula la IA adentro (nunca llama a Cloudflare) y permite "esperar" en la llamada.
 */
final class GrupoDeHijos
{
    /** @var list<array{0: Process, 1: InputStream}> */
    private array $procesos = [];

    private string $clave;

    public function __construct(private readonly Application $app)
    {
        $this->clave = (string) ($app->make('db')->connection()->getConfig('password') ?? '');
    }

    /**
     * Arranca un proceso por trabajo y espera a que todos estén listos (ya con sesión y página cargada).
     *
     * @param  list<array<string, mixed>>  $trabajos
     */
    public function iniciar(array $trabajos, int $limite = 150): void
    {
        $entorno = $this->entorno();
        $script = __DIR__.'/hijo_prueba_ia.php';
        $raiz = dirname(__DIR__, 3);

        foreach ($trabajos as $trabajo) {
            $entrada = new InputStream;
            $proceso = new Process([PHP_BINARY, '-d', 'display_errors=0', '-d', 'memory_limit=256M', $script], $raiz, $entorno, null, $limite);
            $proceso->setInput($entrada);
            $proceso->start();
            $entrada->write(json_encode($trabajo, JSON_UNESCAPED_UNICODE)."\n");
            $this->procesos[] = [$proceso, $entrada];
        }

        $vence = microtime(true) + 90;
        while (true) {
            $listos = 0;
            foreach ($this->procesos as $indice => [$proceso]) {
                if (str_contains($proceso->getOutput(), 'LISTO')) {
                    $listos++;
                } elseif (! $proceso->isRunning()) {
                    $this->detener();
                    throw new RuntimeException("El proceso {$indice} terminó antes de estar listo (código {$proceso->getExitCode()}). ".$this->resumen($proceso));
                }
            }
            if ($listos === count($this->procesos)) {
                return;
            }
            if (microtime(true) > $vence) {
                $this->detener();
                throw new RuntimeException('Los procesos no estuvieron listos a tiempo.');
            }
            usleep(10_000);
        }
    }

    /**
     * Suelta a todos los procesos a la vez.
     */
    public function soltar(): void
    {
        foreach ($this->procesos as [, $entrada]) {
            $entrada->write("IR\n");
        }
        foreach ($this->procesos as [, $entrada]) {
            $entrada->close();
        }
    }

    /**
     * Espera a que termine cada proceso y devuelve lo que informó.
     *
     * @return list<array{resultado: array<string, mixed>, errores: string, codigo: int|null}>
     */
    public function terminar(): array
    {
        $salidas = [];
        foreach ($this->procesos as [$proceso]) {
            $proceso->wait();
            $resultado = [];
            foreach (array_reverse(preg_split('/\R/', trim($proceso->getOutput())) ?: []) as $linea) {
                if (str_starts_with($linea, '{')) {
                    $resultado = (json_decode($linea, true) ?: [])['resultado'] ?? [];
                    break;
                }
            }
            $salidas[] = ['resultado' => $resultado, 'errores' => $this->enmascarar(substr($proceso->getErrorOutput(), 0, 300)), 'codigo' => $proceso->getExitCode()];
        }
        $this->procesos = [];

        return $salidas;
    }

    /**
     * Espera (sin pausas fijas) a que exista un archivo; falla si pasa el límite o si un proceso muere antes.
     */
    public function esperarArchivo(string $ruta, int $segundos = 60): void
    {
        $vence = microtime(true) + $segundos;
        while (! is_file($ruta)) {
            foreach ($this->procesos as $indice => [$proceso]) {
                if (! $proceso->isRunning()) {
                    throw new RuntimeException("El proceso {$indice} terminó antes de llegar a la llamada simulada (código {$proceso->getExitCode()}). ".$this->resumen($proceso));
                }
            }
            if (microtime(true) > $vence) {
                throw new RuntimeException('La llamada simulada no llegó a tiempo.');
            }
            usleep(10_000);
        }
    }

    public function detener(): void
    {
        foreach ($this->procesos as [$proceso]) {
            if ($proceso->isRunning()) {
                $proceso->stop(0);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function entorno(): array
    {
        $config = $this->app->make('db')->connection()->getConfig();
        $host = is_array($config['host'] ?? null) ? $config['host'][0] : ($config['host'] ?? '127.0.0.1');

        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_KEY' => (string) $this->app->make('config')->get('app.key'),
            'DB_CONNECTION' => (string) $this->app->make('config')->get('database.default'),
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
            'MAIL_MAILER' => 'array',
            'PULSE_ENABLED' => 'false',
            'TELESCOPE_ENABLED' => 'false',
            'NIGHTWATCH_ENABLED' => 'false',
        ];
    }

    private function resumen(Process $proceso): string
    {
        return $this->enmascarar(substr($proceso->getErrorOutput().$proceso->getOutput(), 0, 300));
    }

    private function enmascarar(string $texto): string
    {
        return $this->clave === '' ? $texto : str_replace($this->clave, '***', $texto);
    }
}
