const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('visible text repair leaves streamed JavaScript and styles intact', () => {
  let observe;
  vm.runInNewContext(fs.readFileSync(require.resolve('../js/charset-repair.js'), 'utf8'), {
    document: { documentElement: { childNodes: [], hasAttribute: () => false } },
    Node: { TEXT_NODE: 3, ELEMENT_NODE: 1 },
    MutationObserver: class {
      constructor(callback) { observe = callback; }
      observe() {}
    }
  });
  function text(parent, value) {
    return { nodeType: 3, nodeValue: value, parentElement: { closest: selector => selector.includes(parent) } };
  }
  const script = text('script', 'const value = ready ? next : current;');
  const style = text('style', 'content: "a ? b";');
  const label = text('div', 'A ? B');
  observe([{ type: 'childList', addedNodes: [script, style, label] }]);
  observe([{ type: 'characterData', target: script }]);
  assert.equal(script.nodeValue, 'const value = ready ? next : current;');
  assert.equal(style.nodeValue, 'content: "a ? b";');
  assert.equal(label.nodeValue, 'A · B');
});
