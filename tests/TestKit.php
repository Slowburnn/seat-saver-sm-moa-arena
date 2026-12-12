<?php
declare(strict_types=1);
/** Minimal HTTP + assertion kit (no framework). Used by tests/api_test.php and tests/concurrency_test.php. */
final class Client
{
    public string $cookie = '';
    public string $csrf = '';
    public function __construct(private string $base) {}

    public function req(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $ch = curl_init($this->base . $path);
        $h = array_merge(['Accept: application/json'], $headers);
        if ($this->cookie !== '') { $h[] = 'Cookie: ' . $this->cookie; }
        if ($method === 'POST') {
            $h[] = 'Content-Type: application/json';
            if ($this->csrf !== '' && !in_array('X-CSRF-Token: none', $h, true)) { $h[] = 'X-CSRF-Token: ' . $this->csrf; }
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body ?? new stdClass()));
        }
        $h = array_values(array_filter($h, static fn ($x) => $x !== 'X-CSRF-Token: none'));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $hs);
        if (preg_match_all('/^Set-Cookie:\s*([^=]+=[^;]*)/mi', $head, $m)) {
            foreach ($m[1] as $c) { $this->cookie = $c; }
        }
        $json = json_decode(substr($raw, $hs), true);
        return ['status' => $status, 'json' => is_array($json) ? $json : null, 'body' => substr($raw, $hs), 'head' => $head];
    }
    public function get(string $p, array $q = []): array { return $this->req('GET', $p . ($q ? '?' . http_build_query($q) : '')); }
    public function post(string $p, array $b = [], array $h = []): array { return $this->req('POST', $p, $b, $h); }
    public function login(string $u, string $p): array
    {
        $this->csrf = '';
        $this->cookie = '';
        // Prime a session + CSRF token the same way login.php does.
        $page = $this->req('GET', '/login.php');
        if (preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $page['body'], $m)) { $this->csrf = $m[1]; }
        $r = $this->post('/api/auth/login.php', ['username' => $u, 'password' => $p]);
        if (($r['json']['success'] ?? false) && isset($r['json']['data']['csrf_token'])) { $this->csrf = $r['json']['data']['csrf_token']; }
        return $r;
    }
}

final class T
{
    public static int $pass = 0, $fail = 0;
    public static array $failures = [];
    public static function ok(bool $cond, string $name, string $detail = ''): void
    {
        if ($cond) { self::$pass++; echo "  PASS  {$name}\n"; }
        else { self::$fail++; self::$failures[] = $name; echo "  FAIL  {$name}" . ($detail !== '' ? "  [{$detail}]" : '') . "\n"; }
    }
    public static function status(array $r, int $expected, string $name): void
    {
        self::ok($r['status'] === $expected, $name, "expected HTTP {$expected}, got {$r['status']}: " . substr($r['body'], 0, 160));
    }
    public static function section(string $t): void { echo "\n== {$t}\n"; }
    public static function done(): never
    {
        echo "\nRESULT: " . self::$pass . " passed, " . self::$fail . " failed\n";
        if (self::$fail) { echo 'Failed: ' . implode('; ', self::$failures) . "\n"; }
        exit(self::$fail ? 1 : 0);
    }
}
