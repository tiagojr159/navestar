const test = require('node:test');
const assert = require('node:assert/strict');

test('flight input manager merges devices into one planar contract and clears blocked contexts', () => {
  const InputManager = require('../js/game/adapters/InputManager.js');
  const input = new InputManager();
  input.press('KeyW');
  input.press('ArrowLeft');
  input.press('KeyQ');
  input.press('boost:pointer-4');
  input.setStick(.2, 0);
  input.pulse('interact');
  input.pulse('targetNext');
  const triggers = new Map([['space', 0], ['weapon-2', 1]]);
  const sample = input.sample({ profile: 'arcade', triggers, deadzone: value => value });
  assert.deepEqual(sample, {
    throttle: 1, yaw: -.8, strafe: -1, brake: false, boost: true,
    weaponGroups: [0, 1], firePrimary: true, fireSecondary: true, interact: true, targetNext: true
  });

  const next = input.sample({ profile: 'arcade', deadzone: value => value });
  assert.equal(next.interact, false);
  assert.equal(next.targetNext, false);
  input.setContext('CHAT');
  assert.deepEqual(input.sample(), InputManager.neutral());
  assert.equal(input.held.size, 0);
});

test('gamepad axes and buttons use the same flight contract and require neutral after a blocked context', () => {
  const InputManager = require('../js/game/adapters/InputManager.js');
  const buttons = Array.from({ length: 14 }, () => ({ pressed: false, value: 0 }));
  const gamepad = { connected: true, axes: [-.65, -.3], buttons };
  const input = new InputManager({ getGamepads: () => [gamepad] });
  buttons[0].pressed = true;
  buttons[2].pressed = true;
  buttons[5].pressed = true;
  buttons[12].pressed = true;

  const sample = input.sample({ deadzone: value => value });
  assert.deepEqual(sample, {
    throttle: .3, yaw: -.65, strafe: 1, brake: false, boost: true,
    weaponGroups: [0], firePrimary: true, fireSecondary: false,
    interact: false, targetNext: true
  });
  assert.equal(input.sample({ deadzone: value => value }).targetNext, false, 'D-pad actions only fire on the press edge.');

  buttons[13].pressed = true;
  assert.equal(input.sample({ consumeActions: false }).interact, true);
  assert.equal(input.sample().interact, true, 'Render polling preserves the action for physics.');
  assert.equal(input.sample().interact, false);

  input.setContext('CHAT');
  input.sample();
  input.setContext('FLIGHT');
  assert.deepEqual(input.sample({ deadzone: value => value }), InputManager.neutral(), 'A held gamepad cannot resume flight after leaving chat.');
  for (const button of buttons) button.pressed = false;
  gamepad.axes = [0, 0];
  input.sample({ deadzone: value => value });
  buttons[0].pressed = true;
  assert.equal(input.sample().firePrimary, true, 'Gamepad input resumes after returning to neutral.');
});

test('event bus supports isolated channels, one-shot listeners and unsubscribe', async () => {
  const { EventBus } = await import('../js/game/core/EventBus.js');
  const events = new EventBus();
  const seen = [];
  const stop = events.on('flight', value => seen.push('active:' + value));
  events.once('flight', value => seen.push('once:' + value));
  events.on('market', value => seen.push('market:' + value));

  assert.equal(events.emit('flight', 1), 2);
  stop();
  stop();
  assert.equal(events.emit('flight', 2), 0);
  assert.equal(events.emit('market', 'open'), 1);
  assert.deepEqual(seen, ['active:1', 'once:1', 'market:open']);
  events.clear('market');
  assert.equal(events.emit('market', 'closed'), 0);
  events.on('flight', value => seen.push('last:' + value));
  events.clear();
  assert.equal(events.emit('flight', 3), 0);
});

test('game state manager publishes ordered transitions and ignores repeated states', async () => {
  const { GameStateManager } = await import('../js/game/core/GameStateManager.js?v=20261129-state1');
  const { EventBus } = await import('../js/game/core/EventBus.js');
  const events = new EventBus();
  const seen = [];
  events.on('state:exit', event => seen.push('exit:' + event.state));
  events.on('state:enter', event => seen.push('enter:' + event.state));
  events.on('state:change', event => seen.push(event.previous + '>' + event.current));
  const state = new GameStateManager({ events });

  assert.equal(state.value, 'FLIGHT');
  assert.equal(state.transition('FLIGHT'), null);
  assert.deepEqual(state.transition('DOCKING', { station: 'luna-base' }), {
    station: 'luna-base', previous: 'FLIGHT', current: 'DOCKING', sequence: 1
  });
  assert.equal(state.isStable, false);
  assert.equal(state.transition('DOCKED').current, 'DOCKED');
  assert.equal(state.isStable, true);
  assert.deepEqual(seen, [
    'exit:FLIGHT', 'enter:DOCKING', 'FLIGHT>DOCKING',
    'exit:DOCKING', 'enter:DOCKED', 'DOCKING>DOCKED'
  ]);
  assert.throws(() => state.transition('UNKNOWN'), RangeError);
});

