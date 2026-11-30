const test = require('node:test');
const assert = require('node:assert/strict');
const { ammoSalePayout } = require('../js/market-quotes.js');

test('ammunition sale quote matches the server payout per round', () => {
  assert.equal(ammoSalePayout(0), 0);
  assert.equal(ammoSalePayout(1), 0);
  assert.equal(ammoSalePayout(30), 15);
  assert.equal(ammoSalePayout(80), 40);
  assert.equal(ammoSalePayout(91), 45);
  assert.equal(ammoSalePayout(-4), 0);
  assert.equal(ammoSalePayout('invalid'), 0);
});
