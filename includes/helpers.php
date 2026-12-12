<?php
declare(strict_types=1);

/** Thrown by services/endpoints to produce a clean JSON error with an HTTP status. */
final class ApiException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message, public readonly array $errors = [], public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}

function json_out(int $status, array $payload, array $headers = []): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();      // discard stray warnings/notices so the body is always valid JSON
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    foreach ($headers as $name => $value) {
        header("{$name}: {$value}");
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

/**
 * Standard wrapper for every API endpoint.
 *   $permission: false = public, null = any signed-in active user, string = named permission (see permissions.php)
 *   $handler(array $user, array $input): array{message:string, data?:array, event?:string, status?:int}
 * Handles: method check, session/idle timeout, live account re-check, RBAC, CSRF, JSON body, error mapping.
 */
function api_endpoint(string $method, string|false|null $permission, callable $handler, bool $keepSession = false): never
{
    ob_start();
    ini_set('display_errors', '0');
    set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
        error_log("PHP[$no] $str in $file:$line");
        return true;
    });
    try {
        if ($_SERVER['REQUEST_METHOD'] !== $method) {
            throw new ApiException(405, "Use {$method} for this endpoint.");
        }
        $user = null;
        if ($permission !== false) {
            $user = require_api_user();
            if (is_string($permission) && !user_can($user['role'], $permission)) {
                throw new ApiException(403, 'Your role is not permitted to perform this action.', [], 'forbidden');
            }
        } else {
            start_secure_session();
        }
        $input = [];
        if ($method === 'POST') {
            require_csrf();
            if ($permission !== false && !$keepSession) {
                session_write_close();   // release the session file lock so parallel requests are not serialized
            }
            $raw = file_get_contents('php://input') ?: '';
            if ($raw !== '') {
                $input = json_decode($raw, true);
                if (!is_array($input)) {
                    throw new ApiException(400, 'The request body must be a valid JSON object.');
                }
            }
        } else {
            $input = $_GET;
            if ($permission !== false && !$keepSession) {
                session_write_close();
            }
        }
        $result = $handler($user ?? [], $input);
        $payload = ['success' => true, 'message' => $result['message'], 'data' => $result['data'] ?? new stdClass()];
        if (!empty($result['event'])) {
            $payload['event'] = $result['event'];
        }
        json_out($result['status'] ?? 200, $payload, $result['headers'] ?? []);
    } catch (ApiException $e) {
        $headers = $e->status === 429 && isset($e->errors['retry_after']) ? ['Retry-After' => (string) $e->errors['retry_after']] : [];
        $body = ['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors];
        if ($e->errorCode !== null) {
            $body["code"] = $e->errorCode;
        }
        json_out($e->status, $body, $headers);
    } catch (Throwable $e) {
        error_log('Seat Saver error: ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $msg = 'The server could not complete the request. Please try again.';
        $body = ['success' => false, 'message' => $msg, 'errors' => []];
        if (appConfig('app.debug')) {
            $body['debug'] = $e->getMessage();
        }
        json_out(500, $body);
    }
}

/* ---------- input validation helpers (throw 422 with field errors) ---------- */

function v_string(array $in, string $key, int $min, int $max, bool $required = true): ?string
{
    $v = isset($in[$key]) ? trim((string) $in[$key]) : '';
    if ($v === '') {
        if ($required) {
            throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'This field is required.']);
        }
        return null;
    }
    $len = mb_strlen($v);
    if ($len < $min || $len > $max) {
        throw new ApiException(422, 'Please correct the highlighted fields.', [$key => "Must be {$min}-{$max} characters."]);
    }
    return $v;
}

function v_int(array $in, string $key, int $min = 1, int $max = PHP_INT_MAX, bool $required = true): ?int
{
    if (!isset($in[$key]) || $in[$key] === '') {
        if ($required) {
            throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'This field is required.']);
        }
        return null;
    }
    $v = filter_var($in[$key], FILTER_VALIDATE_INT);
    if ($v === false || $v < $min || $v > $max) {
        throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'Invalid value.']);
    }
    return $v;
}

function v_date(array $in, string $key, bool $required = true): ?string
{
    $v = isset($in[$key]) ? trim((string) $in[$key]) : '';
    if ($v === '') {
        if ($required) {
            throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'This field is required.']);
        }
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) {
        throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'Use a real date (YYYY-MM-DD).']);
    }
    return $v;
}

function v_time(array $in, string $key): string
{
    $v = trim((string) ($in[$key] ?? ''));
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) {
        throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'Use a valid time (HH:MM).']);
    }
    return strlen($v) === 5 ? $v . ':00' : $v;
}

function v_enum(array $in, string $key, array $allowed, bool $required = true): ?string
{
    $v = isset($in[$key]) ? (string) $in[$key] : '';
    if ($v === '' && !$required) {
        return null;
    }
    if (!in_array($v, $allowed, true)) {
        throw new ApiException(422, 'Please correct the highlighted fields.', [$key => 'Invalid choice.']);
    }
    return $v;
}

function pagination(array $in, int $defaultPer = 25, int $maxPer = 200): array
{
    $page = max(1, (int) ($in['page'] ?? 1));
    $per = min($maxPer, max(1, (int) ($in['per_page'] ?? $defaultPer)));
    return [$page, $per, ($page - 1) * $per];
}

function money(float|int|string $v): float
{
    return round((float) $v, 2);
}
