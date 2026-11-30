(function (root) {
  'use strict';

  const STORE_KEY = 'navestar-mobile-layout-v1';
  const clamp = (value, minimum, maximum) => Math.max(minimum, Math.min(maximum, value));

  function normalizeDeadzone(value) {
    if (value === null || value === undefined || value === '') return .1;
    const number = Number(value);
    return Number.isFinite(number) ? clamp(number, 0, .35) : .1;
  }

  function normalizeLayout(value) {
    const source = value && typeof value === 'object' ? value : {};
    const controls = {};
    for (const [name, position] of Object.entries(source)) {
      if (!position || typeof position !== 'object') continue;
      const x = Number(position.x), y = Number(position.y);
      if (!Number.isFinite(x) || !Number.isFinite(y)) continue;
      controls[name] = { x: clamp(x, .04, .96), y: clamp(y, .05, .95) };
    }
    return controls;
  }

  function clampControlCenter(x, y, viewportWidth, viewportHeight, controlWidth, controlHeight, margin = 8) {
    const halfWidth = Math.max(0, Number(controlWidth) || 0) / 2;
    const halfHeight = Math.max(0, Number(controlHeight) || 0) / 2;
    const minX = Math.min(viewportWidth / 2, halfWidth + margin);
    const minY = Math.min(viewportHeight / 2, halfHeight + margin);
    const maxX = Math.max(viewportWidth / 2, viewportWidth - halfWidth - margin);
    const maxY = Math.max(viewportHeight / 2, viewportHeight - halfHeight - margin);
    return { x: clamp(Number(x) || 0, minX, maxX), y: clamp(Number(y) || 0, minY, maxY) };
  }

  class MobileControlLayout {
    constructor({ container, menu, controls, getDeadzone, setDeadzone, onOpen } = {}) {
      this.container = container;
      this.controls = controls || {};
      this.getDeadzone = getDeadzone || (() => .1);
      this.setDeadzone = setDeadzone || (() => {});
      this.onOpen = onOpen || (() => {});
      this.positions = this.read();
      this.drag = null;
      this.editing = false;

      for (const [name, element] of Object.entries(this.controls)) {
        if (element) element.dataset.layoutControl = name;
      }

      this.openButton = document.createElement('button');
      this.openButton.type = 'button';
      this.openButton.className = 'mc-icon mc-layout-open';
      this.openButton.setAttribute('aria-label', 'Configurar controles');
      this.openButton.innerHTML = '<span aria-hidden="true">⌖</span><small>CONTROLES</small>';
      menu?.insertBefore(this.openButton, menu.firstChild);

      this.editor = document.createElement('div');
      this.editor.className = 'mc-layout-editor';
      this.editor.hidden = true;
      this.editor.innerHTML = `<div class="mc-layout-backdrop" data-layout-close></div>
        <section class="mc-layout-panel" role="dialog" aria-modal="true" aria-labelledby="mcLayoutTitle">
          <header><strong id="mcLayoutTitle">CONTROLES DE VOO</strong><button type="button" data-layout-close aria-label="Fechar">×</button></header>
          <p>Calibre a zona morta e arraste os elementos para ajustar a tela.</p>
          <label class="mc-layout-deadzone">Zona morta do analógico <output></output>
            <input type="range" min="0" max="0.35" step="0.01" aria-label="Zona morta do analógico">
          </label>
          <div class="mc-layout-buttons"><button type="button" data-layout-edit aria-pressed="false">Mover controles</button>
            <button type="button" data-layout-reset>Restaurar posições</button><button type="button" data-layout-save>Salvar</button></div>
          <small class="mc-layout-hint">Ative “Mover controles”, arraste cada item e toque em Salvar.</small>
        </section>`;
      container.appendChild(this.editor);
      this.panel = this.editor.querySelector('.mc-layout-panel');
      this.deadzoneInput = this.editor.querySelector('input[type="range"]');
      this.deadzoneOutput = this.editor.querySelector('output');
      this.editButton = this.editor.querySelector('[data-layout-edit]');
      this.addStyles();
      this.apply();
      this.refreshDeadzone();

      this.onOpenButton = () => { this.onOpen(); this.open(); };
      this.onCloseButton = event => {
        if (event.target.closest('[data-layout-close]')) this.close();
      };
      this.onDeadzoneInput = () => {
        const value = normalizeDeadzone(this.deadzoneInput.value);
        this.setDeadzone(value);
        this.deadzoneOutput.value = Math.round(value * 100) + '%';
      };
      this.onEditButton = () => this.setEditing(!this.editing);
      this.onSaveButton = () => { this.save(); this.close(); };
      this.onResetButton = () => this.reset();
      this.onKeyDown = event => { if (event.key === 'Escape') this.close(); };
      this.onResize = () => this.apply();
      this.onPageHide = () => this.dispose();
      this.onPointerDown = event => this.pointerDown(event);
      this.onPointerMove = event => this.pointerMove(event);
      this.onPointerUp = event => this.pointerUp(event);

      this.openButton.addEventListener('click', this.onOpenButton);
      this.editor.addEventListener('click', this.onCloseButton);
      this.deadzoneInput.addEventListener('input', this.onDeadzoneInput);
      this.editButton.addEventListener('click', this.onEditButton);
      this.editor.querySelector('[data-layout-save]').addEventListener('click', this.onSaveButton);
      this.editor.querySelector('[data-layout-reset]').addEventListener('click', this.onResetButton);
      this.container.addEventListener('pointerdown', this.onPointerDown, true);
      this.container.addEventListener('pointermove', this.onPointerMove, true);
      this.container.addEventListener('pointerup', this.onPointerUp, true);
      this.container.addEventListener('pointercancel', this.onPointerUp, true);
      root.addEventListener('resize', this.onResize);
      root.addEventListener('pagehide', this.onPageHide, { once: true });
    }

    addStyles() {
      if (document.querySelector('#mc-layout-editor-style')) return;
      const style = document.createElement('style');
      style.id = 'mc-layout-editor-style';
      style.textContent = `
        .mc-layout-editor[hidden]{display:none!important}.mc-layout-editor{position:fixed;inset:0;z-index:180;pointer-events:none}
        .mc-layout-backdrop{position:absolute;inset:0;background:rgba(1,8,16,.56);pointer-events:auto;backdrop-filter:blur(3px)}
        .mc-layout-panel{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:min(360px,calc(100vw - 28px));padding:16px;border:1px solid #62d6e6;border-radius:14px;background:linear-gradient(145deg,#092331,#04111c);box-shadow:0 18px 55px #000c,0 0 30px #23c9db33;color:#e6fbff;pointer-events:auto;font:11px 'Space Mono',monospace}
        .mc-layout-panel header{display:flex;align-items:center;justify-content:space-between;color:#8af1f2;letter-spacing:.12em}.mc-layout-panel header button{width:36px;height:36px;border:1px solid #56b9c788;border-radius:8px;background:#092332;color:#dffcff;font:22px sans-serif}
        .mc-layout-panel p,.mc-layout-hint{display:block;color:#9abac4;line-height:1.5}.mc-layout-deadzone{display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center;margin:14px 0;color:#c4edf0}.mc-layout-deadzone input{grid-column:1/-1;width:100%;accent-color:#50d9e8}.mc-layout-deadzone output{color:#75e6e8}
        .mc-layout-buttons{display:grid;grid-template-columns:1fr 1fr;gap:7px}.mc-layout-buttons button{min-height:38px;padding:7px;border:1px solid #54b9ca88;border-radius:8px;background:#0a2937;color:#d9fbff;font:9px 'Space Mono',monospace}.mc-layout-buttons [data-layout-save]{grid-column:1/-1;background:#10505b;color:white}.layout-editing [data-layout-control]{outline:2px dashed #84f2ee!important;outline-offset:4px!important;z-index:190!important;touch-action:none!important;cursor:move!important;filter:drop-shadow(0 0 8px #5be5e8)}
      `;
      document.head.appendChild(style);
    }

    read() {
      try {
        const data = JSON.parse(root.localStorage.getItem(STORE_KEY) || '{}');
        return normalizeLayout(data.controls);
      } catch { return {}; }
    }

    apply() {
      for (const [name, element] of Object.entries(this.controls)) {
        const position = this.positions[name];
        if (!element) continue;
        if (!position) {
          ['position', 'left', 'right', 'top', 'bottom', 'transform'].forEach(key => { element.style[key] = ''; });
          continue;
        }
        const center = clampControlCenter(
          position.x * root.innerWidth,
          position.y * root.innerHeight,
          root.innerWidth,
          root.innerHeight,
          element.offsetWidth,
          element.offsetHeight
        );
        this.place(element, center.x + 'px', center.y + 'px');
      }
    }

    place(element, left, top) {
      const properties = { position: 'fixed', left, top, right: 'auto', bottom: 'auto', transform: 'translate(-50%, -50%)' };
      for (const [property, value] of Object.entries(properties)) element.style.setProperty(property, value, 'important');
    }

    refreshDeadzone() {
      const value = normalizeDeadzone(this.getDeadzone());
      this.deadzoneInput.value = String(value);
      this.deadzoneOutput.value = Math.round(value * 100) + '%';
    }

    open() {
      this.editor.hidden = false;
      this.editor.classList.add('open');
      this.openButton.setAttribute('aria-expanded', 'true');
      this.refreshDeadzone();
    }

    close() {
      this.setEditing(false);
      this.editor.hidden = true;
      this.editor.classList.remove('open');
      this.openButton.setAttribute('aria-expanded', 'false');
    }

    setEditing(enabled) {
      this.editing = Boolean(enabled);
      this.container.classList.toggle('layout-editing', this.editing);
      this.editButton.setAttribute('aria-pressed', String(this.editing));
      this.editButton.textContent = this.editing ? 'Concluir posicionamento' : 'Mover controles';
    }

    pointerDown(event) {
      if (!this.editing || !this.editor.classList.contains('open')) return;
      const element = event.target.closest?.('[data-layout-control]');
      if (!element || !Object.values(this.controls).includes(element)) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      const rect = element.getBoundingClientRect();
      this.drag = { element, pointerId: event.pointerId, offsetX: event.clientX - (rect.left + rect.width / 2), offsetY: event.clientY - (rect.top + rect.height / 2) };
      element.setPointerCapture?.(event.pointerId);
    }

    pointerMove(event) {
      if (!this.drag || this.drag.pointerId !== event.pointerId) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      const { element, offsetX, offsetY } = this.drag;
      const rect = element.getBoundingClientRect();
      const x = clamp(event.clientX - offsetX, rect.width / 2 + 8, root.innerWidth - rect.width / 2 - 8);
      const y = clamp(event.clientY - offsetY, rect.height / 2 + 8, root.innerHeight - rect.height / 2 - 8);
      this.place(element, x + 'px', y + 'px');
    }

    pointerUp(event) {
      if (!this.drag || this.drag.pointerId !== event.pointerId) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      const { element } = this.drag;
      const rect = element.getBoundingClientRect();
      const name = element.dataset.layoutControl;
      this.positions[name] = normalizeLayout({ [name]: { x: (rect.left + rect.width / 2) / root.innerWidth, y: (rect.top + rect.height / 2) / root.innerHeight } })[name];
      this.drag = null;
      try { element.releasePointerCapture?.(event.pointerId); } catch {}
    }

    save() {
      try { root.localStorage.setItem(STORE_KEY, JSON.stringify({ version: 1, controls: this.positions })); } catch {}
      this.setEditing(false);
    }

    reset() {
      this.positions = {};
      try { root.localStorage.removeItem(STORE_KEY); } catch {}
      this.apply();
      this.setEditing(false);
    }

    dispose() {
      this.close();
      this.openButton.removeEventListener('click', this.onOpenButton);
      this.editor.removeEventListener('click', this.onCloseButton);
      this.deadzoneInput.removeEventListener('input', this.onDeadzoneInput);
      this.editButton.removeEventListener('click', this.onEditButton);
      this.editor.querySelector('[data-layout-save]').removeEventListener('click', this.onSaveButton);
      this.editor.querySelector('[data-layout-reset]').removeEventListener('click', this.onResetButton);
      this.container.removeEventListener('pointerdown', this.onPointerDown, true);
      this.container.removeEventListener('pointermove', this.onPointerMove, true);
      this.container.removeEventListener('pointerup', this.onPointerUp, true);
      this.container.removeEventListener('pointercancel', this.onPointerUp, true);
      root.removeEventListener('resize', this.onResize);
      root.removeEventListener('pagehide', this.onPageHide);
    }
  }

  const api = { MobileControlLayout, clampControlCenter, normalizeDeadzone, normalizeLayout };
  root.NaveStarMobileControlLayout = MobileControlLayout;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
