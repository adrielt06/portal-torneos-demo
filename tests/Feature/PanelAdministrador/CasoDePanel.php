<?php

namespace Tests\Feature\PanelAdministrador;

use App\Models\Articulo;
use App\Models\Reglamento;
use App\Models\Torneo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Amistades\CasoDeAmistades;
use Tests\Support\BaseDePruebas;

/**
 * Base de las pruebas de docs/contratos/panel-administrador.md (sección 15).
 *
 * Reutiliza CasoDeAmistades (PostgreSQL real, una cookie por persona, reloj congelado en HORA_BASE = 2026-12-07 12:00 UTC,
 * procesos hijos para la concurrencia). La IA no interviene: ninguna ruta del panel llama a servicios externos
 * (TestCase ya frena cualquier llamada externa sin simular). Todos los datos son ficticios.
 */
abstract class CasoDePanel extends CasoDeAmistades
{
    protected const TEXTO_VALIDO = "Artículo 1: Inscripción\nCada equipo se inscribe una sola vez.\n\nARTICULO 2 : Duración de las partidas\nCada partida dura 30 minutos.";

    protected const TEXTO_OTRO = "Artículo 1: Inscripción\nCada equipo se inscribe una sola vez.\n\nArtículo 2: Duración de las partidas\nCada partida dura 45 minutos.";

    protected const ENLACE_AVISO = 'El reglamento se actualizó a la versión';

    private static int $panelContador = 0;

    /** @var array<string, object> */
    private static array $migraciones = [];

