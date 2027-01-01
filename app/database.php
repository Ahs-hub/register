<?php

declare(strict_types=1);

// Load local .env if it exists
$envFile = __DIR__ . '/.env';

if (is_file($envFile)) {

    $lines = file(
        $envFile,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    foreach ($lines as $line) {

        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        [$key, $value] = array_pad(
            explode('=', $line, 2),
            2,
            ''
        );

        $key = trim($key);
        $value = trim(trim($value), "\"'");

        // Keep Render environment variables
        if ($key !== '' && getenv($key) === false) {
            putenv("$key=$value");
        }
    }
}

// Database configuration
$host = getenv('DB_HOST');
$database = getenv('DB_DATABASE');
$username = getenv('DB_USERNAME');
$password = getenv('DB_PASSWORD');
$port = getenv('DB_PORT') ?: '5432';

if (!$host || !$database || !$username || !$password) {
    throw new RuntimeException(
        'Database configuration is incomplete.'
    );
}

// PostgreSQL connection
$dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode=require";

$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
