<?php
declare(strict_types=1);

/** Reports are computed from ticket rows and their frozen price_at_sale. Released tickets never count as revenue. */
final class ReportService
{
    private static function filters(array $f, string $alias = 't'): array
    {
        $where = [];
        $a = [];
        if (!empty($f['event_id'])) { $where[] = "{$alias}.event_id = :ev"; $a[':ev'] = (int) $f['event_id']; }
        if (!empty($f['category'])) { $where[] = 'c.category_key = :cat'; $a[':cat'] = (string) $f['category']; }
        if (!empty($f['from'])) { $where[] = "{$alias}.sold_at >= :from"; $a[':from'] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $where[] = "{$alias}.sold_at <= :to"; $a[':to'] = $f['to'] . ' 23:59:59'; }
        return [$where, $a];
    }

    /** Ticket sales + revenue (by category and by day) + paginated detail rows. */
    public static function sales(PDO $db, array $f): array
    {
        [$where, $a] = self::filters($f);
        $where[] = "t.status IN ('sold','checked_in')";
        $w = implode(' AND ', $where);
        $base = "FROM tickets t JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id WHERE {$w}";

        $tot = $db->prepare("SELECT COUNT(*) AS tickets, COALESCE(SUM(t.price_at_sale),0) AS revenue {$base}");
        $tot->execute($a);
        $totals = $tot->fetch();

        $bc = $db->prepare("SELECT c.category_key AS `key`, c.short_name AS category, COUNT(*) AS tickets, SUM(t.price_at_sale) AS revenue {$base} GROUP BY c.id ORDER BY c.sort_order");
        $bc->execute($a);
        $byCategory = array_map(static fn ($r) => ['key' => $r['key'], 'category' => $r['category'], 'tickets' => (int) $r['tickets'], 'revenue' => money($r['revenue'])], $bc->fetchAll());

        $bd = $db->prepare("SELECT DATE(t.sold_at) AS day, COUNT(*) AS tickets, SUM(t.price_at_sale) AS revenue {$base} GROUP BY DATE(t.sold_at) ORDER BY day");
        $bd->execute($a);
        $byDay = array_map(static fn ($r) => ['day' => $r['day'], 'tickets' => (int) $r['tickets'], 'revenue' => money($r['revenue'])], $bd->fetchAll());

        [$page, $per, $off] = pagination($f, 25, 200);
        $rows = $db->prepare("SELECT t.ticket_number, t.status, t.price_at_sale, t.sold_at, s.seat_identifier, c.short_name AS category, e.event_name, su.username AS sold_by
            FROM tickets t JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id JOIN events e ON e.id = t.event_id LEFT JOIN staff_users su ON su.id = t.sold_by
            WHERE {$w} ORDER BY t.sold_at DESC, t.id DESC LIMIT {$per} OFFSET {$off}");
        $rows->execute($a);
        $items = array_map(static fn ($r) => $r + [], $rows->fetchAll());
        foreach ($items as &$i) { $i['price_at_sale'] = money($i['price_at_sale']); }
        return ['totals' => ['tickets' => (int) $totals['tickets'], 'revenue' => money($totals['revenue'])], 'by_category' => $byCategory, 'by_day' => $byDay,
                'items' => $items, 'page' => $page, 'per_page' => $per, 'total' => (int) $totals['tickets'], 'pages' => max(1, (int) ceil($totals['tickets'] / $per))];
    }

    public static function attendance(PDO $db, array $f): array
    {
        $where = ["t.status IN ('sold','checked_in')"];
        $a = [];
        if (!empty($f['event_id'])) { $where[] = 't.event_id = :ev'; $a[':ev'] = (int) $f['event_id']; }
        if (!empty($f['category'])) { $where[] = 'c.category_key = :cat'; $a[':cat'] = (string) $f['category']; }
        if (!empty($f['from'])) { $where[] = 't.sold_at >= :from'; $a[':from'] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $where[] = 't.sold_at <= :to'; $a[':to'] = $f['to'] . ' 23:59:59'; }
        $w = implode(' AND ', $where);
        $st = $db->prepare("SELECT c.short_name AS category, c.color, COUNT(*) AS sold, SUM(t.status = 'checked_in') AS checked_in
            FROM tickets t JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id WHERE {$w} GROUP BY c.id ORDER BY c.sort_order");
        $st->execute($a);
        $rows = [];
        $sold = $in = 0;
        foreach ($st->fetchAll() as $r) {
            $s = (int) $r['sold']; $c = (int) $r['checked_in'];
            $rows[] = ['category' => $r['category'], 'color' => $r['color'], 'sold' => $s, 'checked_in' => $c, 'no_show' => $s - $c, 'attendance_rate' => $s ? round($c / $s * 100, 1) : 0.0];
            $sold += $s; $in += $c;
        }
        $hr = $db->prepare("SELECT DATE_FORMAT(at.checked_in_at, '%Y-%m-%d %H:00') AS hour, COUNT(*) AS scans
            FROM attendance at JOIN tickets t ON t.id = at.ticket_id JOIN seats s ON s.id = t.seat_id JOIN ticket_categories c ON c.id = s.category_id
            WHERE {$w} AND t.status = 'checked_in' GROUP BY hour ORDER BY hour");
        $hr->execute($a);
        return ['totals' => ['sold' => $sold, 'checked_in' => $in, 'no_show' => $sold - $in, 'attendance_rate' => $sold ? round($in / $sold * 100, 1) : 0.0],
                'by_category' => $rows, 'by_hour' => array_map(static fn ($r) => ['hour' => $r['hour'], 'scans' => (int) $r['scans']], $hr->fetchAll())];
    }

    /** One row per concert: capacity, sold, revenue, attendance. */
    public static function concerts(PDO $db, array $f): array
    {
        $where = ['1=1'];
        $a = [];
        if (!empty($f['event_id'])) { $where[] = 'e.id = :ev'; $a[':ev'] = (int) $f['event_id']; }
        if (!empty($f['from'])) { $where[] = 'e.event_date >= :from'; $a[':from'] = $f['from']; }
        if (!empty($f['to'])) { $where[] = 'e.event_date <= :to'; $a[':to'] = $f['to']; }
        $capacity = (int) $db->query('SELECT SUM(capacity) FROM ticket_categories')->fetchColumn();
        $st = $db->prepare("SELECT e.id, e.event_name, e.event_date, e.start_time, e.status, e.is_archived,
              COALESCE(SUM(t.status IN ('sold','checked_in')),0) AS sold, COALESCE(SUM(t.status='checked_in'),0) AS checked_in,
              COALESCE(SUM(CASE WHEN t.status IN ('sold','checked_in') THEN t.price_at_sale END),0) AS revenue
            FROM events e LEFT JOIN tickets t ON t.event_id = e.id WHERE " . implode(' AND ', $where) . ' GROUP BY e.id ORDER BY e.event_date DESC, e.id DESC LIMIT 200');
        $st->execute($a);
        $items = [];
        $tot = ['sold' => 0, 'checked_in' => 0, 'revenue' => 0.0];
        foreach ($st->fetchAll() as $r) {
            $sold = (int) $r['sold']; $ci = (int) $r['checked_in']; $rev = money($r['revenue']);
            $items[] = ['id' => (int) $r['id'], 'event_name' => $r['event_name'], 'event_date' => $r['event_date'], 'start_time' => substr($r['start_time'], 0, 5), 'status' => $r['status'],
                'is_archived' => (bool) $r['is_archived'], 'capacity' => $capacity, 'sold' => $sold, 'checked_in' => $ci, 'revenue' => $rev,
                'occupancy_rate' => $capacity ? round($sold / $capacity * 100, 1) : 0.0];
            $tot['sold'] += $sold; $tot['checked_in'] += $ci; $tot['revenue'] += $rev;
        }
        $tot['revenue'] = money($tot['revenue']);
        return ['items' => $items, 'totals' => $tot];
    }

    public static function staff(PDO $db, array $f): array
    {
        $a = [];
        $join = '';
        if (!empty($f['event_id'])) { $join .= ' AND t.event_id = :ev'; $a[':ev'] = (int) $f['event_id']; }
        if (!empty($f['from'])) { $join .= ' AND t.sold_at >= :from'; $a[':from'] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $join .= ' AND t.sold_at <= :to'; $a[':to'] = $f['to'] . ' 23:59:59'; }
        $st = $db->prepare("SELECT u.id, u.username, u.full_name, u.role,
              COALESCE(SUM(t.status IN ('sold','checked_in')),0) AS tickets_sold,
              COALESCE(SUM(CASE WHEN t.status IN ('sold','checked_in') THEN t.price_at_sale END),0) AS revenue
            FROM staff_users u LEFT JOIN tickets t ON t.sold_by = u.id {$join} GROUP BY u.id ORDER BY revenue DESC, u.username");
        $st->execute($a);
        $out = [];
        $actWhere = '';
        $actArgs = [];
        if (!empty($f['event_id'])) { $actWhere .= ' AND a.event_id = :ev'; $actArgs[':ev'] = (int) $f['event_id']; }
        if (!empty($f['from'])) { $actWhere .= ' AND a.created_at >= :from'; $actArgs[':from'] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $actWhere .= ' AND a.created_at <= :to'; $actArgs[':to'] = $f['to'] . ' 23:59:59'; }
        $act = $db->prepare("SELECT a.user_id, SUM(a.action='ticket:checked_in') AS checkins, SUM(a.action IN ('ticket:released','ticket:cancelled')) AS releases, COUNT(*) AS actions
            FROM activity_logs a WHERE a.user_id IS NOT NULL {$actWhere} GROUP BY a.user_id");
        $act->execute($actArgs);
        $actMap = [];
        foreach ($act->fetchAll() as $r) { $actMap[(int) $r['user_id']] = $r; }
        foreach ($st->fetchAll() as $r) {
            $m = $actMap[(int) $r['id']] ?? ['checkins' => 0, 'releases' => 0, 'actions' => 0];
            $out[] = ['username' => $r['username'], 'full_name' => $r['full_name'], 'role' => $r['role'], 'tickets_sold' => (int) $r['tickets_sold'], 'revenue' => money($r['revenue']),
                'checkins' => (int) $m['checkins'], 'releases' => (int) $m['releases'], 'actions' => (int) $m['actions']];
        }
        return ['items' => $out];
    }
}
