(function (root) {
  'use strict';
  const LIMIT = 450000;
  const number = value => typeof value === 'number' || (typeof value === 'string' && value.trim())
    ? Number(value)
    : NaN;
  const PlanarWorldPolicy = Object.freeze({
    LIMIT,
    normalizePosition(position) {
      const x = number(position?.x), z = number(position?.z);
      if (!Number.isFinite(x) || !Number.isFinite(z) || Math.abs(x) > LIMIT || Math.abs(z) > LIMIT) {
        throw new TypeError('Invalid planar world position');
      }
      return { x, y: 0, z };
    },
    normalizeRotation(rotation) {
      const yaw = number(rotation?.yaw);
      if (!Number.isFinite(yaw)) throw new TypeError('Invalid yaw');
      return { yaw: Math.atan2(Math.sin(yaw), Math.cos(yaw)), pitch: 0, roll: 0 };
    },
    distance(a, b) { return Math.hypot(Number(b.x) - Number(a.x), Number(b.z) - Number(a.z)); }
  });
  if (typeof module !== 'undefined' && module.exports) module.exports = PlanarWorldPolicy;
  root.PlanarWorldPolicy = PlanarWorldPolicy;
})(typeof globalThis !== 'undefined' ? globalThis : window);
