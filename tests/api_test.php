<?php
declare(strict_types=1);
require __DIR__ . '/TestKit.php';
$base = getenv('TEST_BASE') ?: 'http://127.0.0.1:8099';
$adminPass = getenv('TEST_ADMIN_PASSWORD') ?: 'AdminPass-12345';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=' . (getenv('SEAT_SAVER_DB_NAME') ?: 'seat_saver_test') . ';charset=utf8mb4', getenv('SEAT_SAVER_DB_USER') ?: 'root', getenv('SEAT_SAVER_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$q = static fn (string $sql, array $a = []) => (function () use ($pdo, $sql, $a) { $s = $pdo->prepare($sql); $s->execute($a); return $s; })();

/* ===================================================================== AUTH */
T::section('Authentication');
$anon = new Client($base);
T::status($anon->get('/api/events/list.php'), 401, 'unauthenticated API call -> 401');
$r = $anon->get('/api/events/list.php');
T::ok(($r['json']['success'] ?? null) === false && isset($r['json']['message']), 'error response uses {success:false,message}');
$admin = new Client($base);
$r = $admin->login('admin', 'wrong-password-123');
T::status($r, 401, 'invalid password -> 401');
T::ok($r['json']['message'] === 'Invalid username or password.', 'generic auth message');
$r2 = $admin->login('nobody-here', 'wrong-password-123');
T::ok($r2['json']['message'] === $r['json']['message'], 'unknown user gets the SAME message (no user enumeration)');
$c = new Client($base);
$c->login('x', 'y');
$noCsrf = $c->post('/api/auth/login.php', ['username' => 'admin', 'password' => $adminPass], ['X-CSRF-Token: none']);
T::status($noCsrf, 403, 'login without CSRF token -> 403');
$r = $admin->login('admin', $adminPass);
T::status($r, 200, 'valid login -> 200');
T::ok(($r['json']['event'] ?? '') === 'auth:login' && ($r['json']['data']['user']['role'] ?? '') === 'administrator', 'login response carries event auth:login + role');
T::ok(!isset($r['json']['data']['user']['password_hash']), 'password hash never returned');
T::ok(str_contains($r['head'], 'HttpOnly') && stripos($r['head'], 'SameSite=Lax') !== false, 'session cookie is HttpOnly + SameSite');
$pre = new Client($base); $pre->req('GET', '/login.php'); $preCookie = $pre->cookie;
$pre->login('admin', $adminPass);
T::ok($pre->cookie !== '' && $pre->cookie !== $preCookie, 'session id regenerated after login (fixation defence)');
T::status($admin->get('/api/auth/session.php'), 200, 'session probe works when signed in');

T::section('Login rate limiting');
$victim = new Client($base);
for ($i = 1; $i <= 5; $i++) { $victim->login('ratelimit.user', 'bad-password-' . $i); }
$r = $victim->login('ratelimit.user', 'bad-password-6');
T::status($r, 429, '6th failed attempt -> 429');
T::ok(str_contains($r['head'], 'Retry-After'), '429 sends Retry-After header');
$pdo->exec("DELETE FROM login_attempts");

