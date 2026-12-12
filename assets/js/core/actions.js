import { ApiError } from './api.js';
import { ui } from './ui.js';

/**
 * The only place that talks to write-endpoints. Pattern used everywhere:
 *   1) user interaction -> 2) fetch -> 3) server commits -> 4) bus.emit(<server event>, payload) -> 5) listeners update the UI.
 * The event is emitted from the server's `event` field, and only after a success response.
 */
export function createActions({ api, bus, state }) {
  const asError = (e) => (e instanceof ApiError ? e : new ApiError('Unexpected error. Please try again.'));

  function report(error) {
    const e = asError(error);
    if (e.code === 'session_expired' || e.code === 'unauthenticated') return;       // handled by auth:session_expired
    bus.emit('system:error', { title: titleFor(e), message: e.message, status: e.status, code: e.code, errors: e.errors });
  }
  function titleFor(e) {
    if (e.code === 'network') return 'Server unavailable';
    if (e.status === 403) return 'Not permitted';
    if (e.status === 404) return 'Not found';
    if (e.status === 409) return 'Action not possible';
    if (e.status === 422) return 'Please check the form';
    if (e.status >= 500) return 'Server error';
    return 'Request failed';
  }

  /** Raw POST; counts as a confirmed write on success. */
  async function call(path, body) {
    const res = await api.post(path, body);
    state.mutations++;
    return res;
  }
  /** Emit the server-declared event with its data (+ the human message). */
  function publish(res) {
    if (res.event) bus.emit(res.event, { ...res.data, message: res.message });
    return res;
  }
  /** call + publish + uniform error reporting. Returns the response or null. */
  async function run(path, body) {
    try { return publish(await call(path, body)); } catch (err) { report(err); return null; }
  }
  /** Confirmation dialog -> server call inside the dialog -> publish only on success. */
  async function confirmAndRun(dialog, path, body) {
    const r = await ui.confirmRun({ ...dialog, run: () => call(path, typeof body === 'function' ? body() : body) });
    if (r.ok) publish(r.value);
    else if (r.error) report(r.error);
    return r;
  }
  const eventId = () => state.eventId;

  return { call, publish, run, confirmAndRun, report, eventId };
}
