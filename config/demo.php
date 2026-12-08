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
    | Asistente de reglamentos (contrato reglamentos-y-asistente.md, sección 10)
    |--------------------------------------------------------------------------
    |
    | Valores crudos: se interpretan en App\Asistente\Servicio\ConfigAsistente.
    | habilitado: solo la palabra "true" lo enciende; por omisión está apagado.
    | modo_modelo: C, B o A (ausente equivale a C; otro valor es configuración inválida).
    | topes: solo pueden BAJAR los topes fijos del código (jugador: 10 por hora y 5 por día;
    | administrador: 30 por hora y 30 por día; sitio: 250 por día y 7.500 por mes).
    | Las claves de Cloudflare están en config/services.php (workers_ai).
    |
    */

    'asistente' => [
        'habilitado' => env('ASISTENTE_HABILITADO') === true,
        'consentimiento_version' => env('ASISTENTE_CONSENTIMIENTO_VERSION') ?: 'v1',
        'modo_modelo' => env('ASISTENTE_MODO_MODELO'),
        'topes' => [
            'cuenta_hora' => env('ASISTENTE_TOPE_CUENTA_HORA'),
            'cuenta_dia' => env('ASISTENTE_TOPE_CUENTA_DIA'),
            'admin_hora' => env('ASISTENTE_TOPE_ADMIN_HORA'),
            'admin_dia' => env('ASISTENTE_TOPE_ADMIN_DIA'),
            'sitio_dia' => env('ASISTENTE_TOPE_SITIO_DIA'),
            'sitio_mes' => env('ASISTENTE_TOPE_SITIO_MES'),
        ],
        // Protección (contrato asistente-proteccion.md, sección 5). Valores crudos: se interpretan
        // en ConfigAsistente. filtro_inyeccion: solo el valor "apagado" desactiva la categoría
        // `instrucciones` (solo durante la evaluación del modelo, con permiso); otro valor es `activo`.
        'filtro_inyeccion' => env('ASISTENTE_FILTRO_INYECCION'),
        'disyuntor' => [
            'fallas' => env('ASISTENTE_DISYUNTOR_FALLAS'),
            'ventana_segundos' => env('ASISTENTE_DISYUNTOR_VENTANA_SEGUNDOS'),
            'espera_segundos' => env('ASISTENTE_DISYUNTOR_ESPERA_SEGUNDOS'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites por IP (D-080)
    |--------------------------------------------------------------------------
    |
    | Valores crudos: se interpretan en App\Limites\LimiteIp. Solo pueden BAJAR
    | los topes fijos del código (10 por minuto en registro e ingreso, 30 por
    | hora en el asistente). Negativo o no entero equivale a 0.
    |
    */

    'limites_ip' => [
        'sesion_minuto' => env('SESION_TOPE_IP_MINUTO'),
        'asistente_hora' => env('ASISTENTE_TOPE_IP_HORA'),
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