/* ===================================================================== STAFF + RBAC */
T::section('Staff management and RBAC');
$mk = static fn (array $b) => $admin->post('/api/staff/create.php', $b);
T::status($mk(['username' => 'manager1', 'full_name' => 'Maya Manager', 'role' => 'event_manager', 'password' => 'ManagerPass-1234']), 201, 'admin creates event manager -> 201');
T::status($mk(['username' => 'staff1', 'full_name' => 'Tomas Ticket', 'role' => 'ticket_staff', 'password' => 'StaffPass-123456']), 201, 'admin creates ticket staff -> 201');
T::status($mk(['username' => 'staff1', 'full_name' => 'Dup', 'role' => 'ticket_staff', 'password' => 'StaffPass-123456']), 409, 'duplicate username -> 409');
$r = $mk(['username' => 'weak', 'full_name' => 'Weak Pw', 'role' => 'ticket_staff', 'password' => 'short']);
T::ok($r['status'] === 422 && isset($r['json']['errors']['password']), 'short password -> 422 with field error');
T::status($mk(['username' => 'bad role', 'full_name' => 'X Y', 'role' => 'ticket_staff', 'password' => 'StaffPass-123456']), 422, 'invalid username characters -> 422');
T::status($mk(['username' => 'rolex', 'full_name' => 'Role X', 'role' => 'superuser', 'password' => 'StaffPass-123456']), 422, 'unknown role -> 422');
$hash = $q("SELECT password_hash FROM staff_users WHERE username='staff1'")->fetchColumn();
T::ok(str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon'), 'password stored as a hash');

$mgr = new Client($base); T::status($mgr->login('manager1', 'ManagerPass-1234'), 200, 'manager can sign in');
$stf = new Client($base); T::status($stf->login('staff1', 'StaffPass-123456'), 200, 'ticket staff can sign in');
T::status($mgr->get('/api/staff/list.php'), 403, 'manager cannot list staff -> 403');
T::status($stf->get('/api/staff/list.php'), 403, 'ticket staff cannot list staff -> 403');
T::status($stf->post('/api/staff/create.php', ['username' => 'evil', 'full_name' => 'Evil', 'role' => 'administrator', 'password' => 'EvilPass-123456']), 403, 'ticket staff cannot create an admin -> 403');
T::status($stf->post('/api/events/create.php', ['event_name' => 'Nope', 'event_date' => '2027-01-01', 'start_time' => '20:00']), 403, 'ticket staff cannot create events -> 403');
T::status($stf->get('/api/reports/sales.php'), 403, 'ticket staff cannot view reports -> 403');
T::status($mgr->get('/api/reports/sales.php'), 200, 'manager can view reports');
T::status($mgr->post('/api/categories/update.php', ['id' => 1, 'price' => 1]), 403, 'manager cannot change category prices -> 403');
$adm = $admin->get('/api/staff/list.php');
T::ok(($adm['json']['success'] ?? false) && count($adm['json']['data']['items']) >= 3, 'admin lists staff');
$ids = array_column($adm['json']['data']['items'], 'id', 'username');
T::status($admin->post('/api/staff/toggle_status.php', ['id' => $ids['admin'], 'status' => 'inactive']), 409, 'admin cannot deactivate self -> 409');
T::status($admin->post('/api/staff/update.php', ['id' => $ids['admin'], 'full_name' => 'Admin', 'role' => 'ticket_staff']), 409, 'admin cannot demote self / last admin -> 409');
T::status($admin->post('/api/staff/update.php', ['id' => $ids['manager1'], 'full_name' => 'Maya M.', 'role' => 'event_manager']), 200, 'admin edits staff');
T::status($admin->post('/api/staff/reset_password.php', ['id' => $ids['staff1'], 'password' => 'NewStaffPass-9876']), 200, 'admin resets password');
$s2 = new Client($base);
T::status($s2->login('staff1', 'StaffPass-123456'), 401, 'old password no longer works');
T::status($stf->login('staff1', 'NewStaffPass-9876'), 200, 'new password works');
T::section('Inactive accounts');
T::status($admin->post('/api/staff/toggle_status.php', ['id' => $ids['staff1'], 'status' => 'inactive']), 200, 'admin deactivates staff1');
T::status($stf->get('/api/events/list.php'), 401, 'deactivated user with live session is cut off immediately -> 401');
$r = (new Client($base))->login('staff1', 'NewStaffPass-9876');
T::ok($r['status'] === 401 && $r['json']['message'] === 'Invalid username or password.', 'inactive account cannot sign in (generic message)');
T::status($admin->post('/api/staff/toggle_status.php', ['id' => $ids['staff1'], 'status' => 'active']), 200, 'admin reactivates staff1');
T::status($stf->login('staff1', 'NewStaffPass-9876'), 200, 'reactivated account signs in again');

/* ===================================================================== EVENTS */
T::section('Concert lifecycle');
$r = $mgr->post('/api/events/create.php', ['event_name' => 'Test Concert A', 'event_date' => '2027-03-01', 'start_time' => '19:30']);
T::ok($r['status'] === 201 && ($r['json']['event'] ?? '') === 'event:created', 'manager creates concert -> 201 + event:created');
$evA = $r['json']['data']['event']['id'];
T::status($mgr->post('/api/events/create.php', ['event_name' => 'X', 'event_date' => '2027-02-30', 'start_time' => '19:30']), 422, 'invalid date/name -> 422');
T::status($mgr->post('/api/events/update.php', ['id' => $evA, 'event_name' => 'Test Concert A (edited)', 'event_date' => '2027-03-02', 'start_time' => '20:00']), 200, 'update scheduled concert');
T::status($stf->post('/api/tickets/checkin.php', ['event_id' => $evA, 'ticket_number' => 'TKT-NOPE']), 409, 'check-in before concert is live -> 409');
T::status($mgr->post('/api/events/end.php', ['id' => $evA]), 409, 'cannot end a scheduled concert -> 409');

/* ===================================================================== TICKETS */
T::section('Ticket sale / reserve / release / cancel / check-in');
$seatList = $stf->get('/api/tickets/seats.php', ['event_id' => $evA, 'category' => 'vip1', 'per_page' => 5]);
T::ok($seatList['json']['data']['total'] === 1000 && count($seatList['json']['data']['items']) === 5, 'seat listing is paginated (1000 VIP1 seats, 5 returned)');
$seats = array_column($seatList['json']['data']['items'], 'id');
[$s1, $s2id, $s3, $s4, $s5] = $seats;
$sell = $stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s1, 'buyer_name' => 'Juan Dela Cruz']);
T::ok($sell['status'] === 201 && $sell['json']['event'] === 'ticket:sold', 'sale -> 201 + event ticket:sold');
$tk = $sell['json']['data']['ticket'];
T::ok($tk['status'] === 'sold' && $tk['price_at_sale'] == 4100 && str_starts_with($tk['ticket_number'], 'TKT-'), 'ticket sold at ₱4,100 with ticket number');
T::ok($sell['json']['data']['stats']['kpis']['sold'] === 1 && $sell['json']['data']['stats']['kpis']['revenue'] == 4100, 'response stats: 1 sold, revenue 4100 (from SQL)');
T::ok(($sell['json']['data']['activity']['action'] ?? '') === 'ticket:sold', 'activity record returned with the sale');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s1]), 409, 'selling the same seat again -> 409');
T::ok(($q("SELECT COUNT(*) FROM tickets WHERE event_id=? AND seat_id=?", [$evA, $s1])->fetchColumn()) == 1, 'database holds exactly one ticket for that seat');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => 99999999]), 404, 'unknown seat -> 404');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => $evA]), 422, 'missing seat_id -> 422');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => 999999, 'seat_id' => $s2id]), 404, 'unknown event -> 404');

