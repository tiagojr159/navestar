/* Shared, frame-rate independent flight and aiming calculations. */
(function (root) {
  'use strict';
  const clamp = (n, a, b) => Math.max(a, Math.min(b, n));
  const weapons = Object.freeze({
    pulse: { interval: 180, range: 25000, color: '#75edff' },
    ion: { interval: 320, range: 25000, color: '#a6afff' },
    heavy: { interval: 650, range: 25000, color: '#ffb474' },
    singularity: { interval: 1100, range: 25000, color: '#eb9aff' }
  });
  const handling = Object.freeze({
    explorer: { acceleration: 24, turn: 1.65, strafe: 13 },
    prospector: { acceleration: 21, turn: 1.5, strafe: 11 },
    scout: { acceleration: 27, turn: 1.85, strafe: 15 },
    attack: { acceleration: 29, turn: 2, strafe: 16 },
    freighter: { acceleration: 16, turn: 1.12, strafe: 8 }
  });
  function forward(yaw) {
    return { x: Math.sin(yaw), y: 0, z: -Math.cos(yaw) };
  }
  function deadzone(value, size = .1) {
    return Math.abs(value) <= size ? 0 : Math.sign(value) * clamp((Math.abs(value) - size) / (1 - size), 0, 1);
  }
  function aim(origin, direction, target, radius = 45, assist = .045, range = 25000) {
    const x = target.x - origin.x, z = target.z - origin.z;
    const distance = Math.hypot(x, z), depth = x * direction.x + z * direction.z;
    const miss = Math.sqrt(Math.max(0, distance * distance - depth * depth));
    return { distance, depth, miss, hit: depth > 0 && distance <= range && miss <= radius + depth * assist };
  }
  function step(state, input, seconds) {
    const ship = handling[input.shipClass] ?? handling.explorer;
    const dt = clamp(seconds, 0, .05), steering = 1 - Math.exp(-(input.assist === false ? 5 : 12) * dt);
    state.turn += (clamp(input.yaw, -1, 1) - state.turn) * steering;
    state.lift = 0;
    if (state.boost <= 0) state.boostLocked = true;
    if (state.boost >= 25) state.boostLocked = false;
    const boosting = input.boost && !state.boostLocked && state.boost > 0 && input.fuel;
    state.boost = clamp(state.boost + (boosting ? -30 : 17) * dt, 0, 100);
    const cap = input.fuel ? (boosting ? 50 : 30) : .35;
    if (input.brake) state.speed = Math.max(0, state.speed - 65 * dt);
    else if (input.throttle) state.speed = clamp(state.speed + input.throttle * (input.throttle < 0 ? 24 : ship.acceleration) * dt, 0, cap);
    else if (state.speed > cap) state.speed = Math.max(cap, state.speed - 20 * dt);
    if (boosting && !input.brake) state.speed = Math.min(cap, state.speed + 36 * dt);
    // Lower turn rate at boost speed makes braking useful in a dogfight.
    const rate = ship.turn * (boosting ? .65 : 1);
    const yaw = state.yaw + state.turn * rate * dt;
    state.yaw = Math.atan2(Math.sin(yaw), Math.cos(yaw));
    state.pitch = 0;
    const dir = forward(state.yaw);
    const lateralSpeed = clamp(input.strafe, -1, 1) * (input.fuel ? ship.strafe : .2);
    state.strafe = input.assist === false
      ? (state.strafe || 0) + (lateralSpeed - (state.strafe || 0)) * (1 - Math.exp(-3 * dt))
      : lateralSpeed;
    const strafe = input.brake ? 0 : state.strafe;
    return { x: (dir.x * state.speed + Math.cos(state.yaw) * strafe) * 60 * dt,
      y: 0,
      z: (dir.z * state.speed + Math.sin(state.yaw) * strafe) * 60 * dt, boosting };
  }
  const api = { clamp, weapons, forward, deadzone, aim, step };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.NaveStarFlight = api;
})(typeof window !== 'undefined' ? window : globalThis);
