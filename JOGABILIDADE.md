# Pilotagem e combate

## Computador

| Controle | Ação |
| --- | --- |
| W / S | Acelerar / reduzir velocidade |
| A / D | Virar à esquerda ou à direita |
| Q / E | Deslocar lateralmente |
| ← / → e ↑ / ↓ | Virar e ajustar a velocidade |
| Botão direito + mouse horizontal | Virar em direção ao cursor |
| Alt + arrastar na horizontal | Observar ao redor da nave |
| Botão esquerdo ou Espaço, segurando | Tiro contínuo com a primeira arma |
| F2 / F3 / F4, segurando | Disparar armas adicionais |
| Shift | Boost enquanto houver carga |
| X | Frear |
| T | Selecionar próximo contato do radar próximo |
| C | Centralizar a câmera |
| V | Alternar entre cockpit, perseguição e observação horizontal |
| R | Selecionar a nave mais próxima |
| F | Atracar quando disponível ou iniciar / interromper mineração |
| B | Ativar ou cancelar o piloto automático |
| G | Alternar assistência de voo |

O menu de ajuda do voo permite escolher Arcade, Simulação ou Legado. O perfil Legado mantém A/D para deslocamento lateral e E para mineração. A Simulação começa com assistência reduzida e mantém a inércia lateral por mais tempo.

Clique em uma nave ou asteroide para selecionar. Selecionar um alvo informa distância e integridade; a nave ainda precisa apontar para ele. Os cliques nas estações e nos contêineres continuam disponíveis. O botão CONTROLES abre a ajuda dentro do jogo.

## Celular

O joystick esquerdo controla a direção para os lados e a aceleração ao empurrar para cima ou para baixo; esse eixo controla apenas a velocidade e nunca a altitude. Uma diagonal combina direção e aceleração. Use + e − como alternativa, BOOST para acelerar temporariamente e FREAR para parar. Segure ATIRAR com um dedo enquanto manobra com o outro. Toque em um contato ou use ALVO para selecionar.

## Regras

- A nave se move no plano XZ e a física avança em passos de 1/60 s. A velocidade de cruzeiro chega a 1.800 km/s e o boost chega a 3.000 km/s. O boost precisa recuperar pelo menos 25% depois de esgotado.
- A altitude física da nave permanece em Y = 0. O joystick, o teclado, a câmera, a rota e a sincronização multiplayer não mudam a altitude.
- Alcance de 25.000 km. A assistência de mira permite pequenos desvios: raio do alvo mais 4,5% da profundidade. Alvos atrás da nave e fora do alcance não recebem dano.
- O contato mais próximo dentro do cone de tiro recebe o disparo. Selecionar outro contato não permite atravessar o primeiro.
- Cadência por arma: pulso 180 ms, íons 320 ms, plasma 650 ms e singularidade 1.100 ms. Uma requisição por arma fica em andamento de cada vez.
- O servidor desconta munição inclusive nos tiros livres ou errados. Contra jogadores, ele verifica alinhamento e distância no plano XZ, disponibilidade das naves, arma equipada e cadência por nave e arma. A destruição mantém o fluxo de destroços e recuperação de carga.
- Recargas multiplayer também são confirmadas pelo servidor: até 30 projéteis por 30 CR, perto de uma estação operacional. Uma sincronização antiga não repõe munição que já foi disparada. A tabela de cadência é criada automaticamente; a migração opcional está em `database/migrations/20261111_flight_combat.sql`.
- Asteroides usam o estoque e a regeneração locais já existentes. Fragmentação remove colisão e marcador do radar; dano e fragmentos mantêm a integração com mineração e carga. A destruição dos asteroides não é sincronizada entre jogadores.
- Menus, interiores, perda de foco e mudança de aba suspendem os comandos e liberam o tiro. Passageiros não podem pilotar ou atirar. Copilotos mantêm acesso às armas.

## Verificação

```powershell
node --test tests/flight-combat.test.cjs
C:/xampp/php/php.exe tests/combat-rules.test.php
C:/xampp/php/php.exe -l index.php
C:/xampp/php/php.exe -l multiplayer-api.php
```

Os testes exercitam diferentes taxas de quadros, direção analógica, frenagem, boost, mira planar, fragmentação, cadência, liberação de comandos e confirmação de dano. O teste PHP verifica as regras de alinhamento e alcance usadas pelo endpoint real.

Referências de design: [Rebel Galaxy Outlaw](https://rebel-galaxy.com/choosing-a-playstyle-in-rebel-galaxy-outlaw/), pela assistência de mira e perseguição opcionais, e [Galaxy on Fire 2 — manual oficial](https://shared.akamai.steamstatic.com/store_item_assets/steam/apps/212010/manuals/Manual_GoF2FullHD_STEAM_ENG.pdf?t=1447355835), pela adaptação da pilotagem a diferentes dispositivos. A combinação de controles e os valores de balanceamento acima são específicos do NaveStar.