test('resource manager releases listeners and graphics in reverse order, including late resources', async () => {
  const { ResourceManager } = await import('../js/game/core/ResourceManager.js');
  const events = [];
  const errors = [];
  const resources = new ResourceManager(error => errors.push(error));
  const target = new EventTarget();
  let calls = 0;
  resources.listen(target, 'tick', () => calls++);
  resources.add({ dispose: () => events.push('renderer') });
  resources.add(() => events.push('last'));
  target.dispatchEvent(new Event('tick'));
  assert.equal(calls, 1);

  resources.dispose();
  resources.dispose();
  target.dispatchEvent(new Event('tick'));
  assert.deepEqual(events, ['last', 'renderer']);
  assert.equal(calls, 1);
  assert.equal(errors.length, 0);

  resources.add({ dispose: () => events.push('late') });
  assert.deepEqual(events, ['last', 'renderer', 'late']);
});

test('resource manager continues cleanup after a disposer throws', async () => {
  const { ResourceManager } = await import('../js/game/core/ResourceManager.js');
  const events = [];
  const errors = [];
  const resources = new ResourceManager(error => errors.push(error));
  resources.add(() => events.push('finished'));
  resources.add(() => { throw new Error('dispose failed'); });
  resources.dispose();
  assert.deepEqual(events, ['finished']);
  assert.equal(errors.length, 1);
});

test('fixed steps clamp long frames, and visibility resets simulation time', async () => {
  const { GameLoop } = await import('../js/game/core/GameLoop.js');
  const document = new EventTarget();
  let nextFrame;
  global.document = document;
  global.requestAnimationFrame = callback => { nextFrame = callback; return 1; };
  global.cancelAnimationFrame = () => { nextFrame = null; };
  const steps = [];
  const frames = [];
  const loop = new GameLoop({
    update: dt => steps.push(dt),
    render: (time, alpha) => frames.push({ time, alpha })
  });
  try {
    loop.start();
    nextFrame(1000);
    nextFrame(1025);
    assert.deepEqual(steps, [1 / 60]);
    assert.ok(Math.abs(frames.at(-1).alpha - .5) < 1e-9);
    nextFrame(1600);
    assert.equal(steps.length, 7);
    document.hidden = true;
    nextFrame(10000);
    assert.equal(steps.length, 7);
    document.hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    nextFrame(15000);
    assert.equal(steps.length, 7);
    loop.stop();
    assert.equal(nextFrame, null);
  } finally {
    loop.stop();
    delete global.document;
    delete global.requestAnimationFrame;
    delete global.cancelAnimationFrame;
  }
});

test('swept collision stops high-speed travel and permits departure from inside a station', async () => {
  const { PlanarCollision } = await import('../js/game/world/PlanarCollision.js');
  const planet = { x: 0, z: -4000, r: 750 };
  const station = { x: 0, z: 20, r: 50 };
  const collision = new PlanarCollision([planet, station], {
    radiusFor: body => body.r, isActive: () => true
  });
  const hit = collision.firstHit({ x: 0, z: 0 }, { x: 0, z: -10000 });
  assert.equal(hit.body, planet);
  assert.equal(hit.time, .325);
  assert.equal(collision.firstHit({ x: 0, z: 0 }, { x: 0, z: 30 }).time, 0);
});

test('route chooses a planar waypoint with clearance ahead of an obstruction', async () => {
  const { PlanarCollision } = await import('../js/game/world/PlanarCollision.js');
  const { PlanarRoute } = await import('../js/game/world/PlanarRoute.js');
  const obstacle = { x: 0, z: -300, r: 90 };
  const collision = new PlanarCollision([obstacle], {
    radiusFor: body => body.r, isActive: () => true
  });
  const route = new PlanarRoute(collision);
  const start = { x: 0, z: 0 }, end = { id: 'destination', x: 0, z: -1200 };
  const waypoint = route.steeringTarget(start, end, 150);
  assert.notEqual(waypoint.x, 0);
  assert.equal(collision.firstHit(start, waypoint), null);
  assert.equal(route.steeringTarget({ x: 0, z: -15 }, end, 150), waypoint);
});

test('remote display interpolation follows the shortest yaw arc and keeps altitude zero', async () => {
  const { RemoteShipInterpolation } = await import('../js/game/network/RemoteShipInterpolation.js');
  const display = new RemoteShipInterpolation();
  display.accept([{ id: 3, x: 10, y: 0, z: 0, yaw: Math.PI - .2 }], 1000);
  const ship = { id: 3, x: 110, y: 0, z: 30, yaw: -Math.PI + .2 };
  display.accept([ship], 2000);
  const sample = display.sample(ship, 2150);
  assert.equal(sample.x, 60);
  assert.equal(sample.y, 0);
  assert.equal(sample.z, 15);
  assert.ok(Math.abs(sample.yaw - Math.PI) < 1e-9);
  assert.equal(ship.x, 110);
  assert.equal(display.sample(ship, 2300), ship);
  display.accept([], 2400);
  assert.equal(display.tracks.size, 0);
});
