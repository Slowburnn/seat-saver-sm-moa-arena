/** Single in-memory UI state. The database remains the source of truth; this is only a cache of what the server last said. */
const boot = JSON.parse(document.getElementById('boot').textContent);

export const state = {
  user: boot.user,
  perms: new Set(boot.permissions),
  pollSeconds: boot.poll_seconds || 15,
  categories: [],
  events: [],
  eventId: null,
  stats: null,
  version: null,
  seatFilter: { category: 'vip1', status: '', q: '', page: 1 },
  seats: null,
  selectedSeat: null,
  tkFilter: { status: '', category: '', q: '', page: 1 },
  activity: [],
  trace: [],
  mutations: 0,        // incremented after every confirmed write; lets polling discard responses that started before a write
  view: 'overview',
};

export const can = (permission) => state.perms.has(permission);
export const currentEvent = () => state.stats?.event ?? state.events.find((e) => e.id === state.eventId) ?? null;
export const eventOpen = () => { const e = currentEvent(); return !!e && e.status !== 'ended' && !e.is_archived; };

export const STATUS_LABEL = { available: 'Available', reserved: 'Reserved', sold: 'Sold', checked_in: 'Checked in', released: 'Released', scheduled: 'Scheduled', live: 'Live', ended: 'Ended', active: 'Active', inactive: 'Inactive' };
export const badge = (s) => `<span class="badge st-${s}">${STATUS_LABEL[s] || s}</span>`;

export function remember(key, value) { try { sessionStorage.setItem(`ss:${key}`, String(value)); } catch (_) { /* storage may be unavailable */ } }
export function recall(key) { try { return sessionStorage.getItem(`ss:${key}`); } catch (_) { return null; } }
