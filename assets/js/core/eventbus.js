/**
 * EventBus: the application's event dispatcher (publish/subscribe).
 *
 *  - on(name, fn)    subscribe; returns an unsubscribe function. Subscribing the same fn twice is ignored.
 *  - once(name, fn)  subscribe for a single delivery.
 *  - off(name, fn)   unsubscribe.
 *  - emit(name, data) call every listener in registration order. A listener that throws (or rejects) is
 *                    reported through onError and does NOT stop the remaining listeners.
 *  - observe(fn)     instrumentation hook called after every emit with {name, data, called, failed, at}.
 *
 * Event names are "domain:action" (ticket:sold, auth:login, system:error ...). See docs/EVENT_DRIVEN_DOCUMENTATION.md.
 */
export class EventBus {
  #listeners = new Map();
  #observers = new Set();
  #onError;

  constructor({ onError } = {}) {
    this.#onError = onError;
  }

  on(name, handler) {
    if (typeof handler !== 'function') throw new TypeError(`Listener for "${name}" must be a function`);
    let set = this.#listeners.get(name);
    if (!set) this.#listeners.set(name, (set = new Map()));
    if (!set.has(handler)) set.set(handler, { handler, once: false });
    return () => this.off(name, handler);
  }

  once(name, handler) {
    if (typeof handler !== 'function') throw new TypeError(`Listener for "${name}" must be a function`);
    let set = this.#listeners.get(name);
    if (!set) this.#listeners.set(name, (set = new Map()));
    if (!set.has(handler)) set.set(handler, { handler, once: true });
    return () => this.off(name, handler);
  }

  off(name, handler) {
    const set = this.#listeners.get(name);
    if (!set) return false;
    const removed = set.delete(handler);
    if (set.size === 0) this.#listeners.delete(name);
    return removed;
  }

  emit(name, data) {
    const set = this.#listeners.get(name);
    let called = 0;
    let failed = 0;
    if (set) {
      for (const entry of [...set.values()]) {         // copy: listeners may subscribe/unsubscribe while running
        if (entry.once) this.off(name, entry.handler);
        called++;
        try {
          const result = entry.handler(data, name);
          if (result && typeof result.then === 'function') {
            // Promise.resolve() also adopts "thenables" that have no .catch (e.g. SweetAlert2's return value).
            Promise.resolve(result).catch((err) => this.#report(err, name, entry.handler));
          }
        } catch (err) {
          failed++;
          this.#report(err, name, entry.handler);
        }
      }
    }
    const info = { name, data, called, failed, at: new Date() };
    for (const fn of this.#observers) {
      try { fn(info); } catch (_) { /* observers must never break dispatching */ }
    }
    return info;
  }

  observe(fn) {
    this.#observers.add(fn);
    return () => this.#observers.delete(fn);
  }

  listenerCount(name) {
    return this.#listeners.get(name)?.size ?? 0;
  }

  #report(error, name, handler) {
    if (this.#onError) {
      try { this.#onError(error, name, handler); return; } catch (_) { /* fall through */ }
    }
    console.error(`[EventBus] listener for "${name}" failed:`, error);
  }
}
