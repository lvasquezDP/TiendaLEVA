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

];
