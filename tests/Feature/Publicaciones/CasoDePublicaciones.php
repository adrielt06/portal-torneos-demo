<?php

namespace Tests\Feature\Publicaciones;

use App\Models\Torneo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PanelAdministrador\CasoDePanel;
use Tests\Support\BaseDePruebas;

/**
 * Base de las pruebas de docs/contratos/publicaciones.md (sección 14).
 *
 * Reutiliza CasoDePanel (PostgreSQL real, cuentas, CSRF, reloj congelado en 2026-12-07 12:00 UTC = 09:00 de Argentina).
 * Ninguna ruta de esta función llama a la IA ni a servicios externos. Todos los datos son ficticios.
 * Las filas se siembran con DB::table (con creado_en explícito) para controlar el orden y la hora.
 */
abstract class CasoDePublicaciones extends CasoDePanel
{
    protected const RUTA = '/admin/publicaciones';

    protected const AR = 'America/Argentina/Buenos_Aires';

    protected const SUFIJO_AR = ' (hora de Argentina)';

    // Mensajes del contrato (sección 9).
    protected const M_CREADA = 'Publicación creada.';

    protected const M_REPETIDA = 'La publicación ya estaba creada.';

    protected const M_CLAVE = 'La página caducó. Volvé a cargar el formulario e intentá de nuevo.';

    protected const M_TIPO = 'Elegí si es una noticia, un evento o un aviso de torneo.';

    protected const M_TITULO = 'El título debe tener entre 3 y 100 caracteres.';

    protected const M_TEXTO = 'El texto debe tener entre 10 y 2.000 caracteres.';

    protected const M_FECHA = 'La fecha del evento tiene que ser una fecha y hora reales (en hora de Argentina), de hasta un año atrás y hasta 2 años adelante.';

    protected const M_TORNEO_FORMATO = 'Elegí el torneo del aviso.';

    protected const M_DATOS = 'El texto parece incluir datos personales, por ejemplo un correo o un número de documento. Sacalos y volvé a escribirlo.';

    protected const M_TORNEO_NO_EXISTE = 'Ese torneo no existe.';

    protected const M_TOPE = 'La demo ya tiene el máximo de 200 publicaciones. Ocultar no libera lugar.';

    protected const M_GUARDADA = 'Cambios guardados.';

    protected const M_SIN_CAMBIOS = 'No hay cambios para guardar.';

    protected const M_DESACTUALIZADA = 'La publicación cambió desde que abriste esta página. Recargala para ver la versión actual.';

    protected const M_OCULTA = 'Publicación oculta.';

    protected const M_YA_OCULTA = 'La publicación ya estaba oculta.';

    protected const M_VISIBLE = 'Publicación visible.';

    protected const M_YA_VISIBLE = 'La publicación ya estaba visible.';

    protected const M_OCUPADO = 'Hay mucha demanda en este momento. Probá de nuevo en unos segundos.';

