<?php

namespace Tests\Feature\Asistente;

use App\Models\ConsentimientoAsistente;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConNavegador;
use Tests\Support\BaseDePruebas;
use Tests\TestCase;

/**
 * Base de las pruebas de docs/contratos/reglamentos-y-asistente.md (sección 14).
 *
 * - PostgreSQL real; la IA se simula siempre con Http::fake sobre https://api.cloudflare.com/*.
 *   Cualquier otra llamada externa la frena Http::preventStrayRequests().
 * - La configuración del asistente se fija con las variables de entorno del contrato (sección 10),
 *   no con nombres de configuración internos. Para cambiarlas dentro de una prueba, conVariables().
 * - BaseDePruebas::vaciar() borra todas las tablas antes de cada prueba (también los datos de ejemplo y la fila
 *   del cerrojo), así que cada prueba vuelve a cargarlos con la misma migración de datos (idempotente).
 * - El reloj queda congelado en HORA_BASE (UTC). Las pruebas con procesos hijos lo descongelan.
 */
abstract class CasoDeAsistente extends TestCase
{
    use ConNavegador;

    protected const COPA = 'copa-shooter-tactico-5v5';

    protected const LIGA = 'liga-futbol-virtual-1v1';

    protected const CARTAS = 'torneo-cartas-digital';

    protected const RUTA = '/asistente/consultas';

    protected const MODELO = '@cf/google/gemma-4-26b-a4b-it';

    protected const URL_CLOUDFLARE = 'https://api.cloudflare.com/client/v4/accounts/cuenta-ficticia/ai/run/@cf/google/gemma-4-26b-a4b-it';

    protected const TOKEN_CSRF = 'token-csrf-marcador-7731';

    protected const PREGUNTA = '¿Cuántas personas puede anotar cada equipo en la lista?';

    protected const RESPUESTA_ARTICULO_2 = 'Cada equipo puede anotar hasta 8 personas en su lista.';

    protected const HORA_BASE = '2026-12-03 15:30:00';

    protected const TEXTO_NO_SE = 'No encontré la respuesta en el reglamento de este torneo. Leé el reglamento completo o consultá a la organización.';

    protected const TEXTO_NO_VERIFICADA = 'No pude comprobar la respuesta del asistente con el reglamento, así que no te la muestro. Leé el reglamento completo.';

    protected const MSG_CSRF = 'La página caducó. Volvé a cargar la página.';

    protected const MSG_SIN_SESION = 'Ingresá a tu cuenta para usar el asistente.';

    protected const MSG_APAGADO = 'El asistente no está habilitado por ahora. Podés leer el reglamento.';

    protected const MSG_NO_CONFIGURADO = 'La conexión con la IA no está configurada.';

    protected const MSG_SIN_CONSENTIMIENTO = 'Para usar el asistente tenés que aceptar cómo se envía tu pregunta.';

    protected const MSG_PREGUNTA = 'La pregunta debe tener entre 3 y 500 caracteres.';

    protected const MSG_TORNEO = 'Elegí un torneo válido.';

    protected const MSG_CLAVE = 'Pedido inválido. Recargá la página.';

    protected const MSG_MODO = 'El modo tiene que ser A, B o C.';

    protected const MSG_OCUPADO = 'El asistente está atendiendo otra consulta. Probá de nuevo en unos segundos.';

    protected const MSG_EN_CURSO = 'Tu consulta anterior sigue en curso. Esperá unos segundos.';

    protected const MSG_INTERRUMPIDA = 'La consulta anterior quedó interrumpida y se contó como un intento. Probá de nuevo.';

    protected const MSG_LIMITE_DIA = 'Ya recibiste tus 5 respuestas de hoy. Se renuevan a las 21:00 (hora de Argentina).';

