const assert = require('node:assert/strict');
const { test } = require('node:test');

test('avatar registry preserves crew identities and maps unknown codes to captain', async () => {
  const { AvatarRegistry, AVATAR_CODES } = await import('../js/game/characters/AvatarRegistry.js');
  const calls = [];
  const registry = new AvatarRegistry((...args) => { calls.push(args); return { index: args[1] }; });

  assert.equal(AVATAR_CODES.length, 10);
  assert.deepEqual(AVATAR_CODES, ['captain','pilot','engineer','medic','security','navigator','scientist','comms','mechanic','cadet']);
  assert.equal(registry.indexForCode('comms'), 7);
  assert.equal(registry.indexForCode('unknown'), 0);
  assert.equal(registry.codeForIndex(9), 'cadet');
  assert.equal(registry.codeForIndex(100), 'captain');
  assert.deepEqual(registry.create({}, 'scientist', {}, {}), { index: 6 });
  assert.equal(calls[0][1], 6);
});
