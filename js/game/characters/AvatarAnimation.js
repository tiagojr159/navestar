const gait = new WeakMap();

export function animateAvatar(model, moving, dt, time, turnRate = 0) {
  if (!model) return;
  const speed = typeof moving === 'number' && Number.isFinite(moving)
    ? Math.max(0, Math.min(2.8, moving))
    : moving ? .9 : 0;
  const turn = Math.max(-1, Math.min(1, Number(turnRate) || 0));
  const state = gait.get(model) ?? { blend: 0, run: 0, turn: 0, phase: 0, baseScaleY: model.visual.scale?.y ?? 1 };
  const targetBlend = Math.min(1, speed / .72);
  const targetRun = Math.max(0, Math.min(1, (speed - 1.18) / .9));
  const response = 1 - Math.exp(-9 * dt);
  state.blend += (targetBlend - state.blend) * response;
  state.run += (targetRun - state.run) * response;
  state.turn += (turn - state.turn) * (1 - Math.exp(-12 * dt));
  state.phase += dt * (speed > .025 ? 7 + speed * 4.5 : 1.3);
  gait.set(model, state);
  const { phase, blend, run } = state;
  const wave = Math.sin(phase);
  model.visual.position.y = Math.abs(wave) * .04 * blend + Math.sin(time * 1.9) * .012 * (1 - blend);
  model.visual.scale.y = state.baseScaleY * (1 + Math.sin(time * 1.35) * .003 * (1 - blend));
  model.visual.rotation.z = Math.sin(phase * .5) * .035 * blend - state.turn * .045;
  for (const { part, s } of model.arms) {
    const swing = .45 + run * .2;
    part.rotation.x = -s * wave * swing * blend + Math.sin(time * 1.5 + s) * .025 * (1 - blend);
    part.rotation.z = s * state.turn * .06;
  }
  for (const { part, s } of model.legs) part.rotation.x = s * wave * (.52 + run * .22) * blend;
  for (const { part, s } of model.knees || []) part.rotation.x = Math.max(0, -s * wave) * (.28 + run * .12) * blend;
}

export function animateSeatedPilot(model, time) {
  if (!model) return;
  model.visual.position.y = Math.sin(time * 1.8) * .008;
  if (model.visual.scale) {
    const state = gait.get(model) ?? { baseScaleY: model.visual.scale.y };
    model.visual.scale.y = state.baseScaleY * (1 + Math.sin(time * 1.8) * .002);
    gait.set(model, state);
  }
  for (const { part, s } of model.arms) {
    part.rotation.x = -.72 + Math.sin(time * 2.1 + s) * .10;
    part.rotation.z = s * .16 + Math.sin(time * 1.45 + s) * .045;
  }
}
