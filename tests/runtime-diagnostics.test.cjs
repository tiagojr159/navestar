const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

function loadDiagnostics(search, nativeFetch = async () => ({ ok: true })) {
  let timestamp = 0;
  const window = { fetch: nativeFetch };
  const sandbox = {
    window,
    location: { search, href: 'https://game.test/index.php' },
    URL,
    URLSearchParams,
    TextEncoder,
    performance: { now: () => timestamp },
    advanceTime(value) { timestamp = value; }
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../js/runtime-diagnostics.js'), 'utf8'), sandbox);
  return { window, sandbox };
}

test('diagnostics counts rendered canvas operations and actual fetch timing/volume', async () => {
  const { window, sandbox } = loadDiagnostics('?diagnostics=1', async () => {
    sandbox.advanceTime(24);
    return { ok: true };
  });
  const context = { fillRect() {}, strokeText() {}, beginPath() {}, globalAlpha: 1 };
  const instrumented = window.NaveDiagnostics.instrumentCanvas(context);
  window.NaveDiagnostics.beginFrame();
  instrumented.fillRect(0, 0, 2, 2);
  instrumented.strokeText('x', 0, 0);
  instrumented.beginPath();
  window.NaveDiagnostics.finishFrame({ entities: 4, particles: 7 });
  await window.fetch('/navestar/multiplayer-api.php?action=sync', { method: 'POST', body: '{"x":1}' });
  const metrics = window.NaveDiagnostics.snapshot();
  assert.equal(metrics.canvasCalls, 2);
  assert.equal(metrics.entities, 4);
  assert.equal(metrics.particles, 7);
  assert.equal(metrics.requestsPerMinute, 1);
  assert.equal(metrics.latencyMs, 24);
  assert.equal(metrics.snapshotBytes, 7);
});

test('diagnostics instrumentation stays inactive unless explicitly enabled', async () => {
  const { window } = loadDiagnostics('');
  const context = { fillRect() {} };
  assert.equal(window.NaveDiagnostics.instrumentCanvas(context), context);
  assert.equal(window.NaveDiagnostics.enabled, false);
  assert.equal((await window.fetch('/api')).ok, true);
});

test('cockpit enables the diagnostic collector only through its explicit mode', () => {
  const page = fs.readFileSync(path.join(__dirname, '../index.php'), 'utf8');
  assert.match(page, /js\/runtime-diagnostics\.js\?v=/);
  assert.match(page, /NaveDiagnostics\?\.instrumentCanvas\(canvas\.getContext\('2d'\)\)/);
  assert.match(page, /NaveDiagnostics\?\.finishFrame\(\{entities:renderedEntityCount,particles:miningState\.particles\.length\}\)/);
});
