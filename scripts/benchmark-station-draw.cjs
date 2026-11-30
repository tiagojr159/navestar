const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { performance } = require('node:perf_hooks');

const source = fs.readFileSync(path.join(__dirname, '../js/station-model-renderer.js'), 'utf8');
const sandbox = { window: {}, performance };
vm.runInNewContext(source, sandbox);

const noop = () => {};
const context = {
  save: noop, restore: noop, translate: noop, scale: noop, beginPath: noop,
  moveTo: noop, lineTo: noop, closePath: noop, fill: noop, arc: noop,
  createRadialGradient: () => ({ addColorStop: noop }),
};
const designs = [
  { design: 0, radius: 48, description: 'Aurora / médio' },
  { design: 2, radius: 120, description: 'Bastião / alto' },
  { design: 9, radius: 280, description: 'Mercado / máximo' },
  { design: 20, radius: 120, description: 'Bastilha / alto' },
  { design: 23, radius: 48, base: true, description: 'Base lunar / médio' },
];
const framesPerSample = 12;
const samples = 5;

function makeDraw(model, index) {
  return () => sandbox.window.stationModelRenderer.draw(
    context,
    { id: `bench-${model.design}-${index}`, design: model.design, color: '#7bd5df', base: model.base },
    { width: 1280, height: 800 },
    { radius: model.radius, yaw: .45, pitch: .12 },
  );
}

function median(values) {
  return [...values].sort((a, b) => a - b)[Math.floor(values.length / 2)];
}

const results = designs.map((model, index) => {
  const draw = makeDraw(model, index);
  const faces = vm.runInNewContext(
    `getStationGeometry({ design: ${model.design}, base: ${Boolean(model.base)} }, ${model.radius}, ${model.design}, '#7bd5df').faces.length`,
    sandbox,
  );
  for (let frame = 0; frame < 4; frame++) draw();
  const durationsMs = [];
  for (let sample = 0; sample < samples; sample++) {
    const start = performance.now();
    for (let frame = 0; frame < framesPerSample; frame++) draw();
    durationsMs.push(performance.now() - start);
  }
  const medianMs = median(durationsMs);
  return {
    model: model.description,
    radius: model.radius,
    faces,
    framesPerSample,
    medianMs: Number(medianMs.toFixed(2)),
    millisecondsPerFrame: Number((medianMs / framesPerSample).toFixed(3)),
    javascriptFramesPerSecond: Number((framesPerSample * 1000 / medianMs).toFixed(1)),
    samples,
  };
});

console.log(JSON.stringify({
  node: process.version,
  platform: `${process.platform}-${process.arch}`,
  cpu: os.cpus()[0]?.model || 'unknown',
  logicalCpus: os.cpus().length,
  renderer: 'station-model-renderer.js; Canvas API mocked with no-op methods',
  note: 'Measures JavaScript transform, sort, projection and Canvas command dispatch only; excludes rasterization, browser compositing, GPU and frame scheduling.',
  results,
}, null, 2));
