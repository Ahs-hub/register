<?php
declare(strict_types=1);

// ========================================
// LOAD ENVIRONMENT VARIABLES
// ========================================

$envFile = __DIR__ . '/.env';

if (is_file($envFile)) {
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
}

// ========================================
// DATABASE CONNECTION
// ========================================

session_start();

// Your database connection code goes here...

function getDatabase(): PDO
{
    $host = getenv('DB_HOST');
    $database = getenv('DB_DATABASE');
    $username = getenv('DB_USERNAME');
    $password = getenv('DB_PASSWORD');
    $port = getenv('DB_PORT') ?: '5432';

    if (!$host || !$database || !$username || !$password) {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    $dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode=require";

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

try {
    $pdo = getDatabase();
} catch (Throwable $e) {
    error_log('Database connection error: ' . $e->getMessage());

    http_response_code(500);
    die('Database connection failed. Please try again later.');
}

// ========================================
// SECURITY / CSRF
// ========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// ========================================
// LIST CUSTOMERS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'GET'
    && ($_GET['action'] ?? '') === 'list') {

    try {
        $stmt = $pdo->query("
            SELECT
                record_id,
                identity_number,
                first_name,
                surname,
                created_at,
                updated_at
            FROM customers
            ORDER BY created_at DESC
        ");

        respond([
            'success' => true,
            'customers' => $stmt->fetchAll()
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());

        respond([
            'success' => false,
            'message' => 'Unable to load customers.'
        ], 500);
    }
}

// ========================================
// POST REQUESTS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body)) {
        respond([
            'success' => false,
            'message' => 'Invalid request.'
        ], 400);
    }

    if (!hash_equals(
        $_SESSION['csrf_token'],
        (string)($body['csrf'] ?? '')
    )) {
        respond([
            'success' => false,
            'message' => 'Security token expired. Refresh the page.'
        ], 403);
    }

    $action = $body['action'] ?? '';

    // ====================================
    // SAVE / UPDATE CUSTOMER
    // ====================================

    if ($action === 'save') {

        $id = trim((string)($body['id'] ?? ''));
        $first = trim((string)($body['first_name'] ?? ''));
        $surname = trim((string)($body['surname'] ?? ''));
        $editId = trim((string)($body['edit_id'] ?? ''));

        if ($id === '' || $first === '' || $surname === '') {
            respond([
                'success' => false,
                'message' => 'Please complete all three fields.'
            ], 422);
        }

        if (
            mb_strlen($id) > 80 ||
            mb_strlen($first) > 100 ||
            mb_strlen($surname) > 100
        ) {
            respond([
                'success' => false,
                'message' => 'One or more fields are too long.'
            ], 422);
        }

        try {

            if ($editId !== '') {

                $stmt = $pdo->prepare("
                    UPDATE customers
                    SET
                        identity_number = :identity,
                        first_name = :first,
                        surname = :surname,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE record_id = :record_id
                ");

                $stmt->execute([
                    ':identity' => $id,
                    ':first' => $first,
                    ':surname' => $surname,
                    ':record_id' => $editId
                ]);

                if ($stmt->rowCount() === 0) {
                    $check = $pdo->prepare("
                        SELECT id FROM customers
                        WHERE record_id = ?
                    ");

                    $check->execute([$editId]);

                    if (!$check->fetch()) {
                        respond([
                            'success' => false,
                            'message' => 'Customer record not found.'
                        ], 404);
                    }
                }

                respond([
                    'success' => true,
                    'message' => 'Customer updated.'
                ]);

            } else {

                $recordId = bin2hex(random_bytes(16));

                $stmt = $pdo->prepare("
                    INSERT INTO customers
                    (
                        record_id,
                        identity_number,
                        first_name,
                        surname
                    )
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->execute([
                    $recordId,
                    $id,
                    $first,
                    $surname
                ]);

                respond([
                    'success' => true,
                    'message' => 'Customer saved.'
                ]);
            }

        } catch (PDOException $e) {

            if ($e->getCode() === '23505') {
                respond([
                    'success' => false,
                    'message' => 'That Identity Card Number already exists.'
                ], 409);
            }

            error_log($e->getMessage());

            respond([
                'success' => false,
                'message' => 'Unable to save customer.'
            ], 500);
        }
    }

    // ====================================
    // DELETE CUSTOMER
    // ====================================

    if ($action === 'delete') {

        $recordId = trim((string)($body['record_id'] ?? ''));

        if ($recordId === '') {
            respond([
                'success' => false,
                'message' => 'Invalid customer record.'
            ], 422);
        }

        try {

            $stmt = $pdo->prepare("
                DELETE FROM customers
                WHERE record_id = ?
            ");

            $stmt->execute([$recordId]);

            if ($stmt->rowCount() === 0) {
                respond([
                    'success' => false,
                    'message' => 'Customer record not found.'
                ], 404);
            }

            respond([
                'success' => true,
                'message' => 'Customer deleted.'
            ]);

        } catch (PDOException $e) {

            error_log($e->getMessage());

            respond([
                'success' => false,
                'message' => 'Unable to delete customer.'
            ], 500);
        }
    }

    respond([
        'success' => false,
        'message' => 'Unknown action.'
    ], 400);
}

$csrf = htmlspecialchars(
    $_SESSION['csrf_token'],
    ENT_QUOTES,
    'UTF-8'
);

?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Customer Identity Manager</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand-mark">ID</div>
        <div><strong>Identity Manager</strong><span>Customer records</span></div>
      </div>
      <div class="local-pill"><span></span> Connected to PostgreSQL</div>
      <a href="export_customers.php" class="export-btn">
            <i class="bx bx-download"></i>
            Export Backup
     </a>
    </header>

    <main>
      <section class="welcome">
        <div>
          <p class="eyebrow">CUSTOMER DIRECTORY</p>
          <h1>Find a customer, <em>quickly.</em></h1>
          <p class="subheading">Search by name or any part of an Identity Card Number.</p>
        </div>
        <div class="total-card"><span class="total-icon">▤</span><div><strong id="totalCount">0</strong><small>Customers saved</small></div></div>
      </section>

      <nav class="section-tabs" aria-label="Customer sections">
        <button type="button" class="tab-button active" data-section="findSection">⌕ <span>Find</span></button>
        <button type="button" class="tab-button" data-section="allSection">▤ <span>All customers</span></button>
        <button type="button" class="tab-button" data-section="registerSection">＋ <span>Register customer</span></button>
      </nav>

      <section id="findSection" class="tab-section">
      <section class="search-panel">
        <div class="section-heading"><div><span class="step">01</span><h2>Find a customer</h2></div><span class="muted">Results appear only when you search</span></div>
        <div class="search-wrap">
          <span class="search-icon">⌕</span>
          <input id="searchInput" type="search" placeholder="Enter first name, surname or part of an ID number..." autocomplete="off">
          <button class="clear-search" id="clearSearch" type="button" aria-label="Clear search">×</button>
        </div>
        <div class="search-hints"><span>Try:</span><button type="button" class="hint" data-query="John">First name</button><button type="button" class="hint" data-query="Smith">Surname</button><button type="button" class="hint" data-query="2000">Part of ID</button></div>
      </section>

      <section id="searchResultsSection" class="results-section hidden">
        <div class="results-heading"><div><span class="step">02</span><h2>Search results</h2></div><span id="resultCount" class="result-count">0 results</span></div>
        <div id="results" class="results-grid"></div>
      </section>
      </section>

      <section id="allSection" class="tab-section hidden">
        <section class="results-section all-customers-section">
          <div class="results-heading"><div><span class="step">02</span><h2>All customers</h2></div><span id="allCount" class="result-count">0 customers</span></div>
          <div id="allResults" class="results-grid"><div class="empty-state"><strong>Loading customer records...</strong></div></div>
        </section>
      </section>

      <section id="registerSection" class="tab-section hidden">
      <section class="add-panel">
        <div class="add-intro"><span class="step">03</span><h2 id="formTitle">Add a customer</h2><p>Save a new customer to your local directory.</p><div class="privacy-note"><span>♢</span> Your records are stored locally in <b>data/customers.txt</b>.</div></div>
        <form id="customerForm" autocomplete="off">
          <input type="hidden" id="editId">
          <label>Identity Card Number<input id="identityNumber" maxlength="80" placeholder="Enter identity number" required></label>
          <div class="two-fields">
            <label>First name<input id="firstName" maxlength="100" placeholder="First name" required></label>
            <label>Surname<input id="surname" maxlength="100" placeholder="Surname" required></label>
          </div>
          <div class="form-actions"><button type="button" id="cancelEdit" class="button secondary hidden">Cancel</button><button type="submit" class="button primary" id="saveButton"><span>＋</span> Save customer</button></div>
        </form>
      </section>
      </section>
    </main>
    <footer><span>Customer Identity Manager</span><span>Private local directory · Keep regular backups</span></footer>
  </div>
  <div id="toast" class="toast" role="status" aria-live="polite"></div>
  <script>window.APP_CSRF = "<?= $csrf ?>";</script>
  <script src="script.js"></script>
</body>
</html>
