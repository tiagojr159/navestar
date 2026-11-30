const assert = require('node:assert/strict');
const fs = require('node:fs');
const { test } = require('node:test');
const vm = require('node:vm');
const { clampControlCenter, normalizeDeadzone, normalizeLayout } = require('../js/game/ui/MobileControlLayout.js');

test('cockpit root clips viewport overflow and keeps the canvas viewport-sized', () => {
  const html = fs.readFileSync(require('node:path').join(__dirname, '../index.php'), 'utf8');
  assert.match(html, /html\{overflow:hidden\}body\{[^}]*overflow:hidden/);
  assert.match(html, /#space\{position:fixed;inset:0;width:100%;height:100%/);
});

test('mobile joystick and weapon controls use independent pointer and fire paths', () => {
  const source = fs.readFileSync(require('node:path').join(__dirname, '../js/mobile-controls.js'), 'utf8');
  assert.match(source, /joystick\.addEventListener\('pointerdown'/);
  assert.match(source, /joy\.dataset\.pointer/);
  assert.match(source, /mobileFire\.addEventListener\('click',\(\)=>window\.fireMountedWeapon/);
});

test('camera controls only expose horizontal orbit and vertical camera motion stays disabled', () => {
  const root = require('node:path').join(__dirname, '..');
  const html = fs.readFileSync(require('node:path').join(root, 'index.php'), 'utf8');
  const mobile = fs.readFileSync(require('node:path').join(root, 'js/mobile-controls.js'), 'utf8');
  const desktopDirections = html.match(/<div class="dpad">.*?<\/div>/)?.[0] || '';
  const mobileDirections = mobile.match(/<div class="mc-directions".*?<\/div>/)?.[0] || '';
  assert.match(desktopDirections, /ArrowLeft/);
  assert.match(desktopDirections, /ArrowRight/);
  assert.doesNotMatch(desktopDirections, /ArrowUp|ArrowDown/);
  assert.match(mobileDirections, /ArrowLeft/);
  assert.match(mobileDirections, /ArrowRight/);
  assert.doesNotMatch(mobileDirections, /ArrowUp|ArrowDown|Olhar para/);
  assert.match(html, /cameraPitch=cameraPitchTarget=0/);
});

test('mobile control layout clamps stored positions and drops malformed values', () => {
  assert.deepEqual(normalizeLayout({
    joystick: { x: -3, y: 2 },
    actions: { x: .72, y: .78 },
    invalid: { x: 'left', y: .5 },
    empty: null
  }), {
    joystick: { x: .04, y: .95 },
    actions: { x: .72, y: .78 }
  });
});

test('restored control centers stay inside narrow viewports after resizing', () => {
  const center = clampControlCenter(.96 * 740, .95 * 456, 740, 456, 186, 160);
  assert.deepEqual(center, { x: 639, y: 368 });
  assert.ok(center.x - 186 / 2 >= 8);
  assert.ok(center.x + 186 / 2 <= 732);
  assert.ok(center.y - 160 / 2 >= 8);
  assert.ok(center.y + 160 / 2 <= 448);

  const narrow = clampControlCenter(.96 * 320, .95 * 568, 320, 568, 186, 160);
  assert.deepEqual(narrow, { x: 219, y: 480 });
});

test('saved control positions are clamped when restored and on viewport resize', () => {
  const nodes = [];
  const makeNode = () => {
    const node = {
      dataset: {}, attributes: {}, listeners: {}, children: [], offsetWidth: 186, offsetHeight: 160,
      style: { setProperty(name, value) { this[name] = value; } },
      classList: { add() {}, remove() {}, toggle() {}, contains() { return true; } },
      addEventListener(name, listener) { this.listeners[name] = listener; },
      removeEventListener() {}, setAttribute(name, value) { this.attributes[name] = value; },
      appendChild(child) { this.children.push(child); }, insertBefore(child) { this.children.unshift(child); },
      querySelector(selector) {
        this.queries ||= new Map();
        if (!this.queries.has(selector)) this.queries.set(selector, makeNode());
        return this.queries.get(selector);
      }
    };
    nodes.push(node);
    return node;
  };
  const document = { head: makeNode(), createElement: makeNode, querySelector: () => null };
  const window = {
    document, innerWidth: 740, innerHeight: 456,
    localStorage: { getItem: () => JSON.stringify({ controls: { actions: { x: .96, y: .95 } } }) },
    listeners: {}, addEventListener(name, listener) { this.listeners[name] = listener; }, removeEventListener() {}
  };
  const sandbox = { window, document, module: { exports: {} } };
  vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../js/game/ui/MobileControlLayout.js'), 'utf8'), sandbox);
  const container = makeNode(), menu = makeNode(), actions = makeNode();
  new sandbox.module.exports.MobileControlLayout({ container, menu, controls: { actions } });
  assert.equal(actions.style.left, '639px');
  assert.equal(actions.style.top, '368px');

  window.innerWidth = 320;
  window.innerHeight = 568;
  window.listeners.resize();
  assert.equal(actions.style.left, '219px');
  assert.equal(actions.style.top, '480px');
});

test('analog deadzone stays within the supported calibration range', () => {
  assert.equal(normalizeDeadzone(.17), .17);
  assert.equal(normalizeDeadzone(-1), 0);
  assert.equal(normalizeDeadzone(1), .35);
  assert.equal(normalizeDeadzone(null), .1);
  assert.equal(normalizeDeadzone('invalid'), .1);
});
