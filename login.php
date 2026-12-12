<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
send_security_headers();
try {
    if (current_user() !== null) {
        header('Location: dashboard.php', true, 302);
        exit;
    }
    $token = csrf_token();
    $dbOk = true;
} catch (Throwable $e) {
    error_log('login.php: ' . $e->getMessage());
    $token = '';
    $dbOk = false;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101c2b">
  <meta name="csrf-token" content="<?= e($token) ?>">
  <title>Staff Sign-in — Seat Saver · SM MOA Arena</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css?v=3">
</head>
<body class="login-body">
<main class="login-page">
  <section class="login-stage" aria-labelledby="login-title">
    <a class="brand" href="login.php" aria-label="Seat Saver"><span class="logo" aria-hidden="true"><i></i></span><span><b>Seat</b><strong>Saver</strong></span></a>
    <div class="login-pitch">
      <p class="eyebrow">SM MOA Arena · Concert operations</p>
      <h1 id="login-title">Sell the show.<br>See the <em>arena</em> move.</h1>
      <p>One console for concert scheduling, 15,000 seats across seven ticket categories, gate check-in and live revenue.</p>
    </div>
    <ul class="login-stats" aria-label="Arena at a glance">
      <li><b>15,000</b><span>seats</span></li><li><b>7</b><span>categories</span></li><li><b>3</b><span>staff roles</span></li>
    </ul>
  </section>
  <section class="login-panel" aria-label="Staff sign-in">
    <form id="login-form" class="login-card" novalidate autocomplete="on">
      <p class="eyebrow dark">Staff access</p>
      <h2>Sign in to Seat Saver</h2>
      <p class="muted">Use the credentials issued by your administrator.</p>
      <?php if (!$dbOk): ?><p class="notice-box" role="alert">The database is not reachable. Start MariaDB, check <code>config/config.local.php</code>, then reload.</p><?php endif; ?>
      <div class="field"><label for="username">Username</label>
        <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="120" required autofocus></div>
      <div class="field"><label for="password">Password</label>
        <div class="pw-wrap"><input id="password" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
          <button type="button" id="toggle-password" class="pw-toggle" aria-label="Show password" aria-pressed="false">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
          </button></div></div>
      <button id="login-submit" class="btn btn-primary btn-block" type="submit" <?= $dbOk ? '' : 'disabled' ?>><span class="spinner" aria-hidden="true"></span><span class="label">Sign in</span></button>
      <p class="login-note">No public registration: accounts are created by an administrator. Sessions end after 30 minutes of inactivity.</p>
    </form>
  </section>
</main>
<script src="assets/vendor/sweetalert2.all.min.js"></script>
<script type="module" src="assets/js/login.js?v=3"></script>
</body>
</html>