$res = $stf->post('/api/tickets/reserve.php', ['event_id' => $evA, 'seat_id' => $s2id]);
T::ok($res['status'] === 201 && $res['json']['event'] === 'ticket:reserved' && $res['json']['data']['stats']['kpis']['reserved'] === 1 && $res['json']['data']['stats']['kpis']['revenue'] == 4100, 'reserve -> reserved, NOT counted as revenue');
$resT = $res['json']['data']['ticket'];
T::status($stf->post('/api/tickets/checkin.php', ['event_id' => $evA, 'ticket_id' => $resT['id']]), 409, 'cannot check in an unpaid (reserved) ticket');
$rel = $stf->post('/api/tickets/release.php', ['event_id' => $evA, 'ticket_id' => $resT['id']]);
T::ok($rel['status'] === 200 && $rel['json']['event'] === 'ticket:released', 'release a reservation -> seat returns to inventory');
T::status($stf->post('/api/tickets/release.php', ['event_id' => $evA, 'ticket_id' => $resT['id']]), 409, 'releasing twice -> 409');
T::status($stf->post('/api/tickets/release.php', ['event_id' => $evA, 'ticket_id' => $tk['id']]), 409, 'a SOLD ticket cannot be released by Release -> 409');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s2id]), 201, 'released seat can be sold again');
$res = $stf->post('/api/tickets/reserve.php', ['event_id' => $evA, 'seat_id' => $s3]);
$sellRes = $stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s3]);
T::ok($sellRes['status'] === 201 && $sellRes['json']['data']['ticket']['id'] === $res['json']['data']['ticket']['id'], 'selling a reserved seat converts the same ticket row');
T::ok($sellRes['json']['data']['stats']['kpis']['sold'] === 3 && $sellRes['json']['data']['stats']['kpis']['revenue'] == 12300, 'revenue 4100*3 = 12300 (no double counting)');
T::status($stf->post('/api/tickets/cancel.php', ['event_id' => $evA, 'ticket_id' => $tk['id']]), 403, 'ticket staff cannot cancel/refund -> 403');
$can = $mgr->post('/api/tickets/cancel.php', ['event_id' => $evA, 'ticket_id' => $sellRes['json']['data']['ticket']['id']]);
T::ok($can['status'] === 200 && $can['json']['event'] === 'ticket:cancelled' && $can['json']['data']['stats']['kpis']['revenue'] == 8200, 'manager cancels sold ticket -> revenue drops to 8200');
T::status($mgr->post('/api/tickets/cancel.php', ['event_id' => $evA, 'ticket_id' => $sellRes['json']['data']['ticket']['id']]), 409, 'cancelling twice -> 409');

