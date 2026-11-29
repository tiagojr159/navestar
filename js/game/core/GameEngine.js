import { GameLoop } from './GameLoop.js';

export class GameEngine {
  constructor({ update, render, updateInterface, isDocking, onFrame }) {
    let lastDraw = -Infinity;
    let lastInterface = -Infinity;
    let physicsMs = 0;
    this.loop = new GameLoop({
      update(dt, now) {
        const started = performance.now();
        update(dt, now);
        physicsMs += performance.now() - started;
      },
      render(now, interpolation, elapsed) {
        if (elapsed === 0 || now - lastDraw >= (isDocking() ? 32 : 0)) {
          render(now, interpolation);
          lastDraw = now;
        }
        if (elapsed === 0 || now - lastInterface >= 65) {
          updateInterface(now);
          lastInterface = now;
        }
        onFrame?.(elapsed, physicsMs / 1000);
        physicsMs = 0;
      }
    });
  }

  start() {
    this.loop.start();
  }
}
