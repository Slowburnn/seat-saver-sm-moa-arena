<?php
declare(strict_types=1);

/** All dashboard numbers come from SQL aggregates over the tickets table (never from client state). */
final class DashboardService
{
    public static function statistics(PDO $db, int $eventId): array
    {
        $event = EventService::find($db, $eventId);
        $cats = TicketService::categories($db);

        $st = $db->prepare("SELECT s.category_id,
                SUM(t.status = 'reserved') AS reserved,
                SUM(t.status = 'sold') AS sold_only,
                SUM(t.status = 'checked_in') AS checked_in,
                COALESCE(SUM(CASE WHEN t.status IN ('sold','checked_in') THEN t.price_at_sale END), 0) AS revenue
            FROM tickets t JOIN seats s ON s.id = t.seat_id
            WHERE t.event_id = :e AND t.status <> 'released' GROUP BY s.category_id");
        $st->execute([':e' => $eventId]);
        $byCat = [];
        foreach ($st->fetchAll() as $r) { $byCat[(int) $r['category_id']] = $r; }

        $capacity = $reserved = $sold = $checked = 0;
        $revenue = 0.0;
        $categories = [];
        foreach ($cats as $c) {
            $r = $byCat[$c['id']] ?? ['reserved' => 0, 'sold_only' => 0, 'checked_in' => 0, 'revenue' => 0];
            $res = (int) $r['reserved']; $so = (int) $r['sold_only']; $ci = (int) $r['checked_in'];
            $sd = $so + $ci;
            $rev = money($r['revenue']);
            $categories[] = [
                'key' => $c['category_key'], 'name' => $c['category_name'], 'short' => $c['short_name'], 'color' => $c['color'], 'price' => $c['price'],
                'capacity' => $c['capacity'], 'available' => $c['capacity'] - $res - $sd, 'reserved' => $res, 'sold' => $sd, 'checked_in' => $ci, 'revenue' => $rev,
            ];
            $capacity += $c['capacity']; $reserved += $res; $sold += $sd; $checked += $ci; $revenue += $rev;
        }
        $kpis = [
            'capacity' => $capacity, 'available' => $capacity - $reserved - $sold, 'reserved' => $reserved, 'sold' => $sold,
            'checked_in' => $checked, 'revenue' => money($revenue),
            'occupancy_rate' => $capacity ? round($sold / $capacity * 100, 1) : 0.0,
            'attendance_rate' => $sold ? round($checked / $sold * 100, 1) : 0.0,
        ];

        // Sales trend: last 7 calendar days that have any sale activity (by sold_at).
        $tr = $db->prepare("SELECT DATE(sold_at) AS day, COUNT(*) AS tickets, SUM(price_at_sale) AS revenue FROM tickets
            WHERE event_id = :e AND status IN ('sold','checked_in') AND sold_at >= (CURDATE() - INTERVAL 6 DAY) GROUP BY DATE(sold_at) ORDER BY day");
        $tr->execute([':e' => $eventId]);
        $trend = array_map(static fn ($r) => ['day' => $r['day'], 'tickets' => (int) $r['tickets'], 'revenue' => money($r['revenue'])], $tr->fetchAll());

        $ver = $db->prepare('SELECT COALESCE(MAX(updated_at), 0), (SELECT COALESCE(MAX(id),0) FROM activity_logs WHERE event_id = :e2) FROM tickets WHERE event_id = :e');
        $ver->execute([':e' => $eventId, ':e2' => $eventId]);
        $version = md5(json_encode([$ver->fetch(PDO::FETCH_NUM), $kpis, $event['status'], $event['updated_at'] ?? null]));

        return ['event' => $event, 'kpis' => $kpis, 'categories' => $categories, 'sales_trend' => $trend, 'version' => $version, 'generated_at' => date('c')];
    }
}
