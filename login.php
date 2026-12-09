<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
startSeatSaverSession();

if (isAuthenticated()) {
    header('Location: index.php', true, 302);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
    if (!validCsrfToken($token)) {
        $error = 'The sign-in form expired. Refresh the page and try again.';
    } elseif (!attemptLogin((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
        $error = 'The staff username or password was not recognized.';
    } else {
        header('Location: index.php', true, 303);
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#142433">
  <title>Staff Sign-in — Seat Saver</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css">
  <style>
    .login-page{min-height:100vh;display:grid;grid-template-columns:minmax(0,1.05fr) minmax(360px,.95fr);background:var(--cream)}
    .login-stage{position:relative;display:flex;min-height:100%;flex-direction:column;justify-content:space-between;padding:clamp(26px,5vw,70px);overflow:hidden;color:var(--paper);background:linear-gradient(135deg,#0b1e2e,#142e42 55%,#0a1925)}
    .login-stage:after{position:absolute;inset:0;content:"";background:repeating-radial-gradient(ellipse at 50% -35%,transparent 0 51px,rgba(232,163,52,.14) 52px 53px,transparent 54px 102px);opacity:.7}.login-stage>*{position:relative;z-index:1}.login-stage .brand{color:var(--paper)}
    .login-stage h1{max-width:620px;margin:55px 0 18px;font:600 clamp(44px,6vw,82px)/.9 "Space Grotesk",sans-serif;letter-spacing:-.07em}.login-stage h1 em{color:var(--amber);font-style:normal}.login-stage p{max-width:430px;margin:0;color:#cfdbdd;font-size:16px;line-height:1.58}.login-stage .eyebrow{color:#edc17a}.login-bottom{display:flex;align-items:end;justify-content:space-between;gap:18px;color:#b2c0c5;font:10px "DM Mono",monospace;letter-spacing:.06em;text-transform:uppercase}.login-bottom span:last-child{color:var(--amber)}
    .login-panel{display:grid;place-items:center;padding:28px;background:rgba(252,250,245,.8)}.login-card{width:min(100%,440px);padding:38px;border:1px solid var(--navy);background:var(--paper);box-shadow:9px 9px 0 rgba(20,36,51,.13)}.login-card h2{margin:9px 0 9px;font-size:32px}.login-card>p:not(.eyebrow){margin:0;color:var(--muted);font-size:14px;line-height:1.5}.login-form{display:grid;gap:18px;margin-top:29px}.field{display:grid;gap:7px}.field label{color:var(--navy);font:500 10px "DM Mono",monospace;letter-spacing:.07em;text-transform:uppercase}.field input{width:100%;height:48px;padding:0 13px;color:var(--navy);border:1px solid var(--line);border-radius:0;background:#fffdf8;font:15px "DM Sans",sans-serif}.field input:focus{border-color:var(--brass);outline:3px solid rgba(232,163,52,.18)}.login-submit{min-height:49px;margin-top:4px;color:var(--paper);border:1px solid var(--navy);background:var(--navy);box-shadow:inset 3px 0 var(--amber);font:500 11px "DM Mono",monospace;letter-spacing:.06em;text-transform:uppercase}.login-submit:hover{transform:translate(-1px,-1px);box-shadow:inset 3px 0 var(--amber),3px 3px 0 var(--navy)}.login-error{margin:20px 0 0;padding:12px;border-left:3px solid var(--red);background:var(--red-wash);color:#7d2d27;font-size:13px;line-height:1.42}.login-note{margin:24px 0 0!important;padding-top:18px;border-top:1px dashed var(--line);color:var(--muted)!important;font:10px/1.55 "DM Mono",monospace!important}.login-note b{color:var(--brass);font-weight:500}@media(max-width:800px){.login-page{grid-template-columns:1fr}.login-stage{min-height:355px}.login-stage h1{margin-top:42px}.login-panel{padding:26px 20px 45px}.login-card{padding:28px 24px}}@media(max-width:430px){.login-stage{min-height:330px;padding:24px}.login-stage h1{font-size:47px}.login-bottom{font-size:8px}.login-card{box-shadow:6px 6px 0 rgba(20,36,51,.13)}}
  </style>
</head>
<body>
  <main class="login-page">
    <section class="login-stage" aria-labelledby="login-title">
      <a class="brand" href="login.php" aria-label="Seat Saver sign in"><span class="logo" aria-hidden="true"><i></i></span><span><b>Seat</b><strong>Saver</strong></span></a>
      <div><p class="eyebrow">Staff operations access</p><h1 id="login-title">The house is<br><em>in your hands.</em></h1><p>Sign in to manage the Orpheum seating map, monitor capacity, and observe every reservation event as it reaches the house ledger.</p></div>
      <div class="login-bottom"><span>Protected staff console</span><span>House 01 / Orpheum</span></div>
    </section>
    <section class="login-panel" aria-label="Staff sign-in form">
      <form class="login-card" method="post" action="login.php">
        <p class="eyebrow">Staff credential check</p><h2>Enter the house.</h2><p>Use your theater operations credentials to open the Seat Saver console.</p>
        <?php if ($error !== ''): ?><p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="login-form"><div class="field"><label for="username">Staff username</label><input id="username" name="username" type="text" autocomplete="username" required autofocus></div><div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div><button class="login-submit" type="submit">Unlock Seat Saver</button></div>
        <p class="login-note"><b>Staff access:</b> credentials are stored as password hashes in the configured MariaDB/MySQL database. Review <code>MARIADB.md</code> before sharing this application.</p>
      </form>
    </section>
  </main>
</body>
</html>
