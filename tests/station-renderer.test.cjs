const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

test('station geometry is reused by detail level and cache size stays bounded', () => {
  const file = path.join(__dirname, '../js/station-model-renderer.js');
  const sandbox = { window: {}, performance };
  vm.runInNewContext(fs.readFileSync(file, 'utf8'), sandbox);
  const run = source => vm.runInNewContext(source, sandbox);

  assert.equal(run(`
    const station = { design: 0 };
    const low = getStationGeometry(station, 20, 0, '#7bd5df');
    const near = getStationGeometry(station, 48, 0, '#7bd5df');
    low.faces.length > 0 && near.faces.length > low.faces.length
      && near === getStationGeometry(station, 55, 0, '#7bd5df')
  `), true);
  assert.equal(run(`
    const body = { design: 0 };
    getStationGeometry(body, 48, 0, '#7bd5df').faces.length
      < getStationGeometry(body, 280, 0, '#7bd5df').faces.length
  `), true);
  assert.equal(run(`
    for (let design = 0; design <= 23; design++) {
      const body = { design, base: design === 23 };
      const model = getStationGeometry(body, 120, design, '#7bd5df');
      if (!model.faces.length) throw Error('Empty design ' + design);
    }
    stationGeometryCache.size
  `), 24);
});

test('station drawing reuses its projected triangle scratch records across frames', () => {
  const file = path.join(__dirname, '../js/station-model-renderer.js');
  const sandbox = { window: {}, performance };
  vm.runInNewContext(fs.readFileSync(file, 'utf8'), sandbox);
  const run = source => vm.runInNewContext(source, sandbox);
  const draw = () => run(`(() => {
    const noop = () => {};
    let fills = 0;
    const ctx = {
      save: noop, restore: noop, translate: noop, scale: noop, beginPath: noop,
      moveTo: noop, lineTo: noop, closePath: noop, fill: () => { fills++; }, arc: noop,
      createRadialGradient: () => ({ addColorStop: noop })
    };
    window.stationModelRenderer.draw(ctx, { id: 'station', design: 0, color: '#7bd5df' },
      { width: 800, height: 600 }, { radius: 48, yaw: .4, pitch: .1 });
    return { first: stationTrianglePool[0], poolSize: stationTrianglePool.length,
      projected: stationProjectedPool[0], projectedPoolSize: stationProjectedPool.length,
      activeTriangles: stationTriangleOrder.length, fills };
  })()`);

  const firstFrame = draw();
  const secondFrame = draw();
  assert.ok(firstFrame.activeTriangles > 0);
  assert.equal(secondFrame.first, firstFrame.first);
  assert.equal(secondFrame.projected, firstFrame.projected);
  assert.equal(secondFrame.poolSize, firstFrame.activeTriangles);
  assert.equal(secondFrame.projectedPoolSize, firstFrame.activeTriangles * 3);
  assert.equal(secondFrame.activeTriangles, firstFrame.activeTriangles);
  assert.equal(secondFrame.fills, firstFrame.fills);
});
