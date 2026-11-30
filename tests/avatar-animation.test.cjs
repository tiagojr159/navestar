const assert = require('node:assert/strict');
const { test } = require('node:test');

test('avatar gait bends knees and preserves each rig scale', async () => {
  const { animateAvatar } = await import('../js/game/characters/AvatarAnimation.js');
  const part = () => ({ rotation: { x: 0, z: 0 } });
  const model = {
    visual: { position: { y: 0 }, rotation: { z: 0 }, scale: { y: 1.05 } },
    arms: [-1, 1].map(s => ({ part: part(), s })),
    legs: [-1, 1].map(s => ({ part: part(), s })),
    knees: [-1, 1].map(s => ({ part: part(), s })),
  };
  let time = 0;
  let maxKneeBend = 0;
  for (let i = 0; i < 120; i++) {
    time += 1 / 60;
    animateAvatar(model, 1.6, 1 / 60, time, .2);
    maxKneeBend = Math.max(maxKneeBend, ...model.knees.map(({ part: knee }) => knee.rotation.x));
  }
  assert.ok(maxKneeBend > .05, 'the backward-moving lower leg bends at the knee');
  assert.ok(model.knees.every(({ part: knee }) => knee.rotation.x >= 0 && knee.rotation.x <= .4));
  assert.ok(Math.abs(model.visual.scale.y - 1.05) < .0001, 'moving animation does not overwrite species scale');

  for (let i = 0; i < 120; i++) {
    time += 1 / 60;
    animateAvatar(model, 0, 1 / 60, time);
  }
  assert.ok(Math.abs(model.visual.scale.y - 1.05) < .0032, 'idle breathing stays subtle and does not accumulate');
});

test('seated breathing does not accumulate scale across frames', async () => {
  const { animateSeatedPilot } = await import('../js/game/characters/AvatarAnimation.js');
  const model = { visual: { position: { y: 0 }, scale: { y: 1.08 } }, arms: [] };
  for (let frame = 0; frame < 1000; frame++) animateSeatedPilot(model, frame / 60);
  assert.ok(Math.abs(model.visual.scale.y - 1.08) <= .0022);
});
