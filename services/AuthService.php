<?php
declare(strict_types=1);

final class AuthService
{
    /** @return array the staff row (without hash). Throws ApiException 401 (generic) or 429. */
    public static function login(PDO $db, string $username, string $password): array
    {
        $username = strtolower(trim($username));
        $ip = client_ip();
        self::assertNotThrottled($db, $username, $ip);

        $st = $db->prepare('SELECT id, username, password_hash, full_name, role, status FROM staff_users WHERE username = :u LIMIT 1');
        $st->execute([':u' => $username]);
        $row = $st->fetch();

        // Always run password_verify so response time does not reveal whether the username exists.
        static $dummy = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $ok = password_verify($password, $row ? (string) $row['password_hash'] : $dummy);
        if (!$row || !$ok || $row['status'] !== 'active') {
            self::recordFailure($db, $username, $ip);
            ActivityService::log($db, $row ? (int) $row['id'] : null, null, 'auth:failed', 'Failed sign-in attempt for "' . mb_substr($username, 0, 60) . '" from ' . $ip . '.', 'warn');
            throw new ApiException(401, 'Invalid username or password.', [], 'invalid_credentials');
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE staff_users SET password_hash = :h WHERE id = :id')->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $row['id']]);
        }
        $db->prepare('UPDATE staff_users SET last_login_at = NOW() WHERE id = :id')->execute([':id' => $row['id']]);
        $db->prepare('DELETE FROM login_attempts WHERE username = :u')->execute([':u' => $username]);

        start_secure_session();
        session_regenerate_id(true);                         // session fixation defence
        $_SESSION['uid'] = (int) $row['id'];
        $_SESSION['login_at'] = $_SESSION['last_seen'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));       // fresh CSRF token for the authenticated session
        ActivityService::log($db, (int) $row['id'], null, 'auth:login', "{$row['username']} signed in.", 'info');
        unset($row['password_hash']);
        $row['id'] = (int) $row['id'];
        return $row;
    }

    public static function logout(PDO $db, array $user): void
    {
        ActivityService::log($db, $user['id'], null, 'auth:logout', "{$user['username']} signed out.", 'info');
        destroy_session();
    }

    private static function assertNotThrottled(PDO $db, string $username, string $ip): void
    {
        $w = (int) appConfig('login.window_seconds');
        $st = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = :u AND attempted_at > (NOW() - INTERVAL :w SECOND)');
        $st->execute([':u' => $username, ':w' => $w]);
        $byUser = (int) $st->fetchColumn();
        $st = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND attempted_at > (NOW() - INTERVAL :w SECOND)');
        $st->execute([':ip' => $ip, ':w' => $w]);
        $byIp = (int) $st->fetchColumn();
        if ($byUser >= (int) appConfig('login.max_failures_per_user') || $byIp >= (int) appConfig('login.max_failures_per_ip')) {
            throw new ApiException(429, 'Too many failed sign-in attempts. Please wait a few minutes and try again.', ['retry_after' => $w], 'rate_limited');
        }
    }

    private static function recordFailure(PDO $db, string $username, string $ip): void
    {
        $db->prepare('INSERT INTO login_attempts (username, ip_address) VALUES (:u, :ip)')->execute([':u' => mb_substr($username, 0, 120), ':ip' => $ip]);
        $db->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }
}
