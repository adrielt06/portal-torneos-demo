<?php

namespace Tests\Feature\PruebaIa;

use App\Models\PruebaIa;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Apoyo común de las pruebas de docs/contratos/prueba-ia.md.
 * La IA se simula siempre con Http::fake; nunca se llama a Cloudflare.
 * Cada llamada que llega al simulado queda en $llamadas (con las opciones del cliente en $opciones).
 */
trait ConPruebaIa
{
    protected const RUTA = '/admin/prueba-ia';

    protected const MODELO = '@cf/google/gemma-4-26b-a4b-it';

    protected const URL_CLOUDFLARE = 'https://api.cloudflare.com/client/v4/accounts/cuenta-ficticia/ai/run/@cf/google/gemma-4-26b-a4b-it';

    protected const TOKEN_CSRF = 'token-csrf-marcador-4242';

    protected const PREGUNTA = '¿Cuántas personas puede anotar cada equipo en la lista?';

    protected const MSG_TOPE = 'No hay llamadas disponibles: se alcanzó el tope de la prueba.';

    protected const MSG_EN_CURSO = 'Hay una prueba en curso. Esperá unos segundos.';

    protected const MSG_SIN_CONFIGURAR = 'La conexión con la IA no está configurada.';

    protected const MSG_PEDIDO_INVALIDO = 'Pedido inválido. Recargá la página.';

    protected const MSG_SIN_PERMISO = 'No tenés permiso para ver esta página.';

    protected const MSG_CADUCO = 'La página caducó.';

    protected const MSG_REPETIDA = 'La prueba está en curso o quedó interrumpida. Recargá la página para generar una nueva.';

    /** @var list<Request> */
    protected array $llamadas = [];

    /** @var list<array<string, mixed>> */
    protected array $opciones = [];

    protected function prepararPruebaIa(): void
    {
        $this->configurar();
        $this->simular();
    }

    /**
     * Configuración de una prueba habilitada con tope 8 (cadena cruda, como la variable de entorno).
     *
     * @param  array<string, mixed>  $cambios
     */
    protected function configurar(array $cambios = []): void
    {
        config(array_merge([
            'demo.prueba_ia.habilitada' => true,
            'demo.prueba_ia.max_llamadas' => '8',
            'services.workers_ai.account_id' => 'cuenta-ficticia',
            'services.workers_ai.token' => 'token-ficticio',
        ], $cambios));
    }