    /** Texto de limite_cuenta_dia con el tope efectivo N de la cuenta (D-079): 5 jugador, 30 administrador por defecto (cambio del 8/12/2026). */
    protected static function mensajeLimiteDia(int $n): string
    {
        return "Ya recibiste tus {$n} respuestas de hoy. Se renuevan a las 21:00 (hora de Argentina).";
    }

    protected const MSG_LIMITE_SITIO_DIA ='El asistente alcanzó su límite de hoy para todo el sitio. Vuelve a las 21:00 (hora de Argentina). Podés leer el reglamento.';

    protected const MSG_LIMITE_SITIO_MES = 'El asistente alcanzó su límite de este mes. Vuelve el primer día del mes próximo. Podés leer el reglamento.';

    protected const MSG_TIEMPO = 'El asistente tardó más de 20 segundos y no respondió. Este intento se contó en el límite por hora y en el del sitio.';

    protected const MSG_PROVEEDOR = 'El asistente no pudo responder ahora. Este intento se contó en el límite por hora y en el del sitio. Probá de nuevo más tarde.';

    protected const MSG_CUPO = 'El servicio de IA no tiene cupo por ahora. El cupo diario se renueva a las 21:00 (hora de Argentina).';

    protected const MSG_INVALIDA = 'El asistente respondió en un formato que no pude verificar, así que no te lo muestro. Este intento se contó en el límite por hora y en el del sitio.';

    protected const MSG_BASE = 'El servicio no está disponible en este momento. Probá de nuevo en un minuto.';

    /**
     * Entorno de cada prueba. null = variable ausente (se la quita del entorno del proceso).
     * Los topes se fijan en los máximos del contrato para que un .env local no cambie los resultados.
     */
    protected const ENTORNO_BASE = [
        'ASISTENTE_HABILITADO' => 'true',
        'ASISTENTE_CONSENTIMIENTO_VERSION' => 'v1',
        'ASISTENTE_MODO_MODELO' => null,
        'ASISTENTE_TOPE_CUENTA_HORA' => '10',
        'ASISTENTE_TOPE_CUENTA_DIA' => '5',
        'ASISTENTE_TOPE_ADMIN_HORA' => '30',
        'ASISTENTE_TOPE_ADMIN_DIA' => '30',
        // D-094 y cambio del 8/12/2026: los valores por defecto del código son 250 y 7.500; la base de las pruebas los baja a 100 y 1.000
        // (las variables solo pueden bajar). Los valores por defecto se prueban en TopesTest (test_d094_*).
        'ASISTENTE_TOPE_SITIO_DIA' => '100',
        'ASISTENTE_TOPE_SITIO_MES' => '1000',
        'ASISTENTE_TOPE_IP_HORA' => '30',
        'SESION_TOPE_IP_MINUTO' => '10',
        'WORKERS_AI_ACCOUNT_ID' => 'cuenta-ficticia',
        'WORKERS_AI_TOKEN' => 'token-ficticio',
    ];

    /** @var list<Request> */
    protected array $llamadas = [];

    /** @var list<array<string, mixed>> */
    protected array $opciones = [];

    /** @var array<string, array{0: string|false, 1: mixed, 2: mixed}> */
    private array $entornoGuardado = [];

    private static ?object $migracionDeEjemplo = null;

    protected function setUp(): void
    {
        $this->fijarEntorno(static::ENTORNO_BASE);
        parent::setUp();
        $this->prepararAsistente();
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
        $this->restaurarEntorno();
    }

    /**
     * Las pruebas que no son del disyuntor no deben abrirlo (tras 3 fallas simuladas el sitio daría 503):
     * por defecto el registro del resultado para el disyuntor no hace nada. Las pruebas del disyuntor
     * (Proteccion/CasoDeProteccion) lo ponen en false para usar el real.
     */
    protected bool $neutralizarDisyuntor = true;

    /** IP (CF-Connecting-IP) de las consultas; null = una distinta en cada consulta. */
    protected ?string $ipDeLaConsulta = null;

    /** Dirección de la conexión (REMOTE_ADDR) de las consultas; null = la de Laravel por defecto. */
    protected ?string $ipRemota = null;

