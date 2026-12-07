<?php

// Proceso hijo de las pruebas de simultaneidad de amistades e inscripción. No es una prueba: lo lanza Lanzador.
// Lee su trabajo (una línea JSON) con una o más "cuentas" (correo y contraseña de cuentas ficticias de la factory),
// ingresa con cada una (cookie y token CSRF reales), avisa "LISTO", espera "IR" y manda todos los pedidos juntos.
// Los pedidos pasan por el núcleo HTTP completo (rutas, middleware y controladores). No llama a ningún servicio externo.

use Illuminate\Contracts\Http\Kernel as KernelHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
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
$app->make('config')->set('session.driver', 'database');

$pedir = static function (string $metodo, string $ruta, array $datos, array &$galleta, ?string $ip = null) use ($app, $kernel) {
    // Un pedido nuevo no hereda lo que quedó en memoria del anterior.
    $app->make('session')->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->make('session.store')->flush();
    $app->make('auth')->forgetGuards();
    $app->forgetInstance('auth.driver');
    $app->forgetInstance('redirect');
    Facade::clearResolvedInstances();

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
    $patrones = [
        '/<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']/i',
        '/<input[^>]*value=["\']([^"\']+)["\'][^>]*name=["\']_token["\']/i',
        '/<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']/i',
        '/<meta[^>]*content=["\']([^"\']+)["\'][^>]*name=["\']csrf-token["\']/i',
    ];
    foreach ($patrones as $patron) {
        if (preg_match($patron, $html, $m) === 1) {
            return html_entity_decode($m[1]);
        }
    }

    return '';
};

$texto = static fn (string $html): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(?!\/)/', ' <', (string) preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

// Preparación (sin tocar los topes de las rutas probadas): ingreso de cada cuenta.
$jarras = [];
$tokens = [];
$error = null;
foreach ($trabajo['cuentas'] ?? [] as $i => $cuenta) {
    $galleta = [];
    $pagina = $pedir('GET', '/ingreso', [], $galleta);
    $ingreso = $pedir('POST', '/ingreso', ['correo' => $cuenta['correo'], 'contrasena' => $cuenta['contrasena'], '_token' => $tokenDe((string) $pagina->getContent())], $galleta);
    $destino = (string) (parse_url((string) $ingreso->headers->get('Location'), PHP_URL_PATH) ?: '');
    if ($ingreso->getStatusCode() !== 302 || $destino === '/ingreso') {
        $error = "ingreso:{$i}:".$ingreso->getStatusCode();
        break;
    }
    $token = '';
    if (empty($trabajo['sin_token'])) {
        foreach (['/', '/mis-inscripciones', '/amigos'] as $paginaConToken) {
            $token = $tokenDe((string) $pedir('GET', $paginaConToken, [], $galleta)->getContent());
            if ($token !== '') {
                break;
            }
        }
        if ($token === '') {
            $error = "sin_token:{$i}";
            break;
        }
    }
    $jarras[$i] = $galleta;
    $tokens[$i] = $token;
}

fwrite(STDOUT, "LISTO\n");
fflush(STDOUT);
fgets(STDIN);

if ($error !== null) {
    fwrite(STDOUT, json_encode(['error' => $error])."\n");
    exit(0);
}

// Disparo: solo los pedidos, uno tras otro, sin nada en el medio.
$respuestas = [];
foreach ($trabajo['pedidos'] ?? [] as $indice => $pedido) {
    $cuenta = $pedido['cuenta'] ?? 0;
    $galleta = $jarras[$cuenta];
    $metodo = $pedido['metodo'] ?? 'POST';
    $datos = $metodo === 'POST' ? (($pedido['datos'] ?? []) + (empty($pedido['sin_token']) ? ['_token' => $tokens[$cuenta]] : [])) : [];
    $respuesta = $pedir($metodo, $pedido['ruta'], $datos, $galleta, $pedido['ip'] ?? null);
    $jarras[$cuenta] = $galleta;
    $respuestas[$indice] = [$respuesta, $cuenta];
}

// Lectura: se sigue la redirección para ver los mensajes que dejó el servidor.
$resultados = [];
foreach ($trabajo['pedidos'] ?? [] as $indice => $pedido) {
    [$respuesta, $cuenta] = $respuestas[$indice];
    $estado = $respuesta->getStatusCode();
    $destino = $respuesta->headers->get('Location');
    $contenido = (string) $respuesta->getContent();

    if ($estado === 302 && $destino !== null && ($pedido['seguir'] ?? true)) {
        $galleta = $jarras[$cuenta];
        $siguiente = $pedir('GET', (string) (parse_url($destino, PHP_URL_PATH) ?: '/'), [], $galleta);
        $jarras[$cuenta] = $galleta;
        $contenido = (string) $siguiente->getContent();
    }

    preg_match_all('/data-error\s*=\s*["\']([a-z_0-9]+)["\']/i', $contenido, $codigos);
    $visible = $texto($contenido);
    $resultados[] = [
        'etiqueta' => $pedido['etiqueta'] ?? null,
        'estado' => $estado,
        'ruta' => $destino === null ? null : (string) (parse_url($destino, PHP_URL_PATH) ?: '/'),
        'reintento' => $respuesta->headers->get('Retry-After'),
        'errores' => array_values(array_unique($codigos[1])),
        'con_aviso' => str_contains($contenido, 'data-aviso'),
        'hallados' => array_values(array_filter($pedido['buscar'] ?? [], fn (string $s) => str_contains($visible, $s))),
    ];
}

fwrite(STDOUT, json_encode(['resultados' => $resultados], JSON_UNESCAPED_UNICODE)."\n");
