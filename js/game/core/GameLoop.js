const STEP_SECONDS = 1 / 60;
const MAX_UPDATES = 6;

export class GameLoop {
  constructor({ update, render }) {
    this.update = update;
    this.render = render;
    this.frame = this.frame.bind(this);
    this.resetClock = this.resetClock.bind(this);
    this.running = false;
    this.frameId = null;
    this.resetClock();
  }

  start() {
    if (this.running) return;
    this.running = true;
    this.resetClock();
    document.addEventListener('visibilitychange', this.resetClock);
    this.frameId = requestAnimationFrame(this.frame);
  }

  resetClock() {
    this.lastTime = null;
    this.accumulator = 0;
  }

  frame(now) {
    if (!this.running) return;
    this.frameId = requestAnimationFrame(this.frame);
    if (document.hidden) {
      this.resetClock();
      return;
    }

    const elapsed = this.lastTime === null ? 0 : Math.max(0, (now - this.lastTime) / 1000);
    this.lastTime = now;
    this.accumulator += Math.min(elapsed, STEP_SECONDS * MAX_UPDATES);
    let updates = 0;
    while (this.accumulator + Number.EPSILON >= STEP_SECONDS && updates < MAX_UPDATES) {
      this.update(STEP_SECONDS, now);
      this.accumulator = Math.max(0, this.accumulator - STEP_SECONDS);
      updates++;
    }
    this.render(now, this.accumulator / STEP_SECONDS, elapsed);
  }

  stop() {
    if (!this.running) return;
    this.running = false;
    cancelAnimationFrame(this.frameId);
    this.frameId = null;
    document.removeEventListener('visibilitychange', this.resetClock);
    this.resetClock();
  }
}
