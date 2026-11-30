(function (root) {
  'use strict';

  const contexts = new Set([
    'FLIGHT', 'COMBAT', 'STATION', 'PASSENGER', 'COPILOT',
    'MARKET', 'CHAT', 'MAP', 'SETTINGS', 'MODAL'
  ]);
  const allowedContexts = new Set(['FLIGHT', 'COMBAT', 'COPILOT']);
  const clamp = (value, minimum, maximum) => Math.max(minimum, Math.min(maximum, value));

  class InputManager {
    constructor({ getGamepads = () => root.navigator?.getGamepads?.() ?? [] } = {}) {
      this.held = new Set();
      this.pulses = new Set();
      this.stickX = 0;
      this.stickY = 0;
      this.mouseX = 0;
      this.mouseId = null;
      this.cameraPointer = null;
      this.cameraPointerX = 0;
      this.cameraDragMoved = false;
      this.context = 'FLIGHT';
      this.getGamepads = getGamepads;
      this.previousGamepadButtons = new Set();
      this.gamepadRequireNeutral = false;
    }

    setContext(context) {
      if (!contexts.has(context)) throw new RangeError('Contexto de entrada desconhecido.');
      const previousContext = this.context;
      const wasAllowed = allowedContexts.has(this.context);
      const contextChanged = this.context !== context;
      this.context = context;
      if (contextChanged && (wasAllowed !== allowedContexts.has(context) || context === 'COPILOT' || previousContext === 'COPILOT')) this.releaseAll();
      return this.context;
    }

    press(source) {
      if (allowedContexts.has(this.context)) this.held.add(source);
    }

    release(source) {
      this.held.delete(source);
    }

    setStick(x, y) {
      this.stickX = Number.isFinite(Number(x)) ? clamp(Number(x), -1, 1) : 0;
      this.stickY = Number.isFinite(Number(y)) ? clamp(Number(y), -1, 1) : 0;
    }

    setMouseYaw(value) {
      this.mouseX = Number.isFinite(Number(value)) ? clamp(Number(value), -1, 1) : 0;
    }

    pulse(action) {
      if (allowedContexts.has(this.context)) this.pulses.add(action);
    }

    releaseAll() {
      this.held.clear();
      this.pulses.clear();
      this.stickX = this.stickY = this.mouseX = 0;
      this.mouseId = this.cameraPointer = null;
      this.cameraPointerX = 0;
      this.cameraDragMoved = false;
      this.previousGamepadButtons.clear();
      this.gamepadRequireNeutral = true;
    }

    sample({ profile = 'arcade', triggers = new Map(), deadzone = value => value, consumeActions = true } = {}) {
      if (!allowedContexts.has(this.context)) {
        this.releaseAll();
        return InputManager.neutral();
      }

      const gamepad = this.readGamepad();
      if (this.gamepadRequireNeutral) {
        if (this.isGamepadActive(gamepad, deadzone)) return InputManager.neutral();
        this.gamepadRequireNeutral = false;
      }

      const held = this.held;
      const legacy = profile === 'legacy';
      const sources = Array.from(held);
      const anyPrefix = prefix => sources.some(key => key.startsWith(prefix));
      const accelerate = held.has('KeyW') || held.has('ArrowUp') || sources.some(key => key.startsWith('throttle:') && key.endsWith(':1'));
      const decelerate = held.has('KeyS') || held.has('ArrowDown') || sources.some(key => key.startsWith('throttle:') && key.endsWith(':-1'));
      const gamepadButtons = gamepad?.buttons ?? [];
      const pressed = index => Boolean(gamepadButtons[index]?.pressed || Number(gamepadButtons[index]?.value) > .5);
      for (const [index, action] of [[12, 'targetNext'], [13, 'interact']]) {
        if (pressed(index) && !this.previousGamepadButtons.has(index)) this.pulses.add(action);
      }
      this.previousGamepadButtons = new Set([12, 13].filter(pressed));
      const weaponGroups = new Set(Array.from(triggers.values()));
      if (pressed(0)) weaponGroups.add(0);
      if (pressed(1)) weaponGroups.add(1);
      const flightInput = {
        throttle: clamp(Number(accelerate) - Number(decelerate) - deadzone(this.stickY) - deadzone(gamepad?.axes?.[1] ?? 0), -1, 1),
        yaw: clamp(
          Number(held.has('ArrowRight') || (!legacy && held.has('KeyD')))
          - Number(held.has('ArrowLeft') || (!legacy && held.has('KeyA')))
          + deadzone(this.stickX) + deadzone(this.mouseX) + deadzone(gamepad?.axes?.[0] ?? 0), -1, 1
        ),
        strafe: clamp(Number(held.has(legacy ? 'KeyD' : 'KeyE')) - Number(held.has(legacy ? 'KeyA' : 'KeyQ')) + Number(pressed(5)) - Number(pressed(4)), -1, 1),
        brake: held.has('KeyX') || anyPrefix('brake:') || pressed(3),
        boost: held.has('ShiftLeft') || held.has('ShiftRight') || anyPrefix('boost:') || pressed(2),
        weaponGroups: Array.from(weaponGroups),
        firePrimary: weaponGroups.has(0),
        fireSecondary: Array.from(weaponGroups).some(index => index > 0),
        interact: this.pulses.has('interact'),
        targetNext: this.pulses.has('targetNext')
      };
      if (consumeActions) this.pulses.clear();
      return flightInput;
    }

    static neutral() {
      return { throttle: 0, yaw: 0, strafe: 0, brake: false, boost: false,
        weaponGroups: [], firePrimary: false, fireSecondary: false, interact: false, targetNext: false };
    }

    readGamepad() {
      try {
        return Array.from(this.getGamepads() ?? []).find(gamepad => gamepad?.connected !== false) ?? null;
      } catch { return null; }
    }

    isGamepadActive(gamepad, deadzone) {
      if (!gamepad) return false;
      if ((gamepad.axes ?? []).some(value => Math.abs(deadzone(Number(value) || 0)) > 0)) return true;
      return (gamepad.buttons ?? []).some(button => Boolean(button?.pressed || Number(button?.value) > .5));
    }
  }

  root.NaveStarInputManager = InputManager;
  if (typeof module !== 'undefined' && module.exports) module.exports = InputManager;
})(typeof window !== 'undefined' ? window : globalThis);
