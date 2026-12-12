/** SweetAlert2 helpers and formatting utilities shared by every view. */
const Swal = window.Swal;

export const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const peso = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
export const num = (n) => Number(n || 0).toLocaleString('en-PH');
export const pct = (n) => `${Number(n || 0).toFixed(1)}%`;
export const fmtDate = (d) => {
  if (!d) return '—';
  const dt = new Date(String(d).length <= 10 ? `${d}T00:00:00` : String(d).replace(' ', 'T'));
  return Number.isNaN(dt.getTime()) ? esc(d) : dt.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
};
export const fmtDateTime = (d) => {
  if (!d) return '—';
  const dt = new Date(String(d).replace(' ', 'T'));
  return Number.isNaN(dt.getTime()) ? esc(d) : dt.toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
};
export const fmtTime = (t) => {
  if (!t) return '—';
  const [h, m] = t.split(':');
  const hh = Number(h);
  return `${((hh + 11) % 12) + 1}:${m} ${hh >= 12 ? 'PM' : 'AM'}`;
};

const base = { buttonsStyling: false, customClass: { popup: 'ss-popup', confirmButton: 'btn btn-primary', cancelButton: 'btn btn-ghost', denyButton: 'btn btn-danger', title: 'ss-title' } };
const toastMixin = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3200, timerProgressBar: true, customClass: { popup: 'ss-toast' } });

export const ui = {
  toast(icon, title) { return toastMixin.fire({ icon, title }); },
  success: (title, text) => Swal.fire({ ...base, icon: 'success', title, text, confirmButtonText: 'OK' }),
  error: (title, text) => Swal.fire({ ...base, icon: 'error', title, text, confirmButtonText: 'Close' }),
  warning: (title, text) => Swal.fire({ ...base, icon: 'warning', title, text, confirmButtonText: 'OK' }),
  loading(title = 'Please wait…', text = '') {
    Swal.fire({ ...base, title, text, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, didOpen: () => Swal.showLoading() });
  },
  close: () => Swal.close(),
  /** Resolves true only if the user presses the confirm button. */
  async confirm({ title, html, text, confirmText = 'Confirm', danger = false, icon = 'question' }) {
    const r = await Swal.fire({
      ...base, icon: danger ? 'warning' : icon, title, html, text, showCancelButton: true, confirmButtonText: confirmText, cancelButtonText: 'Cancel', reverseButtons: true, focusCancel: danger,
      customClass: { ...base.customClass, confirmButton: danger ? 'btn btn-danger' : 'btn btn-primary' },
    });
    return r.isConfirmed;
  },
  /**
   * Confirmation dialog that performs the server call INSIDE the dialog (spinner on the confirm button).
   * Returns {ok:true, value} only after the server confirmed; {ok:false, cancelled:true} if dismissed;
   * {ok:false, error} if the server call failed. Nothing is reported as success before the server answers.
   */
  async confirmRun({ title, html, text, confirmText = 'Confirm', danger = false, icon = 'question', run, didOpen }) {
    let failure = null;
    const r = await Swal.fire({
      ...base, icon: danger ? 'warning' : icon, title, html, text, showCancelButton: true, confirmButtonText: confirmText, cancelButtonText: 'Cancel', reverseButtons: true,
      focusCancel: danger, showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(), didOpen,
      customClass: { ...base.customClass, confirmButton: danger ? 'btn btn-danger' : 'btn btn-primary' },
      preConfirm: async () => {
        try { return await run(Swal.getPopup()); } catch (err) { failure = err; return null; }
      },
    });
    if (failure) return { ok: false, error: failure };
    if (!r.isConfirmed) return { ok: false, cancelled: true };
    return { ok: true, value: r.value };
  },
  /** Modal form. `preConfirm` runs the API call; errors thrown there are shown inline and keep the dialog open. */
  async form({ title, html, confirmText = 'Save', didOpen, preConfirm }) {
    return Swal.fire({
      ...base, title, html, showCancelButton: true, confirmButtonText: confirmText, cancelButtonText: 'Cancel', reverseButtons: true, focusConfirm: false, showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(), didOpen,
      preConfirm: async () => {
        try { return await preConfirm(Swal.getPopup()); }
        catch (err) { Swal.showValidationMessage(err?.message || 'Something went wrong.'); return false; }
      },
    });
  },
};

/** Shows field-level API errors under inputs named after the keys of `errors`. */
export function showFieldErrors(root, errors = {}) {
  root.querySelectorAll('.field-error').forEach((n) => n.remove());
  root.querySelectorAll('.has-error').forEach((n) => n.classList.remove('has-error'));
  for (const [name, msg] of Object.entries(errors)) {
    const input = root.querySelector(`[name="${CSS.escape(name)}"]`);
    if (!input || !msg) continue;
    input.classList.add('has-error');
    input.insertAdjacentHTML('afterend', `<small class="field-error">${esc(msg)}</small>`);
  }
}

export function debounce(fn, ms = 300) {
  let t;
  return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
}
