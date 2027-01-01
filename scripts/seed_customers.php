<?php

declare(strict_types=1);

// Only allow execution from command line
if (PHP_SAPI !== 'cli') {
    exit("CLI execution only.\n");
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

if (!$host || !$database || !$username || $password === false || $password === '') {
    die("ERROR: Missing database configuration in app/.env\n");
}

$pdo = null;

try {

    // Connect to PostgreSQL
    $pdo = new PDO(
        "pgsql:host={$host};port={$port};dbname={$database};sslmode=require",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    echo "Connected to PostgreSQL.\n";

    // Customer TXT file
    $file = dirname(__DIR__) . '/seeds/customers.txt';

    if (!file_exists($file)) {
        throw new RuntimeException("Customer TXT file not found: {$file}");
    }

    // Read JSON data
    $json = file_get_contents($file);
    $customers = json_decode($json, true);

    if (!is_array($customers)) {
        throw new RuntimeException("Invalid JSON in customers.txt.");
    }

    $pdo->beginTransaction();

    // Insert customers including nickname
    $stmt = $pdo->prepare("
        INSERT INTO customers (
            record_id,
            identity_number,
            first_name,
            surname,
            nickname
        )
        VALUES (
            :record_id,
            :identity_number,
            :first_name,
            :surname,
            :nickname
        )
        ON CONFLICT DO NOTHING
    ");

    $imported = 0;
    $skipped = 0;
    $invalid = 0;

    foreach ($customers as $customer) {

        if (!is_array($customer)) {
            $invalid++;
            continue;
        }

        $identity = trim((string)($customer['identity_number'] ?? ''));
        $first = trim((string)($customer['first_name'] ?? ''));
        $surname = trim((string)($customer['surname'] ?? ''));

        // Nickname is optional
        $nickname = trim((string)($customer['nickname'] ?? ''));

        // Validate customer data
        if (
            $identity === '' ||
            $first === '' ||
            $surname === '' ||
            strlen($identity) > 80 ||
            mb_strlen($first) > 100 ||
            mb_strlen($surname) > 100 ||
            mb_strlen($nickname) > 100
        ) {
            $invalid++;
            continue;
        }

        $stmt->execute([
            ':record_id' => bin2hex(random_bytes(16)),
            ':identity_number' => $identity,
            ':first_name' => $first,
            ':surname' => $surname,
            ':nickname' => $nickname
        ]);

        if ($stmt->rowCount() > 0) {
            $imported++;
        } else {
            $skipped++;
        }
    }

    $pdo->commit();

    echo "\n========== IMPORT RESULTS ==========\n";
    echo "Total records: " . count($customers) . "\n";
    echo "Imported: $imported\n";
    echo "Duplicates skipped: $skipped\n";
    echo "Invalid records: $invalid\n";
    echo "===================================\n";

} catch (Throwable $e) {

    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "Import failed: " . $e->getMessage() . "\n");
    exit(1);
}
