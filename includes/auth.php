<?php
declare(strict_types=1);

/**
 * Returns the signed-in staff row, re-read from the database on every request so that a deactivated
 * account or changed role takes effect immediately. Returns null if there is no valid session.
 * Sets $GLOBALS['seat_saver_auth_reason'] to 'expired' when a previously valid session timed out.
 */
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    start_secure_session();
    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) {
        return $cache = null;
    }
    $now = time();
    $idle = (int) appConfig('session.idle_timeout');
    $abs = (int) appConfig('session.absolute_timeout');
    if ($now - (int) ($_SESSION['last_seen'] ?? 0) > $idle || $now - (int) ($_SESSION['login_at'] ?? 0) > $abs) {
        destroy_session();
        $GLOBALS['seat_saver_auth_reason'] = 'expired';
        return $cache = null;
    }
    $st = db()->prepare('SELECT id, username, full_name, role, status FROM staff_users WHERE id = :id');
    $st->execute([':id' => $uid]);
    $user = $st->fetch();
    if (!$user || $user['status'] !== 'active') {
        destroy_session();
        $GLOBALS['seat_saver_auth_reason'] = 'revoked';
        return $cache = null;
    }
    if (empty($_SERVER['HTTP_X_BACKGROUND_POLL'])) {
        $_SESSION['last_seen'] = $now;   // real user activity extends the idle timer; background polling does not
    }
    $user['id'] = (int) $user['id'];
    return $cache = $user;
}

function require_api_user(): array
{
    $user = current_user();
    if ($user === null) {
        $reason = $GLOBALS['seat_saver_auth_reason'] ?? null;
        throw new ApiException(401, $reason ? 'Your session has ended. Please sign in again.' : 'Authentication required.', [], $reason ? 'session_expired' : 'unauthenticated');
    }
    return $user;
}

/** For HTML pages: redirects to login.php instead of returning JSON. */
function require_page_user(): array
{
    $user = current_user();
    if ($user === null) {
        header('Location: login.php' . (isset($GLOBALS['seat_saver_auth_reason']) ? '?reason=expired' : ''), true, 302);
        exit;
    }
    return $user;
}

function destroy_session(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'], 'secure' => (bool) $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
