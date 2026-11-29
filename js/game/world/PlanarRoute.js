const CLEARANCE = 85;
const LOOKAHEAD = 8000;

export class PlanarRoute {
  constructor(collisions) {
    this.collisions = collisions;
    this.target = null;
    this.waypoint = null;
  }

  steeringTarget(position, target, stoppingDistance) {
    if (this.target !== target.id) {
      this.target = target.id;
      this.waypoint = null;
    }
    if (this.waypoint && Math.hypot(this.waypoint.x - position.x, this.waypoint.z - position.z) > 90) {
      return this.waypoint;
    }
    this.waypoint = null;
    const dx = target.x - position.x;
    const dz = target.z - position.z;
    const distance = Math.hypot(dx, dz);
    const span = Math.min(distance - stoppingDistance, LOOKAHEAD);
    if (span <= 0) return target;

    const x = dx / distance;
    const z = dz / distance;
    const end = { x: position.x + x * span, z: position.z + z * span };
    const obstruction = this.collisions.firstHit(position, end, CLEARANCE);
    if (!obstruction) return target;

    const { body, radius } = obstruction;
    const turnDistance = radius * 1.6;
    const candidates = [-1, 1].map(side => ({
      x: body.x - x * radius + z * side * turnDistance,
      z: body.z - z * radius - x * side * turnDistance
    })).filter(point => Math.abs(point.x) <= 450000 && Math.abs(point.z) <= 450000 &&
      !this.collisions.firstHit(position, point, CLEARANCE * .5));
    candidates.sort((a, b) =>
      Math.hypot(a.x - target.x, a.z - target.z) - Math.hypot(b.x - target.x, b.z - target.z)
    );
    this.waypoint = candidates[0] ?? null;
    return this.waypoint ?? target;
  }
}
