<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Session Driver
    |--------------------------------------------------------------------------
    |
    | Las sesiones están en PostgreSQL para poder invalidarlas en el servidor. El
    | controlador "database" lo reemplaza App\Sesion\ManejadorSinHuella (ver
    | AppServiceProvider): no guarda IP ni navegador.
    |
    */

    'driver' => env('SESSION_DRIVER', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Session Lifetime
    |--------------------------------------------------------------------------
    |
    | Minutos de inactividad.
    |
    */

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => false,

    /*
    |--------------------------------------------------------------------------
    | Session Encryption
    |--------------------------------------------------------------------------
    |
    | El contenido no se cifra (el reemplazo de "database" no lo admite);
    | lo que viaja en la cookie sí va cifrado.
    |
    */

    'encrypt' => false,

    'files' => storage_path('framework/sessions'),

    'connection' => null,

    'table' => 'sessions',

    'store' => null,

    'lottery' => [2, 100],

    'cookie' => Str::slug((string) env('APP_NAME', 'portal-torneos-demo')).'-session',

    'path' => '/',

    /*
    |--------------------------------------------------------------------------
    | Cookie sin Domain, Secure, HttpOnly y SameSite=Lax
    |--------------------------------------------------------------------------
    |
    | "secure" vale true siempre en producción, aunque SESSION_SECURE_COOKIE falte o esté vacía.
    |
    */

    'domain' => null,

    'secure' => env('APP_ENV', 'production') === 'production'
        || filter_var(env('SESSION_SECURE_COOKIE', false), FILTER_VALIDATE_BOOLEAN),

    'http_only' => true,

    'same_site' => 'lax',

    'partitioned' => false,

    'serialization' => 'json',

];
