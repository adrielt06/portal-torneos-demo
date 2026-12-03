<?php

namespace Tests\Feature\Asistente;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\BaseDePruebas;

/**
 * Lanza procesos PHP separados (cada uno con su propia conexión a PostgreSQL) para probar la simultaneidad del
 * asistente. Mismo protocolo que Tests\Support\Concurrencia (LISTO / IR), con hijo_asistente.php, que simula la IA
 * adentro (nunca llama a Cloudflare) y puede "esperar" en la llamada simulada.
 *
 * Los datos de la base viajan solo por variables de entorno del hijo; las salidas de error se muestran sin la clave.
 */
final class GrupoDeProcesos
{
    /** @var list<array{0: Process, 1: InputStream}> */
    private array $procesos = [];

    private string $clave;

    /**
     * @param  array<string, string>  $entornoExtra  Variables de entorno de los hijos (por ejemplo, ASISTENTE_TOPE_SITIO_DIA).
     */
    public function __construct(private readonly Application $app, private readonly array $entornoExtra = [], private readonly string $archivoHijo = 'hijo_asistente.php')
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
        // Las variables de la prueba van primero: reemplazan a las de base.
        $entorno = $this->entornoExtra + $this->entorno();
        $script = __DIR__.'/'.$this->archivoHijo;
        $raiz = dirname(__DIR__, 3);

        foreach ($trabajos as $trabajo) {
            $entrada = new InputStream;
            $proceso = new Process([PHP_BINARY, '-d', 'display_errors=0', '-d', 'memory_limit=256M', $script], $raiz, $entorno, null, $limite);
            $proceso->setInput($entrada);
            $proceso->start();
            $entrada->write(json_encode($trabajo, JSON_UNESCAPED_UNICODE)."\n");
            $this->procesos[] = [$proceso, $entrada];
        }

        $vence = microtime(true) + 120;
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
     * Cuántos procesos ya terminaron.
     */
    public function cantidadTerminados(): int
    {
        $terminados = 0;
        foreach ($this->procesos as [$proceso]) {
            if (! $proceso->isRunning()) {
                $terminados++;
            }
        }

        return $terminados;
    }

    /**
     * Espera (sin pausas fijas) a que se cumpla una condición; falla si pasa el límite.
     *
     * @param  callable(self): bool  $condicion
     */
    public function esperarQue(callable $condicion, string $queSeEspera, int $segundos = 90): void
    {
        $vence = microtime(true) + $segundos;
        while (! $condicion($this)) {
            if (microtime(true) > $vence) {
                $this->detener();
                throw new RuntimeException("Se agotó el tiempo esperando: {$queSeEspera}.");
            }
            usleep(10_000);
        }
    }

    /**
     * Espera a que exista un archivo; falla si pasa el límite o si TODOS los procesos terminaron sin crearlo.
     * Que algunos terminen antes (los que pierden y reciben 409) es normal.
     */
    public function esperarArchivo(string $ruta, int $segundos = 90): void
    {
        $vence = microtime(true) + $segundos;
        while (! is_file($ruta)) {
            $corriendo = 0;
            foreach ($this->procesos as [$proceso]) {
                if ($proceso->isRunning()) {
                    $corriendo++;
                }
            }
            if ($corriendo === 0 && ! is_file($ruta)) {
                $detalle = '';
                foreach ($this->procesos as $indice => [$proceso]) {
                    $detalle .= " [proceso {$indice}, código {$proceso->getExitCode()}: ".$this->resumen($proceso).']';
                    if (strlen($detalle) > 600) {
                        break;
                    }
                }
                throw new RuntimeException('Todos los procesos terminaron sin llegar a la llamada simulada.'.$detalle);
            }
            if (microtime(true) > $vence) {
                $this->detener();
                throw new RuntimeException('La llamada simulada no llegó a tiempo.');
            }
            usleep(10_000);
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
            $salidas[] = [
                'resultado' => $resultado,
                'errores' => $this->enmascarar(substr($proceso->getErrorOutput(), 0, 300)),
                'codigo' => $proceso->getExitCode(),
                // Salida de error completa (los logs JSON del hijo), para contar eventos.
                'stderr' => $this->enmascarar($proceso->getErrorOutput()),
            ];
        }
        $this->procesos = [];

        return $salidas;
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
            'ASISTENTE_HABILITADO' => 'true',
            'ASISTENTE_CONSENTIMIENTO_VERSION' => 'v1',
            'ASISTENTE_TOPE_CUENTA_HORA' => '20',
            'ASISTENTE_TOPE_CUENTA_DIA' => '10',
            'ASISTENTE_TOPE_ADMIN_HORA' => '60',
            'ASISTENTE_TOPE_ADMIN_DIA' => '60',
            'ASISTENTE_TOPE_SITIO_DIA' => '100',
            'ASISTENTE_TOPE_SITIO_MES' => '1000',
            'ASISTENTE_TOPE_IP_HORA' => '30',
            'SESION_TOPE_IP_MINUTO' => '10',
            'WORKERS_AI_ACCOUNT_ID' => 'cuenta-ficticia',
            'WORKERS_AI_TOKEN' => 'token-ficticio',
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
