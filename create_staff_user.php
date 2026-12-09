<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This staff-user setup script must be run from the command line.\n");
    exit(1);
}

if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/create_staff_user.php <username> <password> [role]\n");
    exit(1);
}

$username = strtolower(trim((string) $argv[1]));
$password = (string) $argv[2];
$role = trim((string) ($argv[3] ?? 'house_manager'));
if (!preg_match('/^[a-z0-9._-]{3,120}$/', $username)) {
    fwrite(STDERR, "Username must contain 3–120 lowercase letters, numbers, dots, underscores, or hyphens.\n");
    exit(1);
}
if (strlen($password) < 12) {
    fwrite(STDERR, "Password must contain at least 12 characters.\n");
    exit(1);
}
if (!preg_match('/^[a-z_]{3,50}$/', $role)) {
    fwrite(STDERR, "Role must contain lowercase letters and underscores only.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/database.php';
$database = seatSaverDatabase();
$statement = $database->prepare(
    'INSERT INTO staff_users (username, password_hash, role)
     VALUES (:username, :password_hash, :role)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = VALUES(role), last_login_at = NULL'
);
$statement->execute([
    ':username' => $username,
    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ':role' => $role,
]);

echo "Staff account '{$username}' created or updated.\n";
