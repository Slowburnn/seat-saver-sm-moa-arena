<?php
// Builds a v1-style JSON state (same structure/ids as the original api.php) with a few sold / checked-in seats.
$cat = ['vip1' => [1000, 4100], 'vip2' => [1000, 3590], 'vip3' => [1000, 3590], 'lower_a' => [2500, 2690], 'lower_b' => [2500, 1990], 'upper_box' => [3000, 1350], 'general' => [4000, 600]];
$seats = [];
foreach ($cat as $k => [$cap, $price]) { for ($n = 1; $n <= $cap; $n++) { $seats[] = ['id' => strtoupper($k) . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'section' => $k, 'row' => strtoupper($k), 'number' => $n, 'category' => $k, 'categoryLabel' => $k, 'price' => $price, 'color' => '#000', 'status' => 'available', 'reservedAt' => null]; } }
$set = static function (string $id, string $status) use (&$seats) { foreach ($seats as &$s) { if ($s['id'] === $id) { $s['status'] = $status; return; } } };
foreach (['VIP1-0001', 'VIP1-0002', 'LOWER_A-0100', 'GENERAL-4000'] as $id) { $set($id, 'reserved'); }
$set('VIP1-0003', 'checked_in'); $set('UPPER_BOX-0051', 'checked_in');
$state = ['event' => ['title' => 'December Avenue: Live at SM MOA Arena', 'venue' => 'SM MOA Arena', 'date' => '2026-12-12', 'startTime' => '20:00', 'status' => 'live', 'scheduledStartMinute' => 0, 'startedAt' => 0, 'endedAt' => null],
  'seats' => $seats, 'events' => [['id' => 'a', 'name' => 'ticket:sold', 'tone' => 'reserve', 'detail' => 'VIP 1 ticket sold for seat VIP1-0001.', 'time' => 'T+00m'], ['id' => 'b', 'name' => 'concert:started', 'tone' => 'show', 'detail' => 'Show started.', 'time' => 'T+00m']], 'virtualMinutes' => 0];
echo json_encode($state);
