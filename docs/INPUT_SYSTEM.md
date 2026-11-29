# Entrada de voo

O editor móvel persiste o arranjo dos controles e a zona morta analógica por dispositivo. O ajuste da zona morta também é aplicado aos eixos do gamepad.

Gamepad padrao: eixo esquerdo pilota; A/B disparam armas; X/Y ativam boost/freio; LB/RB deslocam lateralmente; cima seleciona alvo; baixo executa a acao contextual.

`js/game/adapters/InputManager.js` consolida fontes digitais e analogicas no contrato de voo: aceleracao, guinada, deslocamento lateral, freio, boost, disparo, interacao e selecao de alvo. O FlightSystem continua sendo o unico responsavel por converter esse contrato em movimento.

Os contextos FLIGHT, COMBAT, STATION, PASSENGER, COPILOT, MARKET, CHAT, MAP, SETTINGS e MODAL bloqueiam comandos de voo fora de FLIGHT e COMBAT. O adaptador preserva o controlador classico enquanto a migracao de entrada prossegue.

flight-combat.js combina teclado, mouse e joystick em guinada, aceleração, deslocamento lateral, frenagem e boost. O modelo aplica os mesmos limites a esses comandos. A ajuda oferece Arcade, Simulação e Legado e persiste o perfil escolhido.

Menus, interiores, perda de foco e aba oculta liberam comandos contínuos. A lista de teclas está em [JOGABILIDADE.md](../JOGABILIDADE.md). Ainda falta remapeamento individual.
