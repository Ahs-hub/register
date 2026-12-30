<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'samesite' => 'Strict',
]);
session_start();

function envv(string $key, ?string $default = null): ?string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $url = envv('DATABASE_URL');
    if ($url) {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || empty($parts['path'])) {
            throw new RuntimeException('DATABASE_URL is not valid.');
        }
        $host = $parts['host'];
        $port = $parts['port'] ?? 5432;
        $dbname = ltrim($parts['path'], '/');
        $user = rawurldecode($parts['user'] ?? '');
        $pass = rawurldecode($parts['pass'] ?? '');
        $sslmode = 'require';
        parse_str($parts['query'] ?? '', $query);
        if (!empty($query['sslmode'])) $sslmode = $query['sslmode'];
        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode={$sslmode}";
    } else {
        $host = envv('PGHOST', 'localhost');
        $port = envv('PGPORT', '5432');
        $dbname = envv('PGDATABASE', 'customer_identity');
        $user = envv('PGUSER', 'postgres');
        $pass = envv('PGPASSWORD', '');
        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode=require";
    }

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS customers (
            id BIGSERIAL PRIMARY KEY,
            identity_number VARCHAR(80) NOT NULL UNIQUE,
            first_name VARCHAR(120) NOT NULL,
            surname VARCHAR(120) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS customers_name_idx ON customers (LOWER(first_name), LOWER(surname))");
    $pdo = $pdo;
    return $pdo;
}
function jsonOut(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function requireAuth(): void {
    if (empty($_SESSION['authenticated'])) jsonOut(['error' => 'Please sign in again.'], 401);
}
function requireCsrf(): void {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        jsonOut(['error' => 'Security token expired. Refresh the page and try again.'], 419);
    }
}
function clean(string $value): string {
    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
}
function customerInput(): array {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) jsonOut(['error' => 'Invalid request.'], 400);
    $identity = clean((string)($body['identity_number'] ?? ''));
    $first = clean((string)($body['first_name'] ?? ''));
    $surname = clean((string)($body['surname'] ?? ''));
    if ($identity === '' || $first === '' || $surname === '') {
        jsonOut(['error' => 'Identity number, first name and surname are required.'], 422);
    }
    if (mb_strlen($identity) > 80 || mb_strlen($first) > 120 || mb_strlen($surname) > 120) {
        jsonOut(['error' => 'One or more fields are too long.'], 422);
    }
    return [$identity, $first, $surname];
}

