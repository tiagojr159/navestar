const steps = [
  ['Acelere com W ou empurre o joystick para cima.', (state, start) => state.speed > start.speed + 2],
  ['Reduza a velocidade com S ou puxe o joystick para baixo.', (state, start) => state.speed < start.speed - 1],
  ['Vire na horizontal com as setas ou com o joystick.', (state, start) => Math.abs(Math.sin((state.yaw - start.yaw) / 2)) > .13],
  ['Selecione um alvo com T, com o botão ALVO ou com um toque.', (state, start) => state.target !== start.target],
  ['Use Shift ou BOOST para acionar o propulsor.', (state, start) => state.boost < start.boost - 5],
  ['Use X ou FREAR até a nave parar.', state => state.speed < .25],
  ['Aproxime-se de um asteroide e acione MINERAR ou F.', state => state.mining],
  ['Selecione uma estação no mapa ou no planejador de rotas.', state => state.stationSelected],
  ['Aproxime-se da estação e use o comando ATRACAR.', state => state.docked],
  ['Abra o mercado de uma estação comercial e venda minério.', (state, start) => state.sales > start.sales]
];

export class FlightTutorial {
  constructor(onSelectStep = () => {}) {
    this.onSelectStep = onSelectStep;
    this.step = -1;
    this.element = document.createElement('section');
    this.element.className = 'flight-tutorial';
    this.element.hidden = true;
    this.copy = document.createElement('p');
    this.copy.setAttribute('role', 'status');
    const skip = document.createElement('button');
    skip.type = 'button';
    skip.textContent = 'Encerrar tutorial';
    skip.addEventListener('click', () => this.close());
    this.element.append(this.copy, skip);
    document.body.append(this.element);
  }

  start(state) {
    this.element.hidden = false;
    this.showStep(0, state);
  }

  showStep(index, state) {
    this.step = index;
    this.startState = state;
    this.copy.textContent = steps[index]?.[0] ?? 'Tutorial concluído.';
    this.onSelectStep(index);
  }

  update(state) {
    const current = steps[this.step];
    if (current?.[1](state, this.startState)) this.showStep(this.step + 1, state);
  }

  close() {
    this.step = -1;
    this.element.hidden = true;
    this.onSelectStep(-1);
  }
}
