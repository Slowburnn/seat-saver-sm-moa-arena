<?php
declare(strict_types=1);
/**
 * Seat Saver v1 -> v2 migration (CLI). Run AFTER importing the new database.sql into the same database.
 *
 *   php tools/migrate_v1.php [--dry-run] [--force]
 *
 * What it does (nothing is deleted; the old seat_saver_state table is left in place as a backup):
 *   1. Upgrades the v1 staff_users table (full_name, status, updated_at) and maps role house_manager -> event_manager.
 *   2. Deactivates the published demo account (housemanager / seat-saver-demo) if it still has that password.
 *   3. Converts the single JSON state document into: 1 event, one ticket row per non-available seat (price kept
 *      exactly as v1 recorded it), attendance rows for checked-in seats, and activity_logs rows for the v1 event log.
 * Data v1 never stored cannot be recovered: who sold each seat, real sale timestamps (the state's last-save time
 * is used), and the virtual show clock (v1 never advanced it).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$dry = in_array('--dry-run', $argv, true);
$force = in_array('--force', $argv, true);
$db = db();
$say = static fn (string $m) => print($m . PHP_EOL);
$has = static function (string $table, ?string $column = null) use ($db): bool {
    $sql = $column === null ? 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        : 'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?';
    $st = $db->prepare($sql);
    $st->execute($column === null ? [$table] : [$table, $column]);
    return (int) $st->fetchColumn() > 0;
};

foreach (['events', 'tickets', 'seats', 'activity_logs'] as $t) {
    if (!$has($t)) { fwrite(STDERR, "Table {$t} is missing. Import the new database.sql first.\n"); exit(1); }
}

/* ---- 1. staff_users upgrade (portable: checks information_schema instead of ADD COLUMN IF NOT EXISTS) ---- */
$alter = [
    'full_name' => "ALTER TABLE staff_users ADD COLUMN full_name VARCHAR(150) NOT NULL DEFAULT '' AFTER password_hash",
    'status' => "ALTER TABLE staff_users ADD COLUMN status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER role",
    'updated_at' => 'ALTER TABLE staff_users ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
];
foreach ($alter as $col => $sql) {
    if (!$has('staff_users', $col)) { $say("staff_users: adding column {$col}"); if (!$dry) { $db->exec($sql); } }
}
if (!$dry) {
    $n = $db->exec("UPDATE staff_users SET role = 'event_manager' WHERE role = 'house_manager'");
    $say("staff_users: {$n} v1 'house_manager' account(s) mapped to Event Manager (an administrator can promote them in the Staff page).");
    $demo = $db->query("SELECT id, password_hash FROM staff_users WHERE username = 'housemanager'")->fetch();
    if ($demo && password_verify('seat-saver-demo', (string) $demo['password_hash'])) {
        $db->prepare("UPDATE staff_users SET status = 'inactive' WHERE id = ?")->execute([$demo['id']]);
        $say("SECURITY: the demo account 'housemanager' still used the published password 'seat-saver-demo'. It was DEACTIVATED.");
    }
}

/* ---- 2. concert state ---- */
if (!$has('seat_saver_state')) { $say('No v1 seat_saver_state table found: nothing else to migrate.'); exit(0); }
$marker = $db->query("SELECT COUNT(*) FROM activity_logs WHERE action = 'migration:v1'")->fetchColumn();
if ($marker && !$force) { $say('Concert state was already migrated (use --force to run again; a second event would be created).'); exit(0); }

$row = $db->query('SELECT state_json, updated_at FROM seat_saver_state WHERE state_id = 1')->fetch();
if (!$row) { $say('seat_saver_state is empty: nothing to migrate.'); exit(0); }
$state = json_decode((string) $row['state_json'], true);
if (!is_array($state) || !isset($state['event'], $state['seats'])) { fwrite(STDERR, "seat_saver_state does not contain a valid v1 document.\n"); exit(1); }

