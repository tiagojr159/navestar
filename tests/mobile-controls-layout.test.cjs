const assert = require('node:assert/strict');
const { test } = require('node:test');
const { normalizeDeadzone, normalizeLayout } = require('../js/game/ui/MobileControlLayout.js');

test('mobile control layout clamps stored positions and drops malformed values', () => {
  assert.deepEqual(normalizeLayout({
    joystick: { x: -3, y: 2 },
    actions: { x: .72, y: .78 },
    invalid: { x: 'left', y: .5 },
    empty: null
  }), {
    joystick: { x: .04, y: .95 },
    actions: { x: .72, y: .78 }
  });
});

test('analog deadzone stays within the supported calibration range', () => {
  assert.equal(normalizeDeadzone(.17), .17);
  assert.equal(normalizeDeadzone(-1), 0);
  assert.equal(normalizeDeadzone(1), .35);
  assert.equal(normalizeDeadzone(null), .1);
  assert.equal(normalizeDeadzone('invalid'), .1);
});
