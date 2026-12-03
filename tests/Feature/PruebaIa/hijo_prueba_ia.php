<?php

// Proceso hijo de las pruebas de simultaneidad de la prueba de IA. No es una prueba: lo lanza GrupoDeHijos.
// Lee su trabajo (una línea JSON), inicia sesión como administrador, abre la página, avisa "LISTO",
// espera "IR" y manda el POST. La IA se simula SIEMPRE aquí adentro: cualquier otra llamada externa se frena.
// Cada llamada simulada suma una línea al archivo "contador". Si el trabajo trae "dentro" y "liberar",
// la llamada simulada "espera": avisa por el archivo "dentro" (con el nivel de transacción que ve)
// y sigue cuando existe el archivo "liberar".

use Illuminate\Contracts\Http\Kernel as KernelHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Tests\Support\BaseDePruebas;

ini_set('display_errors', '0');

$raiz = dirname(__DIR__, 3);
require $raiz.'/vendor/autoload.php';

$app = require $raiz.'/bootstrap/app.php';
$trabajo = json_decode((string) fgets(STDIN), true) ?: [];

$kernel = $app->make(KernelHttp::class);
$kernel->bootstrap();
BaseDePruebas::proteger($app);
BaseDePruebas::aplicarEsquema($app, (string) getenv('PT_ESQUEMA'));
$app->make('config')->set([
    'session.driver' => 'database',
    'demo.prueba_ia.habilitada' => true,
    'demo.prueba_ia.max_llamadas' => (string) ($trabajo['tope'] ?? '8'),
    'services.workers_ai.account_id' => 'cuenta-ficticia',
    'services.workers_ai.token' => 'token-ficticio',
]);

Http::preventStrayRequests();
Http::fake(['https://api.cloudflare.com/*' => function ($pedido) use ($trabajo) {
    file_put_contents($trabajo['contador'], "1\n", FILE_APPEND | LOCK_EX);

    if (! empty($trabajo['dentro'])) {
        file_put_contents($trabajo['dentro'], json_encode([
            'nivel' => DB::transactionLevel(),
            'pdo_en_transaccion' => DB::connection()->getPdo()->inTransaction(),
        ]));
        $limite = microtime(true) + 60;
        while (! file_exists((string) $trabajo['liberar']) && microtime(true) < $limite) {
            usleep(10_000);
        }
    }

    return Http::response([
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => json_encode(['respuesta' => 'Cada equipo puede anotar 8 personas como máximo (artículo 2).', 'articulo' => 2, 'no_se' => false], JSON_UNESCAPED_UNICODE)],
            'finish_reason' => 'stop',
        ]],
        'usage' => ['prompt_tokens' => 410, 'completion_tokens' => 60, 'total_tokens' => 470],
    ], 200);
}]);

$pedir = static function (string $metodo, string $ruta, array $datos, array &$galleta) use ($app, $kernel) {
    $app->make('session')->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->make('session.store')->flush();
    $app->make('auth')->forgetGuards();
    $app->forgetInstance('auth.driver');
    $app->forgetInstance('redirect');
    Facade::clearResolvedInstances();

    // Cada proceso es una "persona" con su propia IP: el límite por IP (D-080) no mezcla a los procesos.
    $peticion = Request::create('http://localhost'.$ruta, $metodo, $datos, $galleta, [], ['HTTP_CF_CONNECTING_IP' => long2ip(0x0A000000 + getmypid())]);
    $respuesta = $kernel->handle($peticion);
    $kernel->terminate($peticion, $respuesta);

    foreach ($respuesta->headers->getCookies() as $cookie) {
        $vencida = $cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time();
        if ($vencida || $cookie->getValue() === null || $cookie->getValue() === '') {
            unset($galleta[$cookie->getName()]);
        } else {
            $galleta[$cookie->getName()] = $cookie->getValue();
        }
    }

    return $respuesta;
};

$tokenDe = static function (string $html): string {
    if (preg_match('/<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']/i', $html, $m) === 1
        || preg_match('/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']_token["\']/i', $html, $m) === 1) {
        return html_entity_decode($m[1]);
    }

    return '';
};

// Preparación (sin contar nada): ingreso y carga de la página.
$error = null;
$galleta = [];
$token = '';
$pagina = $pedir('GET', '/ingreso', [], $galleta);
$login = $pedir('POST', '/ingreso', ['correo' => $trabajo['correo'] ?? '', 'contrasena' => $trabajo['contrasena'] ?? '', '_token' => $tokenDe((string) $pagina->getContent())], $galleta);
if ($login->getStatusCode() !== 302) {
    $error = 'ingreso:'.$login->getStatusCode();
} else {
    $pagina = $pedir('GET', '/admin/prueba-ia', [], $galleta);
    if ($pagina->getStatusCode() !== 200) {
        $error = 'pagina:'.$pagina->getStatusCode();
    } else {
        $token = $tokenDe((string) $pagina->getContent());
    }
}

fwrite(STDOUT, "LISTO\n");
fflush(STDOUT);
fgets(STDIN);

if ($error !== null) {
    fwrite(STDOUT, json_encode(['resultado' => ['error' => $error]])."\n");
    exit(0);
}

$respuesta = $pedir('POST', '/admin/prueba-ia', [
    'variante' => $trabajo['variante'] ?? 'A',
    'clave_idempotencia' => $trabajo['clave_idempotencia'] ?? '',
    '_token' => $token,
], $galleta);

$destino = $respuesta->headers->get('Location');
fwrite(STDOUT, json_encode(['resultado' => [
    'estado' => $respuesta->getStatusCode(),
    'ruta' => $destino === null ? null : (string) (parse_url($destino, PHP_URL_PATH) ?: '/'),
    'error' => null,
]])."\n");
