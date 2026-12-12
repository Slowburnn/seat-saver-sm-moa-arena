import { EventBus } from './core/eventbus.js';
import { createApi, ApiError } from './core/api.js';
import { ui, showFieldErrors } from './core/ui.js';

const bus = new EventBus({ onError: (err, name) => console.error(`[login] listener for ${name} failed`, err) });
const api = createApi({ bus });

const form = document.querySelector('#login-form');
const submit = document.querySelector('#login-submit');
const pw = document.querySelector('#password');
const userInput = document.querySelector('#username');
let busy = false;

/* ---- listeners: reactions to events ---- */
bus.on('auth:login', ({ user }) => {
  ui.success(`Welcome, ${user.full_name || user.username}`, 'Opening your dashboard…');
});
bus.on('auth:login', ({ redirect }) => {
  setTimeout(() => window.location.assign(redirect || 'dashboard.php'), 900);
});
bus.on('system:error', ({ title, message }) => ui.error(title, message));

/* ---- DOM events ---- */
document.querySelector('#toggle-password').addEventListener('click', (e) => {
  const show = pw.type === 'password';
  pw.type = show ? 'text' : 'password';
  e.currentTarget.setAttribute('aria-pressed', String(show));
  e.currentTarget.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  e.currentTarget.classList.toggle('on', show);
});

form.addEventListener('submit', async (event) => {
  event.preventDefault();                      // no page reload
  if (busy) return;
  const username = userInput.value.trim();
  const password = pw.value;
  showFieldErrors(form, {});
  if (!username || !password) {
    showFieldErrors(form, { username: username ? '' : 'Enter your username.', password: password ? '' : 'Enter your password.' });
    return;
  }
  busy = true;
  submit.disabled = true;
  submit.classList.add('is-loading');
  ui.loading('Signing you in…');
  try {
    const res = await api.post('api/auth/login.php', { username, password });
    api.setCsrf(res.data.csrf_token);
    ui.close();
    bus.emit('auth:login', res.data);          // emitted only after the server confirmed the login
  } catch (err) {
    ui.close();
    const e = err instanceof ApiError ? err : new ApiError('Unexpected error. Please try again.');
    if (e.status === 422) showFieldErrors(form, e.errors);
    bus.emit('system:error', { title: e.status === 429 ? 'Too many attempts' : e.code === 'network' ? 'Server unavailable' : 'Sign-in failed', message: e.message });
    pw.value = '';
    pw.focus();
  } finally {
    busy = false;
    submit.disabled = false;
    submit.classList.remove('is-loading');
  }
});

if (new URLSearchParams(location.search).get('reason') === 'expired') {
  ui.toast('info', 'Your session expired. Please sign in again.');
}
