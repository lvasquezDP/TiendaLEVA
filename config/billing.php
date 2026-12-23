<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cobro automático de suscripciones
    |--------------------------------------------------------------------------
    |
    | `manual` conserva la activación manual desde /admin/tenants. Los valores
    | `stripe` y `mercadopago` habilitan el checkout y los webhooks del
    | proveedor elegido. El precio del plan incluye IVA.
    |
    */

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    'default_plan_slug' => env('BILLING_DEFAULT_PLAN_SLUG', 'basico'),

    'gateway' => env('BILLING_GATEWAY', 'manual'),

    'grace_days' => (int) env('BILLING_GRACE_DAYS', 5),

    // Ruta opcional a un bundle de certificados CA para cURL/Guzzle. En Windows
    // con PHP sin curl.cainfo configurado, apunta a un cacert.pem local.
    'ca_bundle' => env('BILLING_CA_BUNDLE') ?: null,

    'providers' => [

        'stripe' => [
            'key' => env('STRIPE_KEY'),
            'secret' => env('STRIPE_SECRET'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com/v1'),
            'webhook_tolerance_seconds' => (int) env('STRIPE_WEBHOOK_TOLERANCE_SECONDS', 300),
        ],

        'mercadopago' => [
            'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
            'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
            'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
            'back_url' => env('MERCADOPAGO_BACK_URL'),
            'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
            'sandbox' => (bool) env('MERCADOPAGO_SANDBOX', false),
            'timeout' => (int) env('MERCADOPAGO_TIMEOUT', 30),
        ],

    ],

];
