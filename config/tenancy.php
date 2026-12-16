<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dominio central
    |--------------------------------------------------------------------------
    |
    | El dominio donde vive el panel de plataforma y el registro de tiendas.
    | Cualquier subdominio de este dominio se interpreta como una tienda.
    | Ejemplo: demo.tiendaleva.com -> tienda con slug "demo".
    |
    */

    'central_domain' => env('TENANCY_CENTRAL_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),

    /*
    |--------------------------------------------------------------------------
    | Cabecera de resolución
    |--------------------------------------------------------------------------
    |
    | Solo se acepta en entornos local/testing para facilitar pruebas y
    | herramientas. En producción la tienda se resuelve por dominio.
    |
    */

    'header' => 'X-Tenant',

    /*
    |--------------------------------------------------------------------------
    | Valores por defecto para tiendas nuevas
    |--------------------------------------------------------------------------
    |
    | México: peso mexicano y zona horaria America/Mexico_City.
    |
    */

    'default_currency' => env('TENANCY_DEFAULT_CURRENCY', 'MXN'),

    'default_timezone' => env('TENANCY_DEFAULT_TIMEZONE', 'America/Mexico_City'),

    /*
    |--------------------------------------------------------------------------
    | Subdominios reservados
    |--------------------------------------------------------------------------
    |
    | No se pueden asignar a una tienda porque chocan con rutas o servicios
    | de la plataforma.
    |
    */

    'reserved_slugs' => [
        'www', 'admin', 'api', 'app', 'assets', 'blog', 'cdn', 'checkout', 'dashboard',
        'docs', 'ftp', 'help', 'login', 'logout', 'mail', 'panel', 'password', 'pos',
        'register', 'settings', 'smtp', 'static', 'status', 'store', 'stores', 'support',
        'tienda', 'tiendas',
    ],

    /*
    |--------------------------------------------------------------------------
    | Monedas admitidas
    |--------------------------------------------------------------------------
    |
    | Se usan en la configuración de la tienda y en los planes.
    |
    */

    'currencies' => [
        'COP' => 'COP - Peso colombiano',
        'USD' => 'USD - Dólar',
        'MXN' => 'MXN - Peso mexicano',
        'PEN' => 'PEN - Sol',
        'ARS' => 'ARS - Peso argentino',
        'CLP' => 'CLP - Peso chileno',
        'EUR' => 'EUR - Euro',
    ],

];