    private function neutralizarElDisyuntor(): void
    {
        if ($this->neutralizarDisyuntor) {
            $this->app->instance(\App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor::class, new class extends \App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor
            {
                public function registrar(string $clase): void {}
            });
        }
    }

    private function prepararAsistente(): void
    {
        $this->configurarServicios();
        $this->sembrarEjemplos();
        $this->congelar(self::HORA_BASE);
        $this->simular();
        $this->neutralizarElDisyuntor();
    }

    protected function configurarServicios(): void
    {
        config(['services.workers_ai.account_id' => 'cuenta-ficticia', 'services.workers_ai.token' => 'token-ficticio']);
    }

    // ---- Entorno ----

    /**
     * @param  array<string, string|null>  $variables  null quita la variable
     */
    protected function fijarEntorno(array $variables): void
    {
        foreach ($variables as $nombre => $valor) {
            if (! array_key_exists($nombre, $this->entornoGuardado)) {
                $this->entornoGuardado[$nombre] = [getenv($nombre), $_ENV[$nombre] ?? null, $_SERVER[$nombre] ?? null];
            }
            if ($valor === null) {
                putenv($nombre);
                unset($_ENV[$nombre], $_SERVER[$nombre]);

                continue;
            }
            putenv("{$nombre}={$valor}");
            $_ENV[$nombre] = $valor;
            $_SERVER[$nombre] = $valor;
        }
    }

    private function restaurarEntorno(): void
    {
        foreach ($this->entornoGuardado as $nombre => [$entorno, $env, $servidor]) {
            $entorno === false ? putenv($nombre) : putenv("{$nombre}={$entorno}");
            if ($env === null) {
                unset($_ENV[$nombre]);
            } else {
                $_ENV[$nombre] = $env;
            }
            if ($servidor === null) {
                unset($_SERVER[$nombre]);
            } else {
                $_SERVER[$nombre] = $servidor;
            }
        }
        $this->entornoGuardado = [];
    }

    /**
     * Cambia variables de entorno y reinicia la aplicación (como un proceso nuevo). Los datos de la base se
     * conservan. Después hay que volver a simular la IA y a capturar los logs (este método ya simula la IA).
     *
     * @param  array<string, string|null>  $variables
     */
    protected function conVariables(array $variables): void
    {
        $this->fijarEntorno($variables);
        $this->refreshApplication();
        $this->reconfigurarAplicacion();
        $this->configurarServicios();
        $this->simular();
        $this->neutralizarElDisyuntor();
    }

    // ---- Datos ----

