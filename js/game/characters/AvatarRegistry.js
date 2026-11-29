export const AVATAR_CODES = Object.freeze([
  'captain', 'pilot', 'engineer', 'medic', 'security',
  'navigator', 'scientist', 'comms', 'mechanic', 'cadet'
]);

export class AvatarRegistry {
  constructor(factory = (...args) => globalThis.createCrewAvatarModel?.(...args)) {
    this.factory = factory;
    this.indices = new Map(AVATAR_CODES.map((code, index) => [code, index]));
  }

  indexForCode(code) {
    return this.indices.get(String(code ?? '')) ?? 0;
  }

  codeForIndex(index) {
    const normalized = Number.isInteger(Number(index)) ? Number(index) : 0;
    return AVATAR_CODES[normalized] ?? AVATAR_CODES[0];
  }

  create(THREE, code, parent, helpers) {
    if (typeof this.factory !== 'function') throw new Error('Fábrica de avatares indisponível.');
    const index = this.indexForCode(code);
    const model = this.factory(THREE, index, parent, helpers);
    if (!model || typeof model !== 'object') throw new Error('O modelo de avatar não foi criado.');
    return model;
  }
}
