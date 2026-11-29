export class EventBus {
  constructor() {
    this.channels = new Map();
  }

  on(name, listener) {
    if (typeof listener !== 'function') throw new TypeError('O listener do evento precisa ser uma funcao.');
    let listeners = this.channels.get(name);
    if (!listeners) this.channels.set(name, listeners = new Set());
    listeners.add(listener);
    let active = true;
    return () => {
      if (!active) return;
      active = false;
      listeners.delete(listener);
      if (listeners.size === 0) this.channels.delete(name);
    };
  }

  once(name, listener) {
    let unsubscribe;
    unsubscribe = this.on(name, payload => {
      unsubscribe();
      listener(payload);
    });
    return unsubscribe;
  }

  emit(name, payload) {
    const listeners = Array.from(this.channels.get(name) ?? []);
    for (const listener of listeners) listener(payload);
    return listeners.length;
  }

  clear(name) {
    if (name === undefined) this.channels.clear();
    else this.channels.delete(name);
  }
}