// map v1 seat id (e.g. LOWER_A-0042) -> v2 seats.id
$map = [];
foreach ($db->query('SELECT s.id, s.seat_row, s.seat_number, c.category_key FROM seats s JOIN ticket_categories c ON c.id = s.category_id') as $s) {
    $n = ((int) $s['seat_row'] - 1) * 50 + (int) $s['seat_number'];
    $map[strtoupper($s['category_key']) . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT)] = (int) $s['id'];
}
$ev = $state['event'];
$status = in_array($ev['status'] ?? '', ['scheduled', 'live', 'ended'], true) ? $ev['status'] : 'scheduled';
$sold = $checked = $skipped = 0;
$rows = [];
foreach ($state['seats'] as $seat) {
    $st = $seat['status'] ?? 'available';
    if ($st === 'available') { continue; }
    $seatId = $map[strtoupper((string) ($seat['id'] ?? ''))] ?? null;
    if ($seatId === null) { $skipped++; $say('WARNING: v1 seat ' . ($seat['id'] ?? '?') . ' has no v2 equivalent; skipped.'); continue; }
    $rows[] = [$seatId, $st === 'checked_in' ? 'checked_in' : 'sold', (float) ($seat['price'] ?? 0)];
    $st === 'checked_in' ? $checked++ : $sold++;
}
$say(sprintf('v1 state: event "%s" (%s), %d sold, %d checked in, %d skipped, %d log entries.', $ev['title'] ?? '?', $status, $sold, $checked, $skipped, count($state['events'] ?? [])));
if ($dry) { $say('Dry run: no changes made.'); exit(0); }

$db->beginTransaction();
try {
    $db->prepare('INSERT INTO events (event_name, venue, event_date, start_time, status, started_at, ended_at) VALUES (?,?,?,?,?,?,?)')
       ->execute([$ev['title'] ?? 'Migrated concert', $ev['venue'] ?? 'SM MOA Arena', $ev['date'] ?? date('Y-m-d'), ($ev['startTime'] ?? '20:00') . ':00', $status,
                  $status !== 'scheduled' ? $row['updated_at'] : null, $status === 'ended' ? $row['updated_at'] : null]);
    $eventId = (int) $db->lastInsertId();
    $ins = $db->prepare('INSERT INTO tickets (event_id, seat_id, ticket_number, status, price_at_sale, sold_at, checked_in_at) VALUES (?,?,?,?,?,?,?)');
    $att = $db->prepare('INSERT INTO attendance (ticket_id, checked_in_at) VALUES (?,?)');
    foreach ($rows as $i => [$seatId, $tStatus, $price]) {
        $ins->execute([$eventId, $seatId, sprintf('TKT-%04d-V1%06d', $eventId, $i + 1), $tStatus, $price, $row['updated_at'], $tStatus === 'checked_in' ? $row['updated_at'] : null]);
        if ($tStatus === 'checked_in') { $att->execute([(int) $db->lastInsertId(), $row['updated_at']]); }
    }
    $log = $db->prepare('INSERT INTO activity_logs (event_id, action, tone, description) VALUES (?,?,?,?)');
    foreach (array_reverse($state['events'] ?? []) as $e) {
        $log->execute([$eventId, mb_substr('v1:' . ($e['name'] ?? 'event'), 0, 50), 'info', mb_substr('[v1 ' . ($e['time'] ?? '') . '] ' . ($e['detail'] ?? ''), 0, 500)]);
    }
    $log->execute([$eventId, 'migration:v1', 'info', "Migrated from Seat Saver v1: {$sold} sold, {$checked} checked in. Sale times are approximated by the last v1 save ({$row['updated_at']}); seller identity was not recorded by v1."]);
    $db->commit();
    $say("Migrated into event #{$eventId}. The old seat_saver_state table was kept untouched as a backup.");
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, 'Migration failed and was rolled back: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
