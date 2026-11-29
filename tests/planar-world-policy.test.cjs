const test = require('node:test');
const assert = require('node:assert/strict');
const policy = require('../js/planar-world-policy.js');
const flight = require('../js/flight-model.js');

test('planar policy normalizes Y and rejects invalid/out-of-range coordinates', () => {
  assert.deepEqual(policy.normalizePosition({ x: 12, y: 900, z: -8 }), { x: 12, y: 0, z: -8 });
  assert.throws(() => policy.normalizePosition({ x: NaN, z: 0 }), TypeError);
  assert.throws(() => policy.normalizePosition({ x: 450001, z: 0 }), TypeError);
  assert.equal(policy.distance({ x: 0, y: 1000, z: 0 }, { x: 3, y: -1000, z: 4 }), 5);
});

test('flight ignores pitch input and remains on XZ plane', () => {
  const ship = { yaw: 0, pitch: 0.8, speed: 10, turn: 0, lift: 0, boost: 100, boostLocked: false };
  const delta = flight.step(ship, { yaw: 0.2, pitch: 1, throttle: 0, strafe: 0, brake: false, boost: false, fuel: true }, 1 / 60);
  assert.equal(ship.pitch, 0);
  assert.equal(delta.y, 0);
  assert.ok(Number.isFinite(delta.x) && Number.isFinite(delta.z));
});