    private static int $pubContador = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // La migración de datos deja 8 publicaciones de ejemplo; cada prueba parte de una tabla vacía (salvo la de la migración).
        DB::table('publicaciones')->delete();
    }

    // ---- Pedidos ----

    /**
     * Datos del formulario de creación. Un valor null en $cambios quita el campo.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosPub(string $tipo = 'noticia', array $cambios = []): array
    {
        $n = ++self::$pubContador;
        $datos = [
            'clave_envio' => $this->uuidV4(),
            'tipo' => $tipo,
            'titulo' => "Título de prueba {$n}",
            'texto' => 'Texto ficticio para probar la publicación.',
        ];
        if ($tipo === 'evento') {
            $datos['fecha_evento'] = '2027-03-05T18:00';
        }

        return array_filter(array_merge($datos, $cambios), fn ($valor) => $valor !== null);
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    protected function crearPub(string $tipo = 'noticia', array $cambios = []): TestResponse
    {
        return $this->accion(self::RUTA, $this->datosPub($tipo, $cambios));
    }

    /**
     * Formulario de edición con los valores guardados (como lo enviaría la pantalla). null quita el campo.
     *
     * @param  array<string, mixed>  $cambios
     */
    protected function editarPub(int $id, array $cambios = []): TestResponse
    {
        $f = $this->pubFila($id);
        $this->assertNotNull($f, 'La publicación no existe');
        $datos = ['titulo' => $f->titulo, 'texto' => $f->texto, 'version_base' => (string) $f->version];
        if ($f->tipo === 'evento') {
            $datos['fecha_evento'] = $this->enAr((string) $this->pubFechaUtc($id), 'Y-m-d\TH:i');
        }

        return $this->accion(self::RUTA."/{$id}/editar", array_filter(array_merge($datos, $cambios), fn ($valor) => $valor !== null));
    }

    protected function ocultarPub(int $id): TestResponse
    {
        return $this->accion(self::RUTA."/{$id}/ocultar");
    }

    protected function mostrarPub(int $id): TestResponse
    {
        return $this->accion(self::RUTA."/{$id}/mostrar");
    }

    // ---- Filas ----

    protected function pubFila(int $id): ?object
    {
        return DB::table('publicaciones')->where('id', $id)->first();
    }

    protected function pubPorTitulo(string $titulo): ?object
    {
        return DB::table('publicaciones')->where('titulo', $titulo)->orderByDesc('id')->first();
    }

    protected function pubCantidad(): int
    {
        return DB::table('publicaciones')->count();
    }

    /**
     * Instante guardado de fecha_evento, en UTC con el formato 2027-02-21T01:30:00Z.
     */
    protected function pubFechaUtc(int $id): ?string
    {
        $f = DB::selectOne('select to_char(fecha_evento at time zone \'UTC\', \'YYYY-MM-DD"T"HH24:MI:SS"Z"\') as f from publicaciones where id = ?', [$id]);

        return $f?->f;
    }

    protected function pubOcultaEn(int $id): ?string
    {
        $f = DB::selectOne('select to_char(oculta_en at time zone \'UTC\', \'YYYY-MM-DD"T"HH24:MI:SS.US"Z"\') as f from publicaciones where id = ?', [$id]);

        return $f?->f;
    }

    protected function fotoPub(): string
    {
        return BaseDePruebas::volcar($this->app, ['publicaciones']);
    }

    protected function enAr(string $utc, string $formato): string
    {
        return Carbon::parse($utc, 'UTC')->setTimezone(self::AR)->format($formato);
    }

    // ---- Siembra directa ----

    /**
     * Inserta una publicación (noticia por defecto), con creado_en un día antes del reloj salvo que se indique.
     *
     * @param  array<string, mixed>  $cambios
     */
    protected function pub(array $cambios = []): int
    {
        $n = ++self::$pubContador;
        $antes = $this->ahora()->subDay()->format('Y-m-d H:i:sP');
        $fila = array_merge([
            'tipo' => 'noticia',
            'titulo' => "Noticia sembrada {$n}",
            'texto' => 'Texto ficticio sembrado para las pruebas.',
            'fecha_evento' => null,
            'torneo_id' => null,
            'oculta_en' => null,
            'version' => 1,
            'clave_envio' => $this->uuidV4(),
            'creado_por' => null,
            'creado_en' => $antes,
            'actualizado_en' => $antes,
        ], $cambios);

        return (int) DB::table('publicaciones')->insertGetId($fila);
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    protected function pubEvento(string $fechaUtc, array $cambios = []): int
    {
        $n = self::$pubContador + 1;

        // El título por defecto va primero para que $cambios lo pueda reemplazar; tipo y fecha_evento quedan fijos al final.
        return $this->pub(array_merge(['titulo' => "Evento sembrado {$n}"], $cambios, ['tipo' => 'evento', 'fecha_evento' => $fechaUtc]));
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    protected function pubAviso(Torneo $torneo, array $cambios = []): int
    {
        $n = self::$pubContador + 1;

        // El título por defecto va primero para que $cambios lo pueda reemplazar; tipo y torneo_id quedan fijos al final.
        return $this->pub(array_merge(['titulo' => "Aviso sembrado {$n}"], $cambios, ['tipo' => 'aviso', 'torneo_id' => $torneo->id]));
    }

    /**
     * Inserta $cantidad noticias de una vez (para los topes). Las primeras $ocultas quedan ocultas.
     */
    protected function sembrar(int $cantidad, int $ocultas = 0): void
    {
        $filas = [];
        $creado = $this->ahora()->subDays(2)->format('Y-m-d H:i:sP');
        for ($i = 1; $i <= $cantidad; $i++) {
            $filas[] = [
                'tipo' => 'noticia',
                'titulo' => 'Relleno '.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'texto' => 'Texto ficticio de relleno para los topes.',
                'version' => 1,
                'oculta_en' => $i <= $ocultas ? $creado : null,
                'clave_envio' => $this->uuidV4(),
                'creado_en' => $creado,
                'actualizado_en' => $creado,
            ];
        }
        foreach (array_chunk($filas, 100) as $trozo) {
            DB::table('publicaciones')->insert($trozo);
        }
    }

    // ---- Torneos ----

    /**
     * Torneo ficticio. 'activo' queda publicado (publicado_en con valor); 'borrador' sin publicar.
     *
     * @param  array<string, mixed>  $opciones  Las de torneoPanel (por ejemplo inicio).
     */
    protected function torneoPub(string $estado = 'activo', array $opciones = [], ?string $nombre = null): Torneo
    {
        $torneo = $this->torneoPanel($opciones, $estado);
        $cambios = [];
        if ($estado === 'activo') {
            $cambios = ['estado' => 'activo', 'publicado_en' => $this->ahora()->subDay()];
        }
        if ($nombre !== null) {
            $cambios['nombre'] = $nombre;
        }
        if ($cambios !== []) {
            DB::table('torneos')->where('id', $torneo->id)->update($cambios);
        }

        return $torneo->refresh();
    }

    // ---- Lectura de páginas ----

    /**
     * Texto visible de una página pública, leída sin sesión.
     */
    protected function publico(string $ruta): string
    {
        $this->anonimo();

        return $this->textoDe($ruta);
    }

    protected function publicoHtml(string $ruta): string
    {
        $this->anonimo();

        return $this->pagina200($ruta);
    }

    /**
     * Parte un texto de /calendario en [Próximos, Ya pasaron] (la sección 7 las lista en ese orden).
     *
     * @return array{0: string, 1: string}
     */
    protected function secciones(string $texto): array
    {
        $proximos = mb_strpos($texto, 'Próximos');
        $pasados = mb_strpos($texto, 'Ya pasaron');
        $this->assertNotFalse($proximos, 'Falta la sección "Próximos"');
        $this->assertNotFalse($pasados, 'Falta la sección "Ya pasaron"');
        $this->assertLessThan($pasados, $proximos, '"Próximos" va antes de "Ya pasaron"');

        return [mb_substr($texto, 0, $pasados), mb_substr($texto, $pasados)];
    }

    protected function calendario(): array
    {
        return $this->secciones($this->publico('/calendario'));
    }

    protected function assertAntes(string $texto, string $primero, string $segundo, string $que = ''): void
    {
        $a = mb_strpos($texto, $primero);
        $b = mb_strpos($texto, $segundo);
        $this->assertNotFalse($a, "No aparece «{$primero}» {$que}");
        $this->assertNotFalse($b, "No aparece «{$segundo}» {$que}");
        $this->assertLessThan($b, $a, "«{$primero}» debe ir antes que «{$segundo}» {$que}");
    }

    /**
     * Cuántas veces aparece un patrón (con grupos distintos cuenta cada coincidencia).
     */
    protected function contar(string $patron, string $texto): int
    {
        return (int) preg_match_all($patron, $texto);
    }

    // ---- Comprobaciones ----

    /**
     * Error de campo (302 y, al seguirlo, el data-error) con el mensaje del contrato, sin tocar la base.
     */
    protected function assertErrorCon(TestResponse $respuesta, string $codigo, string $mensaje): TestResponse
    {
        $pagina = $this->assertErrorRedirigido($respuesta, $codigo);
        $textos = $this->textosDeError((string) $pagina->getContent(), $codigo);
        $this->assertNotEmpty(array_filter($textos, fn (string $t) => str_contains($t, $mensaje)), "El mensaje de {$codigo} debe decir: {$mensaje}");

        return $pagina;
    }

    protected function assertConflictoCon(TestResponse $respuesta, string $codigo, string $mensaje, int $http = 409): void
    {
        $this->assertConflicto($respuesta, $codigo, $http);
        $this->assertStringContainsString($mensaje, $this->textoVisible((string) $respuesta->getContent()));
    }

    protected function assertExitoPub(TestResponse $respuesta, string $mensaje): void
    {
        $this->assertExito($respuesta, self::RUTA, $mensaje);
    }

    // ---- Base: bloqueo desde otra conexión ----

    /**
     * Otra conexión a PostgreSQL con la fila bloqueada (FOR UPDATE) en una transacción abierta.
     */
    protected function bloquearFila(string $tabla, int $id): \PDO
    {
        $config = DB::connection()->getConfig();
        $host = is_array($config['host'] ?? null) ? $config['host'][0] : ($config['host'] ?? '127.0.0.1');
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, $config['port'] ?? 5432, $config['database']);
        if (! empty($config['sslmode'])) {
            $dsn .= ';sslmode='.$config['sslmode'];
        }
        $pdo = new \PDO($dsn, $config['username'] ?? null, $config['password'] ?? null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET search_path TO '.BaseDePruebas::esquemaActual());
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM '.$tabla.' WHERE id = '.(int) $id.' FOR UPDATE')->fetchAll();

        return $pdo;
    }
}
