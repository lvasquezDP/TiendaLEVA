<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Prueba gratuita
    |--------------------------------------------------------------------------
    |
    | Días de prueba que recibe una tienda nueva al registrarse.
    |
    */

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Plan por defecto
    |--------------------------------------------------------------------------
    |
    | Slug del plan que se asigna automáticamente a las tiendas nuevas. Si no
    | existe, la suscripción queda sin plan hasta que se active manualmente.
    |
    */

    'default_plan_slug' => env('BILLING_DEFAULT_PLAN_SLUG', 'basico'),

];
