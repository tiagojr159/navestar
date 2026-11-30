import {
  AmbientLight, CanvasTexture, DirectionalLight, Mesh, MeshStandardMaterial,
  OrthographicCamera, Scene, SphereGeometry, SRGBColorSpace, WebGLRenderer
} from '../../three.module.js';

const MAX_SPRITES = 24;
const MAX_TEXTURES = 24;
const LIGHT_STEPS = 16;

export class CelestialRenderer {
  constructor() {
    this.sprites = new Map();
    this.textures = new Map();
    // Let initialize() probe WebGL 2 and WebGL 1 instead of assuming that
    // the WebGL 2 constructor exists in the current browser.
    this.available = true;
  }

  initialize() {
    try {
      const canvas = document.createElement('canvas');
      const attributes = { alpha: true, antialias: true, powerPreference: 'low-power' };
      const context = canvas.getContext('webgl2', attributes) ?? canvas.getContext('webgl', attributes);
      if (!context) {
        this.available = false;
        return false;
      }
      this.renderer = new WebGLRenderer({ canvas, context, ...attributes });
    } catch {
      this.available = false;
      return false;
    }
    this.renderer.setClearColor(0, 0);
    this.renderer.domElement.addEventListener('webglcontextlost', event => {
      event.preventDefault();
      this.available = false;
    });
    this.renderer.domElement.addEventListener('webglcontextrestored', () => { this.available = true; });
    this.scene = new Scene();
    this.camera = new OrthographicCamera(-1.06, 1.06, 1.06, -1.06, .1, 20);
    this.camera.position.z = 4;
    this.light = new DirectionalLight(0xffebd6, 2.6);
    this.material = new MeshStandardMaterial({ roughness: .92, metalness: 0 });
    this.geometry = new SphereGeometry(1, 40, 24);
    this.mesh = new Mesh(this.geometry, this.material);
    this.scene.add(new AmbientLight(0x9bb3db, .58), this.light, this.mesh);
    return true;
  }

  beginFrame() {
    this.rendered = false;
  }

  getRenderStats() {
    const stats = this.renderer?.info?.render;
    return {
      calls: Number.isFinite(stats?.calls) ? stats.calls : null,
      triangles: Number.isFinite(stats?.triangles) ? stats.triangles : null
    };
  }

  sprite(body, radius, angle, viewAngle, textureSource, textureDetail = 2) {
    if (!this.available || radius < 11) return null;
    const lightBucket = Math.round(angle * LIGHT_STEPS / (Math.PI * 2));
    const viewBucket = Math.round(viewAngle * LIGHT_STEPS / (Math.PI * 2));
    const size = radius < 32 ? 96 : radius < 100 ? 192 : 384;
    const detail = Math.max(0, Math.min(2, Number(textureDetail) || 0));
    const textureKey = `${body.texture}:${detail}`;
    const key = [body.id, lightBucket, viewBucket, size, detail].join(':');
    if (this.sprites.has(key)) {
      const cached = this.sprites.get(key);
      this.sprites.delete(key);
      this.sprites.set(key, cached);
      return cached;
    }
    if (this.rendered || (!this.renderer && !this.initialize())) return null;
    this.rendered = true;
    if (!this.textures.has(textureKey)) {
      const source = new CanvasTexture(textureSource());
      source.colorSpace = SRGBColorSpace;
      this.textures.set(textureKey, source);
      if (this.textures.size > MAX_TEXTURES) {
        const oldest = this.textures.keys().next().value;
        this.textures.get(oldest).dispose();
        this.textures.delete(oldest);
      }
    }
    const lightAngle = lightBucket * Math.PI * 2 / LIGHT_STEPS;
    this.light.position.set(Math.sin(lightAngle), .18, Math.cos(lightAngle));
    this.material.map = this.textures.get(textureKey);
    this.mesh.rotation.y = viewBucket * Math.PI * 2 / LIGHT_STEPS;
    this.mesh.rotation.z = body.type === 'Lua' ? .04 : .15;
    this.renderer.setSize(size, size, false);
    this.renderer.render(this.scene, this.camera);
    const bitmap = document.createElement('canvas');
    bitmap.width = bitmap.height = size;
    bitmap.getContext('2d').drawImage(this.renderer.domElement, 0, 0);
    this.sprites.set(key, bitmap);
    if (this.sprites.size > MAX_SPRITES) this.sprites.delete(this.sprites.keys().next().value);
    return bitmap;
  }

  dispose() {
    for (const texture of this.textures.values()) texture.dispose();
    this.textures.clear();
    this.sprites.clear();
    this.material?.dispose();
    this.geometry?.dispose();
    this.renderer?.dispose();
    this.available = false;
  }
}
