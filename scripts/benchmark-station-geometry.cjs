const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { performance } = require('node:perf_hooks');

const source = fs.readFileSync(path.join(__dirname, '../js/station-model-renderer.js'), 'utf8');
const designs = Array.from({ length: 24 }, (_, design) => ({ design, base: design === 23 }));
const radii = [20, 55, 120, 280];
const accent = '#7bd5df';
const median = values => [...values].sort((a, b) => a - b)[Math.floor(values.length / 2)];
const sandbox = { window: {}, performance, benchmarkDesigns: designs, benchmarkRadii: radii, benchmarkAccent: accent, benchmarkLookupCount: 240000 };
vm.runInNewContext(source, sandbox, { filename: 'station-model-renderer.js' });
const evaluate = code => vm.runInNewContext(code, sandbox);

const coldSamples = [];
let finalFaces = 0;
for (let sample = 0; sample < 7; sample++) {
  const result = evaluate(`(() => {
    stationGeometryCache.clear();
    const started = performance.now(); let faces = 0;
    for (const body of benchmarkDesigns) faces += getStationGeometry(body, 280, body.design, benchmarkAccent).faces.length;
    return { elapsed: performance.now() - started, faces };
  })()`);
  coldSamples.push(result.elapsed);
  finalFaces = result.faces;
}

evaluate(`(() => { stationGeometryCache.clear(); for (const body of benchmarkDesigns) getStationGeometry(body, 280, body.design, benchmarkAccent); })()`);
const warmSamples = [];
const lookupCount = 240000;
for (let sample = 0; sample < 7; sample++) {
  warmSamples.push(evaluate(`(() => {
    const started = performance.now();
    for (let i = 0; i < benchmarkLookupCount; i++) {
      const body = benchmarkDesigns[i % benchmarkDesigns.length];
      getStationGeometry(body, 280, body.design, benchmarkAccent);
    }
    return performance.now() - started;
  })()`));
}

const lodSamples = [];
let lodFaces = 0;
for (let sample = 0; sample < 5; sample++) {
  const result = evaluate(`(() => {
    stationGeometryCache.clear();
    const started = performance.now(); let faces = 0;
    for (const radius of benchmarkRadii) {
      for (const body of benchmarkDesigns) faces += getStationGeometry(body, radius, body.design, benchmarkAccent).faces.length;
    }
    return { elapsed: performance.now() - started, faces };
  })()`);
  lodSamples.push(result.elapsed);
  lodFaces = result.faces;
}

process.stdout.write(JSON.stringify({
  node: process.version,
  platform: `${process.platform}-${process.arch}`,
  cpu: os.cpus()[0]?.model || 'unknown',
  logicalCpus: os.cpus().length,
  stationVariants: designs.length,
  coldBuild: { medianMs: Number(median(coldSamples).toFixed(2)), faces: finalFaces, samples: coldSamples.length },
  warmCache: { medianMs: Number(median(warmSamples).toFixed(2)), lookups: lookupCount, usPerLookup: Number((median(warmSamples) * 1000 / lookupCount).toFixed(3)), samples: warmSamples.length },
  fourLodLevels: { medianMs: Number(median(lodSamples).toFixed(2)), builds: designs.length * radii.length, faces: lodFaces, samples: lodSamples.length },
  cacheLimit: 24
}, null, 2) + '\n');
