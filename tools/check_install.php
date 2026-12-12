<?php
declare(strict_types=1);
/** Post-install self-check: php tools/check_install.php */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$ok = true;
$line = static function (bool $pass, string $msg) use (&$ok) { $ok = $ok && $pass; echo ($pass ? '[ OK ] ' : '[FAIL] ') . $msg . PHP_EOL; };
$line(version_compare(PHP_VERSION, '8.1.0', '>='), 'PHP ' . PHP_VERSION . ' (8.1+ required)');
foreach (['pdo_mysql', 'mbstring', 'json'] as $ext) { $line(extension_loaded($ext), "PHP extension {$ext}"); }
try {
    $db = db();
    $line(true, 'Database connection (' . appConfig('db.name') . ')');
    foreach (['staff_users', 'events', 'ticket_categories', 'seats', 'tickets', 'attendance', 'activity_logs', 'login_attempts'] as $t) {
        $exists = (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$t}'")->fetchColumn() > 0;
        $line($exists, "table {$t}");
    }
    $line((int) $db->query('SELECT COUNT(*) FROM seats')->fetchColumn() === 15000, 'seat inventory = 15,000');
    $line((int) $db->query('SELECT SUM(capacity) FROM ticket_categories')->fetchColumn() === 15000, 'category capacities sum to 15,000');
    $admins = (int) $db->query("SELECT COUNT(*) FROM staff_users WHERE role='administrator' AND status='active'")->fetchColumn();
    $line($admins > 0, $admins > 0 ? "{$admins} active administrator account(s)" : 'no administrator yet: run php tools/create_admin.php');
} catch (Throwable $e) { $line(false, 'Database: ' . $e->getMessage()); }
exit($ok ? 0 : 1);
