<?php
declare(strict_types=1);
require __DIR__ . '/TestKit.php';
/** Fires N simultaneous sale requests (separate HTTP connections) at the SAME seat and at distinct seats. */
$base = getenv('TEST_BASE') ?: 'http://127.0.0.1:8099';
$adminPass = getenv('TEST_ADMIN_PASSWORD') ?: 'AdminPass-12345';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=' . (getenv('SEAT_SAVER_DB_NAME') ?: 'seat_saver_test') . ';charset=utf8mb4', getenv('SEAT_SAVER_DB_USER') ?: 'root', getenv('SEAT_SAVER_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

T::section('Concurrent ticket sales');
$admin = new Client($base);
$admin->login('admin', $adminPass);
$ev = $admin->post('/api/events/create.php', ['event_name' => 'Concurrency Concert', 'event_date' => '2027-06-06', 'start_time' => '20:00'])['json']['data']['event']['id'];
$seats = array_column($admin->get('/api/tickets/seats.php', ['event_id' => $ev, 'category' => 'general', 'per_page' => 30])['json']['data']['items'], 'id');

/** Each request gets its OWN logged-in session so PHP's per-session file lock cannot serialize them. */
function sessions(string $base, string $pass, int $n): array
{
    $out = [];
    for ($i = 0; $i < $n; $i++) { $c = new Client($base); $c->login('admin', $pass); $out[] = $c; }
    return $out;
}

function fire(string $base, array $clients, string $path, array $bodies): array
{
    $mh = curl_multi_init();
    $hs = [];
    foreach ($bodies as $i => $b) {
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($b),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $clients[$i % count($clients)]->csrf, 'Cookie: ' . $clients[$i % count($clients)]->cookie], CURLOPT_TIMEOUT => 60]);
        curl_multi_add_handle($mh, $ch);
        $hs[$i] = $ch;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh, 0.1); } while ($running > 0);
    $out = [];
    foreach ($hs as $i => $ch) { $out[$i] = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    return $out;
}

// 1) 20 clients race for ONE seat.
$pool = sessions($base, $adminPass, 20);
$codes = fire($base, $pool, '/api/tickets/sell.php', array_fill(0, 20, ['event_id' => $ev, 'seat_id' => $seats[0]]));
$counts = array_count_values($codes);
T::ok(($counts[201] ?? 0) === 1, 'exactly one of 20 simultaneous sales of the same seat succeeds', json_encode($counts));
T::ok(($counts[409] ?? 0) === 19, 'the other 19 receive 409 Conflict', json_encode($counts));
T::ok((int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE event_id=$ev AND seat_id={$seats[0]}")->fetchColumn() === 1, 'database holds a single ticket for the contested seat');

// 2) 25 clients each buy a DIFFERENT seat at the same time.
$bodies = [];
for ($i = 1; $i <= 25; $i++) { $bodies[] = ['event_id' => $ev, 'seat_id' => $seats[$i]]; }
$codes = fire($base, $pool, '/api/tickets/sell.php', $bodies);
$counts = array_count_values($codes);
T::ok(($counts[201] ?? 0) === 25, '25 simultaneous sales of different seats all succeed', json_encode($counts));
$sum = $pdo->query("SELECT COUNT(*), SUM(price_at_sale) FROM tickets WHERE event_id=$ev AND status='sold'")->fetch(PDO::FETCH_NUM);
T::ok((int) $sum[0] === 26 && (float) $sum[1] === 26 * 600.0, 'revenue is exactly 26 x ₱600 = ₱15,600 (no lost or double-counted sales)', json_encode($sum));

// 3) 10 clients race to check in the same ticket.
$admin->post('/api/events/start.php', ['id' => $ev]);
$tn = $pdo->query("SELECT ticket_number FROM tickets WHERE event_id=$ev LIMIT 1")->fetchColumn();
$codes = fire($base, $pool, '/api/tickets/checkin.php', array_fill(0, 10, ['event_id' => $ev, 'ticket_number' => $tn]));
$counts = array_count_values($codes);
T::ok(($counts[200] ?? 0) === 1 && ($counts[409] ?? 0) === 9, 'exactly one of 10 simultaneous check-ins succeeds', json_encode($counts));
T::ok((int) $pdo->query("SELECT COUNT(*) FROM attendance a JOIN tickets t ON t.id=a.ticket_id WHERE t.event_id=$ev")->fetchColumn() === 1, 'one attendance row only');
T::done();
