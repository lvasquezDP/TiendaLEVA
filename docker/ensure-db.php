<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Utilidades de arranque para Docker
|--------------------------------------------------------------------------
|
| Uso:
|   php ensure-db.php wait        -> espera a que MariaDB acepte conexiones
|   php ensure-db.php create      -> crea la base si no existe
|   php ensure-db.php is-seeded   -> sale con 0 si el seeder ya corrió
|
*/

$action = $argv[1] ?? 'wait';

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE') ?: 'tiendaleva';
$username = getenv('DB_USERNAME') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

$quotedDatabase = '`'.str_replace('`', '``', $database).'`';
$dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port);

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 3,
    ]);

    if ($action === 'create') {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS {$quotedDatabase} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    if ($action === 'is-seeded') {
        $pdo->exec("USE {$quotedDatabase}");

        $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = 'admin@tiendaleva.test'")->fetchColumn();

        exit($count > 0 ? 0 : 1);
    }

    exit(0);
} catch (Throwable $e) {
    if ($action === 'wait') {
        fwrite(STDERR, $e->getMessage().PHP_EOL);
    }

    exit(1);
}
