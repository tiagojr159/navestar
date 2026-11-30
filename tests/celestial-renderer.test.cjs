const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

test('celestial texture and sprite caches distinguish graphics detail levels', () => {
  const renderer = fs.readFileSync(path.join(__dirname, '../js/game/rendering/CelestialRenderer.js'), 'utf8');
  const page = fs.readFileSync(path.join(__dirname, '../index.php'), 'utf8');

  assert.match(renderer, /textureDetail\s*=\s*2/);
  assert.match(renderer, /const textureKey\s*=\s*`\$\{body\.texture\}:\$\{detail\}`/);
  assert.match(renderer, /body\.id,\s*lightBucket,\s*viewBucket,\s*size,\s*detail/);
  assert.match(renderer, /this\.textures\.set\(textureKey, source\)/);
  assert.ok(page.includes('flightQuality?.settings.textureDetail??2),flightQuality?.settings.textureDetail??2)'));
});

test('celestial renderer falls back to WebGL 1 when WebGL 2 is unavailable', () => {
  const source = fs.readFileSync(path.join(__dirname, '../js/game/rendering/CelestialRenderer.js'), 'utf8')
    .replace(/import\s*\{[\s\S]*?\}\s*from\s*['"][^'"]+['"];\s*/, '')
    .replace('export class CelestialRenderer', 'class CelestialRenderer') +
    '\nglobalThis.CelestialRenderer = CelestialRenderer;';
  const calls = { contexts: [], disposed: 0, rendered: 0 };
  const context = {
    drawImage() {},
  };
  const canvas = {
    addEventListener() {},
    getContext(kind) {
      calls.contexts.push(kind);
      if (kind === '2d') return context;
      return kind === 'webgl' ? {} : null;
    },
  };
  class FakeRenderer {
    constructor(options) {
      this.domElement = options.canvas;
    }
    setClearColor() {}
    setSize() {}
    render() { calls.rendered++; }
    dispose() { calls.disposed++; }
  }
  class FakeTexture {
    constructor() {}
    dispose() { calls.disposed++; }
  }
  class FakeMaterial {
    constructor() {}
    dispose() { calls.disposed++; }
  }
  class FakeGeometry {
    constructor() {}
    dispose() { calls.disposed++; }
  }
  class FakeScene { add() {} }
  class FakeMesh {
    constructor() { this.rotation = {}; }
  }
  class FakeLight {
    constructor() { this.position = { set() {} }; }
  }
  class FakeCamera {
    constructor() { this.position = {}; }
  }
  const sandbox = {
    document: { createElement: () => ({ ...canvas }) },
    CanvasTexture: FakeTexture,
    DirectionalLight: FakeLight,
    AmbientLight: FakeLight,
    Mesh: FakeMesh,
    MeshStandardMaterial: FakeMaterial,
    OrthographicCamera: FakeCamera,
    Scene: FakeScene,
    SphereGeometry: FakeGeometry,
    SRGBColorSpace: 'srgb',
    WebGLRenderer: FakeRenderer,
  };
  vm.runInNewContext(source, sandbox);

  const renderer = new sandbox.CelestialRenderer();
  for (let index = 0; index < 25; index++) {
    renderer.beginFrame();
    const sprite = renderer.sprite({ id: 'body-' + index, texture: 'texture-' + index, type: 'Planet' }, 48, 0, 0, () => ({}));
    assert.ok(sprite);
  }
  assert.deepEqual(calls.contexts.slice(0, 2), ['webgl2', 'webgl']);
  assert.equal(calls.rendered, 25);
  assert.equal(renderer.sprites.size, 24);
  assert.equal(renderer.textures.size, 24);
  assert.equal(renderer.getRenderStats().calls, null, 'Expose call counters only when the backend provides them.');
  assert.equal(renderer.getRenderStats().triangles, null, 'Expose triangle counters only when the backend provides them.');
  assert.equal(calls.disposed, 1, 'Evicted texture should be disposed immediately.');
  renderer.dispose();
  assert.equal(calls.disposed, 28, 'Remaining textures, material, geometry and renderer should be disposed.');
  assert.equal(renderer.available, false);
});
