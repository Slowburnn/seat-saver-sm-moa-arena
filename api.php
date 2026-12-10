<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
requireApiLogin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function categoryCatalog(): array
{
    return [
        'vip1' => ['label' => 'VIP', 'short' => 'VIP 1', 'price' => 4100, 'color' => '#d4af37', 'capacity' => 1000],
        'vip2' => ['label' => 'VIP', 'short' => 'VIP 2', 'price' => 3590, 'color' => '#b99a32', 'capacity' => 1000],
        'vip3' => ['label' => 'VIP', 'short' => 'VIP 3', 'price' => 3590, 'color' => '#9f842c', 'capacity' => 1000],
        'lower_a' => ['label' => 'Lower Box A', 'short' => 'Lower Box A', 'price' => 2690, 'color' => '#66733b', 'capacity' => 2500],
        'lower_b' => ['label' => 'Lower Box B', 'short' => 'Lower Box B', 'price' => 1990, 'color' => '#7d8b49', 'capacity' => 2500],
        'upper_box' => ['label' => 'Upper Box', 'short' => 'Upper Box', 'price' => 1350, 'color' => '#2daeb1', 'capacity' => 3000],
        'general' => ['label' => 'General Admission', 'short' => 'Gen Ad', 'price' => 600, 'color' => '#178f94', 'capacity' => 4000],
    ];
}
function initialSeats(): array
{
    $catalog = categoryCatalog();
    $seats = [];
    foreach ($catalog as $section => $category) {
        for ($number = 1; $number <= $category['capacity']; $number++) {
            $seats[] = [
                'id' => strtoupper($section) . '-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'section' => $section,
                'row' => strtoupper($section),
                'number' => $number,
                'category' => $section,
                'categoryLabel' => $category['short'],
                'price' => $category['price'],
                'color' => $category['color'],
                'status' => 'available',
                'reservedAt' => null,
            ];
        }
    }
    return $seats;
}
function newEvent(): array
{
    return ['title' => 'December Avenue: Live at SM MOA Arena', 'venue' => 'SM MOA Arena', 'date' => '2026-12-12', 'startTime' => '20:00', 'status' => 'scheduled', 'scheduledStartMinute' => 0, 'startedAt' => null, 'endedAt' => null];
}
function newHouse(): array { return ['event' => newEvent(), 'seats' => initialSeats(), 'events' => [], 'virtualMinutes' => 0]; }
function ensurePersistentStateTable(): void
{
    seatSaverDatabase()->exec(
        'CREATE TABLE IF NOT EXISTS seat_saver_state (
            state_id TINYINT UNSIGNED NOT NULL,
            state_json LONGTEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (state_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}
function loadPersistentHouse(): array
{
    ensurePersistentStateTable();
    $database = seatSaverDatabase();
    $statement = $database->query('SELECT state_json FROM seat_saver_state WHERE state_id = 1 LIMIT 1');
    $json = $statement->fetchColumn();
    if (is_string($json) && $json !== '') {
        $state = json_decode($json, true);
        if (is_array($state) && isset($state['event'], $state['seats'], $state['events'], $state['virtualMinutes'])) {
            return $state;
        }
    }

    $state = newHouse();
    savePersistentHouse($state);
    return $state;
}
function savePersistentHouse(array $state): void
{
    $statement = seatSaverDatabase()->prepare(
        'INSERT INTO seat_saver_state (state_id, state_json) VALUES (1, :state_json)
         ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP'
    );
    $statement->execute([':state_json' => json_encode($state, JSON_THROW_ON_ERROR)]);
}
function appendEvent(array &$state, string $name, string $tone, string $detail): void { array_unshift($state['events'], ['id' => bin2hex(random_bytes(8)), 'name' => $name, 'tone' => $tone, 'detail' => $detail, 'time' => sprintf('T+%02dm', $state['virtualMinutes'])]); $state['events'] = array_slice($state['events'], 0, 24); }
function metrics(array $state): array
{
    $result = ['available' => 0, 'reserved' => 0, 'checked_in' => 0, 'total' => count($state['seats']), 'sold' => 0, 'grossRevenue' => 0, 'utilization' => 0];
    foreach ($state['seats'] as $seat) { $result[$seat['status']]++; if ($seat['status'] !== 'available') { $result['sold']++; $result['grossRevenue'] += $seat['price']; } }
    $result['utilization'] = $result['total'] ? (int) round(($result['checked_in'] / $result['total']) * 100) : 0;
    $result['grossRevenueLabel'] = '₱' . number_format($result['grossRevenue']);
    return $result;
}
function categoryMetrics(array $state): array
{
    $result = [];
    foreach (categoryCatalog() as $key => $category) { $result[$key] = ['key' => $key, 'label' => $category['label'], 'short' => $category['short'], 'price' => $category['price'], 'color' => $category['color'], 'capacity' => $category['capacity'], 'available' => 0, 'reserved' => 0, 'checked_in' => 0, 'sold' => 0, 'revenue' => 0, 'firstAvailableSeat' => null]; }
    foreach ($state['seats'] as $seat) { $row =& $result[$seat['category']]; $row[$seat['status']]++; if ($seat['status'] === 'available' && $row['firstAvailableSeat'] === null) $row['firstAvailableSeat'] = $seat['id']; if ($seat['status'] !== 'available') { $row['sold']++; $row['revenue'] += $seat['price']; } unset($row); }
    foreach ($result as &$row) { $row['revenueLabel'] = '₱' . number_format($row['revenue']); } unset($row); return array_values($result);
}
function statePayload(array $state, array $notice = ['tone' => 'info', 'text' => 'Choose a section on the arena map to begin.']): array { return ['ok' => true, 'state' => ['event' => $state['event'], 'seats' => $state['seats'], 'events' => $state['events'], 'virtualMinutes' => $state['virtualMinutes'], 'metrics' => metrics($state), 'categoryMetrics' => categoryMetrics($state)], 'notice' => $notice]; }
function seatIndex(array $state, string $seatId): int { foreach ($state['seats'] as $index => $seat) { if ($seat['id'] === $seatId) return $index; } throw new InvalidArgumentException('The selected seat does not exist.'); }
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        echo json_encode(statePayload(loadPersistentHouse()), JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Seat Saver could not load its MariaDB state. Import database.sql and check config.local.php.'], JSON_THROW_ON_ERROR);
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false, 'error' => 'Use GET to read the event or POST to issue a command.']); exit; }
try {
    $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR); if (!is_array($input)) throw new InvalidArgumentException('The request must contain a JSON object.');
    if (!validCsrfToken(isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string) $_SERVER['HTTP_X_CSRF_TOKEN'] : null)) throw new InvalidArgumentException('Your security token is no longer valid. Refresh the page and sign in again.');
    $action = (string) ($input['action'] ?? ''); $state = loadPersistentHouse(); $notice = ['tone' => 'info', 'text' => 'No action was processed.']; $emittedEvent = null;
    switch ($action) {
        case 'update_event':
            $title = trim((string) ($input['title'] ?? $state['event']['title'])); $date = trim((string) ($input['date'] ?? $state['event']['date'])); $startTime = trim((string) ($input['startTime'] ?? $state['event']['startTime']));
            if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $startTime)) throw new InvalidArgumentException('Enter a valid event name, date, and start time.');
            if ($state['event']['status'] !== 'scheduled') throw new InvalidArgumentException('Event details can only be edited while the concert is scheduled.');
            $state['event']['title'] = $title; $state['event']['date'] = $date; $state['event']['startTime'] = $startTime; appendEvent($state, 'event:updated', 'show', "Event details updated for {$title}."); $notice = ['tone' => 'success', 'text' => 'Concert details saved. The 15,000-seat plan is ready for show day.']; break;
        case 'reserve':
            $seatId = strtoupper((string) ($input['seatId'] ?? '')); $index = seatIndex($state, $seatId); if ($state['event']['status'] === 'ended') throw new InvalidArgumentException('This concert has ended.'); if ($state['seats'][$index]['status'] !== 'available') throw new InvalidArgumentException("{$seatId} is not available for sale.");
            $state['seats'][$index]['status'] = 'reserved'; $state['seats'][$index]['reservedAt'] = $state['virtualMinutes']; appendEvent($state, 'ticket:sold', 'reserve', "{$state['seats'][$index]['categoryLabel']} ticket sold for seat {$seatId}."); $m = metrics($state); $emittedEvent = ['name' => 'ticket:sold', 'data' => ['seatId' => $seatId, 'category' => $state['seats'][$index]['categoryLabel'], 'price' => $state['seats'][$index]['price'], 'eventTitle' => $state['event']['title'], 'staffUser' => (string) (currentStaffUser() ?? 'staff'), 'soldCount' => $m['sold'], 'grossRevenue' => $m['grossRevenue']]]; $notice = ['tone' => 'success', 'text' => "{$seatId} ticket sold. Revenue and category availability updated."]; break;
        case 'check_in':
            $seatId = strtoupper((string) ($input['seatId'] ?? '')); $index = seatIndex($state, $seatId); if ($state['seats'][$index]['status'] !== 'reserved') throw new InvalidArgumentException("Only a sold ticket can be checked in. {$seatId} is currently {$state['seats'][$index]['status']}."); $state['seats'][$index]['status'] = 'checked_in'; appendEvent($state, 'ticket:checked_in', 'checkin', "The gate scanner confirmed {$seatId}."); $notice = ['tone' => 'success', 'text' => "Gate scan confirmed {$seatId}. Attendance metrics refreshed."]; break;
        case 'release':
            $seatId = strtoupper((string) ($input['seatId'] ?? '')); $index = seatIndex($state, $seatId); if ($state['seats'][$index]['status'] !== 'reserved') throw new InvalidArgumentException("Only a sold ticket can be released. {$seatId} is currently {$state['seats'][$index]['status']}."); $state['seats'][$index]['status'] = 'available'; $state['seats'][$index]['reservedAt'] = null; appendEvent($state, 'ticket:released', 'release', "{$seatId} returned to {$state['seats'][$index]['categoryLabel']} inventory."); $notice = ['tone' => 'success', 'text' => "{$seatId} returned to inventory."]; break;
        case 'start_show':
            if ($state['event']['status'] !== 'scheduled') throw new InvalidArgumentException('The concert is not in a scheduled state.'); $state['event']['status'] = 'live'; $state['event']['startedAt'] = $state['virtualMinutes']; appendEvent($state, 'concert:started', 'show', "{$state['event']['title']} started at {$state['event']['startTime']}."); $notice = ['tone' => 'success', 'text' => 'Concert is live. Gate and attendance operations are active.']; break;
        case 'end_show':
            if ($state['event']['status'] !== 'live') throw new InvalidArgumentException('Start the concert before ending it.'); $state['event']['status'] = 'ended'; $state['event']['endedAt'] = $state['virtualMinutes']; appendEvent($state, 'concert:ended', 'show', "{$state['event']['title']} has ended. Final revenue is now available."); $notice = ['tone' => 'success', 'text' => 'Concert ended. Review final revenue and attendance metrics.']; break;
        case 'reset': $state = newHouse(); $notice = ['tone' => 'info', 'text' => 'Event reset. The 15,000-seat SM MOA Arena inventory is ready for a new concert.']; break;
        default: throw new InvalidArgumentException('Unknown concert command.');
    }
    savePersistentHouse($state); $response = statePayload($state, $notice); $response['event'] = $emittedEvent; echo json_encode($response, JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $error) { http_response_code(422); echo json_encode(['ok' => false, 'error' => $error->getMessage()]); } catch (Throwable $error) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'The concert command could not be processed.']); }
