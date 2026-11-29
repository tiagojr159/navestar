export class ResourceManager {
  constructor(onError = error => console.error('Falha ao liberar recurso do jogo.', error)) {
    this.cleanups = [];
    this.disposed = false;
    this.onError = onError;
  }

  add(resource) {
    const cleanup = typeof resource === 'function'
      ? resource
      : typeof resource?.dispose === 'function'
        ? () => resource.dispose()
        : null;
    if (!cleanup) throw new TypeError('O recurso precisa ser uma funcao ou implementar dispose().');
    if (this.disposed) {
      this.run(cleanup);
      return resource;
    }
    this.cleanups.push(cleanup);
    return resource;
  }

  listen(target, type, listener, options) {
    target.addEventListener(type, listener, options);
    let active = true;
    const remove = () => {
      if (!active) return;
      active = false;
      target.removeEventListener(type, listener, options);
    };
    this.add(remove);
    return remove;
  }

  dispose() {
    if (this.disposed) return;
    this.disposed = true;
    for (let index = this.cleanups.length - 1; index >= 0; index--) this.run(this.cleanups[index]);
    this.cleanups.length = 0;
  }

  run(cleanup) {
    try { cleanup(); } catch (error) { this.onError(error); }
  }
}
