<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reglas de uso de la demo
    |--------------------------------------------------------------------------
    |
    | Versión vigente de las reglas de uso. Se guarda al registrarse.
    |
    */

    'reglas_uso_version' => env('REGLAS_USO_VERSION') ?: 'v1',

    /*
    |--------------------------------------------------------------------------
    | Resultado de /estado
    |--------------------------------------------------------------------------
    |
    | Archivo local donde /estado guarda 15 segundos el resultado de la consulta
    | a la base, para que recargar sin parar no despierte a Neon.
    |
    */

    'estado_archivo' => storage_path('framework/estado.json'),

    /*
    |--------------------------------------------------------------------------
    | Prueba temporal de la conexión con la IA (/admin/prueba-ia)
    |--------------------------------------------------------------------------
    |
    | habilitada: solo la palabra "true" la enciende; por omisión está apagada.
    | max_llamadas: valor crudo; el tope efectivo (máximo fijo 12) se calcula en
    | App\PruebaIa\Tope.
    |
    */

    'prueba_ia' => [
        'habilitada' => env('PRUEBA_IA_HABILITADA') === true,
        'max_llamadas' => env('PRUEBA_IA_MAX_LLAMADAS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuentas de prueba (php artisan demo:preparar)
    |--------------------------------------------------------------------------
    |
    | Los correos y las contraseñas vienen de variables de entorno: no están
    | en el repositorio ni se escriben en los logs.
    |
    */

    'cuentas_prueba' => [
        [
            'apodo' => 'Jugador de prueba 1',
            'rol' => 'jugador',
            'correo' => env('CUENTA_JUGADOR_1_CORREO'),
            'clave' => env('CUENTA_JUGADOR_1_CLAVE'),
        ],
        [
            'apodo' => 'Jugador de prueba 2',
            'rol' => 'jugador',
            'correo' => env('CUENTA_JUGADOR_2_CORREO'),
            'clave' => env('CUENTA_JUGADOR_2_CLAVE'),
        ],
        [
            'apodo' => 'Administrador de prueba',
            'rol' => 'administrador',
            'correo' => env('CUENTA_ADMIN_CORREO'),
            'clave' => env('CUENTA_ADMIN_CLAVE'),
        ],
    ],

];