    protected function sembrarEjemplos(): void
    {
        $archivos = glob(base_path('database/migrations/*_cargar_torneos_de_ejemplo.php')) ?: [];
        $this->assertNotEmpty($archivos, 'No existe la migración de datos de ejemplo (*_cargar_torneos_de_ejemplo.php).');
        self::$migracionDeEjemplo ??= require $archivos[0];
        self::$migracionDeEjemplo->up();
        // Estructural: la fila que se bloquea para serializar las reservas (la vaciaron las pruebas anteriores).
        DB::statement('INSERT INTO asistente_cerrojo (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
    }

    protected function torneoId(string $slug): int
    {
        return (int) DB::table('torneos')->where('slug', $slug)->value('id');
    }

    protected function reglamentoVigenteId(string $slug): int
    {
        return (int) DB::table('reglamentos')->where('torneo_id', $this->torneoId($slug))->where('vigente', true)->value('id');
    }

    /**
     * Artículos de una versión (la vigente si no se indica), ordenados: numero => [titulo, texto].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function articulosDe(string $slug, ?int $version = null): array
    {
        $consulta = DB::table('reglamentos')->where('torneo_id', $this->torneoId($slug));
        $reglamento = $version === null ? $consulta->where('vigente', true)->first() : $consulta->where('version', $version)->first();
        $this->assertNotNull($reglamento, "No existe el reglamento de {$slug}.");
        $articulos = [];
        foreach (DB::table('articulos')->where('reglamento_id', $reglamento->id)->orderBy('numero')->get() as $fila) {
            $articulos[(int) $fila->numero] = [(string) $fila->titulo, (string) $fila->texto];
        }

        return $articulos;
    }

    protected function consentir(User $usuario, string $version = 'v1'): void
    {
        ConsentimientoAsistente::factory()->create(['usuario_id' => $usuario->id, 'version' => $version, 'aceptado_en' => now()]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function jugador(array $atributos = []): User
    {
        return User::factory()->jugador()->create($atributos);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function administrador(array $atributos = []): User
    {
        return User::factory()->administrador()->create($atributos);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function jugadorConsentido(array $atributos = []): User
    {
        $usuario = $this->jugador($atributos);
        $this->consentir($usuario);

        return $usuario;
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function administradorConsentido(array $atributos = []): User
    {
        $usuario = $this->administrador($atributos);
        $this->consentir($usuario);

        return $usuario;
    }

    /**
     * Inserta filas de consultas_asistente (los contadores salen de esta tabla). Claves de $a:
     * usuario_id (int o función de i), estado, categoria, llamadas, creada_en (fecha o función de i), torneo (slug).
     *
     * @param  array<string, mixed>  $a
     */
    protected function sembrar(int $cantidad, array $a = []): void
    {
        $slug = $a['torneo'] ?? self::COPA;
        $torneoId = $this->torneoId($slug);
        $reglamentoId = $this->reglamentoVigenteId($slug);
        $usuarioFijo = $a['usuario_id'] ?? $this->jugador()->id;
        $estado = $a['estado'] ?? 'respuesta_con_cita';
        $reservada = $estado === 'reservada';

        $filas = [];
        for ($i = 0; $i < $cantidad; $i++) {
            $creada = $a['creada_en'] ?? now();
            if ($creada instanceof \Closure) {
                $creada = $creada($i);
            }
            $creada = Carbon::parse($creada)->utc()->format('Y-m-d H:i:sP');
            $usuario = $usuarioFijo instanceof \Closure ? $usuarioFijo($i) : $usuarioFijo;

            $filas[] = [
                'clave_idempotencia' => (string) Str::uuid(),
                'usuario_id' => $usuario,
                'torneo_id' => $torneoId,
                'reglamento_id' => $reglamentoId,
                'pregunta_hmac' => hash('sha256', (string) Str::uuid()),
                'pregunta_largo' => 20,
                'estado' => $estado,
                'categoria_error' => $estado === 'error' ? ($a['categoria'] ?? 'http_5xx') : null,
                'motivo_validacion' => $estado === 'no_verificada' ? 'cifra_no_respaldada' : null,
                'articulos_citados' => $estado === 'respuesta_con_cita' ? '[2]' : null,
                'modo' => 'C',
                'respuesta_texto' => $estado === 'respuesta_con_cita' ? 'Texto sembrado.' : null,
                'llamadas_enviadas' => $a['llamadas'] ?? 1,
                'http' => $reservada ? null : 200,
                'ms' => $reservada ? null : 100,
                'creada_en' => $creada,
                'terminada_en' => $reservada ? null : $creada,
            ];
        }
        foreach (array_chunk($filas, 200) as $trozo) {
            DB::table('consultas_asistente')->insert($trozo);
        }
    }

    /**
     * @return array{filas: int, llamadas: int}
     */
    protected function conteo(): array
    {
        return [
            'filas' => (int) DB::table('consultas_asistente')->count(),
            'llamadas' => (int) DB::table('consultas_asistente')->sum('llamadas_enviadas'),
        ];
    }

    protected function volcado(): string
    {
        return BaseDePruebas::volcar($this->app);
    }

    // ---- Simulación de Cloudflare ----

    /**
     * Simula la IA. $respuesta: null (respuesta correcta sobre el artículo 2), un arreglo o texto (código 200),
     * una respuesta de Http::response() o una función (int $n, Request $pedido) que devuelva cualquiera de las
     * anteriores o lance una excepción. Reemplaza el simulado anterior (Laravel suma los stubs de Http::fake).
     */
    protected function simular(mixed $respuesta = null): void
    {
        $this->llamadas = [];
        $this->opciones = [];

        $manejador = function (Request $pedido, array $opciones = []) use ($respuesta) {
            $this->llamadas[] = $pedido;
            $this->opciones[] = $opciones;
            $n = count($this->llamadas);

            $valor = $respuesta instanceof \Closure ? $respuesta($n, $pedido) : ($respuesta ?? self::cloudflare(self::contenido()));
            if ($valor instanceof PromiseInterface) {
                return $valor;
            }

            return Http::response($valor, 200);
        };

        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(['https://api.cloudflare.com/*' => $manejador]);
    }

    /**
     * Contenido (texto) que devolvería el modelo.
     *
     * @param  mixed  $articulos  normalmente una lista de enteros; puede ser cualquier valor para probar formatos inválidos
     */
    protected static function contenido(string $respuesta = self::RESPUESTA_ARTICULO_2, mixed $articulos = [2], bool $noSe = false): string
    {
        return json_encode(['respuesta' => $respuesta, 'articulos' => $articulos, 'no_se' => $noSe], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Cuerpo de respuesta de Cloudflare. $forma: 'result' (dentro de "result", la observada) o 'raiz'.
     *
     * @param  array<string, mixed>|null  $usage  null = sin "usage"
     * @param  array<string, mixed>  $mensajeExtra
     * @return array<string, mixed>
     */
    protected static function cloudflare(mixed $contenido, string $forma = 'result', ?array $usage = ['prompt_tokens' => 820, 'completion_tokens' => 70, 'total_tokens' => 890], array $mensajeExtra = [], string $finish = 'stop'): array
    {
        $cuerpo = ['choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $contenido] + $mensajeExtra, 'finish_reason' => $finish]]];
        if ($usage !== null) {
            $cuerpo['usage'] = $usage;
        }

        return $forma === 'raiz' ? $cuerpo : ['result' => $cuerpo, 'success' => true, 'errors' => [], 'messages' => []];
    }

    /**
     * HTTP que debe devolver el sitio para cada tipo de simulacionDe().
     */
    protected const HTTP_DE_SIMULACION = [
        'cita' => 200, 'no_se' => 200, 'no_verificada' => 200, 'conexion_y_cita' => 200,
        'timeout' => 504, 'conexion' => 502, 'http500' => 502, 'invalida' => 502, 'cupo' => 503,
    ];

    /**
     * Simulaciones con nombre para mezclar resultados: cita, no_se, no_verificada, timeout, conexion (falla siempre),
     * conexion_y_cita (falla la primera llamada y responde bien la segunda), http500, cupo (429 de Cloudflare) e invalida.
     */
    protected function simulacionDe(string $tipo): \Closure
    {
        return match ($tipo) {
            'cita' => fn () => self::cloudflare(self::contenido()),
            'no_se' => fn () => self::cloudflare(self::contenido('x', [], true)),
            'no_verificada' => fn () => self::cloudflare(self::contenido(self::RESPUESTA_ARTICULO_2, [99])),
            'timeout' => function (): never {
                throw self::fallaDeTiempo();
            },
            'conexion' => function (): never {
                throw self::fallaDeConexion();
            },
            'http500' => fn () => Http::response('error interno', 500),
            'cupo' => fn () => Http::response(['errors' => [['message' => 'limite']]], 429),
            'invalida' => fn () => self::cloudflare('esto no es json'),
            'conexion_y_cita' => fn (int $n) => $n === 1 ? throw self::fallaDeConexion() : self::cloudflare(self::contenido()),
            default => throw new \InvalidArgumentException("Simulación desconocida: {$tipo}"),
        };
    }

    protected static function fallaDeConexion(): ConnectionException
    {
        return new ConnectionException('cURL error 7: Failed to connect to api.cloudflare.com port 443 after 12 ms: MARCADOR-EXCEPCION-6032');
    }

    protected static function fallaDeTiempo(): ConnectionException
    {
        return new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received MARCADOR-EXCEPCION-6032');
    }

    /**
     * @return array<string, mixed>
     */
    protected function cuerpoEnviado(int $indice = 0): array
    {
        $this->assertArrayHasKey($indice, $this->llamadas, 'No hubo una llamada número '.($indice + 1).' al simulado.');

        return json_decode($this->llamadas[$indice]->body(), true) ?? [];
    }

    protected function mensajeDe(string $rol, int $indice = 0): string
    {
        foreach ($this->cuerpoEnviado($indice)['messages'] ?? [] as $mensaje) {
            if (($mensaje['role'] ?? null) === $rol) {
                $contenido = $mensaje['content'] ?? '';

                return is_string($contenido) ? $contenido : (string) json_encode($contenido, JSON_UNESCAPED_UNICODE);
            }
        }
        $this->fail("La llamada no lleva un mensaje {$rol}.");
    }

    /**
     * Lo que va entre las marcas de la pregunta (supuesto del contrato, 8.2: <PREGUNTA> ... </PREGUNTA>).
     */
    protected function interiorDeLaPregunta(string $contenidoDelUsuario): ?string
    {
        return preg_match('#<PREGUNTA>(.*?)</PREGUNTA>#isu', $contenidoDelUsuario, $m) === 1 ? trim($m[1]) : null;
    }

    // ---- Pedidos ----

    protected function reiniciarSolicitud(): void
    {
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetInstance('redirect');
        Facade::clearResolvedInstances();
    }

    /**
     * @return array<string, mixed>
     */
    protected function cuerpo(array $cambios = []): array
    {
        return array_merge(['pregunta' => self::PREGUNTA, 'torneo' => self::COPA, 'clave_idempotencia' => $this->uuid()], $cambios);
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }

    /**
     * POST JSON con una sesión nueva en memoria. $token: el X-CSRF-TOKEN que viaja (null = no viaja).
     *
     * @param  array<string, mixed>|null  $cuerpo  null = el pedido correcto de siempre
     */
    protected function consultar(?User $usuario, ?array $cuerpo = null, ?string $token = self::TOKEN_CSRF, bool $accept = true): TestResponse
    {
        $cuerpo ??= $this->cuerpo();

        return $this->consultarCrudo($usuario, (string) json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $token, $accept);
    }

    protected function consultarCrudo(?User $usuario, string $contenido, ?string $token = self::TOKEN_CSRF, bool $accept = true): TestResponse
    {
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        if ($usuario !== null) {
            $this->actingAs($usuario);
        }
        $this->withSession(['_token' => self::TOKEN_CSRF]);

        // Límite por IP (D-080): salvo que la prueba fije una IP, cada consulta viene de una IP distinta.
        // '' = sin encabezado; ipRemota fija la dirección de la conexión ($request->ip() sin encabezado).
        $cabeceras = ['Content-Type' => 'application/json'];
        $ip = $this->ipDeLaConsulta ?? $this->ipNueva();
        if ($ip !== '') {
            $cabeceras['CF-Connecting-IP'] = $ip;
        }
        if ($accept) {
            $cabeceras['Accept'] = 'application/json';
        }
        if ($token !== null) {
            $cabeceras['X-CSRF-TOKEN'] = $token;
        }

        $servidor = $this->transformHeadersToServerVars($cabeceras);
        if ($this->ipRemota !== null) {
            $servidor['REMOTE_ADDR'] = $this->ipRemota;
        }

        return $this->call('POST', self::RUTA, [], [], [], $servidor, $contenido);
    }

    /**
     * Pregunta correcta con la IA simulada por $simulado (ver simular()).
     *
     * @param  array<string, mixed>  $cambios
     */
    protected function preguntar(User $usuario, mixed $simulado = null, array $cambios = []): TestResponse
    {
        $this->simular($simulado);

        return $this->consultar($usuario, $this->cuerpo($cambios));
    }

    /**
     * Formulario con sesión nueva en memoria (token de la sesión: TOKEN_CSRF).
     *
     * @param  array<string, mixed>  $datos
     */
    protected function enviarFormulario(string $ruta, ?User $usuario, array $datos = [], ?string $token = self::TOKEN_CSRF): TestResponse
    {
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        if ($usuario !== null) {
            $this->actingAs($usuario);
        }
        $this->withSession(['_token' => self::TOKEN_CSRF]);
        if ($token !== null) {
            $datos += ['_token' => $token];
        }

        return $this->post($ruta, $datos);
    }

    protected function verPagina(string $ruta, ?User $usuario = null): TestResponse
    {
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = [];
        if ($usuario !== null) {
            $this->actingAs($usuario);
        }

        return $this->get($ruta);
    }

    /**
     * Texto de la página a la que redirige la respuesta, con la misma sesión (ahí se ven los mensajes).
     */
    protected function textoTras(TestResponse $respuesta): string
    {
        $html = (string) $respuesta->getContent();
        if ($respuesta->isRedirect()) {
            $destino = (string) parse_url((string) $respuesta->headers->get('Location'), PHP_URL_PATH);
            $html = (string) $this->get($destino === '' ? '/' : $destino)->getContent();
        }

        return $this->textoVisible($html);
    }

    // ---- Afirmaciones comunes ----

    protected const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    /**
     * @return array<string, mixed>
     */
    protected function afirmarError(TestResponse $respuesta, int $http, string $codigo, ?string $mensaje = null): array
    {
        $respuesta->assertStatus($http);
        $json = $respuesta->json();
        $this->assertIsArray($json, 'El cuerpo de un error es JSON.');
        $this->assertSame($codigo, $json['codigo'] ?? null, 'codigo');
        if ($mensaje !== null) {
            $this->assertSame($mensaje, $json['mensaje'] ?? null, 'mensaje');
        }
        $this->assertStringContainsString('application/json', (string) $respuesta->headers->get('Content-Type'));

        return $json;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function afirmarSinClaveSiguiente(array $json): void
    {
        $this->assertArrayNotHasKey('clave_siguiente', $json, 'Un rechazo previo a reservar no trae clave_siguiente.');
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function afirmarConClaveSiguiente(array $json, string $claveEnviada): void
    {
        $this->assertArrayHasKey('clave_siguiente', $json, 'Una consulta ya enviada a Cloudflare trae clave_siguiente.');
        $this->assertMatchesRegularExpression(self::UUID_V4, (string) $json['clave_siguiente']);
        $this->assertNotSame($claveEnviada, $json['clave_siguiente'], 'La clave siguiente es otra.');
    }

    /**
     * @param  array{filas: int, llamadas: int}  $antes
     */
    protected function afirmarNadaReservado(array $antes, string $motivo = ''): void
    {
        $this->assertSame($antes, $this->conteo(), "No se reserva ni se cuenta nada. {$motivo}");
        $this->assertCount(0, $this->llamadas, "No debía llegar ninguna llamada al simulado. {$motivo}");
    }

    protected function ultimaFila(): object
    {
        $fila = DB::table('consultas_asistente')->orderByDesc('id')->first();
        $this->assertNotNull($fila, 'Se esperaba una fila en consultas_asistente.');

        return $fila;
    }

    /**
     * Segundos entre la hora actual (congelada) y un momento futuro.
     */
    protected function segundosHasta(string $momento): int
    {
        return Carbon::parse($momento, 'UTC')->getTimestamp() - now()->getTimestamp();
    }
}
