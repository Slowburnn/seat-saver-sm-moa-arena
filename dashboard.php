<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
send_security_headers();
try {
    $user = require_page_user();
    $token = csrf_token();
} catch (PDOException $e) {
    error_log('dashboard.php: ' . $e->getMessage());
    http_response_code(503);
    exit('Seat Saver cannot reach the database. Start MariaDB and check config/config.local.php.');
}
$role = $user['role'];
$can = static fn (string $p): bool => user_can($role, $p);
$boot = [
    'user' => ['id' => $user['id'], 'username' => $user['username'], 'full_name' => $user['full_name'], 'role' => $role, 'role_label' => role_labels()[$role] ?? $role],
    'permissions' => role_permissions()[$role] ?? [],
    'poll_seconds' => (int) appConfig('poll_interval_seconds'),
    'idle_timeout' => (int) appConfig('session.idle_timeout'),
];
$nav = [
    ['overview', 'Overview', true], ['seats', 'Seats & Sales', $can('ticket.view')], ['tickets', 'Tickets', $can('ticket.view')],
    ['concerts', 'Concerts', $can('event.view')], ['reports', 'Reports', $can('report.view')], ['staff', 'Staff', $can('staff.manage')],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101c2b">
  <meta name="csrf-token" content="<?= e($token) ?>">
  <title>Seat Saver — SM MOA Arena Concert Operations</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css?v=3">
</head>
<body class="app-body">
<script type="application/json" id="boot"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<div class="app">
  <aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <a class="brand" href="dashboard.php" aria-label="Seat Saver"><span class="logo" aria-hidden="true"><i></i></span><span><b>Seat</b><strong>Saver</strong></span></a>
    <p class="side-label">SM MOA Arena</p>
    <nav class="nav" id="nav">
      <?php foreach ($nav as [$key, $label, $show]): if (!$show) { continue; } ?>
        <a href="#<?= e($key) ?>" data-nav="<?= e($key) ?>"><span class="nav-ic" data-icon="<?= e($key === 'seats' ? 'seats' : ($key === 'tickets' ? 'ticket' : ($key === 'concerts' ? 'concert' : $key))) ?>"></span><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <span class="avatar" aria-hidden="true"><?= e(strtoupper(mb_substr($user['full_name'] ?: $user['username'], 0, 1))) ?></span>
      <p><b><?= e($user['full_name'] ?: $user['username']) ?></b><span><?= e(role_labels()[$role] ?? $role) ?></span></p>
    </div>
  </aside>
  <div class="scrim" id="scrim"></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" id="menu-btn" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><span data-icon="menu"></span></button>
      <div class="event-picker"><label for="event-select" class="sr-only">Concert</label><select id="event-select" aria-label="Select concert"></select><span class="status-pill" id="top-status"><i></i>—</span></div>
      <div class="top-right">
        <span class="live-dot" id="conn" role="status" title="Dashboard refreshes automatically"><i></i><span id="conn-text">Connecting…</span></span>
        <button class="btn btn-ghost btn-sm" id="logout-btn" type="button"><span data-icon="logout"></span><span class="hide-sm">Sign out</span></button>
      </div>
    </header>

    <main class="content" id="content" tabindex="-1">
      <!-- ============================ OVERVIEW ============================ -->
      <section class="view" id="view-overview" data-view="overview" aria-labelledby="h-overview">
        <div class="hero" id="hero"></div>
        <div class="kpis" id="kpis" aria-label="Key performance indicators"></div>
        <div class="grid-2">
          <article class="card"><header class="card-head"><div><p class="eyebrow dark">Arena seat availability</p><h2>Seats by category</h2></div></header><div id="availability"></div></article>
          <article class="card"><header class="card-head"><div><p class="eyebrow dark">Revenue analytics</p><h2>Revenue by category</h2></div></header><div id="revenue-panel"></div></article>
        </div>
        <div class="grid-3">
          <article class="card"><header class="card-head"><div><p class="eyebrow dark">Ticket sales overview</p><h2>Last 7 days</h2></div></header><div id="trend"></div></article>
          <article class="card"><header class="card-head"><div><p class="eyebrow dark">Attendance</p><h2>Gate check-ins</h2></div></header><div id="attendance"></div></article>
          <article class="card"><header class="card-head"><div><p class="eyebrow dark">Event bus monitor</p><h2>Live event trace</h2></div></header><div id="trace" class="trace" aria-live="polite"></div></article>
        </div>
        <article class="card"><header class="card-head"><div><p class="eyebrow dark">Recent activity</p><h2 id="h-overview">Activity log</h2></div><button class="btn btn-ghost btn-sm" id="activity-more" type="button">Load older</button></header><div id="activity" class="activity" role="log" aria-live="polite"></div></article>
      </section>

      <!-- ============================ SEATS & SALES ============================ -->
      <section class="view" id="view-seats" data-view="seats" hidden aria-labelledby="h-seats">
        <header class="page-head"><div><p class="eyebrow dark">Arena map</p><h1 id="h-seats">Seats &amp; ticket sales</h1></div><div id="seat-event-note" class="muted"></div></header>
        <div class="seat-layout">
          <div class="seat-main">
            <article class="card"><div id="arena-map" class="arena-map" role="group" aria-label="SM MOA Arena sections"></div><div id="legend" class="legend"></div></article>
            <article class="card">
              <header class="card-head wrap"><div><p class="eyebrow dark" id="seat-cat-label">Section</p><h2 id="seat-grid-title">Choose a section</h2></div>
                <div class="filters"><select id="seat-status" aria-label="Seat status filter"><option value="">All seats</option><option value="available">Available</option><option value="reserved">Reserved</option><option value="sold">Sold</option><option value="checked_in">Checked in</option></select>
                <div class="search"><span data-icon="search"></span><input id="seat-q" type="search" placeholder="Seat e.g. R03-S12" aria-label="Search seat"></div></div></header>
              <div id="seat-grid" class="seat-grid" aria-live="polite"></div>
              <footer class="pager" id="seat-pager"></footer>
            </article>
          </div>
          <aside class="card seat-detail" id="seat-detail" aria-live="polite"></aside>
        </div>
      </section>

      <!-- ============================ TICKETS ============================ -->
      <section class="view" id="view-tickets" data-view="tickets" hidden aria-labelledby="h-tickets">
        <header class="page-head"><div><p class="eyebrow dark">Ticket records</p><h1 id="h-tickets">Tickets</h1></div></header>
        <article class="card">
          <header class="card-head"><div><p class="eyebrow dark">Gate validation</p><h2>Scan or type a ticket number</h2></div></header>
          <form id="validate-form" class="inline-form" autocomplete="off"><input id="validate-q" name="ticket_number" placeholder="TKT-0001-AB12CD34" aria-label="Ticket number" maxlength="40"><button class="btn btn-primary" type="submit">Validate</button></form>
          <div id="validate-result" aria-live="polite"></div>
        </article>
        <article class="card">
          <header class="card-head wrap"><div><p class="eyebrow dark">All tickets for this concert</p><h2>Ticket register</h2></div>
            <div class="filters"><select id="tk-status" aria-label="Status filter"><option value="">All statuses</option><option value="reserved">Reserved</option><option value="sold">Sold</option><option value="checked_in">Checked in</option><option value="released">Released / cancelled</option></select>
              <select id="tk-category" aria-label="Category filter"><option value="">All categories</option></select>
              <div class="search"><span data-icon="search"></span><input id="tk-q" type="search" placeholder="Ticket, seat or buyer" aria-label="Search tickets"></div></div></header>
          <div class="table-wrap"><table class="table" id="tk-table"><thead><tr><th>Ticket</th><th>Seat</th><th>Category</th><th>Buyer</th><th class="num">Price</th><th>Status</th><th>Sold</th><th class="actions-col">Actions</th></tr></thead><tbody id="tk-body"></tbody></table></div>
          <footer class="pager" id="tk-pager"></footer>
        </article>
      </section>

      <!-- ============================ CONCERTS ============================ -->
      <section class="view" id="view-concerts" data-view="concerts" hidden aria-labelledby="h-concerts">
        <header class="page-head"><div><p class="eyebrow dark">Schedule</p><h1 id="h-concerts">Concerts</h1></div><?php if ($can('event.manage')): ?><button class="btn btn-primary" id="new-event" type="button"><span data-icon="plus"></span>New concert</button><?php endif; ?></header>
        <article class="card">
          <header class="card-head wrap"><div><h2>Concert schedule</h2></div>
            <div class="filters"><select id="ev-status" aria-label="Status filter"><option value="">All statuses</option><option value="scheduled">Scheduled</option><option value="live">Live</option><option value="ended">Ended</option></select>
              <select id="ev-archived" aria-label="Archive filter"><option value="0">Active</option><option value="1">Archived</option><option value="all">All</option></select>
              <div class="search"><span data-icon="search"></span><input id="ev-q" type="search" placeholder="Search concerts" aria-label="Search concerts"></div></div></header>
          <div class="table-wrap"><table class="table"><thead><tr><th>Concert</th><th>Date</th><th>Start</th><th>Status</th><th class="num">Tickets</th><th class="actions-col">Actions</th></tr></thead><tbody id="ev-body"></tbody></table></div>
        </article>
        <article class="card" id="cat-card" <?= $can('category.view') ? '' : 'hidden' ?>>
          <header class="card-head"><div><p class="eyebrow dark">Ticket categories</p><h2>Prices &amp; capacity</h2></div></header>
          <div class="table-wrap"><table class="table"><thead><tr><th>Category</th><th class="num">Price</th><th class="num">Capacity</th><th>Colour</th><?php if ($can('category.manage')): ?><th class="actions-col">Actions</th><?php endif; ?></tr></thead><tbody id="cat-body"></tbody></table></div>
          <p class="muted small">Changing a price affects future sales only; tickets already sold keep the price they were sold at.</p>
        </article>
      </section>

      <!-- ============================ REPORTS ============================ -->
      <?php if ($can('report.view')): ?>
      <section class="view" id="view-reports" data-view="reports" hidden aria-labelledby="h-reports">
        <header class="page-head"><div><p class="eyebrow dark">Analytics</p><h1 id="h-reports">Reports</h1></div><button class="btn btn-ghost" id="print-report" type="button"><span data-icon="print"></span>Print</button></header>
        <div class="tabs" role="tablist" id="report-tabs">
          <button role="tab" data-report="sales" aria-selected="true">Sales &amp; revenue</button><button role="tab" data-report="attendance" aria-selected="false">Attendance</button>
          <button role="tab" data-report="concerts" aria-selected="false">Concert summary</button><button role="tab" data-report="staff" aria-selected="false">Staff activity</button>
        </div>
        <form class="card filter-bar" id="report-filters">
          <label>Concert<select name="event_id" id="rp-event"><option value="">All concerts</option></select></label>
          <label>From<input type="date" name="from"></label><label>To<input type="date" name="to"></label>
          <label id="rp-cat-wrap">Category<select name="category" id="rp-category"><option value="">All categories</option></select></label>
          <button class="btn btn-primary" type="submit">Apply</button>
        </form>
        <article class="card report-sheet" id="report-out" aria-live="polite"></article>
      </section>
      <?php endif; ?>

      <!-- ============================ STAFF ============================ -->
      <?php if ($can('staff.manage')): ?>
      <section class="view" id="view-staff" data-view="staff" hidden aria-labelledby="h-staff">
        <header class="page-head"><div><p class="eyebrow dark">Administration</p><h1 id="h-staff">Staff accounts</h1></div><button class="btn btn-primary" id="new-staff" type="button"><span data-icon="plus"></span>New account</button></header>
        <article class="card">
          <header class="card-head wrap"><div><h2>Accounts &amp; roles</h2></div>
            <div class="filters"><select id="st-role" aria-label="Role filter"><option value="">All roles</option></select><select id="st-status" aria-label="Status filter"><option value="">Any status</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
            <div class="search"><span data-icon="search"></span><input id="st-q" type="search" placeholder="Search staff" aria-label="Search staff"></div></div></header>
          <div class="table-wrap"><table class="table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last sign-in</th><th class="actions-col">Actions</th></tr></thead><tbody id="st-body"></tbody></table></div>
        </article>
      </section>
      <?php endif; ?>
    </main>
  </div>
</div>
<script src="assets/vendor/sweetalert2.all.min.js"></script>
<script type="module" src="assets/js/app.js?v=4"></script>
</body>
</html>
