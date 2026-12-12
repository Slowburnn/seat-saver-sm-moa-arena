import { esc, peso, num, pct, fmtDate, fmtDateTime, fmtTime } from '../core/ui.js';
import { state, badge } from '../core/state.js';

const TITLES = { sales: 'Ticket sales & revenue report', attendance: 'Attendance report', concerts: 'Concert summary', staff: 'Staff activity report' };

export function createReports(ctx) {
  const { api, actions } = ctx;
  const $ = (s) => document.querySelector(s);
  let kind = 'sales';
  let page = 1;
  let seq = 0;

  const filters = () => { const fd = new FormData($('#report-filters')); return Object.fromEntries([...fd].filter(([, v]) => v !== '')); };

  function fillSelects() {
    $('#rp-event').innerHTML = '<option value="">All concerts</option>' + state.events.map((e) => `<option value="${e.id}">${esc(e.event_name)} (${esc(e.event_date)})</option>`).join('');
    $('#rp-category').innerHTML = '<option value="">All categories</option>' + state.categories.map((c) => `<option value="${esc(c.category_key)}">${esc(c.short_name)}</option>`).join('');
  }

  const table = (heads, rows, foot = '') => `<div class="table-wrap"><table class="table"><thead><tr>${heads.map((h) => `<th class="${h.startsWith('#') ? 'num' : ''}">${esc(h.replace('#', ''))}</th>`).join('')}</tr></thead><tbody>${rows || `<tr><td colspan="${heads.length}" class="empty">No records for these filters.</td></tr>`}</tbody>${foot}</table></div>`;
  const stat = (l, v) => `<div class="kpi"><span>${l}</span><strong>${v}</strong></div>`;

  const view = {
    sales: (d) => `<div class="kpis small">${stat('Tickets sold', num(d.totals.tickets))}${stat('Revenue', peso(d.totals.revenue))}</div>
      <h3>By category</h3>${table(['Category', '#Tickets', '#Revenue'], d.by_category.map((r) => `<tr><td>${esc(r.category)}</td><td class="num">${num(r.tickets)}</td><td class="num">${peso(r.revenue)}</td></tr>`).join(''), `<tfoot><tr><th>Total</th><th class="num">${num(d.totals.tickets)}</th><th class="num">${peso(d.totals.revenue)}</th></tr></tfoot>`)}
      <h3>By day</h3>${table(['Date', '#Tickets', '#Revenue'], d.by_day.map((r) => `<tr><td>${fmtDate(r.day)}</td><td class="num">${num(r.tickets)}</td><td class="num">${peso(r.revenue)}</td></tr>`).join(''))}
      <h3>Sold tickets</h3>${table(['Ticket', 'Concert', 'Seat', 'Category', 'Sold by', 'Sold at', '#Price'], d.items.map((r) => `<tr><td><code>${esc(r.ticket_number)}</code></td><td>${esc(r.event_name)}</td><td>${esc(r.seat_identifier)}</td><td>${esc(r.category)}</td><td>${esc(r.sold_by || '—')}</td><td>${fmtDateTime(r.sold_at)}</td><td class="num">${peso(r.price_at_sale)}</td></tr>`).join(''))}
      <div class="pager"><span>${num(d.total)} tickets · page ${d.page} of ${d.pages}</span><div class="no-print"><button class="btn btn-ghost btn-sm" data-page="${d.page - 1}" ${d.page <= 1 ? 'disabled' : ''}>Previous</button><button class="btn btn-ghost btn-sm" data-page="${d.page + 1}" ${d.page >= d.pages ? 'disabled' : ''}>Next</button></div></div>`,
    attendance: (d) => `<div class="kpis small">${stat('Sold', num(d.totals.sold))}${stat('Checked in', num(d.totals.checked_in))}${stat('No-shows', num(d.totals.no_show))}${stat('Attendance', pct(d.totals.attendance_rate))}</div>
      ${table(['Category', '#Sold', '#Checked in', '#No-show', '#Rate'], d.by_category.map((r) => `<tr><td><i class="dot" style="background:${esc(r.color)}"></i>${esc(r.category)}</td><td class="num">${num(r.sold)}</td><td class="num">${num(r.checked_in)}</td><td class="num">${num(r.no_show)}</td><td class="num">${pct(r.attendance_rate)}</td></tr>`).join(''))}
      <h3>Gate scans by hour</h3>${table(['Hour', '#Scans'], d.by_hour.map((r) => `<tr><td>${esc(r.hour)}</td><td class="num">${num(r.scans)}</td></tr>`).join(''))}`,
    concerts: (d) => `<div class="kpis small">${stat('Concerts', num(d.items.length))}${stat('Tickets sold', num(d.totals.sold))}${stat('Checked in', num(d.totals.checked_in))}${stat('Revenue', peso(d.totals.revenue))}</div>
      ${table(['Concert', 'Date', 'Status', '#Sold', '#Checked in', '#Occupancy', '#Revenue'], d.items.map((r) => `<tr><td>${esc(r.event_name)}</td><td>${fmtDate(r.event_date)} ${fmtTime(r.start_time)}</td><td>${badge(r.status)}</td><td class="num">${num(r.sold)}</td><td class="num">${num(r.checked_in)}</td><td class="num">${pct(r.occupancy_rate)}</td><td class="num">${peso(r.revenue)}</td></tr>`).join(''))}`,
    staff: (d) => table(['Staff', 'Username', 'Role', '#Tickets sold', '#Revenue', '#Check-ins', '#Releases/cancels', '#Actions'], d.items.map((r) => `<tr><td>${esc(r.full_name || '—')}</td><td><code>${esc(r.username)}</code></td><td>${esc(r.role)}</td><td class="num">${num(r.tickets_sold)}</td><td class="num">${peso(r.revenue)}</td><td class="num">${num(r.checkins)}</td><td class="num">${num(r.releases)}</td><td class="num">${num(r.actions)}</td></tr>`).join('')),
  };

  async function load() {
    const out = $('#report-out');
    const f = filters();
    const mine = ++seq;
    out.innerHTML = '<p class="empty loading">Generating report…</p>';
    try {
      const res = await api.get(`api/reports/${kind}.php`, { ...f, page, per_page: 25 });
      if (mine !== seq) return;
      const desc = [f.event_id ? 'Concert: ' + ($('#rp-event').selectedOptions[0]?.textContent || '') : 'All concerts', f.from ? `From ${f.from}` : '', f.to ? `To ${f.to}` : '', f.category ? `Category: ${f.category}` : ''].filter(Boolean).join(' · ');
      out.innerHTML = `<header class="print-head"><h2>Seat Saver — ${TITLES[kind]}</h2><p>${esc(desc)} · Generated ${new Date().toLocaleString('en-PH')}</p></header>${view[kind](res.data)}`;
    } catch (e) { if (mine === seq) { out.innerHTML = `<p class="empty">${esc(e.message)}</p>`; actions.report(e); } }
  }

  function init() {
    fillSelects();
    $('#report-tabs').addEventListener('click', (e) => {
      const b = e.target.closest('[data-report]');
      if (!b) return;
      kind = b.dataset.report; page = 1;
      document.querySelectorAll('#report-tabs [role=tab]').forEach((t) => t.setAttribute('aria-selected', String(t === b)));
      $('#rp-cat-wrap').hidden = kind === 'concerts' || kind === 'staff';
      load();
    });
    $('#report-filters').addEventListener('submit', (e) => { e.preventDefault(); page = 1; load(); });
    $('#report-out').addEventListener('click', (e) => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { page = Number(b.dataset.page); load(); } });
    $('#print-report').addEventListener('click', () => window.print());
  }
  return { init, load, fillSelects };
}
