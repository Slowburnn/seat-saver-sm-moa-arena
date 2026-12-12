<?php
declare(strict_types=1);
/**
 * Secure first-account setup (CLI only; there is no public registration page).
 *
 *   php tools/create_admin.php                      interactive, password is typed hidden
 *   php tools/create_admin.php --username=admin --full-name="Jane Cruz" [--with-sample-event]
 *   SEAT_SAVER_ADMIN_PASSWORD=... php tools/create_admin.php --username=admin --full-name="Jane Cruz"
 *
 * Creates (or, with --reset, updates) an Administrator account. Refuses to run from a web server.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$opts = getopt('', ['username::', 'full-name::', 'with-sample-event', 'reset']);
$ask = static function (string $label, bool $hidden = false): string {
    echo $label;
    if ($hidden && DIRECTORY_SEPARATOR === '/') { shell_exec('stty -echo'); }
    $v = trim((string) fgets(STDIN));
    if ($hidden && DIRECTORY_SEPARATOR === '/') { shell_exec('stty echo'); echo PHP_EOL; }
    return $v;
};

$username = strtolower((string) ($opts['username'] ?? $ask('Admin username: ')));
$full = (string) ($opts['full-name'] ?? $ask('Full name: '));
$password = getenv('SEAT_SAVER_ADMIN_PASSWORD') ?: $ask('Password (min 12 chars): ', true);

if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) { fwrite(STDERR, "Invalid username.\n"); exit(1); }
if (mb_strlen($full) < 2) { fwrite(STDERR, "Full name is required.\n"); exit(1); }
if (strlen($password) < 12) { fwrite(STDERR, "Password must be at least 12 characters.\n"); exit(1); }

$db = db();
$exists = $db->prepare('SELECT id FROM staff_users WHERE username = :u');
$exists->execute([':u' => $username]);
$id = $exists->fetchColumn();
if ($id && !isset($opts['reset'])) { fwrite(STDERR, "Account exists. Use --reset to replace its password and make it an active administrator.\n"); exit(1); }
if ($id) {
    $db->prepare("UPDATE staff_users SET password_hash=:h, full_name=:f, role='administrator', status='active' WHERE id=:id")
       ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':f' => $full, ':id' => $id]);
    echo "Administrator '{$username}' updated.\n";
} else {
    $db->prepare("INSERT INTO staff_users (username, password_hash, full_name, role) VALUES (:u, :h, :f, 'administrator')")
       ->execute([':u' => $username, ':h' => password_hash($password, PASSWORD_DEFAULT), ':f' => $full]);
    $id = (int) $db->lastInsertId();
    echo "Administrator '{$username}' created.\n";
}
if (isset($opts['with-sample-event']) && (int) $db->query('SELECT COUNT(*) FROM events')->fetchColumn() === 0) {
    $db->prepare("INSERT INTO events (event_name, venue, event_date, start_time, created_by) VALUES ('December Avenue: Live at SM MOA Arena', 'SM MOA Arena', '2026-12-12', '20:00:00', :u)")->execute([':u' => $id]);
    echo "Sample concert created.\n";
}
