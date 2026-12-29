<?php
declare(strict_types=1);
session_start();

$dataDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$dataFile = $dataDir . DIRECTORY_SEPARATOR . 'customers.txt';

if (!is_dir($dataDir)) {
    mkdir($dataDir, 0700, true);
}
if (!file_exists($dataFile)) {
    file_put_contents($dataFile, "[]", LOCK_EX);
    @chmod($dataFile, 0600);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function readCustomers(string $file): array {
    $raw = @file_get_contents($file);
    if ($raw === false || trim($raw) === '') return [];
    $items = json_decode($raw, true);
    return is_array($items) ? $items : [];
}

function saveCustomers(string $file, array $customers): bool {
    $json = json_encode(array_values($customers), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) return false;
    $fp = fopen($file, 'c+');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    ftruncate($fp, 0);
    rewind($fp);
    $ok = fwrite($fp, $json) !== false;
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $ok;
}

function respond(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'list') {
    respond(['success' => true, 'customers' => readCustomers($dataFile)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) respond(['success' => false, 'message' => 'Invalid request.'], 400);
    if (!hash_equals($_SESSION['csrf_token'], (string)($body['csrf'] ?? ''))) {
        respond(['success' => false, 'message' => 'Security token expired. Refresh the page and try again.'], 403);
    }

    $action = $body['action'] ?? '';
    $customers = readCustomers($dataFile);

    if ($action === 'save') {
        $id = trim((string)($body['id'] ?? ''));
        $first = trim((string)($body['first_name'] ?? ''));
        $surname = trim((string)($body['surname'] ?? ''));
        $editId = trim((string)($body['edit_id'] ?? ''));

        if ($id === '' || $first === '' || $surname === '') {
            respond(['success' => false, 'message' => 'Please complete all three fields.'], 422);
        }
        if (mb_strlen($id) > 80 || mb_strlen($first) > 100 || mb_strlen($surname) > 100) {
            respond(['success' => false, 'message' => 'One or more fields are too long.'], 422);
        }

        foreach ($customers as $customer) {
            if (strcasecmp((string)($customer['identity_number'] ?? ''), $id) === 0
                && (string)($customer['record_id'] ?? '') !== $editId) {
                respond(['success' => false, 'message' => 'That Identity Card Number already exists.'], 409);
            }
        }

        if ($editId !== '') {
            $found = false;
            foreach ($customers as &$customer) {
                if ((string)($customer['record_id'] ?? '') === $editId) {
                    $customer['identity_number'] = $id;
                    $customer['first_name'] = $first;
                    $customer['surname'] = $surname;
                    $customer['updated_at'] = date('c');
                    $found = true;
                    break;
                }
            }
            unset($customer);
            if (!$found) respond(['success' => false, 'message' => 'Customer record not found.'], 404);
        } else {
            $customers[] = [
                'record_id' => bin2hex(random_bytes(8)),
                'identity_number' => $id,
                'first_name' => $first,
                'surname' => $surname,
                'created_at' => date('c')
            ];
        }

        if (!saveCustomers($dataFile, $customers)) respond(['success' => false, 'message' => 'Could not save the file. Check folder permissions.'], 500);
        respond(['success' => true, 'message' => $editId ? 'Customer updated.' : 'Customer saved.']);
    }

    if ($action === 'delete') {
        $recordId = trim((string)($body['record_id'] ?? ''));
        $before = count($customers);
        $customers = array_values(array_filter($customers, fn($c) => (string)($c['record_id'] ?? '') !== $recordId));
        if (count($customers) === $before) respond(['success' => false, 'message' => 'Customer record not found.'], 404);
        if (!saveCustomers($dataFile, $customers)) respond(['success' => false, 'message' => 'Could not save the file.'], 500);
        respond(['success' => true, 'message' => 'Customer deleted.']);
    }

    respond(['success' => false, 'message' => 'Unknown action.'], 400);
}

$csrf = htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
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
      <div class="local-pill"><span></span> Stored on this computer</div>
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
