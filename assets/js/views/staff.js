import { icon } from '../core/icons.js';
import { esc, fmtDateTime, ui, showFieldErrors, debounce } from '../core/ui.js';
import { state, badge } from '../core/state.js';

export function createStaff(ctx) {
  const { api, actions } = ctx;
  const $ = (s) => document.querySelector(s);
  let list = [];
  let roles = {};
  const f = { q: '', role: '', status: '' };

  async function load() {
    const res = await api.get('api/staff/list.php', f);
    list = res.data.items;
    if (!Object.keys(roles).length) {
      roles = res.data.roles;
      $('#st-role').innerHTML = '<option value="">All roles</option>' + Object.entries(roles).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
    }
    render();
  }

  function render() {
    $('#st-body').innerHTML = list.length ? list.map((s) => {
      const me = s.id === state.user.id;
      return `<tr><td><b>${esc(s.full_name || '—')}</b>${me ? ' <span class="badge st-live">You</span>' : ''}</td><td><code>${esc(s.username)}</code></td><td>${esc(roles[s.role] || s.role)}</td><td>${badge(s.status)}</td><td>${s.last_login_at ? fmtDateTime(s.last_login_at) : 'Never'}</td>
        <td class="actions-col"><button class="btn btn-ghost btn-xs" data-do="edit" data-id="${s.id}">${icon('edit', 14)}Edit</button><button class="btn btn-ghost btn-xs" data-do="pw" data-id="${s.id}">${icon('key', 14)}Reset</button>
        ${me ? '' : s.status === 'active' ? `<button class="btn btn-danger-ghost btn-xs" data-do="off" data-id="${s.id}">Deactivate</button>` : `<button class="btn btn-primary btn-xs" data-do="on" data-id="${s.id}">Reactivate</button>`}</td></tr>`;
    }).join('') : '<tr><td colspan="6" class="empty">No staff accounts match.</td></tr>';
  }

  const roleOptions = (sel) => Object.entries(roles).map(([k, v]) => `<option value="${k}" ${k === sel ? 'selected' : ''}>${esc(v)}</option>`).join('');

  async function submitForm(title, html, path, extra, confirmText) {
    const r = await ui.form({
      title, html, confirmText,
      preConfirm: async (popup) => {
        const fd = Object.fromEntries(new FormData(popup.querySelector('form')));
        try { return await actions.call(path, { ...extra, ...fd }); } catch (err) { showFieldErrors(popup, err.errors); throw err; }
      },
    });
    if (r.isConfirmed && r.value) actions.publish(r.value);
  }

  function create() {
    return submitForm('New staff account', `<form class="swal-form" autocomplete="off" novalidate><label>Full name<input name="full_name" maxlength="150"></label><label>Username<input name="username" maxlength="60" autocapitalize="none"></label>
      <label>Role<select name="role">${roleOptions('ticket_staff')}</select></label><label>Temporary password<input name="password" type="password" autocomplete="new-password"><small class="muted">At least 12 characters.</small></label></form>`, 'api/staff/create.php', {}, 'Create account');
  }
  function edit(s) {
    return submitForm(`Edit ${s.username}`, `<form class="swal-form" novalidate><label>Full name<input name="full_name" value="${esc(s.full_name)}" maxlength="150"></label><label>Role<select name="role" ${s.id === state.user.id ? 'disabled' : ''}>${roleOptions(s.role)}</select></label></form>`, 'api/staff/update.php', { id: s.id, ...(s.id === state.user.id ? { role: s.role } : {}) }, 'Save changes');
  }
  function reset(s) {
    return submitForm(`Reset password for ${s.username}`, `<form class="swal-form" autocomplete="off" novalidate><label>New password<input name="password" type="password" autocomplete="new-password"><small class="muted">At least 12 characters. Share it securely.</small></label></form>`, 'api/staff/reset_password.php', { id: s.id }, 'Reset password');
  }

  function init() {
    $('#new-staff').addEventListener('click', create);
    $('#st-body').addEventListener('click', (e) => {
      const b = e.target.closest('[data-do]');
      if (!b) return;
      const s = list.find((x) => x.id === Number(b.dataset.id));
      if (b.dataset.do === 'edit') edit(s);
      else if (b.dataset.do === 'pw') reset(s);
      else if (b.dataset.do === 'off') actions.confirmAndRun({ title: `Deactivate ${s.username}?`, html: 'They are signed out immediately and cannot sign in until reactivated. Their history is kept.', confirmText: 'Deactivate', danger: true }, 'api/staff/toggle_status.php', { id: s.id, status: 'inactive' });
      else if (b.dataset.do === 'on') actions.confirmAndRun({ title: `Reactivate ${s.username}?`, html: 'They will be able to sign in again.', confirmText: 'Reactivate' }, 'api/staff/toggle_status.php', { id: s.id, status: 'active' });
    });
    $('#st-role').addEventListener('change', (e) => { f.role = e.target.value; load().catch(actions.report); });
    $('#st-status').addEventListener('change', (e) => { f.status = e.target.value; load().catch(actions.report); });
    $('#st-q').addEventListener('input', debounce((e) => { f.q = e.target.value.trim(); load().catch(actions.report); }, 300));
  }
  return { init, load };
}
