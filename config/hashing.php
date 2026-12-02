<?php

$costo = (int) env('BCRYPT_ROUNDS', 12);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    */

    'driver' => 'bcrypt',

    /*
    |--------------------------------------------------------------------------
    | Bcrypt Options
    |--------------------------------------------------------------------------
    |
    | El costo sale de BCRYPT_ROUNDS y, fuera de las pruebas, nunca baja de 10
    | (mínimo pendiente de verificar con una fuente, ver contrato de sesión).
    | "verify" rechaza un hash que no sea bcrypt en vez de compararlo.
    |
    */

    'bcrypt' => [
        'rounds' => env('APP_ENV') === 'testing' ? max(4, $costo) : max(10, $costo),
        'verify' => true,
        'limit' => null,
    ],

];
