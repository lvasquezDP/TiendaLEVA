<?php

return [

    'broadcasting' => [

        'echo' => [
            'broadcaster' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'wsHost' => env('REVERB_HOST'),
            'wsPort' => (int) env('REVERB_PORT', 8080),
            'wssPort' => (int) env('REVERB_PORT', 8080),
            'forceTLS' => env('REVERB_SCHEME', 'https') === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
            'disableStats' => true,
        ],

    ],

    'default_filesystem_disk' => env('FILESYSTEM_DISK', 'local'),

    'temporary_file_url_expiry_minutes' => 30,

    'assets_path' => null,

    'cache_store' => null,

    'cache_path' => base_path('bootstrap/cache/filament'),

    'livewire_loading_delay' => 'default',

    'file_generation' => [
        'flags' => [],
    ],

    'system_route_prefix' => 'filament',

];
