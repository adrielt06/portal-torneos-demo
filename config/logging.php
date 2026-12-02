<?php

use App\Logging\FormatoJson;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Log Channel
    |--------------------------------------------------------------------------
    |
    | Una línea JSON por evento, a la salida de errores (stderr) del contenedor.
    | Los campos permitidos de cada evento están en App\Logging\FormatoJson.
    |
    */

    'default' => env('LOG_CHANNEL', 'stderr'),

    /*
    |--------------------------------------------------------------------------
    | Deprecations Log Channel
    |--------------------------------------------------------------------------
    |
    | Los avisos de código obsoleto no se registran.
    |
    */

    'deprecations' => [
        'channel' => 'null',
        'trace' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Log Channels
    |--------------------------------------------------------------------------
    |
    | No hay canales que escriban archivos ni envíen datos a servicios externos.
    |
    */

    'channels' => [

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'info'),
            'handler' => StreamHandler::class,
            'handler_with' => [
                'stream' => 'php://stderr',
            ],
            'formatter' => FormatoJson::class,
            'processors' => [],
        ],

        // Por compatibilidad con un LOG_CHANNEL=stack heredado: solo stderr.
        'stack' => [
            'driver' => 'stack',
            'channels' => ['stderr'],
            'ignore_exceptions' => false,
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        // Laravel lo usa si no puede crear el canal configurado. Su formato no es JSON y puede
        // incluir mensajes de excepción, así que descarta todo en vez de escribirlo.
        'emergency' => [
            'path' => 'php://memory',
        ],

    ],

];
