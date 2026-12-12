/**
 * UI smoke test: bundles the real browser code, runs it in jsdom against a LIVE PHP + MariaDB server,
 * and drives it with DOM events (login -> sell -> check-in -> logout). Requires tests/run_ui_tests.sh.
 */
import { JSDOM } from 'jsdom';
import { build } from 'esbuild';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const BASE = process.env.TEST_BASE || 'http://127.0.0.1:8099';
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const swalSrc = fs.readFileSync(path.join(root, 'assets/vendor/sweetalert2.all.min.js'), 'utf8');
let pass = 0, fail = 0;
const ok = (c, n, d = '') => { if (c) { pass++; console.log('  PASS ', n); } else { fail++; console.log('  FAIL ', n, d); } };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function until(fn, ms = 6000) { const t = Date.now(); while (Date.now() - t < ms) { try { const v = fn(); if (v) return v; } catch (_) {} await sleep(40); } return null; }

const bundle = async (entry) => (await build({ entryPoints: [path.join(root, entry)], bundle: true, format: 'iife', write: false, platform: 'browser' })).outputFiles[0].text;
const [loginJs, appJs] = await Promise.all([bundle('assets/js/login.js'), bundle('assets/js/app.js')]);

let jar = '';
async function http(url, init = {}) {
  const r = await fetch(new URL(url, BASE), { ...init, headers: { ...(init.headers || {}), ...(jar ? { Cookie: jar } : {}) }, redirect: 'manual' });
  const sc = r.headers.getSetCookie?.() || [];
  for (const c of sc) { const kv = c.split(';')[0]; if (kv.startsWith('seat_saver_sid=') && !kv.endsWith('=')) jar = kv; }
  return r;
}
async function page(urlPath) {
  const res = await http(urlPath);
  const html = await res.text();
  const dom = new JSDOM(html, { url: BASE + '/' + urlPath, runScripts: 'outside-only', pretendToBeVisual: true });
  const w = dom.window;
  w.scrollTo = () => {}; w.CSS = { escape: (s) => s };
  w.fetch = (u, init = {}) => http(new URL(u, w.location.href).href, init);
  w.eval(swalSrc);
  const assigned = [];
  w.__assigned = assigned;
  return { w, doc: w.document, html, status: res.status, loc: res.headers.get('location') };
}
const click = (w, el) => el.dispatchEvent(new w.MouseEvent('click', { bubbles: true, cancelable: true }));
const swalVisible = (w) => w.document.querySelector('.swal2-popup');

console.log('== UI smoke test (jsdom + real server)');
// ---------- prep data through the API as admin
let r = await http('/login.php'); let html = await r.text();
let csrf = html.match(/name="csrf-token" content="([a-f0-9]+)"/)[1];
r = await http('/api/auth/login.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ username: 'admin', password: process.env.TEST_ADMIN_PASSWORD }) });
csrf = (await r.json()).data.csrf_token;
const post = async (p, b) => (await http(p, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(b) })).json();
const ev = (await post('/api/events/create.php', { event_name: 'UI Smoke Concert', event_date: '2027-08-08', start_time: '19:00' })).data.event;
await post('/api/auth/logout.php', {});
jar = '';

// ---------- 1. unauthenticated dashboard redirects to login
let p = await page('dashboard.php');
ok(p.status === 302 && /login\.php/.test(p.loc || ''), 'dashboard without a session redirects to login.php');

// ---------- 2. login via the real login.js (no page reload, SweetAlert feedback)
p = await page('login.php');
p.w.eval(loginJs);
ok(!!p.doc.querySelector('#login-form'), 'login form rendered');
p.doc.querySelector('#toggle-password').click();
ok(p.doc.querySelector('#password').type === 'text', 'password visibility toggle works');
p.doc.querySelector('#username').value = 'admin'; p.doc.querySelector('#password').value = 'wrong-password-1';
p.doc.querySelector('#login-form').dispatchEvent(new p.w.Event('submit', { bubbles: true, cancelable: true }));
let pop = await until(() => { const t = p.doc.querySelector('.swal2-title'); return t && /Sign-in failed/.test(t.textContent) ? t : null; });
ok(!!pop, 'wrong password shows a SweetAlert error (no reload)');
ok(/Invalid username or password/.test(p.doc.querySelector('.swal2-html-container')?.textContent || ''), 'error text is the generic message');
p.w.Swal.close(); await sleep(100);
p.doc.querySelector('#password').value = process.env.TEST_ADMIN_PASSWORD;
p.doc.querySelector('#login-form').dispatchEvent(new p.w.Event('submit', { bubbles: true, cancelable: true }));
pop = await until(() => { const t = p.doc.querySelector('.swal2-title'); return t && /Welcome/.test(t.textContent) ? t : null; });
ok(!!pop, 'valid login shows SweetAlert success after server confirmation (auth:login listener)');

