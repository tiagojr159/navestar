const MAX_TRANSITION_MS = 300;
const MAX_BLEND_DISTANCE = 5000;

export class RemoteShipInterpolation {
  constructor() {
    this.tracks = new Map();
  }

  accept(ships, now) {
    const next = new Map();
    for (const ship of ships) {
      const previous = this.tracks.get(ship.id);
      const start = previous ? this.sample(previous.to, now) : ship;
      const distance = Math.hypot(ship.x - start.x, ship.z - start.z);
      const duration = previous && distance < MAX_BLEND_DISTANCE
        ? Math.min(MAX_TRANSITION_MS, Math.max(0, now - previous.receivedAt))
        : 0;
      next.set(ship.id, { start, to: ship, duration, receivedAt: now });
    }
    this.tracks = next;
  }

  sample(ship, now) {
    const track = this.tracks.get(ship.id);
    if (!track?.duration || now >= track.receivedAt + track.duration) return ship;
    const factor = Math.max(0, (now - track.receivedAt) / track.duration);
    const { start, to } = track;
    const yaw = Math.atan2(Math.sin(to.yaw - start.yaw), Math.cos(to.yaw - start.yaw));
    return {
      ...ship,
      x: start.x + (to.x - start.x) * factor,
      y: 0,
      z: start.z + (to.z - start.z) * factor,
      yaw: start.yaw + yaw * factor
    };
  }
}
