<?php

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use PDO;
use RuntimeException;

/**
 * Protege la base y le da a las pruebas un esquema propio de PostgreSQL.
 *
 * Las pruebas nunca tocan las tablas de la base: crean un esquema temporal (pt_<hora>_<azar>),
 * migran ahí, lo vacían antes de cada prueba y lo borran al terminar el proceso.
 */
final class BaseDePruebas
{
    private static ?string $esquema = null;

    private static bool $migrado = false;

    /**
     * Solo estas bases son de pruebas: portal_pruebas, ci_base (la del CI) o una que termine en _pruebas.
     */
    public static function nombreEsDePruebas(string $nombre): bool
    {
        return preg_match('/^(portal_pruebas|ci_base|[a-z0-9_]+_pruebas)$/D', $nombre) === 1;
    }

    /**
     * Frena con un error claro si el entorno o la base no son de pruebas.
     * No abre ninguna conexión: la conexión de Laravel es perezosa.
     *
     * @param  list<string>  $entornos
     */
    public static function proteger(Application $app, array $entornos = ['testing']): void
    {
        $entorno = (string) $app->environment();
        if (! in_array($entorno, $entornos, true)) {
            throw new RuntimeException("Entorno no permitido para las pruebas: {$entorno}.");
        }

        $conexion = $app->make('db')->connection();
        if ($conexion->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Las pruebas usan PostgreSQL: la conexión por defecto no es pgsql.');
        }

        $nombre = (string) $conexion->getDatabaseName();
        if (! self::nombreEsDePruebas($nombre)) {
            throw new RuntimeException("La base «{$nombre}» no es de pruebas (portal_pruebas, ci_base o *_pruebas). Se frena.");
        }
    }

    /**
     * Nombre del esquema ya creado (falla si todavía no existe).
     */
    public static function esquemaActual(): string
    {
        if (self::$esquema === null) {
            throw new RuntimeException('El esquema de pruebas todavía no se creó.');
        }

        return self::$esquema;
    }

    /**
     * Crea (una vez por proceso) el esquema temporal y lo borra al terminar.
     */
    public static function esquema(Application $app): string
    {
        if (self::$esquema === null) {
            $config = $app->make('db')->connection()->getConfig();
            $pdo = self::pdo($config);
            self::borrarEsquemasViejos($pdo);

            $nombre = 'pt_'.time().'_'.bin2hex(random_bytes(3));
            $pdo->exec('CREATE SCHEMA '.$nombre);
            self::$esquema = $nombre;

            register_shutdown_function(static function () use ($config, $nombre): void {
                try {
                    self::pdo($config)->exec('DROP SCHEMA IF EXISTS '.$nombre.' CASCADE');
                } catch (\Throwable) {
                    // Si no se puede borrar, la próxima corrida lo limpia por antigüedad.
                }
            });
        }

        return self::$esquema;
    }

    /**
     * Hace que la conexión de la aplicación use solo el esquema de pruebas.
     */
    public static function aplicarEsquema(Application $app, string $esquema): void
    {
        $nombre = $app->make('config')->get('database.default');
        $app->make('config')->set("database.connections.{$nombre}.search_path", $esquema);
        $app->make('db')->purge($nombre);
    }

    /**
     * Esquema propio, migraciones (solo la primera vez del proceso) y tablas vacías.
     */
    public static function preparar(Application $app): void
    {
        self::aplicarEsquema($app, self::esquema($app));

        if (! self::$migrado) {
            $app->make(Kernel::class)->call('migrate', ['--force' => true]);
            self::$migrado = true;
        }

        self::vaciar($app);
    }

    public static function vaciar(Application $app): void
    {
        $tablas = self::tablas($app);
        if ($tablas === []) {
            return;
        }

        $lista = implode(', ', array_map(fn (string $t) => self::$esquema.'."'.$t.'"', $tablas));
        $app->make('db')->connection()->statement("TRUNCATE TABLE {$lista} RESTART IDENTITY CASCADE");
    }

    /**
     * @return list<string>
     */
    public static function tablas(Application $app): array
    {
        $filas = $app->make('db')->connection()->select(
            "select tablename from pg_tables where schemaname = ? and tablename <> 'migrations' order by tablename",
            [self::$esquema]
        );

        return array_map(fn ($fila) => $fila->tablename, $filas);
    }

    /**
     * @return list<string>
     */
    public static function columnas(Application $app, string $tabla): array
    {
        $filas = $app->make('db')->connection()->select(
            'select column_name from information_schema.columns where table_schema = ? and table_name = ? order by ordinal_position',
            [self::$esquema, $tabla]
        );

        return array_map(fn ($fila) => $fila->column_name, $filas);
    }

    /**
     * Todo lo guardado en las tablas, como texto. En las sesiones también va el contenido decodificado.
     *
     * @param  list<string>|null  $solo
     */
    public static function volcar(Application $app, ?array $solo = null): string
    {
        $conexion = $app->make('db')->connection();
        $texto = '';

        foreach (self::tablas($app) as $tabla) {
            if ($solo !== null && ! in_array($tabla, $solo, true)) {
                continue;
            }

            foreach ($conexion->select('select * from '.self::$esquema.'."'.$tabla.'"') as $fila) {
                $fila = (array) $fila;
                if ($tabla === 'sessions' && isset($fila['payload'])) {
                    $fila['payload_decodificado'] = base64_decode((string) $fila['payload']);
                }
                $texto .= json_encode($fila, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
            }
        }

        return $texto;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function pdo(array $config): PDO
    {
        $host = is_array($config['host'] ?? null) ? $config['host'][0] : ($config['host'] ?? '127.0.0.1');
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, $config['port'] ?? 5432, $config['database']);
        if (! empty($config['sslmode'])) {
            $dsn .= ';sslmode='.$config['sslmode'];
        }

        return new PDO($dsn, $config['username'] ?? null, $config['password'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * Borra solo esquemas con el formato de este archivo y de más de dos horas (restos de corridas cortadas).
     */
    private static function borrarEsquemasViejos(PDO $pdo): void
    {
        $nombres = $pdo->query("select nspname from pg_namespace where nspname ~ '^pt_[0-9]+_[0-9a-f]{6}$'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($nombres as $nombre) {
            $hora = (int) explode('_', $nombre)[1];
            if ($hora < time() - 7200) {
                $pdo->exec('DROP SCHEMA IF EXISTS '.$nombre.' CASCADE');
            }
        }
    }
}
