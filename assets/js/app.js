import { EventBus } from './core/eventbus.js';
import { createApi, ApiError } from './core/api.js';
import { createActions } from './core/actions.js';
import { icon } from './core/icons.js';
import { ui, fmtTime } from './core/ui.js';
import { state, can } from './core/state.js';
import { createOverview } from './views/overview.js';
import { createSeats } from './views/seats.js';
import { createTickets } from './views/tickets.js';
import { createConcerts } from './views/concerts.js';
import { createStaff } from './views/staff.js';
import { createReports } from './views/reports.js';
import { registerListeners, loadEvents, selectEvent } from './listeners.js';

/* A failing listener must never break the others: report it through system:error (guarding against recursion). */
const bus = new EventBus({
  onError: (err, name) => {
    console.error(`[EventBus] listener for ${name} failed`, err);
    if (name !== 'system:error') bus.emit('system:error', { title: 'Something went wrong', message: 'A screen could not be updated. Reload the page if this persists.', status: 0 });
  },
});
const api = createApi({ bus });
const actions = createActions({ api, bus, state });

let pollTimer = null;
const ctx = {
  bus, api, actions,
  async loadStats() {
    if (!state.eventId) { state.stats = null; return; }
    const res = await api.get('api/dashboard/statistics.php', { event_id: state.eventId });
    state.stats = res.data; state.version = res.data.version;
  },
  async loadCategories() { state.categories = (await api.get('api/categories/list.php')).data.items; },
  stopPolling() { clearInterval(pollTimer); pollTimer = null; },
};

const views = {
  overview: createOverview(ctx), seats: createSeats(ctx), tickets: createTickets(ctx), concerts: createConcerts(ctx),
  staff: document.querySelector('#view-staff') ? createStaff(ctx) : null,
  reports: document.querySelector('#view-reports') ? createReports(ctx) : null,
};

/* Instrumentation: the Event bus monitor panel shows every dispatched event and how many listeners ran. */
bus.observe((info) => {
  state.trace = [info, ...state.trace].slice(0, 8);
  views.overview.renderTrace();
});

/* ---------------- routing (hash) ---------------- */
function show(view) {
  const target = document.querySelector(`#view-${view}`) ? view : 'overview';
  state.view = target;
  document.querySelectorAll('.view').forEach((v) => { v.hidden = v.dataset.view !== target; });
  document.querySelectorAll('[data-nav]').forEach((a) => a.classList.toggle('active', a.dataset.nav === target));
  document.body.classList.remove('nav-open');
  document.querySelector('#menu-btn').setAttribute('aria-expanded', 'false');
  const run = (p) => p?.catch((e) => actions.report(e));
  if (target === 'seats') run(views.seats.load());
  if (target === 'tickets') run(views.tickets.load());
  if (target === 'concerts') { run(views.concerts.load()); views.concerts.renderCategories(); }
  if (target === 'staff') run(views.staff?.load());
  if (target === 'reports') run(views.reports?.load());
  window.scrollTo({ top: 0 });
}
window.addEventListener('hashchange', () => show(location.hash.slice(1)));

/* ---------------- polling (background refresh) ---------------- */
let failures = 0;
function setConn(ok) {
  const c = document.querySelector('#conn');
  c.classList.toggle('off', !ok);
  document.querySelector('#conn-text').textContent = ok ? `Updated ${new Date().toLocaleTimeString('en-PH', { hour12: false })}` : 'Offline — retrying';
}
async function poll() {
  if (document.hidden || !state.eventId || !pollTimer) return;
  const before = state.mutations;
  try {
    const res = await api.poll('api/dashboard/statistics.php', { event_id: state.eventId });
    failures = 0; setConn(true);
    if (state.mutations !== before) return;               // a write finished while we were asking: this answer may be older
    if (res.data.version !== state.version) bus.emit('system:data_updated', { source: 'poll', stats: res.data });
  } catch (e) {
    if (e instanceof ApiError && e.code === 'session_expired') return;
    if (++failures === 2) ui.toast('warning', 'Connection lost. Retrying automatically…');
    setConn(false);
  }
}
function startPolling() {
  ctx.stopPolling();
  pollTimer = setInterval(poll, state.pollSeconds * 1000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
}

/* ---------------- boot ---------------- */
function bindChrome() {
  document.querySelectorAll('[data-icon]').forEach((n) => { n.innerHTML = icon(n.dataset.icon); });
  document.querySelector('#menu-btn').addEventListener('click', () => {
    const open = document.body.classList.toggle('nav-open');
    document.querySelector('#menu-btn').setAttribute('aria-expanded', String(open));
  });
  document.querySelector('#scrim').addEventListener('click', () => document.body.classList.remove('nav-open'));
  document.querySelector('#event-select').addEventListener('change', (e) => bus.emit('event:selected', { id: Number(e.target.value) }));
  document.querySelector('#logout-btn').addEventListener('click', async () => {
    const r = await ui.confirmRun({ title: 'Sign out?', text: 'You will need to sign in again to continue.', confirmText: 'Sign out', run: () => api.post('api/auth/logout.php', {}) });
    if (r.ok) bus.emit('auth:logout', r.value.data);
    else if (r.error) actions.report(r.error);
  });
}

async function main() {
  bindChrome();
  registerListeners(ctx, views);
  Object.values(views).forEach((v) => v?.init());
  try {
    await ctx.loadCategories();
    views.tickets.fillCategories(); views.reports?.fillSelects();
    await loadEvents(ctx, views);
    await selectEvent(ctx, views, null);
    setConn(true);
  } catch (e) { setConn(false); actions.report(e); }
  show(location.hash.slice(1) || 'overview');
  startPolling();
}
main();
window.seatSaver = { bus, state };      // handy for the live demo in the browser console
