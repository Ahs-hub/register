<?php

declare(strict_types=1);

// Only allow execution from the command line.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

// Load environment variables from app/.env
$envFile = dirname(__DIR__) . '/app/.env';

if (!is_file($envFile)) {
    die("ERROR: .env file not found: {$envFile}\n");
}

$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

foreach ($lines as $line) {
    $line = trim($line);

    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }

    [$key, $value] = array_pad(explode('=', $line, 2), 2, '');

    $key = trim($key);
    $value = trim($value);

    if ($key !== '') {
        putenv("$key=$value");
    }
}

// Database configuration
$host = getenv('DB_HOST');
$database = getenv('DB_DATABASE');
$username = getenv('DB_USERNAME');
$password = getenv('DB_PASSWORD');
$port = getenv('DB_PORT') ?: '5432';

// Validate configuration
if (!$host || !$database || !$username || $password === false || $password === '') {
    fwrite(STDERR, "ERROR: Missing database configuration in app/.env\n");
    exit(1);
}

try {
    // Connect to PostgreSQL
    $dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode=require";

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    echo "Database connection successful!\n";

    // Create customers table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS customers (
            id BIGSERIAL PRIMARY KEY,
            record_id VARCHAR(32) NOT NULL UNIQUE,
            identity_number VARCHAR(80) NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            surname VARCHAR(100) NOT NULL,
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Create unique identity number index
    $pdo->exec("
        CREATE UNIQUE INDEX IF NOT EXISTS
        customers_identity_number_unique
        ON customers (LOWER(identity_number));
    ");

    echo "Customers table created successfully!\n";
    echo "Migration completed successfully!\n";

} catch (PDOException $e) {
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
