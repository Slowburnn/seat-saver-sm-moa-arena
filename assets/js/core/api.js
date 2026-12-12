/** Fetch wrapper: JSON in/out, CSRF header, uniform errors, session-expiry detection. */
export class ApiError extends Error {
  constructor(message, { status = 0, code = null, errors = {}, payload = null } = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.errors = errors || {};
    this.payload = payload;
  }
}

export function createApi({ bus, base = '' } = {}) {
  let csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  let expiredAnnounced = false;

  async function request(method, path, { params, body, background = false } = {}) {
    let url = base + path;
    if (params) {
      const q = new URLSearchParams();
      for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '') q.set(k, String(v));
      const s = q.toString();
      if (s) url += (url.includes('?') ? '&' : '?') + s;
    }
    const headers = { Accept: 'application/json' };
    if (background) headers['X-Background-Poll'] = '1';
    const init = { method, headers, credentials: 'same-origin' };
    if (method === 'POST') {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = csrf;
      init.body = JSON.stringify(body ?? {});
    }
    let response;
    try {
      response = await fetch(url, init);
    } catch (_) {
      throw new ApiError('Cannot reach the server. Check your connection (and that Apache/MariaDB are running) and try again.', { code: 'network' });
    }
    const text = await response.text();
    let payload = null;
    try { payload = JSON.parse(text); } catch (_) { /* handled below */ }
    if (!payload || typeof payload !== 'object' || typeof payload.success !== 'boolean') {
      throw new ApiError('The server returned an unexpected response. Please try again.', { status: response.status, code: 'bad_response' });
    }
    if (!response.ok || !payload.success) {
      const err = new ApiError(payload.message || 'The request failed.', { status: response.status, code: payload.code || null, errors: payload.errors, payload });
      if (response.status === 401 && ['session_expired', 'unauthenticated'].includes(err.code) && !expiredAnnounced) {
        expiredAnnounced = true;
        bus?.emit('auth:session_expired', { message: err.message });
      }
      throw err;
    }
    return payload;
  }

  return {
    get: (path, params) => request('GET', path, { params }),
    /** Background poll: marked so the server does not treat it as user activity (idle timeout still applies). */
    poll: (path, params) => request('GET', path, { params, background: true }),
    post: (path, body) => request('POST', path, { body }),
    setCsrf: (t) => { csrf = t || csrf; },
  };
}
