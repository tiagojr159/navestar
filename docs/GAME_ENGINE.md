# Motor de voo

`GameStateManager` publica transições de `FLIGHT`, `COMBAT`, `MINING`, `DOCKING`, `DOCKED`, `TOWED`, `DESTROYED`, `COPILOT`, `PASSENGER` e `CINEMATIC`. O bootstrap lê o estado antes e depois da física e expõe `state:exit`, `state:enter` e `state:change` no `EventBus`. `document.body.dataset.flightState` oferece um ponto estável para integrações visuais.

`EventBus` organiza eventos internos e remove handlers por unsubscribe ou limpeza do canal. Adaptadores preservam os eventos legados `navestar:*` usados pelo cockpit.

`ResourceManager` registra listeners e recursos descartaveis, limpa em ordem inversa e aceita a descarga imediata de recursos que terminem de carregar depois da saida da pagina. `FlightBootstrap` tambem evita iniciar duas vezes e encerra o loop ao liberar o runtime.

O módulo GameLoop mantém um agendamento de renderização para o cockpit e avança a simulação a 60 Hz. Acumula até seis passos por quadro e reinicia o relógio quando a aba fica invisível. GameEngine coordena física e desenho. HUD e mapa são atualizados em intervalos de pelo menos 65 ms.

A câmera usa os dois últimos passos físicos para interpolar a posição. Snapshots e correções externas assumem a posição recebida. As cenas independentes de estação e cabine têm seus próprios ciclos de ativação.

FlightBootstrap cria a colisão, o roteamento, o interpolador de naves, a qualidade e o tutorial. O cockpit fornece adaptadores para física, desenho e HUD. O bootstrap mantém os eventos de qualidade, tutorial e venda confirmada e remove os listeners na saída.
