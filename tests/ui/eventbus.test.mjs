import assert from 'node:assert/strict';
import { EventBus } from '../../assets/js/core/eventbus.js';
let pass = 0;
const t = (name, fn) => { try { fn(); pass++; console.log('  PASS ', name); } catch (e) { console.log('  FAIL ', name, e.message); process.exitCode = 1; } };
console.log('== EventBus');
t('multiple listeners run in registration order with the same payload', () => {
  const bus = new EventBus(); const seen = [];
  bus.on('ticket:sold', (d) => seen.push(['a', d.seat])); bus.on('ticket:sold', (d) => seen.push(['b', d.seat])); bus.on('ticket:sold', (d) => seen.push(['c', d.seat]));
  const info = bus.emit('ticket:sold', { seat: 'VIP1-R01-S01' });
  assert.deepEqual(seen, [['a', 'VIP1-R01-S01'], ['b', 'VIP1-R01-S01'], ['c', 'VIP1-R01-S01']]); assert.equal(info.called, 3);
});
t('a throwing listener does not stop the others and is reported', () => {
  const errs = []; const bus = new EventBus({ onError: (e, n) => errs.push([e.message, n]) }); let after = false;
  bus.on('x', () => { throw new Error('boom'); }); bus.on('x', () => { after = true; });
  const info = bus.emit('x', {});
  assert.equal(after, true); assert.equal(info.failed, 1); assert.deepEqual(errs, [['boom', 'x']]);
});
t('same handler subscribed twice runs once (no duplicate subscriptions)', () => {
  const bus = new EventBus(); let n = 0; const h = () => n++; bus.on('z', h); bus.on('z', h); bus.emit('z'); assert.equal(n, 1); assert.equal(bus.listenerCount('z'), 1);
});
t('once() fires a single time', () => { const bus = new EventBus(); let n = 0; bus.once('o', () => n++); bus.emit('o'); bus.emit('o'); assert.equal(n, 1); assert.equal(bus.listenerCount('o'), 0); });
t('off() and the returned unsubscribe function remove listeners', () => {
  const bus = new EventBus(); let n = 0; const h = () => n++; const un = bus.on('p', h); bus.emit('p'); un(); bus.emit('p'); assert.equal(n, 1);
  bus.on('q', h); assert.equal(bus.off('q', h), true); bus.emit('q'); assert.equal(n, 1);
});
t('listener may unsubscribe itself while emitting without skipping others', () => {
  const bus = new EventBus(); const seen = []; const a = () => { seen.push('a'); bus.off('r', a); }; bus.on('r', a); bus.on('r', () => seen.push('b')); bus.emit('r'); assert.deepEqual(seen, ['a', 'b']);
});
t('emit with no listeners is harmless and observers see it', () => { const bus = new EventBus(); let o; bus.observe((i) => { o = i; }); const r = bus.emit('none', 1); assert.equal(r.called, 0); assert.equal(o.name, 'none'); });
t('a throwing observer cannot break emit', () => { const bus = new EventBus(); bus.observe(() => { throw new Error('obs'); }); assert.doesNotThrow(() => bus.emit('k')); });
t('a thenable without .catch (like SweetAlert2) is handled safely', () => { const bus = new EventBus(); bus.on('th', () => ({ then() {} })); assert.equal(bus.emit('th').failed, 0); });
t('non-function listener is rejected', () => { assert.throws(() => new EventBus().on('a', 'nope'), TypeError); });
{
  const errs = []; const bus = new EventBus({ onError: (e) => errs.push(e.message) });
  bus.on('y', async () => { throw new Error('async-boom'); }); bus.emit('y'); await new Promise((r) => setTimeout(r, 10));
  try { assert.deepEqual(errs, ['async-boom']); pass++; console.log('  PASS  rejecting async listener is reported, does not throw'); } catch (e) { console.log('  FAIL  async listener', e.message); process.exitCode = 1; }
}
console.log(`\nEventBus tests done (${pass} passed)`);
