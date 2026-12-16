<?php
declare(strict_types=1);

const MEBA_ALLOWED_ROLES = [
    'Practice owner',
    'Front desk',
    'Dentist',
    'Dental hygienist',
];

const MEBA_OWNER_ONLY_SCOPES = ['settings', 'budgets', 'delete-goal', 'team'];
const MEBA_FINANCIAL_SCOPES = ['accounting', 'billing', 'inventory', 'expense', 'goal'];
const MEBA_FINANCE_ROLES = ['Practice owner', 'Front desk'];

function meba_load_config(): ?array
{
    $configPath = dirname(__DIR__) . '/config.php';
    if (is_file($configPath)) {
        $loaded = require $configPath;
        if (is_array($loaded)) {
            return $loaded;
        }
    }

    $envHost = getenv('DB_HOST');
    $envName = getenv('DB_NAME');
    $envUser = getenv('DB_USER');
    $envPass = getenv('DB_PASS');
    if ($envHost && $envName && $envUser !== false && $envPass !== false) {
        return [
            'DB_HOST' => (string)$envHost,
            'DB_PORT' => (string)(getenv('DB_PORT') ?: '3306'),
            'DB_NAME' => (string)$envName,
            'DB_USER' => (string)$envUser,
            'DB_PASS' => (string)$envPass,
            'DB_CHARSET' => (string)(getenv('DB_CHARSET') ?: 'utf8mb4'),
            'WORKSPACE_ID' => (string)(getenv('WORKSPACE_ID') ?: 'meba-default'),
            'UPLOAD_DIR' => dirname(__DIR__) . '/storage/uploads',
        ];
    }

    return null;
}

function meba_is_configured(?array $cfg): bool
{
    return is_array($cfg)
        && !empty($cfg['DB_HOST'])
        && !empty($cfg['DB_NAME'])
        && isset($cfg['DB_USER'])
        && $cfg['DB_USER'] !== '';
}

function meba_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function meba_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('meba_session');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 7,
        'path' => '/',
        'secure' => meba_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    if (empty($_SESSION['meba_csrf']) || !is_string($_SESSION['meba_csrf'])) {
        $_SESSION['meba_csrf'] = bin2hex(random_bytes(32));
    }
}

function meba_csrf_token(): string
{
    meba_start_session();
    return (string)$_SESSION['meba_csrf'];
}

function meba_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function meba_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        meba_json(['ok' => false, 'error' => 'Empty request body.'], 400);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        meba_json(['ok' => false, 'error' => 'Invalid JSON request body.'], 400);
    }
    return $decoded;
}

function meba_require_same_origin_and_csrf(): void
{
    meba_start_session();

    $host = (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && $host !== '') {
        $originHost = (string)(parse_url($origin, PHP_URL_HOST) ?? '');
        $originPort = parse_url($origin, PHP_URL_PORT);
        $originAuthority = $originPort ? ($originHost . ':' . $originPort) : $originHost;
        $serverHostOnly = explode(':', $host)[0];
        if (strcasecmp($originAuthority, $host) !== 0 && strcasecmp($originHost, $serverHostOnly) !== 0) {
            meba_json(['ok' => false, 'error' => 'Cross-origin mutation blocked.'], 403);
        }
    }

    $headerToken = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $sessionToken = (string)($_SESSION['meba_csrf'] ?? '');
    if ($headerToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $headerToken)) {
        meba_json(['ok' => false, 'error' => 'Invalid or missing security token. Please refresh the page.'], 403);
    }
}

