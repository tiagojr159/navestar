const test = require('node:test');
const assert = require('node:assert/strict');

test('flight tutorial has ten actionable steps for desktop and mobile controls', async () => {
  const { FLIGHT_TUTORIAL_STEPS } = await import('../js/game/ui/FlightTutorial.js');
  assert.equal(FLIGHT_TUTORIAL_STEPS.length, 10);
  const state = { speed: 0, yaw: 0, target: null, boost: 100, mining: false, stationSelected: false, docked: false, sales: 0 };
  const actions = [
    { speed: 3 }, { speed: -2 }, { yaw: .3 }, { target: 'lua' }, { boost: 90 },
    { speed: 0 }, { mining: true }, { stationSelected: true }, { docked: true }, { sales: 1 }
  ];
  for (let i = 0; i < FLIGHT_TUTORIAL_STEPS.length; i++) {
    const [instruction, complete] = FLIGHT_TUTORIAL_STEPS[i];
    assert.ok(instruction.length > 12, `step ${i + 1} explains the action`);
    assert.equal(complete({ ...state, ...actions[i] }, state), true, `step ${i + 1} advances after its action`);
  }
  assert.match(FLIGHT_TUTORIAL_STEPS[0][0], /joystick/i);
  assert.match(FLIGHT_TUTORIAL_STEPS[3][0], /ALVO/);
  assert.match(FLIGHT_TUTORIAL_STEPS[6][0], /MINERAR/);
  const css = require('node:fs').readFileSync(require('node:path').join(__dirname, '../css/flight-combat.css'), 'utf8');
  for (const [step, selector] of [[3, '#mcMenuToggle'], [6, '#mcMine'], [7, '#mcMenuToggle'], [8, '#mcContext'], [9, '#mcMenuToggle']]) {
    assert.match(css, new RegExp(`tutorial-step="${step}"[^\\n]*${selector.replace(/[.*+?^${}()|[\\]\\]/g, '\\$&')}`));
  }
});
