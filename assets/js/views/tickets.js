import { icon } from '../core/icons.js';
import { esc, peso, num, debounce, fmtDateTime } from '../core/ui.js';
import { state, can, currentEvent, eventOpen, badge } from '../core/state.js';

export function createTickets(ctx) {
  const { api, actions } = ctx;
  const $ = (s) => document.querySelector(s);
  let data = null;
  let seq = 0;

  function rowActions(t) {
    const ev = currentEvent();
    const open = eventOpen();
    const a = [];
    if (t.status === 'reserved' && open && can('ticket.sell')) a.push(`<button class="btn btn-ghost btn-xs" data-do="sell" data-id="${t.id}">Sell</button>`);
    if (t.status === 'reserved' && open && can('ticket.release')) a.push(`<button class="btn btn-ghost btn-xs" data-do="release" data-id="${t.id}">Release</button>`);
    if (t.status === 'sold' && ev?.status === 'live' && can('ticket.checkin')) a.push(`<button class="btn btn-primary btn-xs" data-do="checkin" data-id="${t.id}">Check in</button>`);
    if (t.status === 'sold' && open && can('ticket.cancel')) a.push(`<button class="btn btn-danger-ghost btn-xs" data-do="cancel" data-id="${t.id}">Cancel</button>`);
    return a.join('') || '<span class="muted">—</span>';
  }

  function render() {
    const body = $('#tk-body');
    if (!currentEvent()) { body.innerHTML = '<tr><td colspan="8" class="empty">Select a concert first.</td></tr>'; $('#tk-pager').innerHTML = ''; return; }
    if (!data) { body.innerHTML = '<tr><td colspan="8" class="empty loading">Loading tickets…</td></tr>'; return; }
    body.innerHTML = data.items.length ? data.items.map((t) => `<tr><td><code>${esc(t.ticket_number)}</code></td><td>${esc(t.seat_identifier)}</td><td><i class="dot" style="background:${esc(t.color)}"></i>${esc(t.category_name)}</td><td>${esc(t.buyer_name || '—')}</td><td class="num">${peso(t.price_at_sale)}</td><td>${badge(t.status)}</td><td>${fmtDateTime(t.sold_at)}<br><small class="muted">${esc(t.sold_by_name || '')}</small></td><td class="actions-col">${rowActions(t)}</td></tr>`).join('')
      : '<tr><td colspan="8" class="empty">No tickets match these filters.</td></tr>';
    $('#tk-pager').innerHTML = `<span>${num(data.total)} tickets · page ${data.page} of ${data.pages}</span><div><button class="btn btn-ghost btn-sm" data-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''}>Previous</button><button class="btn btn-ghost btn-sm" data-page="${data.page + 1}" ${data.page >= data.pages ? 'disabled' : ''}>Next</button></div>`;
  }

  async function load() {
    if (!state.eventId) { data = null; render(); return; }
    const mine = ++seq;
    const f = state.tkFilter;
    try {
      const res = await api.get('api/tickets/list.php', { event_id: state.eventId, status: f.status, category: f.category, q: f.q, page: f.page, per_page: 15 });
      if (mine !== seq) return;
      data = res.data; render();
    } catch (e) { if (mine === seq) actions.report(e); }
  }

  function fillCategories() {
    const sel = $('#tk-category');
    sel.innerHTML = '<option value="">All categories</option>' + state.categories.map((c) => `<option value="${esc(c.category_key)}">${esc(c.short_name)}</option>`).join('');
  }

  function renderValidation(r) {
    const t = r.ticket;
    $('#validate-result').innerHTML = `<div class="verdict ${r.valid ? 'ok' : 'bad'}"><strong>${r.valid ? 'VALID' : 'NOT VALID'}</strong><p>${esc(r.reason)}</p>
      <p class="small"><code>${esc(t.ticket_number)}</code> · ${esc(t.seat_identifier)} · ${esc(t.category_name)} · ${peso(t.price_at_sale)} ${badge(t.status)}</p>
      ${r.valid && can('ticket.checkin') ? `<button class="btn btn-primary" data-do="checkin" data-id="${t.id}">${icon('check')}Check in now</button>` : ''}</div>`;
  }

  async function act(kind, id) {
    const ev = currentEvent();
    const t = data?.items.find((x) => x.id === Number(id)) || { id: Number(id), ticket_number: '', seat_identifier: '' };
    const sum = `<div class="confirm-box"><b>${esc(t.seat_identifier)}</b> <code>${esc(t.ticket_number)}</code></div>`;
    const base = { event_id: ev.id, ticket_id: t.id };
    if (kind === 'sell') return actions.confirmAndRun({ title: 'Confirm this sale?', html: sum, confirmText: 'Confirm sale' }, 'api/tickets/sell.php', { event_id: ev.id, seat_id: t.seat_id });
    if (kind === 'release') return actions.confirmAndRun({ title: 'Release this reservation?', html: sum, confirmText: 'Release', danger: true }, 'api/tickets/release.php', base);
    if (kind === 'cancel') return actions.confirmAndRun({ title: 'Cancel and refund this ticket?', html: sum + '<p class="small">Revenue is reduced by the price paid.</p>', confirmText: 'Cancel ticket', danger: true }, 'api/tickets/cancel.php', base);
    if (kind === 'checkin') {
      const r = await actions.confirmAndRun({ title: 'Check in this ticket?', html: sum, confirmText: 'Check in' }, 'api/tickets/checkin.php', base);
      if (r.ok) $('#validate-result').innerHTML = '';
    }
  }

  function init() {
    fillCategories();
    $('#tk-status').addEventListener('change', (e) => { state.tkFilter.status = e.target.value; state.tkFilter.page = 1; load(); });
    $('#tk-category').addEventListener('change', (e) => { state.tkFilter.category = e.target.value; state.tkFilter.page = 1; load(); });
    $('#tk-q').addEventListener('input', debounce((e) => { state.tkFilter.q = e.target.value.trim(); state.tkFilter.page = 1; load(); }, 300));
    $('#tk-pager').addEventListener('click', (e) => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { state.tkFilter.page = Number(b.dataset.page); load(); } });
    document.querySelector('#view-tickets').addEventListener('click', (e) => { const b = e.target.closest('[data-do]'); if (b) act(b.dataset.do, b.dataset.id); });
    $('#validate-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const n = e.target.elements.ticket_number.value.trim();
      if (!n || !state.eventId) return;
      try { renderValidation((await api.get('api/tickets/validate.php', { event_id: state.eventId, ticket_number: n })).data); }
      catch (err) { $('#validate-result').innerHTML = `<div class="verdict bad"><strong>NOT FOUND</strong><p>${esc(err.message)}</p></div>`; }
    });
  }
  return { init, load, render, fillCategories, refreshIfVisible: () => { if (state.view === 'tickets') return load(); } };
}