if (isset($_GET['api'])) {
    try {
        requireAuth();
        $pdo = db();
        $method = $_SERVER['REQUEST_METHOD'];

        if ($_GET['api'] === 'customers' && $method === 'GET') {
            $search = clean((string)($_GET['q'] ?? ''));
            if ($search === '') jsonOut(['customers' => []]);
            $stmt = $pdo->prepare("
                SELECT id, identity_number, first_name, surname
                FROM customers
                WHERE identity_number ILIKE :q
                   OR first_name ILIKE :q
                   OR surname ILIKE :q
                ORDER BY surname, first_name
                LIMIT 100
            ");
            $stmt->execute(['q' => '%' . $search . '%']);
            jsonOut(['customers' => $stmt->fetchAll()]);
        }

        if ($_GET['api'] === 'all' && $method === 'GET') {
            $search = clean((string)($_GET['q'] ?? ''));
            $stmt = $pdo->prepare("
                SELECT id, identity_number, first_name, surname
                FROM customers
                WHERE (:q = '' OR identity_number ILIKE :pattern
                    OR first_name ILIKE :pattern OR surname ILIKE :pattern)
                ORDER BY surname, first_name
                LIMIT 500
            ");
            $stmt->execute(['q' => $search, 'pattern' => '%' . $search . '%']);
            jsonOut(['customers' => $stmt->fetchAll()]);
        }

        requireCsrf();
        if ($_GET['api'] === 'customers' && $method === 'POST') {
            [$identity, $first, $surname] = customerInput();
            $stmt = $pdo->prepare('INSERT INTO customers (identity_number, first_name, surname) VALUES (?, ?, ?) RETURNING id');
            $stmt->execute([$identity, $first, $surname]);
            jsonOut(['message' => 'Customer registered successfully.', 'id' => $stmt->fetchColumn()], 201);
        }

        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) jsonOut(['error' => 'Invalid customer ID.'], 400);

        if ($_GET['api'] === 'customers' && $method === 'PUT') {
            [$identity, $first, $surname] = customerInput();
            $stmt = $pdo->prepare('UPDATE customers SET identity_number=?, first_name=?, surname=?, updated_at=NOW() WHERE id=?');
            $stmt->execute([$identity, $first, $surname, $id]);
            if ($stmt->rowCount() === 0) {
                $check = $pdo->prepare('SELECT 1 FROM customers WHERE id=?');
                $check->execute([$id]);
                if (!$check->fetchColumn()) jsonOut(['error' => 'Customer not found.'], 404);
            }
            jsonOut(['message' => 'Customer updated successfully.']);
        }

        if ($_GET['api'] === 'customers' && $method === 'DELETE') {
            $stmt = $pdo->prepare('DELETE FROM customers WHERE id=?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) jsonOut(['error' => 'Customer not found.'], 404);
            jsonOut(['message' => 'Customer deleted successfully.']);
        }

        jsonOut(['error' => 'Unsupported request.'], 405);
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') jsonOut(['error' => 'That identity number is already registered.'], 409);
        error_log('Database error: ' . $e->getMessage());
        jsonOut(['error' => 'Database operation failed. Check the database connection and try again.'], 500);
    } catch (Throwable $e) {
        error_log('Application error: ' . $e->getMessage());
        jsonOut(['error' => 'Application error. Please try again.'], 500);
    }
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: /');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = envv('ADMIN_USERNAME');
    $password = envv('ADMIN_PASSWORD');
    if (!$username || !$password) {
        $loginError = 'Set ADMIN_USERNAME and ADMIN_PASSWORD in Render Environment first.';
    } elseif (hash_equals($username, (string)($_POST['username'] ?? '')) &&
              hash_equals($password, (string)($_POST['password'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: /');
        exit;
    } else {
        $loginError = 'Incorrect username or password.';
    }
}

if (empty($_SESSION['authenticated'])):
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Customer Identity Manager — Sign in</title><link rel="stylesheet" href="/style.css"></head>
<body class="login-page"><main class="login-card"><div class="brand-mark">CI</div><p class="eyebrow">PRIVATE CUSTOMER RECORDS</p><h1>Sign in</h1><p class="muted">Access your customer identity register.</p>
<?php if ($loginError): ?><div class="alert error"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<form method="post" class="login-form"><label>Username<input name="username" autocomplete="username" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><button class="primary full" name="login" value="1">Sign in</button></form>
<p class="login-note">Access is controlled by the administrator credentials configured in Render.</p></main></body></html>
<?php
exit;
endif;
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Customer Identity Manager</title><link rel="stylesheet" href="/style.css"></head>
<body>
<header class="topbar"><a class="brand" href="/"><span class="brand-mark">CI</span><span>Customer <b>Identity Manager</b></span></a><div class="top-actions"><span class="secure-label">● Private workspace</span><a class="logout" href="/?logout=1">Sign out</a></div></header>
<main class="shell">
<section class="intro"><div><p class="eyebrow">CUSTOMER DIRECTORY</p><h1>Manage customer records</h1><p class="muted">Search, review and maintain your customer identity details.</p></div><div class="intro-icon">▤</div></section>
<nav class="tabs" aria-label="Main sections"><button class="tab active" data-tab="find">Find customer</button><button class="tab" data-tab="all">All customers</button><button class="tab" data-tab="register">Register customer</button></nav>
<section class="panel tab-panel active" id="panel-find"><div class="panel-heading"><div><h2>Find a customer</h2><p>Search by first name, surname or part of an identity number.</p></div></div><div class="search-row"><div class="searchbox"><span>⌕</span><input id="findQuery" placeholder="Enter a name or identity number..." autocomplete="off"></div><button class="primary" id="findBtn">Search</button></div><div id="findResults" class="results empty-state"><div class="empty-icon">⌕</div><b>Search for a customer</b><span>Results will appear here. No customer records are shown until you search.</span></div></section>
<section class="panel tab-panel" id="panel-all"><div class="panel-heading split"><div><h2>All customers</h2><p>Browse the directory and filter the records.</p></div><span class="count-pill" id="allCount">0 customers</span></div><div class="searchbox all-search"><span>⌕</span><input id="allQuery" placeholder="Filter customers..."></div><div id="allResults" class="table-wrap"><div class="empty-state"><b>Loading customer directory…</b></div></div></section>
<section class="panel tab-panel" id="panel-register"><div class="panel-heading"><div><h2 id="formTitle">Register a customer</h2><p id="formSubtitle">Add a new customer to your directory.</p></div></div><form id="customerForm" class="customer-form"><input type="hidden" id="customerId"><label class="wide">Identity card number<input id="identity" maxlength="80" required placeholder="Enter identity card number"></label><label>First name<input id="firstName" maxlength="120" required placeholder="First name"></label><label>Surname<input id="surname" maxlength="120" required placeholder="Surname"></label><div class="form-actions wide"><button type="button" class="secondary" id="cancelEdit" hidden>Cancel</button><button class="primary" id="saveBtn">Register customer</button></div></form></section>
<div id="toast" class="toast" role="status"></div>
</main>
<footer>Customer Identity Manager <span>•</span> Private records</footer>
<script>window.APP_CSRF = <?= json_encode($_SESSION['csrf']) ?>;</script><script src="/script.js"></script>
</body></html>