// ---------- 3. dashboard boots, everything from the database
p = await page('dashboard.php');
ok(p.status === 200, 'dashboard loads with a session');
const errors = []; p.w.addEventListener('error', (e) => errors.push(e.message));
p.w.eval(appJs);
const kp = await until(() => p.doc.querySelectorAll('#kpis .kpi strong').length === 6 && /15,000/.test(p.doc.querySelector('#kpis').textContent) ? p.doc.querySelector('#kpis') : null);
ok(!!kp, 'six KPI cards rendered; capacity = 15,000 from SQL');
ok(p.doc.querySelector('#event-select').selectedOptions[0]?.textContent.includes('UI Smoke Concert'), 'concert selector populated from the API');
ok(p.doc.querySelectorAll('#availability .bar-row').length === 7, 'availability shows all 7 ticket categories');
ok(p.doc.querySelectorAll('[data-nav]').length === 6, 'admin sees all 6 navigation items');
ok(p.doc.querySelector('#hero').textContent.includes('UI Smoke Concert'), 'hero shows the active concert');

// ---------- 4. sell a ticket through the UI
p.w.location.hash = '#seats';
const sec = await until(() => p.doc.querySelector('#arena-map [data-cat="vip1"]'));
ok(!!sec, 'arena map rendered with VIP 1 section');
click(p.w, sec);
const chips = await until(() => p.doc.querySelectorAll('#seat-grid .chip-s').length === 100 ? p.doc.querySelectorAll('#seat-grid .chip-s') : null);
ok(!!chips, 'seat grid loads one page of 100 seats (not 1,000 DOM nodes)');
click(p.w, chips[0]);
const sellBtn = await until(() => p.doc.querySelector('#seat-detail [data-do="sell"]'));
ok(!!sellBtn, 'selecting a free seat offers "Sell ticket"');
p.doc.querySelector('#buyer-name').value = 'Ana Santos';
click(p.w, sellBtn);
const confirmBtn = await until(() => p.doc.querySelector('.swal2-confirm'));
ok(!!confirmBtn && /Sell this ticket/.test(p.doc.querySelector('.swal2-title').textContent), 'a SweetAlert confirmation appears before the sale');
ok(p.doc.querySelector('#kpis').textContent.includes('Tickets sold0') || /Tickets sold\s*0/.test(p.doc.querySelector('#kpis').textContent), 'nothing is marked sold before the server confirms');
click(p.w, confirmBtn);
const sold = await until(() => p.doc.querySelector('#seat-grid .chip-s.sold'));
ok(!!sold, 'seat chip turns "sold" after the server confirmed (ticket:sold -> updateAvailability)');
ok(/Tickets sold\s*1/.test(p.doc.querySelector('#kpis').textContent), 'KPI Tickets sold = 1 (updateRevenue)');
ok(p.doc.querySelector('#kpis').textContent.includes('₱4,100'), 'KPI Total revenue = ₱4,100');
ok(/ticket:sold/.test(p.doc.querySelector('#activity').textContent), 'activity feed shows the sale (recordActivity)');
const trace = p.doc.querySelector('#trace').textContent;
ok(/ticket:sold/.test(trace) && /7 listeners/.test(trace), 'event monitor: ticket:sold dispatched to 7 listeners');
ok(!!p.doc.querySelector('.swal2-toast'), 'success toast shown (showNotification)');
ok(/Ana Santos|sold/i.test(p.doc.querySelector('#seat-detail').textContent), 'detail panel reflects the sold ticket');
const vipAvail = p.doc.querySelector('#arena-map [data-cat="vip1"] span').textContent;
ok(/999 available/.test(vipAvail), 'arena map availability updated: VIP 1 has 999 available');

// ---------- 5. conflict: another user takes a seat; our UI gets 409 and re-syncs
const seat2 = [...p.doc.querySelectorAll('#seat-grid .chip-s.available')][0];
const seatId = Number(seat2.dataset.seat);
csrf = (await (await http('/api/auth/session.php')).json()).data.csrf_token;      // token of the current browser session
const other = await post('/api/tickets/sell.php', { event_id: ev.id, seat_id: seatId });   // "someone else" sells it first
ok(other.success === true, 'setup: a second user sold that seat first');
click(p.w, seat2);
click(p.w, await until(() => p.doc.querySelector('#seat-detail [data-do="sell"]')));
click(p.w, await until(() => p.doc.querySelector('.swal2-confirm')));
const conflict = await until(() => { const t = p.doc.querySelector('.swal2-title'); return t && /Action not possible/.test(t.textContent) ? t : null; });
ok(!!conflict, 'selling an already-sold seat shows an error dialog (409), not a success message', 'title=' + (p.doc.querySelector('.swal2-title')?.textContent) + ' body=' + (p.doc.querySelector('.swal2-html-container')?.textContent));
p.w.Swal.close();
ok(await until(() => p.doc.querySelector(`#seat-grid [data-seat="${seatId}"].sold`)), 'after the conflict the screen re-syncs and shows that seat as sold');

