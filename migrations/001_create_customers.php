<?php

declare(strict_types=1);

// CLI only
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

// Load environment variables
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

if (!$host || !$database || !$username || !$password) {
    fwrite(STDERR, "ERROR: Missing database configuration.\n");
    exit(1);
}

try {

    $dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode=require";

    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    echo "Connected to PostgreSQL!\n";

    // Ask for confirmation before deleting data
    echo "\nWARNING: This will DELETE ALL CUSTOMERS!\n";
    echo "Type YES to continue: ";

    $confirmation = trim(fgets(STDIN));

    if ($confirmation !== 'YES') {
        exit("\nMigration cancelled.\n");
    }

    $pdo->beginTransaction();

    // Drop existing table
    $pdo->exec("DROP TABLE IF EXISTS customers CASCADE");

    echo "Old customers table dropped.\n";

    // Recreate table
    $pdo->exec("
        CREATE TABLE customers (
            id BIGSERIAL PRIMARY KEY,
            record_id VARCHAR(32) NOT NULL UNIQUE,
            identity_number VARCHAR(80) NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            surname VARCHAR(100) NOT NULL,
            nickname VARCHAR(100) NOT NULL DEFAULT '',
            created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // Unique identity number index
    $pdo->exec("
        CREATE UNIQUE INDEX customers_identity_number_unique
        ON customers (LOWER(identity_number))
    ");

    $pdo->commit();

    echo "\nFresh migration completed successfully!\n";
    echo "Customers table recreated.\n";
    echo "Ready for seeding.\n";

} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
