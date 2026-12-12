<?php
declare(strict_types=1);
require __DIR__ . '/TestKit.php';
/** Run against a server started with SEAT_SAVER_IDLE_TIMEOUT=2 (see run_tests.sh). */
$base = getenv('TEST_BASE_SHORT') ?: 'http://127.0.0.1:8098';
T::section('Session idle expiration (2-second timeout server)');
$c = new Client($base);
T::status($c->login('admin', getenv('TEST_ADMIN_PASSWORD') ?: 'AdminPass-12345'), 200, 'login');
sleep(1);
T::status($c->get('/api/auth/session.php'), 200, 'request within the idle window succeeds (and refreshes it)');
sleep(1);
// Background polling (X-Background-Poll) must NOT extend the idle timer.
$r = $c->req('GET', '/api/dashboard/statistics.php?event_id=1', null, ['X-Background-Poll: 1']);
T::ok(in_array($r['status'], [200, 404], true), 'background poll inside window accepted', (string) $r['status']);
sleep(2);
$r = $c->req('GET', '/api/auth/session.php', null, ['X-Background-Poll: 1']);
T::ok($r['status'] === 401 && ($r['json']['code'] ?? '') === 'session_expired', 'polling did not keep the session alive: expired -> 401 session_expired', $r['body']);
$r = $c->get('/api/auth/session.php');
T::status($r, 401, 'expired session stays rejected');
$page = $c->req('GET', '/dashboard.php');
T::ok($page['status'] === 302 && str_contains($page['head'], 'login.php'), 'dashboard page redirects to login after expiry');
T::done();
