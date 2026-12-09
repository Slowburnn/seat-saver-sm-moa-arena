<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
requireDashboardLogin();
$staffUser = currentStaffUser();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101c2b">
  <title>Seat Saver — SM MOA Arena Concert Operations</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css?v=20261128-layout">
</head>
<body>
<header class="topbar">
  <a class="brand" href="index.php" aria-label="Seat Saver home"><span class="logo" aria-hidden="true"><i></i></span><span><b>Seat</b><strong>Saver</strong></span></a>
  <div class="staff-tools"><p class="top-meta"><i></i>concert control connected <span>SM MOA Arena / 15,000 seats</span></p><p class="staff-name">Staff <b><?= htmlspecialchars((string) $staffUser, ENT_QUOTES, 'UTF-8') ?></b></p><form method="post" action="logout.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit">Sign out</button></form></div>
</header>
<main class="shell">
  <section class="hero" aria-labelledby="page-title">
    <div><p class="eyebrow">SM MOA Arena · concert operations</p><h1 id="page-title">Sell the show.<br>See the <em>arena</em> move.</h1></div>
    <p>Seat Saver gives event staff one live view of concert scheduling, color-coded ticket categories, availability, check-ins, and revenue.</p>
  </section>

  <section class="event-control" aria-label="Concert event details">
    <div class="event-heading"><p class="eyebrow">01 / event control</p><h2 id="event-title">Loading concert…</h2><p id="event-venue">SM MOA Arena</p></div>
    <div class="event-meta"><span class="status-pill" id="event-status"><i></i>scheduled</span><b id="event-date">—</b><span id="event-time">—</span></div>
    <form id="event-form" class="event-form">
      <label>Event name<input name="title" id="event-title-input" maxlength="100"></label>
      <label>Date<input name="date" id="event-date-input" type="date"></label>
      <label>Start time<input name="startTime" id="event-time-input" type="time"></label>
      <button type="submit" data-action="update_event">Save event</button>
    </form>
  </section>

  <section class="metrics revenue-metrics" aria-label="Revenue dashboard metrics">
    <div class="metric available"><span>Available</span><strong id="metric-available">–</strong></div>
    <div class="metric reserved"><span>Tickets sold</span><strong id="metric-sold">–</strong></div>
    <div class="metric checked"><span>Checked in</span><strong id="metric-checked">–</strong></div>
    <div class="metric revenue"><span>Gross revenue</span><strong id="metric-revenue">–</strong></div>
    <div class="metric"><span>Occupancy</span><strong id="metric-utilization">–</strong></div>
  </section>

  <section class="dashboard" aria-label="Concert seating dashboard">
    <article class="auditorium">
      <header class="panel-header"><div><p class="eyebrow">02 / arena layout</p><h2>SM MOA Arena · Concert Floor</h2></div><span class="house-status" id="house-status"><i></i>scheduled</span></header>
      <div class="map-wrap"><p class="map-caption">Reference-plan seating · click a section, then choose an exact seat</p><div class="seat-map" id="seat-map" role="grid" aria-label="SM MOA Arena reference seating plan"></div><section class="seat-picker" id="seat-picker" aria-live="polite"><p class="picker-empty">Select a section above to view available seat numbers.</p></section></div>
      <div class="legend" id="category-legend"></div>
      <section class="seat-action-rail" aria-label="Selected ticket actions">
        <div class="selected-seat"><span class="seat-symbol" id="selected-symbol">A1</span><p><b id="selected-title">Seat A1</b><span id="selected-status">available · select a ticket action</span></p></div>
        <div class="seat-actions"><button data-action="reserve" id="reserve-button">Sell ticket</button><button class="check" data-action="check_in" id="checkin-button">Check in</button><button class="release" data-action="release" id="release-button">Release</button></div>
      </section>
    </article>

    <aside class="ledger" aria-label="Concert observer ledger">
      <header class="ledger-head"><p class="eyebrow">03 / live operations</p><h2>Event stream</h2><p class="clock"><strong id="clock">T+00m</strong><span>virtual show time</span></p></header>
      <section class="command-rail" aria-label="Concert commands"><span>Show commands</span><div><button data-action="start_show" id="start-button">▷ start concert</button><button data-action="end_show" id="end-button">■ end concert</button><button class="reset" data-action="reset">↻ reset event</button></div></section>
      <p class="notice info" id="notice" role="status">Loading event control…</p>
      <div class="event-log" id="event-log" role="log" aria-live="polite"></div>
    </aside>
  </section>

  <section class="category-dashboard" aria-label="Ticket category revenue breakdown">
    <header><p class="eyebrow">04 / category performance</p><h2>Revenue by ticket category</h2></header>
    <div class="category-table-wrap"><table class="category-table"><thead><tr><th>Category</th><th>Price</th><th>Available</th><th>Sold</th><th>Checked in</th><th>Revenue</th></tr></thead><tbody id="category-table-body"></tbody></table></div>
  </section>

  <section class="system-notes" aria-label="Concert system rules">
    <article><p class="section-tag">Ticket lifecycle</p><h3>Available → Sold → Checked in</h3><p>Ticket sections and prices remain visible on the arena map so staff can sell the right inventory across all 15,000 seats.</p></article>
    <article><p class="section-tag">Schedule control</p><h3 id="schedule-summary">Scheduled event</h3><p>Staff can edit the concert details before doors open, start the show when scheduled, and close it when the performance is over.</p></article>
    <article><p class="section-tag">Revenue listener</p><h3 id="capacity-summary">₱0 gross revenue</h3><p>Every sale and check-in refreshes the category availability, attendance, and revenue dashboard.</p></article>
  </section>
</main>
<footer>Seat Saver / SM MOA Arena concert booking & revenue operations <span>VIP · Premium · General Admission</span></footer>
<script>window.SEAT_SAVER_CSRF = <?= json_encode(csrfToken(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;</script>
<script src="assets/app.js?v=20261128-layout"></script>
</body>
</html>