T::section('Price history is frozen');
T::status($admin->post('/api/categories/update.php', ['id' => 1, 'price' => 5000]), 200, 'admin changes VIP 1 price to 5000');
$stats = $admin->get('/api/dashboard/statistics.php', ['event_id' => $evA])['json']['data'];
T::ok($stats['kpis']['revenue'] == 8200, 'existing revenue unchanged after price change');
$nt = $stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s4]);
T::ok($nt['json']['data']['ticket']['price_at_sale'] == 5000, 'new sale uses new price (5000)');
$admin->post('/api/categories/update.php', ['id' => 1, 'price' => 4100]);
$stats = $admin->get('/api/dashboard/statistics.php', ['event_id' => $evA])['json']['data'];
T::ok($stats['kpis']['revenue'] == 13200, 'revenue = 4100 + 4100 + 5000 = 13200 after price restored (history preserved)');

T::section('Go live, validate, check in');
T::status($stf->post('/api/events/start.php', ['id' => $evA]), 403, 'ticket staff cannot start concert -> 403');
$st = $mgr->post('/api/events/start.php', ['id' => $evA]);
T::ok($st['status'] === 200 && $st['json']['event'] === 'event:started', 'manager starts concert -> event:started');
T::status($mgr->post('/api/events/start.php', ['id' => $evA]), 409, 'starting twice -> 409');
T::status($mgr->post('/api/events/update.php', ['id' => $evA, 'event_name' => 'Hacked', 'event_date' => '2027-03-02', 'start_time' => '20:00']), 409, 'cannot edit a live concert -> 409');
T::status($mgr->post('/api/events/delete.php', ['id' => $evA]), 409, 'cannot delete a concert with sales -> 409');
$v = $stf->get('/api/tickets/validate.php', ['event_id' => $evA, 'ticket_number' => $tk['ticket_number']]);
T::ok($v['status'] === 200 && $v['json']['data']['valid'] === true, 'validate: sold ticket is valid for entry');
$ci = $stf->post('/api/tickets/checkin.php', ['event_id' => $evA, 'ticket_number' => $tk['ticket_number']]);
T::ok($ci['status'] === 200 && $ci['json']['event'] === 'ticket:checked_in' && $ci['json']['data']['stats']['kpis']['checked_in'] === 1, 'check-in by ticket number -> ticket:checked_in');
T::status($stf->post('/api/tickets/checkin.php', ['event_id' => $evA, 'ticket_number' => $tk['ticket_number']]), 409, 'duplicate check-in -> 409');
T::ok($q('SELECT COUNT(*) FROM attendance WHERE ticket_id=?', [$tk['id']])->fetchColumn() == 1, 'exactly one attendance row');
$v = $stf->get('/api/tickets/validate.php', ['event_id' => $evA, 'ticket_number' => $tk['ticket_number']]);
T::ok($v['json']['data']['valid'] === false, 'validate: already-used ticket is invalid');
T::status($stf->get('/api/tickets/validate.php', ['event_id' => $evA, 'ticket_number' => 'TKT-0000-NOTREAL']), 404, 'validate unknown ticket -> 404');
T::status($mgr->post('/api/tickets/cancel.php', ['event_id' => $evA, 'ticket_id' => $tk['id']]), 409, 'checked-in ticket cannot be cancelled');
$keep = $stf->post('/api/tickets/reserve.php', ['event_id' => $evA, 'seat_id' => $s5]);
T::status($keep, 201, 'reservation allowed while live');
T::section('Ending, archiving, history');
$en = $mgr->post('/api/events/end.php', ['id' => $evA]);
T::ok($en['status'] === 200 && $en['json']['event'] === 'event:ended', 'manager ends concert -> event:ended');
T::ok($q("SELECT status FROM tickets WHERE id=?", [$keep['json']['data']['ticket']['id']])->fetchColumn() === 'released', 'unpaid reservation auto-released at end');
T::status($stf->post('/api/tickets/sell.php', ['event_id' => $evA, 'seat_id' => $s5]), 409, 'no sales after the concert ended -> 409');
T::status($mgr->post('/api/events/start.php', ['id' => $evA]), 409, 'ended concert cannot be started again -> 409');
T::status($mgr->post('/api/events/archive.php', ['id' => $evA]), 200, 'ended concert archived');
T::ok($q('SELECT COUNT(*) FROM tickets WHERE event_id=?', [$evA])->fetchColumn() >= 4, 'archived concert keeps its tickets');
$list = $mgr->get('/api/events/list.php')['json']['data']['items'];
T::ok(!in_array($evA, array_column($list, 'id'), true), 'archived concert hidden from default list');
$list = $mgr->get('/api/events/list.php', ['archived' => 'all'])['json']['data']['items'];
T::ok(in_array($evA, array_column($list, 'id'), true), 'archived concert visible with archived=all');
$e2 = $mgr->post('/api/events/create.php', ['event_name' => 'Unused Concert', 'event_date' => '2027-05-05', 'start_time' => '18:00'])['json']['data']['event']['id'];
T::status($mgr->post('/api/events/delete.php', ['id' => $e2]), 200, 'unused scheduled concert can be deleted');
T::status($mgr->get('/api/dashboard/statistics.php', ['event_id' => $e2]), 404, 'deleted concert is gone -> 404');
try { $pdo->exec("DELETE FROM events WHERE id=$evA"); T::ok(false, 'FK blocks deleting a concert with tickets'); } catch (PDOException $e) { T::ok(true, 'FK blocks deleting a concert with tickets'); }

