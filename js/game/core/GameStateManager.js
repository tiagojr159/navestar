export const FLIGHT_STATES = Object.freeze([
  'FLIGHT', 'COMBAT', 'MINING', 'DOCKING', 'DOCKED',
  'TOWED', 'DESTROYED', 'COPILOT', 'PASSENGER', 'CINEMATIC'
]);

export class GameStateManager {
  constructor({ initial = 'FLIGHT', events = null, states = FLIGHT_STATES } = {}) {
    this.states = new Set(states);
    if (!this.states.has(initial)) throw new RangeError('Estado inicial de jogo desconhecido.');
    this.current = initial;
    this.sequence = 0;
    this.events = events;
  }

  transition(next, detail = {}) {
    if (!this.states.has(next)) throw new RangeError('Estado de jogo desconhecido.');
    if (next === this.current) return null;
    const previous = this.current;
    const change = { ...detail, previous, current: next, sequence: ++this.sequence };
    this.events?.emit('state:exit', { ...change, state: previous });
    this.current = next;
    this.events?.emit('state:enter', { ...change, state: next });
    this.events?.emit('state:change', change);
    return change;
  }

  get value() {
    return this.current;
  }

  get isStable() {
    return this.current !== 'DOCKING' && this.current !== 'CINEMATIC';
  }
}
