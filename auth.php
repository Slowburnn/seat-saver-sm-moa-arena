<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

function startSeatSaverSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
        session_start();
    }

    if (!isset($_SESSION['seat_saver_csrf'])) {
        $_SESSION['seat_saver_csrf'] = bin2hex(random_bytes(32));
    }
}

function csrfToken(): string
{
    startSeatSaverSession();
    return (string) $_SESSION['seat_saver_csrf'];
}

function validCsrfToken(?string $token): bool
{
    return is_string($token) && hash_equals(csrfToken(), $token);
}

function isAuthenticated(): bool
{
    startSeatSaverSession();
    return isset($_SESSION['seat_saver_user']);
}

function currentStaffUser(): string
{
    return isAuthenticated() ? (string) $_SESSION['seat_saver_user'] : '';
}

function attemptLogin(string $username, string $password): bool
{
    startSeatSaverSession();
    $normalizedUsername = strtolower(trim($username));
    if ($normalizedUsername === '' || $password === '') {
        return false;
    }

    $statement = seatSaverDatabase()->prepare(
        'SELECT id, username, password_hash, role FROM staff_users WHERE username = :username LIMIT 1'
    );
    $statement->execute([':username' => $normalizedUsername]);
    $staff = $statement->fetch();
    if (!is_array($staff) || !password_verify($password, (string) $staff['password_hash'])) {
        return false;
    }

    $database = seatSaverDatabase();
    if (password_needs_rehash((string) $staff['password_hash'], PASSWORD_DEFAULT)) {
        $rehash = $database->prepare('UPDATE staff_users SET password_hash = :password_hash WHERE id = :id');
        $rehash->execute([':password_hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $staff['id']]);
    }
    $lastLogin = $database->prepare('UPDATE staff_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id');
    $lastLogin->execute([':id' => $staff['id']]);

    session_regenerate_id(true);
    $_SESSION['seat_saver_user'] = (string) $staff['username'];
    $_SESSION['seat_saver_role'] = (string) $staff['role'];
    $_SESSION['seat_saver_csrf'] = bin2hex(random_bytes(32));
    return true;
}

function requireDashboardLogin(): void
{
    if (!isAuthenticated()) {
        header('Location: login.php', true, 302);
        exit;
    }
}

function requireApiLogin(): void
{
    if (!isAuthenticated()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Your session has expired. Please sign in again.', 'loginUrl' => 'login.php']);
        exit;
    }
}

function logoutStaff(): void
{
    startSeatSaverSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}