    /**
     * Contenido JSON correcto (el que debería devolver el modelo).
     *
     * @param  array<string, mixed>  $cambios
     */
    protected static function contenidoCorrecto(array $cambios = []): string
    {
        return json_encode(array_merge([
            'respuesta' => 'Cada equipo puede anotar 8 personas como máximo (artículo 2).',
            'articulo' => 2,
            'no_se' => false,
        ], $cambios), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Cuerpo de respuesta con "choices" en la raíz.
     *
     * @param  array<string, mixed>|null  $usage  null = sin "usage"
     * @param  array<string, mixed>  $mensajeExtra
     * @param  array<string, mixed>  $raizExtra
     * @return array<string, mixed>
     */
    protected static function cuerpoRaiz(
        mixed $contenido = 'CORRECTO',
        string $finish = 'stop',
        ?array $usage = ['prompt_tokens' => 410, 'completion_tokens' => 60, 'total_tokens' => 470],
        array $mensajeExtra = [],
        array $raizExtra = [],
    ): array {
        $mensaje = ['role' => 'assistant', 'content' => $contenido === 'CORRECTO' ? self::contenidoCorrecto() : $contenido] + $mensajeExtra;
        $cuerpo = ['choices' => [['index' => 0, 'message' => $mensaje, 'finish_reason' => $finish]]];
        if ($usage !== null) {
            $cuerpo['usage'] = $usage;
        }

        return $cuerpo + $raizExtra;
    }

    /**
     * El mismo cuerpo, con "choices" dentro de "result".
     *
     * @param  array<string, mixed>|null  $usage
     * @return array<string, mixed>
     */
    protected static function cuerpoResult(
        mixed $contenido = 'CORRECTO',
        string $finish = 'stop',
        ?array $usage = ['prompt_tokens' => 410, 'completion_tokens' => 60, 'total_tokens' => 470],
    ): array {
        return ['result' => self::cuerpoRaiz($contenido, $finish, $usage), 'success' => true, 'errors' => [], 'messages' => []];
    }

    /**
     * Simula la IA. $respuesta puede ser: null (respuesta correcta), un arreglo o texto (cuerpo con código 200),
     * una respuesta de Http::response() o una función (int $n, Request $pedido) que devuelva cualquiera
     * de las anteriores o lance una excepción. Registra cada llamada en $llamadas.
     */
    protected function simular(mixed $respuesta = null): void
    {
        $this->llamadas = [];
        $this->opciones = [];

        $manejador = function (Request $pedido, array $opciones = []) use ($respuesta) {
            $this->llamadas[] = $pedido;
            $this->opciones[] = $opciones;
            $n = count($this->llamadas);

            $valor = $respuesta instanceof \Closure ? $respuesta($n, $pedido) : ($respuesta ?? self::cuerpoRaiz());
            if ($valor instanceof PromiseInterface) {
                return $valor;
            }

            return Http::response($valor, 200);
        };

        // Http::fake() suma simulados; para reemplazar el anterior se parte de un cliente HTTP nuevo.
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        // Solo la dirección de Cloudflare está simulada: cualquier otra llamada la frena preventStrayRequests().
        Http::fake(['https://api.cloudflare.com/*' => $manejador]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function cuerpoEnviado(int $indice = 0): array
    {
        $this->assertArrayHasKey($indice, $this->llamadas, 'No hubo una llamada número '.($indice + 1).' al simulado.');

        return json_decode($this->llamadas[$indice]->body(), true) ?? [];
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }

    protected function administrador(array $atributos = []): User
    {
        return User::factory()->administrador()->create($atributos);
    }

    protected function jugador(array $atributos = []): User
    {
        return User::factory()->jugador()->create($atributos);
    }

    private function reiniciarSolicitud(): void
    {
        $this->flushSession();
        $this->app->make('auth')->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app->forgetInstance('redirect');
        Facade::clearResolvedInstances();
    }

    /**
     * POST al formulario con una sesión nueva en memoria (token de la sesión: TOKEN_CSRF).
     * $tokenEnviado: el _token que viaja en el cuerpo; null = el campo no viaja.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $servidor
     */
    protected function enviarPrueba(?User $usuario, array $datos = [], array $servidor = [], ?string $tokenEnviado = self::TOKEN_CSRF): TestResponse
    {
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = $servidor;
        if ($usuario !== null) {
            $this->actingAs($usuario);
        }
        $this->withSession(['_token' => self::TOKEN_CSRF]);
        if ($tokenEnviado !== null) {
            $datos += ['_token' => $tokenEnviado];
        }

        return $this->post(self::RUTA, $datos);
    }

    /**
     * @param  array<string, string>  $servidor
     */
    protected function verPagina(?User $usuario, array $servidor = []): TestResponse
    {
        $this->reiniciarSolicitud();
        $this->defaultHeaders = [];
        $this->serverVariables = $servidor;
        if ($usuario !== null) {
            $this->actingAs($usuario);
        }

        return $this->get(self::RUTA);
    }

    /**
     * Texto que ve la persona: el de la respuesta o, si es una redirección, el de la página a la que lleva.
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

    /**
     * Html de la página a la que redirige (o el de la respuesta).
     */
    protected function htmlTras(TestResponse $respuesta): string
    {
        $html = (string) $respuesta->getContent();
        if ($respuesta->isRedirect()) {
            $destino = (string) parse_url((string) $respuesta->headers->get('Location'), PHP_URL_PATH);
            $html = (string) $this->get($destino === '' ? '/' : $destino)->getContent();
        }

        return $html;
    }

    /**
     * Hace una llamada correcta o simulada y devuelve la fila guardada junto con la respuesta del POST.
     *
     * @return array{0: PruebaIa, 1: TestResponse}
     */
    protected function llamarUnaVez(mixed $simulado = null, string $variante = 'A', ?User $usuario = null): array
    {
        $this->simular($simulado);
        $usuario ??= $this->administrador();
        $clave = $this->uuid();

        $respuesta = $this->enviarPrueba($usuario, ['variante' => $variante, 'clave_idempotencia' => $clave]);

        $this->assertSame(302, $respuesta->getStatusCode(), 'Una llamada hecha (aunque falle) redirige a la página.');
        $this->assertSame(self::RUTA, parse_url((string) $respuesta->headers->get('Location'), PHP_URL_PATH));
        $this->assertCount(1, $this->llamadas, 'Se esperaba exactamente una llamada al simulado.');
        $fila = PruebaIa::query()->where('clave_idempotencia', $clave)->first();
        $this->assertNotNull($fila, 'La llamada debe dejar su fila.');

        return [$fila, $respuesta];
    }

    protected function afirmarSinLlamadasNiFilas(): void
    {
        $this->assertCount(0, $this->llamadas, 'No debía llegar ninguna llamada al simulado.');
        $this->assertSame(0, PruebaIa::query()->count(), 'No debía quedar ninguna fila.');
    }

    /**
     * Crea n filas terminadas (cuentan en el tope), sin tokens.
     */
    protected function sembrarFilas(int $cantidad, string $estado = 'ok'): void
    {
        $factory = PruebaIa::factory()->count($cantidad)->sinTokens();
        if ($estado !== 'ok') {
            $factory = PruebaIa::factory()->count($cantidad)->conError($estado);
        }
        $factory->create();
    }

    protected function sembrarReservada(int $segundosDeAntiguedad, ?string $clave = null): PruebaIa
    {
        return PruebaIa::factory()->reservada()->create([
            'clave_idempotencia' => $clave ?? $this->uuid(),
            'created_at' => now()->subSeconds($segundosDeAntiguedad),
        ]);
    }

    protected function rutaTemporal(): string
    {
        $ruta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pt_ia_'.bin2hex(random_bytes(6));
        $this->beforeApplicationDestroyed(static function () use ($ruta): void {
            @unlink($ruta);
        });

        return $ruta;
    }

    protected function lineasDeArchivo(string $ruta): int
    {
        if (! is_file($ruta)) {
            return 0;
        }

        return count(file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
    }

    /**
     * Trabajo para un proceso hijo (ver hijo_prueba_ia.php).
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function trabajoHijo(User $usuario, string $clave, string $contador, array $extra = []): array
    {
        return $extra + [
            'correo' => $usuario->correo,
            'contrasena' => \Database\Factories\UserFactory::CLAVE_DE_PRUEBA,
            'variante' => 'A',
            'clave_idempotencia' => $clave,
            'contador' => $contador,
            'tope' => '8',
        ];
    }
}
