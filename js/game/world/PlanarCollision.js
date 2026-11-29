export function sweepCircle(start, end, circle, radius) {
  const x = start.x - circle.x;
  const z = start.z - circle.z;
  const dx = end.x - start.x;
  const dz = end.z - start.z;
  const lengthSquared = dx * dx + dz * dz;
  if (!lengthSquared) return null;

  const approach = x * dx + z * dz;
  const separation = x * x + z * z - radius * radius;
  if (approach >= 0) return null;
  if (separation <= 0) return 0;

  const discriminant = approach * approach - lengthSquared * separation;
  if (discriminant < 0) return null;
  const entry = (-approach - Math.sqrt(discriminant)) / lengthSquared;
  return entry <= 1 ? entry : null;
}

export class PlanarCollision {
  constructor(bodies, { radiusFor, isActive, cellSize = 4096 }) {
    this.radiusFor = radiusFor;
    this.isActive = isActive;
    this.cellSize = cellSize;
    this.cells = new Map();
    for (const body of bodies) {
      const radius = radiusFor(body);
      if (!(radius > 0)) continue;
      for (const key of this.cellKeys(body, body, radius)) {
        if (!this.cells.has(key)) this.cells.set(key, []);
        this.cells.get(key).push(body);
      }
    }
  }

  *cellKeys(start, end, margin = 0) {
    const cell = value => Math.floor(value / this.cellSize);
    const minX = cell(Math.min(start.x, end.x) - margin);
    const maxX = cell(Math.max(start.x, end.x) + margin);
    const minZ = cell(Math.min(start.z, end.z) - margin);
    const maxZ = cell(Math.max(start.z, end.z) + margin);
    for (let x = minX; x <= maxX; x++) {
      for (let z = minZ; z <= maxZ; z++) yield x + ':' + z;
    }
  }

  firstHit(start, end, margin = 0) {
    let hit = null;
    const seen = new Set();
    for (const key of this.cellKeys(start, end, margin)) {
      for (const body of this.cells.get(key) ?? []) {
        if (seen.has(body) || !this.isActive(body)) continue;
        seen.add(body);
        const radius = this.radiusFor(body) + margin;
        const time = sweepCircle(start, end, body, radius);
        if (time !== null && (!hit || time < hit.time)) hit = { body, radius, time };
      }
    }
    return hit;
  }
}
