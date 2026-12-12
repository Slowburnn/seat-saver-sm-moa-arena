import { icon } from '../core/icons.js';
import { esc, peso, num, debounce, fmtDateTime } from '../core/ui.js';
import { state, can, currentEvent, eventOpen, badge } from '../core/state.js';

export function createSeats(ctx) {
  const { api, bus, actions } = ctx;
  const $ = (s) => document.querySelector(s);
  let seq = 0;

  const MAP = [
    ['row', [['vip1', 'VIP 1'], ['vip2', 'VIP 2'], ['vip3', 'VIP 3']]],
    ['row wide', [['upper_box', 'Upper Box · Left'], ['upper_box', 'Upper Box · Right']]],
    ['row wide', [['lower_a', 'Lower Box A · Left'], ['lower_a', 'Lower Box A · Right']]],
    ['booth', 'CONTROL BOOTH'],
    ['row wide', [['lower_b', 'Lower Box B · Left'], ['lower_b', 'Lower Box B · Right']]],
    ['row wide', [['general', 'General Admission · Left'], ['general', 'General Admission · Right']]],
  ];

  function renderMap() {
    const cats = state.stats?.categories || state.categories.map((c) => ({ key: c.category_key, short: c.short_name, color: c.color, price: c.price, available: c.capacity, capacity: c.capacity }));
    const by = Object.fromEntries(cats.map((c) => [c.key, c]));
    $('#arena-map').innerHTML = `<div class="stage">STAGE</div>` + MAP.map(([cls, items]) => {
      if (cls === 'booth') return `<div class="booth">${items}</div>`;
      return `<div class="${cls}">${items.map(([k, label]) => { const c = by[k]; if (!c) return ''; return `<button type="button" class="section ${state.seatFilter.category === k ? 'active' : ''}" data-cat="${k}" style="--c:${esc(c.color)}" aria-pressed="${state.seatFilter.category === k}" aria-label="${esc(label)}, ${c.available} available, ${peso(c.price)}"><b>${esc(label)}</b><span>${num(c.available)} available</span><small>${peso(c.price)}</small></button>`; }).join('')}</div>`;
    }).join('');
    $('#legend').innerHTML = cats.map((c) => `<span><i style="background:${esc(c.color)}"></i>${esc(c.short)} · ${peso(c.price)}</span>`).join('') +
      '<span class="lg"><i class="chip-s available"></i>Available</span><span class="lg"><i class="chip-s reserved"></i>Reserved</span><span class="lg"><i class="chip-s sold"></i>Sold</span><span class="lg"><i class="chip-s checked_in"></i>Checked in</span>';
  }

  function renderGrid() {
    const g = $('#seat-grid');
    const cat = (state.stats?.categories || []).find((c) => c.key === state.seatFilter.category);
    const catRow = state.categories.find((c) => c.category_key === state.seatFilter.category);
    $('#seat-cat-label').textContent = cat ? `${peso(cat.price)} per seat · ${num(cat.available)} available` : 'Section';
    $('#seat-grid-title').textContent = cat?.short || catRow?.short_name || 'Choose a section';
    if (!currentEvent()) { g.innerHTML = '<p class="empty">Create or select a concert first.</p>'; $('#seat-pager').innerHTML = ''; return; }
    if (!state.seats) { g.innerHTML = '<p class="empty loading">Loading seats…</p>'; return; }
    const items = state.seats.items;
    if (!items.length) { g.innerHTML = '<p class="empty">No seats match this filter.</p>'; renderPager(); return; }
    const rows = new Map();
    items.forEach((s) => { if (!rows.has(s.seat_row)) rows.set(s.seat_row, []); rows.get(s.seat_row).push(s); });
    g.innerHTML = [...rows].map(([r, seats]) => `<div class="seat-row"><span class="row-label">Row ${r}</span><div class="chips">${seats.map((s) =>
      `<button type="button" class="chip-s ${s.status} ${state.selectedSeat?.id === s.id ? 'selected' : ''}" data-seat="${s.id}" style="--c:${esc(s.color)}" title="${esc(s.seat_identifier)} · ${s.status}" aria-label="${esc(s.seat_identifier)}, ${s.status}">${s.seat_number}</button>`).join('')}</div></div>`).join('');
    renderPager();
  }

  function renderPager() {
    const s = state.seats;
    if (!s) return;
    $('#seat-pager').innerHTML = `<span>${num(s.total)} seats · page ${s.page} of ${s.pages}</span><div><button class="btn btn-ghost btn-sm" data-page="${s.page - 1}" ${s.page <= 1 ? 'disabled' : ''}>Previous</button><button class="btn btn-ghost btn-sm" data-page="${s.page + 1}" ${s.page >= s.pages ? 'disabled' : ''}>Next</button></div>`;
  }

  function renderDetail() {
    const el = $('#seat-detail');
    const ev = currentEvent();
    const s = state.selectedSeat;
    if (!s) { el.innerHTML = `<p class="eyebrow dark">Ticket details</p><h2>Select a seat</h2><p class="muted">Choose a section on the map, then click a seat to sell, reserve, release or check it in.</p>`; return; }
    const open = eventOpen();
    const live = ev?.status === 'live';
    const acts = [];
    if (s.status === 'available' && open) {
      if (can('ticket.sell')) acts.push(`<button class="btn btn-primary btn-block" data-do="sell">${icon('ticket')}Sell ticket · ${peso(s.price)}</button>`);
      if (can('ticket.reserve')) acts.push(`<button class="btn btn-ghost btn-block" data-do="reserve">Reserve seat</button>`);
    } else if (s.status === 'reserved' && open) {
      if (can('ticket.sell')) acts.push(`<button class="btn btn-primary btn-block" data-do="sell">${icon('check')}Confirm sale · ${peso(s.price)}</button>`);
      if (can('ticket.release')) acts.push(`<button class="btn btn-ghost btn-block" data-do="release">Release reservation</button>`);
    } else if (s.status === 'sold') {
      if (can('ticket.checkin') && live) acts.push(`<button class="btn btn-primary btn-block" data-do="checkin">${icon('check')}Check in</button>`);
      if (can('ticket.cancel') && open) acts.push(`<button class="btn btn-danger-ghost btn-block" data-do="cancel">Cancel &amp; refund</button>`);
    }
    const note = !open ? 'This concert has ended; ticket changes are closed.' : s.status === 'sold' && !live ? 'Check-in opens when the concert is live.' : s.status === 'checked_in' ? 'This ticket has entered the arena.' : '';
    el.innerHTML = `<p class="eyebrow dark">Ticket details</p><h2>${esc(s.seat_identifier)}</h2>
      <dl class="dl"><div><dt>Category</dt><dd><i class="dot" style="background:${esc(s.color)}"></i>${esc(s.category_name)}</dd></div><div><dt>Price</dt><dd>${peso(s.price)}</dd></div><div><dt>Status</dt><dd>${badge(s.status)}</dd></div>${s.ticket_number ? `<div><dt>Ticket no.</dt><dd><code>${esc(s.ticket_number)}</code></dd></div>` : ''}</dl>
      ${(s.status === 'available' || s.status === 'reserved') && open ? `<label class="field-inline">Buyer name (optional)<input id="buyer-name" maxlength="150" autocomplete="off" placeholder="e.g. Juan Dela Cruz"></label>` : ''}
      <div class="detail-actions">${acts.join('') || ''}</div>${note ? `<p class="muted small">${esc(note)}</p>` : ''}`;
  }

  async function load() {
    const ev = state.eventId;
    if (!ev) { state.seats = null; renderGrid(); return; }
    const mine = ++seq;
    const f = state.seatFilter;
    try {
      const res = await api.get('api/tickets/seats.php', { event_id: ev, category: f.category, status: f.status, q: f.q, page: f.page, per_page: 100 });
      if (mine !== seq) return;                       // a newer request superseded this one
      state.seats = res.data;
      if (state.selectedSeat) { const fresh = res.data.items.find((x) => x.id === state.selectedSeat.id); if (fresh) state.selectedSeat = fresh; }
      renderGrid(); renderDetail();
    } catch (e) { if (mine === seq) actions.report(e); }
  }

  /** Patch one seat in the local page from a confirmed ticket payload. */
  function applyTicket(t) {
    if (!t) return;
    const status = t.status === 'released' ? 'available' : t.status;
    const patch = (s) => { s.status = status; s.ticket_id = status === 'available' ? null : t.id; s.ticket_number = status === 'available' ? null : t.ticket_number; };
    const item = state.seats?.items.find((s) => s.id === t.seat_id);
    if (item) patch(item);
    if (state.selectedSeat?.id === t.seat_id) { if (!item) patch(state.selectedSeat); else state.selectedSeat = item; }
    if (state.seatFilter.status) return load();
    renderGrid(); renderDetail();
  }

  function selectSeat(id) {
    state.selectedSeat = state.seats?.items.find((s) => s.id === Number(id)) || null;
    renderGrid(); renderDetail();
  }

  async function doAction(kind) {
    const s = state.selectedSeat;
    const ev = currentEvent();
    if (!s || !ev) return;
    const buyer = ($('#buyer-name')?.value || '').trim();
    const summary = `<div class="confirm-box"><b>${esc(s.seat_identifier)}</b> · ${esc(s.category_name)}<br>${esc(ev.event_name)}${buyer ? `<br>Buyer: ${esc(buyer)}` : ''}<br><strong>${peso(s.price)}</strong></div>`;
    const base = { event_id: ev.id };
    if (kind === 'sell') return actions.confirmAndRun({ title: s.status === 'reserved' ? 'Confirm this sale?' : 'Sell this ticket?', html: summary, confirmText: 'Confirm sale' }, 'api/tickets/sell.php', { ...base, seat_id: s.id, buyer_name: buyer });
    if (kind === 'reserve') return actions.confirmAndRun({ title: 'Reserve this seat?', html: summary + '<p class="small">A reservation holds the seat but is not revenue until sold.</p>', confirmText: 'Reserve' }, 'api/tickets/reserve.php', { ...base, seat_id: s.id, buyer_name: buyer });
    if (kind === 'release') return actions.confirmAndRun({ title: 'Release this reservation?', html: summary, confirmText: 'Release seat', danger: true }, 'api/tickets/release.php', { ...base, ticket_id: s.ticket_id });
    if (kind === 'cancel') return actions.confirmAndRun({ title: 'Cancel and refund this ticket?', html: summary + '<p class="small">The sale is removed from revenue and the seat returns to inventory.</p>', confirmText: 'Cancel ticket', danger: true }, 'api/tickets/cancel.php', { ...base, ticket_id: s.ticket_id });
    if (kind === 'checkin') return actions.confirmAndRun({ title: 'Check in this ticket?', html: summary, confirmText: 'Check in' }, 'api/tickets/checkin.php', { ...base, ticket_id: s.ticket_id });
  }

  function init() {
    $('#arena-map').addEventListener('click', (e) => {
      const b = e.target.closest('[data-cat]');
      if (!b) return;
      state.seatFilter = { ...state.seatFilter, category: b.dataset.cat, page: 1 };
      state.selectedSeat = null;
      renderMap(); renderDetail(); state.seats = null; renderGrid(); load();
    });
    $('#seat-grid').addEventListener('click', (e) => { const b = e.target.closest('[data-seat]'); if (b) selectSeat(b.dataset.seat); });
    $('#seat-pager').addEventListener('click', (e) => { const b = e.target.closest('[data-page]'); if (!b || b.disabled) return; state.seatFilter.page = Number(b.dataset.page); load(); });
    $('#seat-status').addEventListener('change', (e) => { state.seatFilter.status = e.target.value; state.seatFilter.page = 1; load(); });
    $('#seat-q').addEventListener('input', debounce((e) => { state.seatFilter.q = e.target.value.trim(); state.seatFilter.page = 1; load(); }, 300));
    $('#seat-detail').addEventListener('click', (e) => { const b = e.target.closest('[data-do]'); if (b) doAction(b.dataset.do); });
  }

  return { init, load, renderMap, renderGrid, renderDetail, applyTicket };
}
