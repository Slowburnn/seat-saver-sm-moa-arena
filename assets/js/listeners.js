import { ui } from './core/ui.js';
import { state, recall, remember } from './core/state.js';

/**
 * Every reaction to a business event is registered HERE, as a small named function.
 * One server-confirmed event (e.g. ticket:sold) fans out to several independent listeners.
 */
export function registerListeners(ctx, views) {
  const { bus, api, actions } = ctx;
  const { overview, seats, tickets, concerts, staff, reports } = views;

  /* ---------- shared handlers for ticket:* events ---------- */
  const syncState = (p) => { if (p.stats) { state.stats = p.stats; state.version = p.stats.version; } };                  // 1
  const updateAvailability = (p) => { seats.applyTicket(p.ticket); seats.renderMap(); overview.renderAvailability(); };     // 2
  const updateRevenue = () => { overview.renderKpis(); overview.renderRevenue(); };                                          // 3
  const updateDashboard = () => { overview.renderHero(); overview.renderTrend(); overview.renderAttendance(); };            // 4
  const recordActivity = (p) => { if (p.activity) overview.pushActivity(p.activity); };                                      // 5
  const refreshTickets = () => tickets.refreshIfVisible();                                                                  // 6
  const TOAST = { 'ticket:sold': 'success', 'ticket:reserved': 'info', 'ticket:released': 'info', 'ticket:cancelled': 'warning', 'ticket:checked_in': 'success' };
  const showNotification = (p, name) => ui.toast(TOAST[name] || 'success', p.message);                                       // 7

  for (const name of Object.keys(TOAST)) {
    [syncState, updateAvailability, updateRevenue, updateDashboard, recordActivity, refreshTickets, showNotification].forEach((h) => bus.on(name, h));
  }

  /* ---------- concert lifecycle ---------- */
  const reloadEvents = async () => {
    await loadEvents(ctx, views);
    await concerts.load().catch(() => {});
    reports?.fillSelects();
  };
  const refreshActivity = () => overview.loadActivity().catch(() => {});
  const refreshAfterLifecycle = async (p) => {
    syncState(p);
    if (!p.stats) await ctx.loadStats();
    overview.renderAll(); seats.renderMap(); seats.renderDetail(); seats.load(); tickets.refreshIfVisible();
  };
  const notifyMsg = (icon) => (p) => ui.toast(icon, p.message);

  bus.on('event:created', async (p) => { await reloadEvents(); if (!state.eventId) await selectEvent(ctx, views, p.event.id); });
  bus.on('event:created', notifyMsg('success'));
  bus.on('event:created', refreshActivity);

  bus.on('event:updated', async (p) => { await reloadEvents(); if (p.event.id === state.eventId) { await ctx.loadStats(); overview.renderAll(); } });
  bus.on('event:updated', notifyMsg('success'));
  bus.on('event:updated', refreshActivity);

  for (const name of ['event:started', 'event:ended']) {
    bus.on(name, reloadEvents);
    bus.on(name, async (p) => { if (p.event.id === state.eventId) await refreshAfterLifecycle(p); });
    bus.on(name, notifyMsg(name === 'event:ended' ? 'info' : 'success'));
    bus.on(name, refreshActivity);
  }
  for (const name of ['event:archived', 'event:deleted']) {
    bus.on(name, async (p) => {
      const id = p.event?.id ?? p.id;
      await reloadEvents();
      if (id === state.eventId) await selectEvent(ctx, views, null);
    });
    bus.on(name, notifyMsg('success'));
  }
  bus.on('event:selected', ({ id }) => selectEvent(ctx, views, id));

  /* ---------- staff + categories ---------- */
  for (const name of ['staff:created', 'staff:updated', 'staff:status_changed', 'staff:password_reset']) {
    bus.on(name, () => staff?.load().catch(() => {}));
    bus.on(name, notifyMsg('success'));
  }
  bus.on('category:updated', async () => { await ctx.loadCategories(); concerts.renderCategories(); seats.renderMap(); tickets.fillCategories(); await ctx.loadStats(); overview.renderAll(); });
  bus.on('category:updated', notifyMsg('success'));

  /* ---------- authentication ---------- */
  bus.on('auth:logout', () => ui.success('Signed out', 'See you next time.'));
  bus.on('auth:logout', () => setTimeout(() => window.location.assign('login.php'), 900));
  bus.on('auth:session_expired', async () => {
    ctx.stopPolling();
    await ui.warning('Session ended', 'You were signed out because of inactivity or a change to your account. Please sign in again.');
    window.location.assign('login.php?reason=expired');
  });

  /* ---------- system events ---------- */
  bus.on('system:error', (p) => {
    if (p.status === 422) ui.warning(p.title, p.message);
    else ui.error(p.title, p.message);
  });
  bus.on('system:error', (p) => {                       // the screen may be stale after a conflict: re-sync from the database
    if (p.status === 409) bus.emit('system:data_updated', { source: 'conflict' });
  });
  bus.on('system:notification', (p) => ui.toast(p.level || 'info', p.message));
  bus.on('system:data_updated', async (p) => {
    try {
      if (p.stats) { state.stats = p.stats; state.version = p.stats.version; } else await ctx.loadStats();
      overview.renderAll(); seats.renderMap(); seats.renderDetail();
      if (state.view === 'seats') await seats.load();
      tickets.refreshIfVisible();
      if (p.source === 'poll' || p.source === 'conflict') {
        const res = await api.get('api/dashboard/activity.php', { event_id: state.eventId, limit: 20 });
        overview.pushActivity(res.data.items);
      }
    } catch (e) { actions.report(e); }
  });
}

/* ---------- helpers shared with app.js ---------- */
export async function loadEvents(ctx, views) {
  const res = await ctx.api.get('api/events/list.php', { archived: '0' });
  state.events = res.data.items;
  state.defaultEventId = res.data.default_event_id;
  const sel = document.querySelector('#event-select');
  const esc = (v) => String(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  sel.innerHTML = state.events.length ? state.events.map((e) => `<option value="${e.id}">${esc(e.event_name)} · ${esc(e.event_date)}</option>`).join('') : '<option value="">No concerts yet</option>';
  if (state.eventId) sel.value = String(state.eventId);
}

export async function selectEvent(ctx, views, id) {
  const exists = (x) => state.events.some((e) => e.id === Number(x));
  let target = id != null && exists(id) ? Number(id) : null;
  if (target === null) { const saved = Number(recall('event')); target = exists(saved) ? saved : (state.defaultEventId ?? state.events[0]?.id ?? null); }
  state.eventId = target;
  state.stats = null; state.seats = null; state.selectedSeat = null; state.activity = [];
  state.seatFilter.page = 1; state.tkFilter.page = 1;
  if (target) remember('event', target);
  document.querySelector('#event-select').value = target ? String(target) : '';
  views.overview.renderAll(); views.seats.renderMap(); views.seats.renderGrid(); views.seats.renderDetail();
  if (!target) { views.tickets.render(); return; }
  await Promise.all([ctx.loadStats(), views.overview.loadActivity()]);
  views.overview.renderAll(); views.seats.renderMap();
  if (state.view === 'seats') views.seats.load();
  if (state.view === 'tickets') views.tickets.load();
}
