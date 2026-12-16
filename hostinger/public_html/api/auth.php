<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

try {
    $cfg = meba_load_config();
    $db = meba_get_mysqli($cfg);
} catch (Throwable $e) {
    meba_json(['ok' => false, 'error' => 'Database connection is not configured or unavailable.'], 500);
}

$action = (string)($_GET['action'] ?? '');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET' && $action === 'session') {
    $user = meba_current_user($db);
    $count = meba_query_scalar($db, 'SELECT COUNT(*) FROM clinic_users');
    meba_json([
        'ok' => true,
        'needsSetup' => $count === 0,
        'user' => $user,
        'csrf' => meba_csrf_token(),
    ]);
}

if ($method !== 'POST') {
    meba_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

meba_require_same_origin_and_csrf();

if ($action === 'sign-out') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'secure' => (bool)$params['secure'],
            'httponly' => true,
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
    meba_json(['ok' => true]);
}

$body = meba_read_json_body();

if ($action === 'setup') {
    $name = trim((string)($body['name'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');

    if ($name === '' || meba_str_len($name) > 120) {
        meba_json(['ok' => false, 'error' => 'Please enter a valid practice owner name.'], 400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || meba_str_len($email) > 191) {
        meba_json(['ok' => false, 'error' => 'Please enter a valid email address.'], 400);
    }
    if (strlen($password) < 8 || strlen($password) > 200) {
        meba_json(['ok' => false, 'error' => 'Password must be at least 8 characters.'], 400);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ownerRole = 'Practice owner';
    $inTx = false;

    try {
        $db->begin_transaction();
        $inTx = true;

        $count = meba_query_scalar($db, 'SELECT COUNT(*) FROM clinic_users FOR UPDATE');
        if ($count > 0) {
            $db->rollback();
            $inTx = false;
            meba_json(['ok' => false, 'error' => 'Practice owner account has already been created. Please sign in.'], 403);
        }

        $stmt = $db->prepare(
            'INSERT INTO clinic_users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->bind_param('ssss', $name, $email, $hash, $ownerRole);
        $stmt->execute();
        $userId = (int)$db->insert_id;
        $stmt->close();

        $db->commit();
        $inTx = false;

        session_regenerate_id(true);
        $_SESSION['meba_user_id'] = $userId;
        $_SESSION['meba_csrf'] = bin2hex(random_bytes(32));

        meba_json([
            'ok' => true,
            'user' => [
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'role' => $ownerRole,
            ],
        ]);
    } catch (Throwable $e) {
        if ($inTx) {
            $db->rollback();
        }
        meba_json(['ok' => false, 'error' => 'Could not create owner account.'], 500);
    }
}

if ($action === 'login') {
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');

    if ($email === '' || $password === '') {
        meba_json(['ok' => false, 'error' => 'Email and password are required.'], 400);
    }

    $stmt = $db->prepare(
        'SELECT id, name, email, password_hash, role, is_active FROM clinic_users WHERE email = ? LIMIT 1'
    );
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = meba_stmt_fetch_one($stmt);
    $stmt->close();

    if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, (string)$user['password_hash'])) {
        meba_json(['ok' => false, 'error' => 'Invalid email or password.'], 401);
    }

    $uid = (int)$user['id'];
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $rehashStmt = $db->prepare('UPDATE clinic_users SET password_hash = ? WHERE id = ?');
        $rehashStmt->bind_param('si', $newHash, $uid);
        $rehashStmt->execute();
        $rehashStmt->close();
    }

    session_regenerate_id(true);
    $_SESSION['meba_user_id'] = $uid;
    $_SESSION['meba_csrf'] = bin2hex(random_bytes(32));

    meba_json([
        'ok' => true,
        'user' => [
            'id' => $uid,
            'name' => (string)$user['name'],
            'email' => (string)$user['email'],
            'role' => (string)$user['role'],
        ],
    ]);
}

meba_json(['ok' => false, 'error' => 'Unknown auth action.'], 400);
