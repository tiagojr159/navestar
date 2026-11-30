const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const { placeEdgeLabel } = require('../js/game/ui/EdgeLabelLayout.js');

test('edge labels stay inside viewport bounds when projected near an edge', () => {
  const label = placeEdgeLabel({ anchorX: 730, anchorY: 100, labelWidth: 110, viewportWidth: 740, viewportHeight: 456, alignment: 'left' });
  assert.equal(label.visible, true);
  assert.equal(label.textAlign, 'left');
  assert.ok(label.x >= 4 && label.x + 110 <= 736);
});

test('bearing label moves clear of the communications launcher', () => {
  const label = placeEdgeLabel({
    anchorX: 607, anchorY: 350, labelWidth: 96, viewportWidth: 740, viewportHeight: 456, alignment: 'right',
    obstacles: [{ left: 580, top: 340, right: 716, bottom: 386, width: 136, height: 46 }]
  });
  assert.equal(label.visible, true);
  assert.equal(label.textAlign, 'right');
  assert.ok(label.x <= 576);
  assert.ok(label.x - 96 >= 4);
});

test('nonoverlapping controls do not move the bearing label', () => {
  const label = placeEdgeLabel({
    anchorX: 607, anchorY: 200, labelWidth: 96, viewportWidth: 740, viewportHeight: 456, alignment: 'right',
    obstacles: [{ left: 580, top: 340, right: 716, bottom: 386, width: 136, height: 46 }]
  });
  assert.equal(label.visible, true);
  assert.equal(label.x, 592);
  assert.equal(label.textAlign, 'right');
});

test('cockpit loads the edge-label layout before rendering bearings', () => {
  const index = fs.readFileSync(path.join(__dirname, '../index.php'), 'utf8');
  assert.match(index, /js\/game\/ui\/EdgeLabelLayout\.js\?v=20261130-edge-label1/);
  assert.match(index, /NaveStarEdgeLabelLayout\?\.placeEdgeLabel/);
  assert.match(index, /getElementById\('communicationsLaunch'\).*getBoundingClientRect/s);
});
