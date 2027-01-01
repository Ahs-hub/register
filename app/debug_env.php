<?php

header('Content-Type: text/plain; charset=utf-8');

echo "=== RENDER PHP DIAGNOSTICS ===\n\n";

echo "PHP Version: " . PHP_VERSION . "\n";
echo "Current file: " . __FILE__ . "\n";

echo "\n=== FILE CHECK ===\n";

echo "database.php: ";
echo file_exists(__DIR__ . '/database.php') ? "FOUND\n" : "MISSING\n";

echo "export_customers.php: ";
echo file_exists(__DIR__ . '/export_customers.php') ? "FOUND\n" : "MISSING\n";

echo ".env file: ";
echo file_exists(__DIR__ . '/.env') ? "FOUND\n" : "NOT FOUND (normal on Render)\n";

echo "\n=== ENVIRONMENT VARIABLES ===\n";

$variables = [
    'APP_ENV',
    'DB_CONNECTION',
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD'
];

foreach ($variables as $variable) {

    $value = getenv($variable);

    if ($value === false || $value === '') {
        $serverValue = $_SERVER[$variable] ?? $_ENV[$variable] ?? false;
        $value = $serverValue;
    }

    echo $variable . ': ';

    if ($value === false || $value === '') {
        echo "MISSING\n";
    } else {
        echo "AVAILABLE\n";
    }
}

echo "\n=== PHP EXTENSIONS ===\n";

echo "PDO: " . (extension_loaded('PDO') ? "YES" : "NO") . "\n";
echo "PDO PostgreSQL: " . (extension_loaded('pdo_pgsql') ? "YES" : "NO") . "\n";