/* ===================================================================== REPORTS + DB */
T::section('Reports');
$rep = $mgr->get('/api/reports/sales.php', ['event_id' => $evA])['json']['data'];
T::ok($rep['totals']['tickets'] === 3 && $rep['totals']['revenue'] == 13200, 'sales report: 3 tickets, ₱13,200 (excludes cancelled/released)');
T::ok(array_sum(array_column($rep['by_category'], 'revenue')) == 13200, 'category breakdown sums to total');
$empty = $mgr->get('/api/reports/sales.php', ['event_id' => $evA, 'from' => '2000-01-01', 'to' => '2000-01-02'])['json']['data'];
T::ok($empty['totals']['tickets'] === 0 && $empty['items'] === [], 'empty date range -> zero totals, empty list');
$att = $mgr->get('/api/reports/attendance.php', ['event_id' => $evA])['json']['data'];
T::ok($att['totals']['sold'] === 3 && $att['totals']['checked_in'] === 1 && $att['totals']['no_show'] === 2, 'attendance report: 3 sold / 1 in / 2 no-show');
T::status($mgr->get('/api/reports/concerts.php'), 200, 'concert summary report');
T::status($mgr->get('/api/reports/staff.php', ['event_id' => $evA]), 200, 'staff activity report');
T::status($mgr->get('/api/reports/sales.php', ['from' => 'not-a-date']), 422, 'bad date filter -> 422');

