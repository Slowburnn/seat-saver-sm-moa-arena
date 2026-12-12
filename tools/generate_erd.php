<?php
declare(strict_types=1);
/**
 * Generates docs/ERD.md (Mermaid) FROM THE LIVE DATABASE, so the diagram always matches the implemented schema.
 *   php tools/generate_erd.php > docs/ERD.md
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/bootstrap.php';
$db = db();
$tables = $db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type='BASE TABLE' AND table_name NOT IN ('seat_saver_state') ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
$cols = $db->query("SELECT table_name t, column_name c, column_type ty, is_nullable n, column_key k, extra FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position")->fetchAll();
$fks = $db->query("SELECT k.table_name t, k.column_name c, k.referenced_table_name rt, k.referenced_column_name rc, k.constraint_name n, r.delete_rule dr FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_name = k.constraint_name AND r.constraint_schema = k.table_schema WHERE k.table_schema = DATABASE() AND k.referenced_table_name IS NOT NULL ORDER BY k.table_name, k.constraint_name")->fetchAll();
$fkCols = [];
foreach ($fks as $f) { $fkCols[$f['t'] . '.' . $f['c']] = true; }
$uniq = [];
// only SINGLE-column unique indexes make a column unique on its own (composite keys do not)
foreach ($db->query("SELECT table_name t, MIN(column_name) c FROM information_schema.statistics WHERE table_schema = DATABASE() AND non_unique = 0 GROUP BY table_name, index_name HAVING COUNT(*) = 1")->fetchAll() as $u) { $uniq[$u['t'] . '.' . $u['c']] = true; }
$byTable = [];
foreach ($cols as $c) { $byTable[$c['t']][] = $c; }

echo "# Entity Relationship Diagram\n\nGenerated from the live schema by `php tools/generate_erd.php` (database `" . $db->query('SELECT DATABASE()')->fetchColumn() . "`). Do not edit by hand; regenerate after any schema change.\n\n```mermaid\nerDiagram\n";
foreach ($fks as $f) {
    $nullable = false;
    foreach ($byTable[$f['t']] as $c) { if ($c['c'] === $f['c']) { $nullable = $c['n'] === 'YES'; } }
    $parent = $nullable ? '|o' : '||';
    $child = isset($uniq[$f['t'] . '.' . $f['c']]) ? 'o|' : 'o{';
    echo "    {$f['rt']} {$parent}--{$child} {$f['t']} : \"{$f['c']}\"\n";
}
foreach ($tables as $t) {
    echo "    {$t} {\n";
    foreach ($byTable[$t] as $c) {
        $keys = array_filter([$c['k'] === 'PRI' ? 'PK' : null, isset($fkCols[$t . '.' . $c['c']]) ? 'FK' : null, (isset($uniq[$t . '.' . $c['c']]) && $c['k'] !== 'PRI') ? 'UK' : null]);
        $type = preg_replace('/[^A-Za-z0-9_]/', '', explode('(', explode(' ', (string) $c['ty'])[0])[0]);
        echo "        {$type} {$c['c']}" . ($keys ? ' ' . implode(',', $keys) : '') . (str_contains((string) $c['extra'], 'GENERATED') ? ' "generated"' : '') . "\n";
    }
    echo "    }\n";
}
echo "```\n\n## Relationships and cardinalities\n\n| Parent (1) | Child (many) | Foreign key | On delete | Meaning |\n|---|---|---|---|---|\n";
$meaning = ['events.created_by' => 'A staff member creates many concerts', 'tickets.event_id' => 'A concert has many tickets (one per sold/reserved seat)', 'tickets.seat_id' => 'A physical seat can be ticketed in many concerts (one active ticket per concert)',
    'tickets.sold_by' => 'A staff member sells many tickets', 'seats.category_id' => 'A category contains many seats', 'attendance.ticket_id' => 'A ticket has at most one attendance record (UNIQUE)',
    'attendance.checked_in_by' => 'A staff member scans many tickets', 'activity_logs.user_id' => 'A staff member performs many logged actions', 'activity_logs.event_id' => 'A concert has many logged actions'];
foreach ($fks as $f) { echo "| {$f['rt']} | {$f['t']} | {$f['t']}.{$f['c']} → {$f['rt']}.{$f['rc']} | {$f['dr']} | " . ($meaning[$f['t'] . '.' . $f['c']] ?? '') . " |\n"; }
echo "\n`login_attempts` is intentionally unrelated to other tables (throttling data keyed by username/IP, kept even for unknown usernames).\n\n## Key constraints that protect the business rules\n\n- `tickets.uq_event_active_seat (event_id, active_seat_id)`: the same seat cannot be sold twice for the same concert. `active_seat_id` is a generated column that is `seat_id` while the ticket is reserved/sold/checked-in and `NULL` once released, so a released seat can be sold again while history is kept.\n- `tickets.uq_ticket_number`: ticket numbers are unique.\n- `attendance.uq_attendance_ticket`: a ticket can be checked in only once.\n- `seats.uq_seat_identifier` and `uq_seat_position`: 15,000 unique seats.\n- `tickets.price_at_sale` freezes the price when sold, so later price changes never alter historical revenue.\n";