// ---------- 6. start concert, check in via ticket number
p.w.location.hash = '#overview'; await sleep(100);
click(p.w, p.doc.querySelector('#hero [data-act="start"]'));
click(p.w, await until(() => p.doc.querySelector('.swal2-confirm')));
ok(await until(() => /live/i.test(p.doc.querySelector('#top-status').textContent)), 'starting the concert updates the status pill (event:started)');
p.w.Swal.close();
p.w.location.hash = '#tickets';
const row = await until(() => p.doc.querySelector('#tk-body [data-do="checkin"]'));
ok(!!row, 'ticket register shows a Check-in button once the concert is live');
click(p.w, row);
click(p.w, await until(() => p.doc.querySelector('.swal2-confirm')));
ok(await until(() => /Checked in/.test(p.doc.querySelector('#tk-body').textContent)), 'ticket row becomes "Checked in" after server confirmation');
p.w.location.hash = '#overview';
ok(await until(() => /Checked in\s*1/.test(p.doc.querySelector('#kpis').textContent)), 'Checked-in KPI = 1');
ok(errors.length === 0, 'no uncaught JavaScript errors in the dashboard', errors.join('|'));

// ---------- 6b. concerts, staff and reports views
p.w.location.hash = '#concerts';
ok(await until(() => p.doc.querySelectorAll('#ev-body tr').length >= 1 && /UI Smoke Concert/.test(p.doc.querySelector('#ev-body').textContent)), 'Concerts view lists concerts from the API');
ok(await until(() => p.doc.querySelectorAll('#cat-body tr').length === 7), 'Concerts view lists the 7 ticket categories with prices');
click(p.w, p.doc.querySelector('#new-event'));
const evForm = await until(() => p.doc.querySelector('.swal2-popup input[name="event_name"]'));
ok(!!evForm, 'New concert button opens the form dialog');
p.doc.querySelector('input[name="event_name"]').value = 'Created From UI';
p.doc.querySelector('input[name="event_date"]').value = '2027-09-09';
click(p.w, p.doc.querySelector('.swal2-confirm'));
ok(await until(() => /Created From UI/.test(p.doc.querySelector('#ev-body').textContent)), 'submitting the form creates the concert and lists it (event:created)');
p.w.Swal.close();
p.w.location.hash = '#overview'; await sleep(100);
click(p.w, p.doc.querySelector('#hero [data-act="new-event"]') || p.doc.createElement('i'));
p.w.location.hash = '#staff';
ok(await until(() => /Test Admin/.test(p.doc.querySelector('#st-body').textContent)), 'Staff view lists accounts (admin only)');
p.w.location.hash = '#reports';
ok(await until(() => /Ticket sales|Tickets sold/.test(p.doc.querySelector('#report-out').textContent) && /₱8,200/.test(p.doc.querySelector('#report-out').textContent)), 'Reports view renders the sales report with real revenue (₱4,100 x 2)');
click(p.w, p.doc.querySelector('#report-tabs [data-report="attendance"]'));
ok(await until(() => /Attendance|Checked in/.test(p.doc.querySelector('#report-out').textContent) && /Gate scans/.test(p.doc.querySelector('#report-out').textContent)), 'Attendance report renders');
click(p.w, p.doc.querySelector('#new-staff'));
ok(await until(() => p.doc.querySelector('.swal2-popup input[name="username"]')), 'New-staff form opens in a SweetAlert dialog');
p.w.Swal.close();

// ---------- 7. logout with confirmation
click(p.w, p.doc.querySelector('#logout-btn'));
const cancelBtn = await until(() => p.doc.querySelector('.swal2-cancel'));
ok(!!cancelBtn && /Sign out/.test(p.doc.querySelector('.swal2-title').textContent), 'logout asks for confirmation first');
click(p.w, cancelBtn); await sleep(300);
ok((await http('/api/auth/session.php')).status === 200, 'Cancel keeps the session alive');
click(p.w, p.doc.querySelector('#logout-btn'));
click(p.w, await until(() => p.doc.querySelector('.swal2-confirm')));
ok(await until(() => { const t = p.doc.querySelector('.swal2-title'); return t && /Signed out/.test(t.textContent); }), 'Confirm -> protected POST -> "Signed out" feedback (auth:logout)');
ok((await http('/api/auth/session.php')).status === 401, 'session is destroyed on the server after logout');

console.log(`\nRESULT: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
