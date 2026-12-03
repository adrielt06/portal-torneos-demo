<?php

// Proceso hijo de las pruebas de simultaneidad. No es una prueba: lo lanza Tests\Support\Concurrencia.
// Lee su trabajo (una línea JSON), prepara los pedidos, avisa "LISTO", espera "IR" y dispara todo junto.
// Los pedidos pasan por el núcleo HTTP completo de la aplicación (rutas, middleware y controladores).

use Illuminate\Contracts\Console\Kernel as KernelDeConsola;
use Illuminate\Contracts\Http\Kernel as KernelHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Tests\Support\BaseDePruebas;

ini_set('display_errors', '0');

$raiz = dirname(__DIR__, 2);
require $raiz.'/vendor/autoload.php';

$app = require $raiz.'/bootstrap/app.php';
$modo = $argv[1] ?? 'http';
$trabajo = json_decode((string) fgets(STDIN), true) ?: [];

$esperar = static function (): void {
    fwrite(STDOUT, "LISTO\n");
    fflush(STDOUT);
    fgets(STDIN);
};

if ($modo === 'artisan') {
    $kernel = $app->make(KernelDeConsola::class);
    $kernel->bootstrap();
    BaseDePruebas::proteger($app);
    BaseDePruebas::aplicarEsquema($app, (string) getenv('PT_ESQUEMA'));

    $esperar();

    $codigo = $kernel->call($trabajo['comando'] ?? 'demo:preparar');
    fwrite(STDOUT, json_encode(['codigo' => $codigo, 'salida' => $kernel->output()], JSON_UNESCAPED_UNICODE)."\n");
    exit(0);
}

$kernel = $app->make(KernelHttp::class);
$kernel->bootstrap();
BaseDePruebas::proteger($app);
BaseDePruebas::aplicarEsquema($app, (string) getenv('PT_ESQUEMA'));
$app->make('config')->set('session.driver', 'database');

$pedir = static function (string $metodo, string $ruta, array $datos, array &$galleta, ?string $ip = null) use ($app, $kernel) {
    // Un pedido nuevo no hereda lo que quedó en memoria del anterior (ni el manejador de sesión con su "exists").
    $app->make('session')->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->make('session.store')->flush();
    $app->make('auth')->forgetGuards();
    $app->forgetInstance('auth.driver'); // el guardia del pedido anterior (con su usuario) no se reutiliza
    $app->forgetInstance('redirect'); // el redirector guarda la sesión del pedido anterior
    Facade::clearResolvedInstances();

    // Límite por IP (D-080): por defecto cada pedido es de una IP distinta; el trabajo puede fijar una ("ip").
    static $n = 0;
    $ip ??= long2ip(0x0A000000 + (getmypid() % 60000) * 256 + (++$n % 256));
    $peticion = Request::create('http://localhost'.$ruta, $metodo, $datos, $galleta, [], ['HTTP_CF_CONNECTING_IP' => $ip]);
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

$texto = static fn (string $html): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(?!\/)/', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

// Preparación: cada pedido tiene su propia persona (cookie y token reales), sin contar en ningún tope.
$preparados = [];
foreach ($trabajo['pedidos'] ?? [] as $indice => $pedido) {
    $galleta = [];
    $pagina = $pedir('GET', $pedido['pagina'], [], $galleta);
    $preparados[$indice] = ['galleta' => $galleta, 'token' => $tokenDe((string) $pagina->getContent())];
}

$esperar();

// Disparo: solo los POST, uno tras otro, sin nada en el medio.
$respuestas = [];
foreach ($trabajo['pedidos'] ?? [] as $indice => $pedido) {
    $galleta = $preparados[$indice]['galleta'];
    $datos = $pedido['datos'] + ['_token' => $preparados[$indice]['token']];
    $respuesta = $pedir('POST', $pedido['ruta'], $datos, $galleta, $pedido['ip'] ?? null);
    $respuestas[$indice] = [$respuesta, $galleta];
}

// Lectura: se sigue la redirección para ver los mensajes que dejó el servidor.
$resultados = [];
foreach ($trabajo['pedidos'] ?? [] as $indice => $pedido) {
    [$respuesta, $galleta] = $respuestas[$indice];
    $estado = $respuesta->getStatusCode();
    $destino = $respuesta->headers->get('Location');
    $contenido = (string) $respuesta->getContent();

    if (($pedido['seguir'] ?? false) && $destino !== null) {
        $siguiente = $pedir('GET', (string) (parse_url($destino, PHP_URL_PATH) ?: '/'), [], $galleta);
        $contenido = (string) $siguiente->getContent();
    }

    $visible = $texto($contenido);
    $resultados[] = [
        'etiqueta' => $pedido['etiqueta'] ?? null,
        'estado' => $estado,
        'ruta' => $destino === null ? null : (string) (parse_url($destino, PHP_URL_PATH) ?: '/'),
        'reintento' => $respuesta->headers->get('Retry-After'),
        'hallados' => array_values(array_filter($pedido['buscar'] ?? [], fn (string $s) => str_contains($visible, $s))),
    ];
}

fwrite(STDOUT, json_encode(['resultados' => $resultados], JSON_UNESCAPED_UNICODE)."\n");