T::section('Database integrity');
try { $pdo->exec("INSERT INTO tickets (event_id, seat_id, ticket_number, status, price_at_sale) VALUES ($evA, $s1, 'TKT-DUP-1', 'sold', 1)"); T::ok(false, 'DB unique(event_id, active seat) rejects duplicate'); }
catch (PDOException $e) { T::ok(($e->errorInfo[1] ?? 0) === 1062, 'DB unique(event_id, active seat) rejects duplicate even if PHP is bypassed'); }
try { $pdo->exec("INSERT INTO tickets (event_id, seat_id, ticket_number, status, price_at_sale) VALUES ($evA, 1, 'TKT-X', 'sold', 1), ($evA, 2, 'TKT-X', 'sold', 1)"); T::ok(false, 'DB unique ticket_number'); }
catch (PDOException $e) { T::ok(($e->errorInfo[1] ?? 0) === 1062, 'DB unique(ticket_number) rejects duplicate ticket numbers'); }
try { $pdo->exec("INSERT INTO tickets (event_id, seat_id, ticket_number, status, price_at_sale) VALUES (999999, 1, 'TKT-FK', 'sold', 1)"); T::ok(false, 'FK event'); }
catch (PDOException $e) { T::ok(($e->errorInfo[1] ?? 0) === 1452, 'FK rejects ticket for a non-existent concert'); }
T::ok($q("SELECT COUNT(*) FROM seats")->fetchColumn() == 15000, 'arena has exactly 15,000 seats');
T::ok($q("SELECT COUNT(*) FROM activity_logs WHERE action='ticket:sold'")->fetchColumn() >= 4, 'activity persisted to activity_logs');
T::ok($q("SELECT COUNT(*) FROM activity_logs WHERE action='auth:failed'")->fetchColumn() >= 1, 'failed logins are logged');

T::section('Logout and session expiry');
$old = $stf->cookie;
$noTok = clone $stf; $noTok->csrf = 'bogus';
T::status($noTok->post('/api/auth/logout.php'), 403, 'logout with bad CSRF -> 403 (session untouched)');
T::status($stf->req('GET', '/api/auth/logout.php'), 405, 'GET logout is rejected -> 405');
T::status($stf->get('/api/auth/session.php'), 200, 'still signed in after rejected logout');
$lo = $stf->post('/api/auth/logout.php');
T::ok($lo['status'] === 200 && $lo['json']['event'] === 'auth:logout', 'logout POST -> auth:logout');
$again = new Client($base); $again->cookie = $old; $again->csrf = $stf->csrf;
T::status($again->get('/api/events/list.php'), 401, 'old session cookie is dead after logout');
// idle expiry: age the session file
$sid = explode('=', $mgr->cookie)[1]; $sessDir = getenv('TEST_SESSION_DIR') ?: sys_get_temp_dir();
T::status($mgr->get('/api/auth/session.php'), 200, 'manager session active');
$probe = new Client($base); $probe->login('manager1', 'ManagerPass-1234');
$ref = $probe->get('/api/auth/session.php');
T::ok(($ref['json']['data']['permissions'] ?? []) !== [] && !in_array('staff.manage', $ref['json']['data']['permissions'], true), 'permissions list for manager excludes staff.manage');
T::done();
