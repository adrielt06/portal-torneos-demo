<?php

// Proceso hijo de las pruebas de simultaneidad del asistente. No es una prueba: lo lanza GrupoDeProcesos.
// Lee su trabajo (una línea JSON), inicia sesión con una cuenta de la factory, abre la página del torneo
// (de ahí sale el token CSRF), avisa "LISTO", espera "IR" y manda el POST JSON a /asistente/consultas.
// La IA se simula SIEMPRE aquí adentro: cualquier otra llamada externa se frena (preventStrayRequests).
// Cada llamada simulada suma una línea al archivo "contador". Si el trabajo trae "dentro" y "liberar",
// la llamada simulada "espera": avisa por el archivo "dentro" (con el nivel de transacción que ve) y sigue
// cuando existe el archivo "liberar".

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
    'services.workers_ai.account_id' => 'cuenta-ficticia',
    'services.workers_ai.token' => 'token-ficticio',
]);

$contenidoDelModelo = $trabajo['contenido'] ?? json_encode([
    'respuesta' => 'Cada equipo puede anotar hasta 8 personas en su lista.',
    'articulos' => [2],
    'no_se' => false,
], JSON_UNESCAPED_UNICODE);

Http::preventStrayRequests();
Http::fake(['https://api.cloudflare.com/*' => function ($pedido) use ($trabajo, $contenidoDelModelo) {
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
        'result' => [
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $contenidoDelModelo],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 820, 'completion_tokens' => 70, 'total_tokens' => 890],
        ],
        'success' => true,
        'errors' => [],
        'messages' => [],
    ], 200);
}]);

$pedir = static function (string $metodo, string $ruta, array $datos, array &$galleta, ?string $contenido = null, array $servidor = []) use ($app, $kernel) {
    $app->make('session')->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->make('session.store')->flush();
    $app->make('auth')->forgetGuards();
    $app->forgetInstance('auth.driver');
    $app->forgetInstance('redirect');
    Facade::clearResolvedInstances();

    // Cada proceso es una "persona" con su propia IP (límite por IP, D-080); el trabajo puede fijar otra ("ip").
    $servidor += ['HTTP_CF_CONNECTING_IP' => long2ip(0x0A000000 + getmypid())];
    $peticion = Request::create('http://localhost'.$ruta, $metodo, $datos, $galleta, [], $servidor, $contenido);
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
    $patrones = [
        '/data-csrf=["\']([^"\']+)["\']/i',
        '/<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']/i',
        '/<meta[^>]*content=["\']([^"\']+)["\'][^>]*name=["\']csrf-token["\']/i',
        '/<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']/i',
        '/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']_token["\']/i',
    ];
    foreach ($patrones as $patron) {
        if (preg_match($patron, $html, $m) === 1) {
            return html_entity_decode($m[1]);
        }
    }

    return '';
};

// Preparación (sin contar nada): ingreso y carga de la página del torneo.
$error = null;
$galleta = [];
$token = '';
$pagina = $pedir('GET', '/ingreso', [], $galleta);
$login = $pedir('POST', '/ingreso', ['correo' => $trabajo['correo'] ?? '', 'contrasena' => $trabajo['contrasena'] ?? '', '_token' => $tokenDe((string) $pagina->getContent())], $galleta);
if ($login->getStatusCode() !== 302) {
    $error = 'ingreso:'.$login->getStatusCode();
} else {
    $pagina = $pedir('GET', '/torneos/'.($trabajo['torneo'] ?? 'copa-shooter-tactico-5v5'), [], $galleta);
    if ($pagina->getStatusCode() !== 200) {
        $error = 'pagina:'.$pagina->getStatusCode();
    } else {
        $token = $tokenDe((string) $pagina->getContent());
        if ($token === '') {
            $error = 'sin_token_csrf_en_la_pagina';
        }
    }
}

fwrite(STDOUT, "LISTO\n");
fflush(STDOUT);
fgets(STDIN);

if ($error !== null) {
    fwrite(STDOUT, json_encode(['resultado' => ['error' => $error]])."\n");
    exit(0);
}

$cuerpo = [
    'pregunta' => $trabajo['pregunta'] ?? '¿Cuántas personas puede anotar cada equipo en la lista?',
    'torneo' => $trabajo['torneo'] ?? 'copa-shooter-tactico-5v5',
    'clave_idempotencia' => $trabajo['clave_idempotencia'] ?? '',
];
if (isset($trabajo['modo'])) {
    $cuerpo['modo'] = $trabajo['modo'];
}

$respuesta = $pedir('POST', '/asistente/consultas', [], $galleta, json_encode($cuerpo, JSON_UNESCAPED_UNICODE), [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_X_CSRF_TOKEN' => $token,
] + (isset($trabajo['ip']) ? ['HTTP_CF_CONNECTING_IP' => (string) $trabajo['ip']] : []));

$json = json_decode((string) $respuesta->getContent(), true);
$json = is_array($json) ? $json : [];
fwrite(STDOUT, json_encode(['resultado' => [
    'estado' => $respuesta->getStatusCode(),
    'codigo' => $json['codigo'] ?? null,
    'motivo' => $json['motivo'] ?? null,
    'tipo' => $json['tipo'] ?? null,
    'repetida' => $json['repetida'] ?? null,
    'retry_after' => $respuesta->headers->get('Retry-After'),
    'error' => null,
]])."\n");
