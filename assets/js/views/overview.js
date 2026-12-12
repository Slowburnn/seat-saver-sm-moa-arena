import { icon } from '../core/icons.js';
import { esc, peso, num, pct, fmtDate, fmtTime, fmtDateTime } from '../core/ui.js';
import { state, can, currentEvent, badge } from '../core/state.js';

export function createOverview(ctx) {
  const { api, bus, actions } = ctx;
  const $ = (s) => document.querySelector(s);

  function renderHero() {
    const ev = currentEvent();
    const el = $('#hero');
    if (!ev) {
      el.innerHTML = `<div class="hero-main"><p class="eyebrow">SM MOA Arena · concert operations</p><h1>No concert selected</h1>
        <p class="hero-sub">${can('event.manage') ? 'Create your first concert to start selling tickets.' : 'Ask an Event Manager to schedule a concert.'}</p>
        ${can('event.manage') ? `<button class="btn btn-gold" data-act="new-event">${icon('plus')}New concert</button>` : ''}</div>`;
      return;
    }
    const canLife = can('event.lifecycle') && !ev.is_archived;
    el.innerHTML = `<div class="hero-main"><p class="eyebrow">Active concert · ${esc(ev.venue)}</p>
      <h1>${esc(ev.event_name)}</h1>
      <p class="hero-sub">${fmtDate(ev.event_date)} · ${fmtTime(ev.start_time)} ${badge(ev.status)}${ev.is_archived ? ' <span class="badge st-archived">Archived</span>' : ''}</p></div>
      <div class="hero-actions" aria-label="Concert controls">
        ${canLife ? `<button class="btn btn-gold" data-act="start" ${ev.status !== 'scheduled' ? 'disabled' : ''}>${icon('play')}Start concert</button>
        <button class="btn btn-outline-light" data-act="end" ${ev.status !== 'live' ? 'disabled' : ''}>${icon('stop')}End concert</button>` : `<span class="hero-note">${ev.status === 'live' ? 'Gates are open' : ev.status === 'ended' ? 'Concert has ended' : 'Awaiting start'}</span>`}
      </div>`;
    const top = $('#top-status');
    top.className = `status-pill ${ev.status}`;
    top.innerHTML = `<i></i>${esc(ev.status)}`;
  }

  function renderKpis() {
    const k = state.stats?.kpis;
    const cards = [
      ['Total capacity', k ? num(k.capacity) : '–', 'seats in the arena', ''],
      ['Available seats', k ? num(k.available) : '–', k ? `${num(k.reserved)} reserved` : '', 'ok'],
      ['Tickets sold', k ? num(k.sold) : '–', 'sold + checked in', ''],
      ['Total revenue', k ? peso(k.revenue) : '–', 'sold tickets at sale price', 'gold'],
      ['Checked in', k ? num(k.checked_in) : '–', k ? `${pct(k.attendance_rate)} of sold` : '', ''],
      ['Occupancy rate', k ? pct(k.occupancy_rate) : '–', 'sold ÷ capacity', ''],
    ];
    $('#kpis').innerHTML = cards.map(([l, v, s, c]) => `<div class="kpi ${c}"><span>${l}</span><strong>${v}</strong><small>${esc(s)}</small></div>`).join('');
  }

  function renderAvailability() {
    const cats = state.stats?.categories;
    if (!cats) { $('#availability').innerHTML = '<p class="empty">Select or create a concert to see availability.</p>'; return; }
    $('#availability').innerHTML = cats.map((c) => {
      const w = (n) => (c.capacity ? (n / c.capacity * 100).toFixed(2) : 0);
      return `<div class="bar-row"><div class="bar-label"><i style="background:${esc(c.color)}"></i><b>${esc(c.short)}</b><span>${peso(c.price)}</span></div>
        <div class="bar" role="img" aria-label="${esc(c.short)}: ${c.sold} sold, ${c.reserved} reserved, ${c.available} available"><span class="seg sold" style="width:${w(c.sold)}%"></span><span class="seg reserved" style="width:${w(c.reserved)}%"></span></div>
        <div class="bar-num"><b>${num(c.available)}</b> / ${num(c.capacity)}</div></div>`;
    }).join('') + '<p class="muted small legend-line"><i class="k sold"></i>sold <i class="k reserved"></i>reserved <i class="k free"></i>available</p>';
  }

  function renderRevenue() {
    const cats = state.stats?.categories;
    if (!cats) { $('#revenue-panel').innerHTML = '<p class="empty">No revenue yet.</p>'; return; }
    const max = Math.max(1, ...cats.map((c) => c.revenue));
    $('#revenue-panel').innerHTML = `<p class="big-number">${peso(state.stats.kpis.revenue)}<small>gross revenue</small></p>` + cats.map((c) =>
      `<div class="bar-row slim"><div class="bar-label"><i style="background:${esc(c.color)}"></i><b>${esc(c.short)}</b></div><div class="bar"><span class="seg rev" style="width:${(c.revenue / max * 100).toFixed(2)}%;background:${esc(c.color)}"></span></div><div class="bar-num">${peso(c.revenue)}</div></div>`).join('');
  }

  function renderTrend() {
    const t = state.stats?.sales_trend || [];
    if (!t.length) { $('#trend').innerHTML = '<p class="empty">No sales in the last 7 days.</p>'; return; }
    const max = Math.max(1, ...t.map((d) => d.tickets));
    $('#trend').innerHTML = `<div class="columns">${t.map((d) => `<div class="col" title="${esc(d.day)}: ${d.tickets} tickets, ${peso(d.revenue)}"><span class="col-bar" style="height:${Math.max(6, d.tickets / max * 100)}%"></span><b>${d.tickets}</b><small>${esc(d.day.slice(5))}</small></div>`).join('')}</div>`;
  }

  function renderAttendance() {
    const k = state.stats?.kpis;
    if (!k) { $('#attendance').innerHTML = '<p class="empty">No attendance data.</p>'; return; }
    const rate = Math.min(100, k.attendance_rate);
    $('#attendance').innerHTML = `<div class="donut" style="--p:${rate}" role="img" aria-label="${rate}% checked in"><span>${pct(k.attendance_rate)}</span></div>
      <ul class="mini-list"><li><span>Sold tickets</span><b>${num(k.sold)}</b></li><li><span>Checked in</span><b>${num(k.checked_in)}</b></li><li><span>Not yet arrived</span><b>${num(k.sold - k.checked_in)}</b></li></ul>`;
  }

  function renderTrace() {
    const rows = state.trace;
    $('#trace').innerHTML = rows.length ? rows.map((t) => `<div class="trace-row ${t.failed ? 'bad' : ''}"><time>${t.at.toLocaleTimeString('en-PH', { hour12: false })}</time><code>${esc(t.name)}</code><span>${t.called} listener${t.called === 1 ? '' : 's'}${t.failed ? ` · ${t.failed} failed` : ''}</span></div>`).join('')
      : '<p class="empty">Events dispatched on the bus appear here (sell a ticket to see <code>ticket:sold</code> fan out to several listeners).</p>';
  }

  const tone = { sale: 'gold', checkin: 'ok', cancel: 'bad', release: 'info', reserve: 'info', show: 'navy', warn: 'bad', info: 'info' };
  function renderActivity() {
    const el = $('#activity');
    if (!state.activity.length) { el.innerHTML = '<p class="empty">No activity recorded yet.</p>'; return; }
    el.innerHTML = state.activity.map((a) => `<article class="act ${tone[a.tone] || 'info'}"><i></i><div><b>${esc(a.action)}</b><p>${esc(a.description)}</p></div><time>${fmtDateTime(a.created_at)}</time></article>`).join('');
  }
  function pushActivity(items) {
    const list = Array.isArray(items) ? items : [items];
    const seen = new Set(state.activity.map((a) => a.id));
    const fresh = list.filter((a) => !seen.has(a.id));
    if (!fresh.length) return;
    state.activity = [...fresh, ...state.activity].sort((a, b) => b.id - a.id).slice(0, 200);
    renderActivity();
  }
  async function loadActivity() {
    if (!state.eventId) { state.activity = []; renderActivity(); return; }
    const res = await api.get('api/dashboard/activity.php', { event_id: state.eventId, limit: 20 });
    state.activity = res.data.items;
    renderActivity();
  }
  async function loadMore() {
    const res = await api.get('api/dashboard/activity.php', { event_id: state.eventId, limit: 20, offset: state.activity.length });
    if (!res.data.items.length) { bus.emit('system:notification', { level: 'info', message: 'No older activity.' }); return; }
    const seen = new Set(state.activity.map((a) => a.id));
    state.activity = [...state.activity, ...res.data.items.filter((a) => !seen.has(a.id))];
    renderActivity();
  }

  function renderAll() { renderHero(); renderKpis(); renderAvailability(); renderRevenue(); renderTrend(); renderAttendance(); renderTrace(); renderActivity(); }

  function init() {
    $('#hero').addEventListener('click', async (e) => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      const ev = currentEvent();
      if (b.dataset.act === 'new-event') return bus.emit('ui:new_event_requested', {});
      if (b.dataset.act === 'start') {
        await actions.confirmAndRun({ title: 'Start the concert?', html: `<b>${esc(ev.event_name)}</b><br>Gates open and check-in is enabled. Event details can no longer be edited.`, confirmText: 'Start concert' }, 'api/events/start.php', { id: ev.id });
      } else if (b.dataset.act === 'end') {
        await actions.confirmAndRun({ title: 'End the concert?', html: `<b>${esc(ev.event_name)}</b><br>Ticket sales and check-in close permanently. Unpaid reservations are released.`, confirmText: 'End concert', danger: true }, 'api/events/end.php', { id: ev.id });
      }
    });
    $('#activity-more').addEventListener('click', () => loadMore().catch((e) => actions.report(e)));
  }

  return { init, renderAll, renderHero, renderKpis, renderAvailability, renderRevenue, renderTrend, renderAttendance, renderTrace, renderActivity, pushActivity, loadActivity };
}
