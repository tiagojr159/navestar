(() => {
  'use strict';

  const enabled = new URLSearchParams(location.search).get('diagnostics') === '1';
  const requests = [];
  const latencies = [];
  let canvasCalls = 0;
  let frame = { entities: 0, particles: 0 };
  const now = () => performance.now();

  const diagnostics = {
    enabled,
    beginFrame() { if (enabled) canvasCalls = 0; },
    finishFrame(values = {}) {
      if (!enabled) return;
      frame = {
        entities: Math.max(0, Number(values.entities) || 0),
        particles: Math.max(0, Number(values.particles) || 0),
        canvasCalls
      };
    },
    instrumentCanvas(context) {
      if (!enabled || !context) return context;
      const cache = new Map();
      const drawMethods = new Set([
        'clearRect', 'drawImage', 'fill', 'fillRect', 'fillText',
        'putImageData', 'stroke', 'strokeRect', 'strokeText'
      ]);
      return new Proxy(context, {
        get(target, property) {
          const value = Reflect.get(target, property, target);
          if (typeof value !== 'function') return value;
          if (!cache.has(property)) cache.set(property, (...args) => {
            if (drawMethods.has(property)) canvasCalls++;
            return Reflect.apply(value, target, args);
          });
          return cache.get(property);
        },
        set(target, property, value) { return Reflect.set(target, property, value, target); }
      });
    },
    snapshot() {
      const cutoff = now() - 60000;
      while (requests.length && requests[0] < cutoff) requests.shift();
      while (latencies.length && latencies[0].at < cutoff) latencies.shift();
      return {
        ...frame,
        requestsPerMinute: requests.length,
        latencyMs: latencies.length ? latencies.reduce((sum, sample) => sum + sample.ms, 0) / latencies.length : null,
        snapshotBytes: window.__navestarSnapshotBytes ?? null
      };
    }
  };

  window.NaveDiagnostics = diagnostics;
  if (!enabled || typeof window.fetch !== 'function') return;

  const nativeFetch = window.fetch.bind(window);
  window.fetch = (input, options = {}) => {
    const startedAt = now();
    const requestUrl = typeof input === 'string' || input instanceof URL ? String(input) : input.url;
    requests.push(startedAt);
    const body = options.body;
    const byteLength = typeof body === 'string' ? new TextEncoder().encode(body).byteLength : null;
    if (requestUrl.includes('action=sync') && byteLength !== null) window.__navestarSnapshotBytes = byteLength;
    return nativeFetch(input, options).finally(() => {
      latencies.push({ at: now(), ms: Math.max(0, now() - startedAt) });
    });
  };
})();
