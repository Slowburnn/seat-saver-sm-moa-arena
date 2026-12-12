import { icon } from '../core/icons.js';
import { esc, peso, num, fmtDate, fmtTime, ui, showFieldErrors, debounce } from '../core/ui.js';
import { state, can, badge } from '../core/state.js';

export function createConcerts(ctx) {
  const { api, bus, actions } = ctx;
  const $ = (s) => document.querySelector(s);
  let list = [];
  const f = { status: '', archived: '0', q: '' };

  async function load() {
    const res = await api.get('api/events/list.php', f);
    list = res.data.items;
    render();
  }

  function render() {
    $('#ev-body').innerHTML = list.length ? list.map((e) => {
      const a = [`<button class="btn btn-ghost btn-xs" data-do="open" data-id="${e.id}">Open</button>`];
      if (can('event.manage') && e.status === 'scheduled' && !e.is_archived) a.push(`<button class="btn btn-ghost btn-xs" data-do="edit" data-id="${e.id}">${icon('edit', 14)}Edit</button>`);
      if (can('event.lifecycle') && e.status === 'scheduled') a.push(`<button class="btn btn-primary btn-xs" data-do="start" data-id="${e.id}">Start</button>`);
      if (can('event.lifecycle') && e.status === 'live') a.push(`<button class="btn btn-danger-ghost btn-xs" data-do="end" data-id="${e.id}">End</button>`);
      if (can('event.manage') && e.status === 'ended' && !e.is_archived) a.push(`<button class="btn btn-ghost btn-xs" data-do="archive" data-id="${e.id}">${icon('archive', 14)}Archive</button>`);
      if (can('event.manage') && e.status === 'scheduled' && e.ticket_count === 0) a.push(`<button class="btn btn-danger-ghost btn-xs" data-do="delete" data-id="${e.id}">${icon('trash', 14)}Delete</button>`);
      return `<tr class="${e.id === state.eventId ? 'row-current' : ''}"><td><b>${esc(e.event_name)}</b><br><small class="muted">${esc(e.venue)}</small></td><td>${fmtDate(e.event_date)}</td><td>${fmtTime(e.start_time)}</td><td>${badge(e.status)}${e.is_archived ? ' <span class="badge st-archived">Archived</span>' : ''}</td><td class="num">${num(e.ticket_count)}</td><td class="actions-col">${a.join('')}</td></tr>`;
    }).join('') : '<tr><td colspan="6" class="empty">No concerts found.</td></tr>';
  }

  function renderCategories() {
    const body = $('#cat-body');
    if (!body) return;
    body.innerHTML = state.categories.map((c) => `<tr><td><b>${esc(c.category_name)}</b></td><td class="num">${peso(c.price)}</td><td class="num">${num(c.capacity)}</td><td><i class="dot" style="background:${esc(c.color)}"></i>${esc(c.color)}</td>${can('category.manage') ? `<td class="actions-col"><button class="btn btn-ghost btn-xs" data-cat="${c.id}">${icon('edit', 14)}Edit price</button></td>` : ''}</tr>`).join('');
  }

  const formHtml = (existing) => { const e = existing || {}; return `<form class="swal-form" autocomplete="off" novalidate>
      <label>Concert name<input name="event_name" value="${esc(e.event_name || '')}" maxlength="150"></label>
      <label>Venue<input name="venue" value="${esc(e.venue || 'SM MOA Arena')}" maxlength="150"></label>
      <div class="two"><label>Date<input name="event_date" type="date" value="${esc(e.event_date || '')}"></label><label>Start time<input name="start_time" type="time" value="${esc(e.start_time || '20:00')}"></label></div></form>`; };

  async function openForm(existing) {
    const r = await ui.form({
      title: existing ? 'Edit concert' : 'New concert', html: formHtml(existing), confirmText: existing ? 'Save changes' : 'Create concert',
      preConfirm: async (popup) => {
        const fd = Object.fromEntries(new FormData(popup.querySelector('form')));
        try { return await actions.call(existing ? 'api/events/update.php' : 'api/events/create.php', existing ? { id: existing.id, ...fd } : fd); }
        catch (err) { showFieldErrors(popup, err.errors); throw err; }
      },
    });
    if (r.isConfirmed && r.value) actions.publish(r.value);
  }

  async function act(kind, id) {
    const e = list.find((x) => x.id === Number(id));
    if (!e) return;
    if (kind === 'open') { bus.emit('event:selected', { id: e.id }); location.hash = '#overview'; return; }
    if (kind === 'edit') return openForm(e);
    const name = `<b>${esc(e.event_name)}</b>`;
    if (kind === 'start') return actions.confirmAndRun({ title: 'Start this concert?', html: `${name}<br>Details lock and check-in opens.`, confirmText: 'Start concert' }, 'api/events/start.php', { id: e.id });
    if (kind === 'end') return actions.confirmAndRun({ title: 'End this concert?', html: `${name}<br>Sales and check-in close permanently.`, confirmText: 'End concert', danger: true }, 'api/events/end.php', { id: e.id });
    if (kind === 'archive') return actions.confirmAndRun({ title: 'Archive this concert?', html: `${name}<br>It is hidden from the active list. All sales and attendance history is kept.`, confirmText: 'Archive' }, 'api/events/archive.php', { id: e.id });
    if (kind === 'delete') return actions.confirmAndRun({ title: 'Delete this concert?', html: `${name}<br>It has no tickets, so it can be removed. This cannot be undone.`, confirmText: 'Delete concert', danger: true }, 'api/events/delete.php', { id: e.id });
  }

  async function editCategory(id) {
    const c = state.categories.find((x) => x.id === Number(id));
    const r = await ui.form({
      title: `Edit ${c.category_name}`, confirmText: 'Save price',
      html: `<form class="swal-form" novalidate><label>Price (₱)<input name="price" type="number" min="0" step="0.01" value="${c.price}"></label><label>Colour<input name="color" type="color" value="${esc(c.color)}"></label><p class="small muted">Applies to future sales only. Sold tickets keep their sale price.</p></form>`,
      preConfirm: async (popup) => {
        const fd = Object.fromEntries(new FormData(popup.querySelector('form')));
        try { return await actions.call('api/categories/update.php', { id: c.id, ...fd }); } catch (err) { showFieldErrors(popup, err.errors); throw err; }
      },
    });
    if (r.isConfirmed && r.value) actions.publish(r.value);
  }

  function init() {
    $('#new-event')?.addEventListener('click', () => openForm(null));
    bus.on('ui:new_event_requested', () => openForm(null));
    $('#ev-body').addEventListener('click', (e) => { const b = e.target.closest('[data-do]'); if (b) act(b.dataset.do, b.dataset.id); });
    $('#cat-body').addEventListener('click', (e) => { const b = e.target.closest('[data-cat]'); if (b) editCategory(b.dataset.cat); });
    $('#ev-status').addEventListener('change', (e) => { f.status = e.target.value; load().catch(actions.report); });
    $('#ev-archived').addEventListener('change', (e) => { f.archived = e.target.value; load().catch(actions.report); });
    $('#ev-q').addEventListener('input', debounce((e) => { f.q = e.target.value.trim(); load().catch(actions.report); }, 300));
  }
  return { init, load, render, renderCategories };
}
