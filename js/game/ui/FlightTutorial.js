export const FLIGHT_TUTORIAL_STEPS = [
  ['Acelere com W ou ↑; no celular, empurre o joystick para cima.', (state, start) => state.speed > start.speed + 2],
  ['Reduza a velocidade com S ou ↓; no celular, puxe o joystick para baixo.', (state, start) => state.speed < start.speed - 1],
  ['Vire com A/D ou ←/→; no celular, mova o joystick para os lados.', (state, start) => Math.abs(Math.sin((state.yaw - start.yaw) / 2)) > .13],
  ['Selecione um alvo com T ou abra ALVO no menu do celular.', (state, start) => state.target !== start.target],
  ['Use Shift ou BOOST para acionar o propulsor.', (state, start) => state.boost < start.boost - 5],
  ['Use X ou FREAR até a nave parar.', state => state.speed < .25],
  ['Aproxime-se de um asteroide e acione E ou MINERAR.', state => state.mining],
  ['Selecione uma estação no mapa ou no planejador de rotas.', state => state.stationSelected],
  ['Aproxime-se da estação e use ACOPLAR.', state => state.docked],
  ['Abra o mercado de uma estação comercial e venda minério.', (state, start) => state.sales > start.sales]
];

export class FlightTutorial {
  constructor(onSelectStep = () => {}) {
    this.onSelectStep = onSelectStep;
    this.step = -1;
    this.element = document.createElement('section');
    this.element.className = 'flight-tutorial';
    this.element.hidden = true;
    this.element.setAttribute('aria-label', 'Tutorial de voo');
    this.copy = document.createElement('p');
    this.copy.setAttribute('role', 'status');
    this.copy.setAttribute('aria-live', 'polite');
    this.closeButton = document.createElement('button');
    this.closeButton.type = 'button';
    this.closeButton.addEventListener('click', () => this.close());
    this.element.append(this.copy, this.closeButton);
    document.body.append(this.element);
  }

  start(state) {
    this.element.hidden = false;
    this.showStep(0, state);
  }

  showStep(index, state) {
    this.step = index;
    this.startState = state;
    const completed = index >= FLIGHT_TUTORIAL_STEPS.length;
    this.copy.textContent = FLIGHT_TUTORIAL_STEPS[index]?.[0] ?? 'Tutorial concluído. Você já pode pilotar.';
    this.closeButton.textContent = completed ? 'Fechar tutorial' : 'Pular tutorial';
    this.onSelectStep(completed ? -1 : index);
  }

  update(state) {
    const current = FLIGHT_TUTORIAL_STEPS[this.step];
    if (current?.[1](state, this.startState)) this.showStep(this.step + 1, state);
  }

  close() {
    this.step = -1;
    this.element.hidden = true;
    this.onSelectStep(-1);
  }
}
