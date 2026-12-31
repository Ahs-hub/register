<?php

declare(strict_types=1);

session_start();

// Load environment variables
$envFile = __DIR__ . '/.env';

if (!is_file($envFile)) {
    exit('Database configuration not found.');
}

$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

foreach ($lines as $line) {
    $line = trim($line);

    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }

    [$key, $value] = array_pad(explode('=', $line, 2), 2, '');

    if (trim($key) !== '') {
        putenv(trim($key) . '=' . trim($value));
    }
}

// IMPORTANT:
// Add your application's admin authentication check here
// before allowing access to customer information.

$host = getenv('DB_HOST');
$database = getenv('DB_DATABASE');
$username = getenv('DB_USERNAME');
$password = getenv('DB_PASSWORD');
$port = getenv('DB_PORT') ?: '5432';

if (!$host || !$database || !$username || !$password) {
    exit('Database configuration is incomplete.');
}

try {

    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=require",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    // Retrieve all customer information
    $stmt = $pdo->query("
        SELECT
            record_id,
            identity_number,
            first_name,
            surname,
            created_at,
            updated_at
        FROM customers
        ORDER BY id ASC
    ");

    $customers = $stmt->fetchAll();

    // Generate JSON content
    $json = json_encode(
        $customers,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );

    if ($json === false) {
        throw new RuntimeException('Unable to encode customer data.');
    }

    // Download customers.txt
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="customers.txt"');
    header('Content-Length: ' . strlen($json));
    header('Cache-Control: no-store, private');

    echo $json;
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    exit('Export failed. Please check your database connection.');
}
