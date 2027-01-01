<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/database.php';

// IMPORTANT:
// Add your application's admin authentication check here
// before allowing access to customer information.

try {

    // Retrieve all customer information
    $stmt = $pdo->query("
        SELECT
            record_id,
            identity_number,
            first_name,
            surname,
            nickname,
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

    error_log('Customer export failed: ' . $e->getMessage());

    http_response_code(500);
    exit('Export failed. Please check your database connection.');

}
