<?php

/*
|--------------------------------------------------------------------------
| Test bootstrap
|--------------------------------------------------------------------------
|
| Laravel loads .env after PHPUnit boots, and the parent "php artisan test"
| process may already carry MySQL variables. Set the test environment before
| the application boots so tests always use SQLite in memory.
|
*/

$variables = [
    'APP_ENV' => 'testing',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'MAIL_MAILER' => 'array',
    'BROADCAST_CONNECTION' => 'log',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
];

foreach ($variables as $name => $value) {
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
    putenv($name.'='.$value);
}

require __DIR__.'/../vendor/autoload.php';