function meba_get_mysqli(?array $cfg = null): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }

    if (!class_exists('mysqli')) {
        throw new RuntimeException('PHP mysqli extension is not enabled.');
    }

    $cfg ??= meba_load_config();
    if (!meba_is_configured($cfg)) {
        throw new RuntimeException('Database configuration is missing.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $host = (string)$cfg['DB_HOST'];
    $port = (int)($cfg['DB_PORT'] ?? 3306);
    $name = (string)$cfg['DB_NAME'];
    $user = (string)$cfg['DB_USER'];
    $pass = (string)($cfg['DB_PASS'] ?? '');
    $charset = (string)($cfg['DB_CHARSET'] ?? 'utf8mb4');

    $db = new mysqli($host, $user, $pass, $name, $port > 0 ? $port : 3306);
    $db->set_charset($charset);

    meba_ensure_schema($db);
    return $db;
}

function meba_stmt_fetch_one(mysqli_stmt $stmt): ?array
{
    if (method_exists($stmt, 'get_result')) {
        $result = $stmt->get_result();
        if ($result instanceof mysqli_result) {
            $row = $result->fetch_assoc();
            $result->free();
            return is_array($row) ? $row : null;
        }
    }

    // Fallback for hosts without mysqlnd
    $meta = $stmt->result_metadata();
    if (!$meta) {
        return null;
    }

    $fields = $meta->fetch_fields();
    $meta->free();
    $row = [];
    $refs = [];
    foreach ($fields as $field) {
        $row[$field->name] = null;
        $refs[] = &$row[$field->name];
    }

    $stmt->bind_result(...$refs);
    $fetched = $stmt->fetch();
    if ($fetched !== true) {
        return null;
    }

    $copy = [];
    foreach ($row as $k => $v) {
        $copy[$k] = $v;
    }
    return $copy;
}

function meba_query_scalar(mysqli $db, string $sql): int
{
    $res = $db->query($sql);
    if (!$res instanceof mysqli_result) {
        return 0;
    }
    $row = $res->fetch_row();
    $res->free();
    return $row ? (int)$row[0] : 0;
}

function meba_ensure_schema(mysqli $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $statements = [
        "CREATE TABLE IF NOT EXISTS `clinic_users` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(120) NOT NULL,
          `email` VARCHAR(191) NOT NULL,
          `password_hash` VARCHAR(255) NOT NULL,
          `role` VARCHAR(60) NOT NULL DEFAULT 'Practice owner',
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_clinic_users_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `clinic_workspace_state` (
          `workspace_id` VARCHAR(64) NOT NULL,
          `state_json` LONGTEXT NOT NULL,
          `profile_json` LONGTEXT NOT NULL,
          `preferences_json` LONGTEXT NOT NULL,
          `updated_by` VARCHAR(160) NOT NULL,
          `updated_by_role` VARCHAR(60) NOT NULL,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`workspace_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `clinic_accounting_state` (
          `workspace_id` VARCHAR(64) NOT NULL,
          `state_json` LONGTEXT NOT NULL,
          `updated_by` VARCHAR(160) NOT NULL,
          `updated_by_role` VARCHAR(60) NOT NULL,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`workspace_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `clinic_accounting_audit` (
          `id` VARCHAR(120) NOT NULL,
          `workspace_id` VARCHAR(64) NOT NULL,
          `occurred_on` VARCHAR(20) NOT NULL,
          `action` VARCHAR(120) NOT NULL,
          `record_type` VARCHAR(60) NOT NULL,
          `record_id` VARCHAR(120) NOT NULL DEFAULT '',
          `details` TEXT NOT NULL,
          `actor_name` VARCHAR(120) NOT NULL,
          `actor_role` VARCHAR(60) NOT NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_clinic_accounting_audit_ws` (`workspace_id`, `occurred_on`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `clinic_files` (
          `id` VARCHAR(120) NOT NULL,
          `workspace_id` VARCHAR(64) NOT NULL,
          `category` VARCHAR(32) NOT NULL,
          `file_name` VARCHAR(255) NOT NULL,
          `mime_type` VARCHAR(120) NOT NULL,
          `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
          `storage_name` VARCHAR(160) NOT NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_clinic_files_ws` (`workspace_id`, `category`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($statements as $sql) {
        $db->query($sql);
    }

    $checked = true;
}

function meba_current_user(mysqli $db): ?array
{
    meba_start_session();
    $userId = $_SESSION['meba_user_id'] ?? null;
    if (!$userId || !is_numeric($userId)) {
        return null;
    }

    $uid = (int)$userId;
    $stmt = $db->prepare(
        'SELECT id, name, email, role, is_active FROM clinic_users WHERE id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user = meba_stmt_fetch_one($stmt);
    $stmt->close();

    if (!$user || (int)$user['is_active'] !== 1) {
        unset($_SESSION['meba_user_id']);
        return null;
    }

    return [
        'id' => (int)$user['id'],
        'name' => (string)$user['name'],
        'email' => (string)$user['email'],
        'role' => (string)$user['role'],
    ];
}

function meba_require_auth(mysqli $db): array
{
    $user = meba_current_user($db);
    if (!$user) {
        meba_json(['ok' => false, 'error' => 'Sign in required.'], 401);
    }
    return $user;
}

function meba_workspace_id(array $cfg): string
{
    $ws = (string)($cfg['WORKSPACE_ID'] ?? 'meba-default');
    return preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $ws) ? $ws : 'meba-default';
}

function meba_base_path(): string
{
    $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = str_replace('\\', '/', dirname($scriptName));
    if (str_ends_with($dir, '/api')) {
        $dir = dirname($dir);
    }
    $dir = rtrim($dir, '/');
    return ($dir === '' || $dir === '.') ? '' : $dir;
}

function meba_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function meba_str_len(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function meba_str_sub(string $value, int $start, int $length): string
{
    return function_exists('mb_substr') ? mb_substr($value, $start, $length, 'UTF-8') : substr($value, $start, $length);
}
