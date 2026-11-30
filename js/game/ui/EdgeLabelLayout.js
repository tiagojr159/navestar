(() => {
  'use strict';

  function placeEdgeLabel({ anchorX, anchorY, labelWidth, viewportWidth, viewportHeight, alignment = 'left', gap = 15, margin = 4, obstacles = [] }) {
    const width = Math.max(0, Number(labelWidth) || 0);
    const viewWidth = Math.max(0, Number(viewportWidth) || 0);
    const viewHeight = Math.max(0, Number(viewportHeight) || 0);
    const height = 24;
    const y = Math.max(margin + height / 2, Math.min(viewHeight - margin - height / 2, Number(anchorY) || 0));
    let textAlign = alignment === 'right' ? 'right' : 'left';
    let x = (Number(anchorX) || 0) + (textAlign === 'left' ? gap : -gap);

    const clampX = () => {
      if (textAlign === 'left') x = Math.max(margin, Math.min(viewWidth - margin - width, x));
      else x = Math.max(margin + width, Math.min(viewWidth - margin, x));
    };
    clampX();
    const bounds = () => ({ left: textAlign === 'left' ? x : x - width, right: textAlign === 'left' ? x + width : x });
    const intersects = (rect, horizontal) => y + height / 2 > rect.top && y - height / 2 < rect.bottom
      && horizontal.right > rect.left - margin && horizontal.left < rect.right + margin;

    for (const rect of obstacles) {
      if (!rect || !(rect.width > 0) || !(rect.height > 0) || !intersects(rect, bounds())) continue;
      const leftEnd = Math.min(viewWidth - margin, rect.left - margin);
      const rightStart = Math.max(margin, rect.right + margin);
      const leftSpace = leftEnd - margin;
      const rightSpace = viewWidth - margin - rightStart;
      if (leftSpace >= width && (textAlign === 'right' || leftSpace >= rightSpace)) {
        textAlign = 'right';
        x = leftEnd;
      } else if (rightSpace >= width) {
        textAlign = 'left';
        x = rightStart;
      } else if (leftSpace >= width) {
        textAlign = 'right';
        x = leftEnd;
      } else {
        return { visible: false, x: 0, y, textAlign };
      }
      clampX();
    }

    return { visible: true, x, y, textAlign };
  }

  const api = { placeEdgeLabel };
  if (typeof window !== 'undefined') window.NaveStarEdgeLabelLayout = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})();