    // ---- Personas ----

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function admin(array $atributos = []): User
    {
        return User::factory()->administrador()->create($atributos);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function jugador(array $atributos = []): User
    {
        return User::factory()->jugador()->create($atributos);
    }

    /**
     * Crea una cuenta administradora y entra con ella.
     */
    protected function entrarAdmin(): User
    {
        $admin = $this->admin();
        $this->como($admin);

        return $admin;
    }

    // ---- Datos de ejemplo ----

    /**
     * Los 4 torneos de ejemplo (la base se vacía antes de cada prueba). Idempotente.
     */
    protected function ejemplos(): void
    {
        foreach (['*_cargar_torneos_de_ejemplo.php', '*_completar_valores_de_torneos_de_ejemplo.php', '*_cargar_torneo_duelo_dupla_2v2.php'] as $patron) {
            if (! isset(self::$migraciones[$patron])) {
                $archivos = glob(base_path('database/migrations/'.$patron)) ?: [];
                sort($archivos);
                $this->assertNotEmpty($archivos, "No existe la migración de datos {$patron}.");
                self::$migraciones[$patron] = require $archivos[0];
            }
            self::$migraciones[$patron]->up();
        }
    }

    // ---- Torneos ----

    /**
     * Torneo ficticio en el estado pedido. Opciones de torneo() más: motivo y por (cancelado), reglamento.
     * Un borrador nace sin reglamento y sin publicado_en; un activo con reglamento versión 1 vigente.
     *
     * @param  array<string, mixed>  $opciones
     */
    protected function torneoPanel(array $opciones = [], string $estado = 'activo'): Torneo
    {
        $opciones['reglamento'] ??= $estado !== 'borrador';
        $torneo = $this->torneo($opciones);
        $n = ++self::$panelContador;
        $cambios = ['nombre' => "Torneo Panel {$n}z",'disciplina' => 'Disciplina ficticia', 'descripcion' => 'Descripción ficticia del torneo de prueba.'];
        if ($estado === 'borrador') {
            $cambios += ['estado' => 'borrador', 'publicado_en' => null];
        } elseif ($estado === 'cancelado') {
            $cambios += ['estado' => 'cancelado', 'cancelado_en' => $this->ahora(), 'cancelado_motivo' => $opciones['motivo'] ?? 'Se cancela por un motivo ficticio.', 'cancelado_por' => $opciones['por'] ?? null];
        }
        DB::table('torneos')->where('id', $torneo->id)->update($cambios);

        return $torneo->refresh();
    }

    protected function filaTorneo(string|Torneo $torneo): ?object
    {
        return DB::table('torneos')->where('slug', $torneo instanceof Torneo ? $torneo->slug : $torneo)->first();
    }

    /**
     * Datos del formulario de creación (ejemplo de la sección 13). Un valor null quita el campo.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosTorneo(array $cambios = []): array
    {
        $datos = [
            'nombre' => 'Copa Primavera Demo',
            'disciplina' => 'Videojuegos de prueba',
            'descripcion' => 'Torneo ficticio de ejemplo para la demo.',
            'fecha_inicio' => '2027-09-15',
            'titulares_por_equipo' => '2',
            'permite_suplente' => '1',
            'cupo_equipos' => '8',
            'cierre_inscripcion' => '2027-09-10T18:00',
            'clave_envio' => $this->uuidV4(),
        ];

        return array_filter(array_merge($datos, $cambios), fn ($valor) => $valor !== null);
    }

    /**
     * Nombre ficticio válido y distinto cada vez.
     */
    protected function nombrePanel(): string
    {
        return 'Torneo Nuevo '.(++self::$panelContador).'z';
    }

    protected function crear(array $cambios = []): \Illuminate\Testing\TestResponse
    {
        return $this->accion('/admin/torneos', $this->datosTorneo($cambios));
    }

    /**
     * Formulario de edición con los valores guardados (los que mostraría la pantalla). null quita el campo.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosEdicion(string|Torneo $torneo, array $cambios = []): array
    {
        $f = $this->filaTorneo($torneo);
        $this->assertNotNull($f, 'El torneo no existe');
        $datos = [
            'nombre' => $f->nombre,
            'disciplina' => $f->disciplina,
            'descripcion' => $f->descripcion,
            'fecha_inicio' => Carbon::parse($f->fecha_inicio, 'UTC')->toDateString(),
            'titulares_por_equipo' => (string) $f->titulares_por_equipo,
            'cupo_equipos' => $f->cupo_equipos === null ? '' : (string) $f->cupo_equipos,
            // El formulario muestra y recibe el cierre en hora de Argentina (D-134).
            'cierre_inscripcion' => $f->cierre_inscripcion === null ? '' : Carbon::parse($f->cierre_inscripcion)->setTimezone('America/Argentina/Buenos_Aires')->format('Y-m-d\TH:i'),
        ];
        if ($f->permite_suplente) {
            $datos['permite_suplente'] = '1';
        }

        return array_filter(array_merge($datos, $cambios), fn ($valor) => $valor !== null);
    }

    protected function editar(string|Torneo $torneo, array $cambios = []): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/editar", $this->datosEdicion($torneo, $cambios));
    }

    protected function cancelar(string|Torneo $torneo, array $datos = []): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/cancelar", $datos + ['motivo' => 'Se suspende por falta de equipos suficientes.', 'confirmar' => '1']);
    }

    protected function publicar(string|Torneo $torneo, array $datos = ['confirmar' => '1']): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/publicar", $datos);
    }

    protected function descalificar(string|Torneo $torneo, int $inscripcion, array $datos = []): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/inscripciones/{$inscripcion}/descalificar", $datos + ['motivo' => 'Usó una cuenta compartida durante la fase 1.', 'confirmar' => '1']);
    }

    protected function vistaPrevia(string|Torneo $torneo, string $texto): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/reglamento/vista-previa", ['reglamento_texto' => $texto]);
    }

    protected function guardarReglamento(string|Torneo $torneo, string $texto, int $base = 0): \Illuminate\Testing\TestResponse
    {
        $slug = $torneo instanceof Torneo ? $torneo->slug : $torneo;

        return $this->accion("/admin/torneos/{$slug}/reglamento", ['reglamento_texto' => $texto, 'version_base' => (string) $base]);
    }

    // ---- Reglamentos ----

    /**
     * Texto en el formato de 4.3.1 con $cantidad artículos válidos.
     */
    protected function textoDeArticulos(int $cantidad, string $variante = ''): string
    {
        $texto = '';
        for ($i = 1; $i <= $cantidad; $i++) {
            $texto .= "Artículo {$i}: Título {$i}{$variante}\nTexto de la regla {$i}{$variante}.\n\n";
        }

        return rtrim($texto);
    }

    /**
     * Guarda una versión de reglamento (queda vigente y las anteriores dejan de serlo), con sus artículos.
     *
     * @param  list<array{0: string, 1: string}>|null  $articulos  [título, texto]
     */
    protected function versionNueva(Torneo $torneo, int $version, ?array $articulos = null): int
    {
        $articulos ??= [['Inscripción', 'Cada equipo se inscribe una sola vez.'], ['Duración', "Cada partida dura {$version} minutos."]];
        DB::table('reglamentos')->where('torneo_id', $torneo->id)->update(['vigente' => false]);
        $palabras = 0;
        foreach ($articulos as [$titulo, $texto]) {
            $palabras += count(preg_split('/\s+/u', trim($titulo.' '.$texto)) ?: []);
        }
        $reglamento = Reglamento::factory()->create(['torneo_id' => $torneo->id, 'version' => $version, 'vigente' => true, 'palabras' => max(1, $palabras)]);
        foreach ($articulos as $i => [$titulo, $texto]) {
            Articulo::factory()->create(['reglamento_id' => $reglamento->id, 'numero' => $i + 1, 'titulo' => $titulo, 'texto' => $texto]);
        }

        return (int) $reglamento->id;
    }

    /**
     * @return list<object>
     */
    protected function versionesDe(string|Torneo $torneo): array
    {
        $id = $this->filaTorneo($torneo)->id;

        return DB::table('reglamentos')->where('torneo_id', $id)->orderBy('version')->get()->all();
    }

    /**
     * @return list<object>
     */
    protected function articulosDeVersion(int $reglamentoId): array
    {
        return DB::table('articulos')->where('reglamento_id', $reglamentoId)->orderBy('numero')->get()->all();
    }

    protected function cantidadDeVigentes(string|Torneo $torneo): int
    {
        return DB::table('reglamentos')->where('torneo_id', $this->filaTorneo($torneo)->id)->where('vigente', true)->count();
    }

    protected function fotoDeReglamentos(): string
    {
        return BaseDePruebas::volcar($this->app, ['reglamentos', 'articulos']);
    }

    // ---- Inscripciones ----

    /**
     * Lugares que ocupan: activas más descalificadas que no liberaron el lugar.
     */
    protected function ocupados(string|Torneo $torneo): int
    {
        $id = $this->filaTorneo($torneo)->id;

        return (int) DB::table('inscripciones')->where('torneo_id', $id)->where(fn ($q) => $q->where('estado', 'activa')->orWhere(fn ($q2) => $q2->where('estado', 'descalificada')->where('descalificada_libera_cupo', false)))->count();
    }

    /**
     * Pasa una inscripción activa a descalificada directamente en la base (las filas de integrantes se conservan).
     */
    protected function descalificarDirecto(int $inscripcion, bool $libera, ?User $por = null, string $motivo = 'Motivo ficticio de la descalificación.'): void
    {
        DB::table('inscripciones')->where('id', $inscripcion)->update([
            'estado' => 'descalificada',
            'descalificada_en' => $this->ahora(),
            'descalificada_motivo' => $motivo,
            'descalificada_por' => $por?->id,
            'descalificada_libera_cupo' => $libera,
        ]);
    }

    /**
     * Equipo completo de un torneo de $titulares titulares (más suplente si el torneo lo permite), ya inscripto.
     *
     * @return array{capitan: User, titulares: list<User>, suplente: ?User, inscripcion: int, nombre: string}
     */
    protected function equipo(Torneo $torneo, bool $suplente = false, ?string $nombre = null): array
    {
        return $this->equipoCompleto($torneo, $suplente, null, $nombre);
    }

    // ---- Lectura de páginas ----

    /**
     * @return list<string> textos de los elementos con data-error="$codigo"
     */
    protected function textosDeError(string $html, string $codigo): array
    {
        preg_match_all('/<([a-z0-9]+)\b[^>]*\bdata-error\s*=\s*["\']'.preg_quote($codigo, '/').'["\'][^>]*>(.*?)<\/\1>/is', $html, $m);

        return array_map(fn (string $t) => $this->textoVisible($t), $m[2]);
    }

    /**
     * HTML de la fila (tr) de una tabla que contiene el texto dado, o null.
     */
    protected function filaDe(string $html, string $texto): ?string
    {
        // Cada torneo o inscripción es un <section> (la lista y los inscriptos no usan tablas); se admite también <tr>.
        preg_match_all('/<(tr|section)\b.*?<\/\1>/is', $html, $m);
        foreach ($m[0] as $fila) {
            if (str_contains($this->textoVisible($fila), $texto)) {
                return $fila;
            }
        }

        return null;
    }

    /**
     * true = habilitado, false = deshabilitado, null = no hay un botón con ese texto.
     */
    protected function botonHabilitado(string $html, string $texto): ?bool
    {
        $deshabilitado = fn (string $atributos): bool => preg_match('/\bdisabled\b|aria-disabled\s*=\s*["\']true["\']/i', $atributos) === 1;
        preg_match_all('/<button\b([^>]*)>(.*?)<\/button>/is', $html, $botones, PREG_SET_ORDER);
        foreach ($botones as $boton) {
            if (str_contains($this->textoVisible($boton[2]), $texto)) {
                return ! $deshabilitado($boton[1]);
            }
        }
        preg_match_all('/<input\b([^>]*)>/i', $html, $entradas, PREG_SET_ORDER);
        foreach ($entradas as $entrada) {
            if (preg_match('/value\s*=\s*["\']([^"\']*)["\']/i', $entrada[1], $v) === 1 && str_contains(html_entity_decode($v[1]), $texto)) {
                return ! $deshabilitado($entrada[1]);
            }
        }

        return null;
    }

    /**
     * 404 para quien tiene sesión. Un visitante en una ruta que exige sesión (inscripción) recibe 302 a /ingreso:
     * es el contrato de amistades-e-inscripcion.md (sin sesión, primero el ingreso) y no revela si el torneo existe.
     */
    protected function assertNoExisteParaEsta(\Illuminate\Testing\TestResponse $respuesta, bool $conSesion): void
    {
        $conSesion ? $this->assertNoExiste($respuesta) : $this->assertSinSesion($respuesta);
    }

    /**
     * POST con cuerpo JSON y X-CSRF-TOKEN (reglamentos-y-asistente.md, 4.2): igual que `pedir`, pero el cuerpo viaja como JSON.
     *
     * @param  array<string, mixed>  $cuerpo
     */
    protected function pedirJson(string $ruta, array $cuerpo): \Illuminate\Testing\TestResponse
    {
        $token = $this->token();
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->make('session.store')->flush();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetInstance('redirect');
        \Illuminate\Support\Facades\Facade::clearResolvedInstances();
        $this->unencryptedCookies = $this->galleta;
        $this->defaultCookies = [];
        $this->serverVariables = $this->servidorPorDefecto;
        // Lo mínimo de conIpAutomatica (privado en ConNavegador): una IP ficticia distinta por pedido.
        $this->defaultHeaders = $this->cabecerasPorDefecto;
        if ($this->ipAutomatica && ! isset($this->serverVariables['REMOTE_ADDR'])) {
            $this->defaultHeaders += ['CF-Connecting-IP' => $this->ipNueva()];
        }

        $servidor = $this->transformHeadersToServerVars(['Content-Type' => 'application/json', 'Accept' => 'application/json', 'X-CSRF-TOKEN' => $token]);
        $respuesta = $this->call('POST', $ruta, [], $this->prepareCookiesForRequest(), [], $servidor, (string) json_encode($cuerpo, JSON_UNESCAPED_UNICODE));

        foreach ($respuesta->baseResponse->headers->getCookies() as $cookie) {
            $vencida = $cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < \Illuminate\Support\Carbon::now()->getTimestamp();
            if ($vencida || $cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->galleta[$cookie->getName()]);
            } else {
                $this->galleta[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $respuesta;
    }

    protected function pagina200(string $ruta): string
    {
        $respuesta = $this->pagina($ruta);
        $this->assertSame(200, $respuesta->getStatusCode(), "GET {$ruta} debía dar 200");

        return (string) $respuesta->getContent();
    }

    protected function textoDe(string $ruta): string
    {
        return $this->textoVisible($this->pagina200($ruta));
    }

    // ---- Base: bloqueo desde otra conexión ----

    /**
     * Otra conexión a PostgreSQL con el torneo bloqueado (FOR UPDATE) en una transacción abierta.
     */
    protected function bloquearTorneo(int $id): \PDO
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
        $pdo->query('SELECT id FROM torneos WHERE id = '.(int) $id.' FOR UPDATE')->fetchAll();

        return $pdo;
    }

    /**
     * Foto de las tablas que tocan el panel (para comprobar "no cambió nada").
     */
    protected function fotoDelPanel(): string
    {
        return BaseDePruebas::volcar($this->app, ['torneos', 'inscripciones', 'integrantes', 'reglamentos', 'articulos', 'reglamento_lecturas']);
    }

    /**
     * Estados y nombres de la cuenta administradora como se verían en una página.
     */
    protected function sinDatosPrivados(string $html, array $usuarios): void
    {
        // El aviso fijo «un correo terminado en @ejemplo.test» (aviso-datos) no es un correo de nadie: se busca un usuario antes de la arroba.
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._+\-]+@ejemplo\.test/', $html, 'La página no puede mostrar ningún correo');
        foreach ($usuarios as $usuario) {
            $f = DB::table('users')->where('id', $usuario->id)->first();
            $this->assertStringNotContainsString((string) $f->correo, $html);
            if (! empty($f->codigo_amigo ?? null)) {
                $this->assertStringNotContainsString((string) $f->codigo_amigo, $html, 'Sin código de amigo');
            }
            if (! empty($f->fecha_nacimiento ?? null)) {
                $fecha = Carbon::parse($f->fecha_nacimiento);
                $this->assertStringNotContainsString($fecha->format('Y-m-d'), $html, 'Sin fecha de nacimiento');
                $this->assertStringNotContainsString($fecha->format('d/m/Y'), $html, 'Sin fecha de nacimiento');
            }
        }
        $this->assertStringNotContainsString('$2y$', $html, 'Sin contraseñas ni sus hashes');
    }
}
