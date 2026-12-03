<?php

// Proceso hijo de la prueba de simultaneidad del registro del resultado para el disyuntor
// (docs/contratos/asistente-proteccion.md, criterio 25). No es una prueba: lo lanza GrupoDeProcesos.
// Lee su trabajo (una línea JSON con "clase": exito, falla, apagar o cupo), prepara la aplicación y la conexión,
// avisa "LISTO", espera "IR" y llama a ResultadoParaDisyuntor::registrar() con esa clase.
// No llama a ningún servicio externo. Los logs de la aplicación salen por stderr (los lee el padre).

use App\Asistente\Servicio\Puntos\ResultadoParaDisyuntor;
use Illuminate\Contracts\Http\Kernel as KernelHttp;
use Illuminate\Http\Request;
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
Http::preventStrayRequests();

// Los eventos de log llevan el identificador del pedido: se le da uno a este proceso.
$app->instance('request', Request::create('http://localhost/'));

// Se abre la conexión y se cargan las clases antes de la señal, para que la carrera sea lo más pareja posible.
$app->make('db')->connection()->select('select 1');
$registro = $app->make(ResultadoParaDisyuntor::class);

fwrite(STDOUT, "LISTO\n");
fflush(STDOUT);
fgets(STDIN);

$error = null;
try {
    $registro->registrar((string) ($trabajo['clase'] ?? 'falla'));
} catch (Throwable $e) {
    $error = get_class($e);
}

fwrite(STDOUT, json_encode(['resultado' => ['error' => $error]])."\n");
