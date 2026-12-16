<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$basePath = meba_base_path();
$cfg = meba_load_config();
$configured = meba_is_configured($cfg);
$dbError = false;
$db = null;
$user = null;
$needsSetup = false;

if ($configured) {
    try {
        $db = meba_get_mysqli($cfg);
        $user = meba_current_user($db);
        if (!$user) {
            $needsSetup = meba_query_scalar($db, 'SELECT COUNT(*) FROM clinic_users') === 0;
        }
    } catch (Throwable $e) {
        $dbError = true;
    }
}

$assetPrefix = $basePath === '' ? '' : $basePath;
$csrfToken = meba_csrf_token();

if (!$configured || $dbError || !$user):
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Meba Dental · Sign in</title>
  <link rel="icon" type="image/svg+xml" href="<?= meba_h($assetPrefix . '/favicon.svg') ?>">
  <link rel="stylesheet" href="<?= meba_h($assetPrefix . '/assets/clinic.css') ?>">
  <link rel="stylesheet" href="<?= meba_h($assetPrefix . '/assets/ios.css') ?>">
  <style>
    body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #f4f3f8; font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", sans-serif; color: #1f1b24; }
    .auth-card { width: 100%; max-width: 420px; background: #ffffff; border: 1px solid rgba(31,27,36,0.1); border-radius: 18px; padding: 28px; box-shadow: 0 18px 45px rgba(24,18,38,0.08); }
    .auth-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; }
    .auth-mark { width: 38px; height: 38px; border-radius: 10px; background: #5b3a82; color: #fff; font-weight: 700; display: grid; place-items: center; font-size: 18px; }
    .auth-title { margin: 0 0 6px; font-size: 21px; font-weight: 600; }
    .auth-sub { margin: 0 0 20px; font-size: 14px; color: #686272; line-height: 1.5; }
    .auth-field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; font-size: 13px; font-weight: 500; }
    .auth-field input { height: 42px; padding: 0 12px; border: 1px solid rgba(31,27,36,0.18); border-radius: 10px; font-size: 15px; }
    .auth-btn { width: 100%; height: 44px; border: 0; border-radius: 11px; background: #5b3a82; color: #fff; font-size: 15px; font-weight: 600; cursor: pointer; margin-top: 6px; }
    .auth-btn:disabled { opacity: 0.6; cursor: wait; }
    .auth-error { margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: #fef2f2; color: #b91c1c; font-size: 13px; display: none; }
    .auth-steps { margin: 0; padding-left: 18px; font-size: 14px; color: #433e4c; line-height: 1.65; }
    .auth-steps code { background: #f3f1f7; padding: 2px 6px; border-radius: 6px; font-size: 12.5px; }
  </style>
</head>
<body>
  <main class="auth-card">
    <div class="auth-brand">
      <span class="auth-mark" aria-hidden="true">M</span>
      <div><strong>Meba Dental Clinic</strong><div style="font-size:12px;color:#686272;">PHP + MySQLi Practice Workspace</div></div>
    </div>

    <?php if (!$configured): ?>
      <h1 class="auth-title">Connect Hostinger MySQL</h1>
      <p class="auth-sub">Create <code>config.php</code> from <code>config.example.php</code> using your Hostinger database credentials:</p>
      <ol class="auth-steps">
        <li>Create a MySQL database &amp; user in Hostinger hPanel.</li>
        <li>Import <code>database/schema.sql</code> via phpMyAdmin (optional, tables also auto-initialize).</li>
        <li>Rename <code>config.example.php</code> to <code>config.php</code> and enter your MySQL host, database, username, and password.</li>
        <li>Refresh this page to create your Practice owner login.</li>
      </ol>
    <?php elseif ($dbError): ?>
      <h1 class="auth-title">Database connection error</h1>
      <p class="auth-sub">Could not connect to MySQL via <code>mysqli</code>. Double-check <code>DB_HOST</code>, <code>DB_NAME</code>, <code>DB_USER</code>, and <code>DB_PASS</code> inside <code>config.php</code>.</p>
    <?php elseif ($needsSetup): ?>
      <h1 class="auth-title">Create Practice owner account</h1>
      <p class="auth-sub">Set up the primary administrator account for this clinic database.</p>
      <form id="meba-auth-form" data-mode="setup">
        <label class="auth-field">Practice owner name<input name="name" type="text" required maxlength="120" placeholder="Dr. Mebalarisha H Paswet"></label>
        <label class="auth-field">Email address<input name="email" type="email" required maxlength="191" placeholder="clinic@mebadental.com"></label>
        <label class="auth-field">Password (8+ characters)<input name="password" type="password" required minlength="8" autocomplete="new-password"></label>
        <button class="auth-btn" type="submit">Create owner account</button>
        <div class="auth-error" id="auth-error" role="alert"></div>
      </form>
    <?php else: ?>
      <h1 class="auth-title">Sign in to Meba Dental</h1>
      <p class="auth-sub">Enter your clinic credentials to open the practice workspace.</p>
      <form id="meba-auth-form" data-mode="login">
        <label class="auth-field">Email address<input name="email" type="email" required autocomplete="email"></label>
        <label class="auth-field">Password<input name="password" type="password" required autocomplete="current-password"></label>
        <button class="auth-btn" type="submit">Sign in</button>
        <div class="auth-error" id="auth-error" role="alert"></div>
      </form>
    <?php endif; ?>
  </main>
  <?php if ($configured && !$dbError): ?>
  <script>
    const form = document.getElementById('meba-auth-form');
    const errBox = document.getElementById('auth-error');
    const apiBase = <?= json_encode($assetPrefix, JSON_UNESCAPED_SLASHES) ?>;
    const csrf = <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>;
    form?.addEventListener('submit', async (e) => {
      e.preventDefault();
      errBox.style.display = 'none';
      const btn = form.querySelector('button[type="submit"]');
      btn.disabled = true;
      const mode = form.dataset.mode;
      const body = Object.fromEntries(new FormData(form).entries());
      try {
        const res = await fetch(`${apiBase}/api/auth/${mode}`, {
          method: 'POST',
          headers: { 'content-type': 'application/json', 'x-csrf-token': csrf },
          body: JSON.stringify(body)
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          errBox.textContent = data.error || 'Authentication failed.';
          errBox.style.display = 'block';
          btn.disabled = false;
          return;
        }
        window.location.reload();
      } catch {
        errBox.textContent = 'Network error. Please try again.';
        errBox.style.display = 'block';
        btn.disabled = false;
      }
    });
  </script>
  <?php endif; ?>
</body>
</html>
<?php
exit;
endif;

$shellFile = __DIR__ . '/includes/clinic-shell.html';
$shellHtml = is_file($shellFile) ? (string)file_get_contents($shellFile) : '<p>Clinic shell missing. Run npm run build:hostinger.</p>';
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Meba Dental</title>
  <meta name="theme-color" content="#f4f3f8">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="icon" type="image/svg+xml" href="<?= meba_h($assetPrefix . '/favicon.svg') ?>">
  <link rel="stylesheet" href="<?= meba_h($assetPrefix . '/assets/clinic.css') ?>">
  <link rel="stylesheet" href="<?= meba_h($assetPrefix . '/assets/ios.css') ?>">
  <link rel="stylesheet" href="<?= meba_h($assetPrefix . '/assets/responsive.css') ?>">
</head>
<body>
  <div class="clinic-host"><?= $shellHtml ?></div>
  <script>
    window.__MEBA_API_BASE__ = <?= json_encode($assetPrefix, JSON_UNESCAPED_SLASHES) ?>;
    window.__MEBA_CSRF__ = <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>;
    window.__MEBA_PHP_AUTH__ = true;
    window.__MEBA_USER__ = <?= json_encode($user, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="<?= meba_h($assetPrefix . '/clinic/app.js') ?>"></script>
</body>
</html>
