# Arquitetura do NaveStar

O runtime de voo agora mantém um estado explícito por `GameStateManager`; transições são emitidas pelo `EventBus` e não mudam a identidade nem a autoridade dos serviços existentes. `FlightBootstrap` continua sendo o adaptador entre o motor novo e o cockpit legado.

## Baseline da evolução

O cockpit autenticado é servido por `index.php`. Seu JavaScript inline concentra o estado local, a projeção do universo em Canvas 2D, o piloto automático, o HUD e os adaptadores multiplayer. Os scripts de combate, mineração, tripulação, reboque, áudio e comandos móveis usam esse estado. As visualizações de cabine e tripulação já usam Three.js em cenas independentes. `world-catalog.php` fornece os identificadores, coordenadas e propriedades de corpos e estações. O catálogo também alimenta o mapa e os destinos de missões.

`multiplayer-api.php` expõe as ações existentes via `action`. `communications-api.php` atende mensagens e sinalização. A API de jogo autentica a sessão, usa CSRF para operações protegidas e acessa o banco via PDO. `src/` já contém repositório de posições, serviços de banco e sala de estação, controle de layout e carregamento de recursos privados. Posições de voo chegam de snapshots locais e persistidos, atualizações remotas, atracação, reconstrução e reboque. O destino visual de uma base lunar depende das coordenadas originais em relação à lua.

O cockpit tinha dois encadeamentos de `requestAnimationFrame` na mesma cena, para física e desenho. Ações de interface e partes do estado de combate e mineração já têm módulos próprios, embora ainda acessem variáveis do cockpit. A API concentra contratos de navegação, economia, combate e tripulação no mesmo arquivo.

No baseline, os seis scripts de testes PHP passaram. A suíte JavaScript acusou três incompatibilidades entre expectativas de voo vertical e o modelo planar iniciado na cópia de trabalho, além de um erro de sintaxe em `shipForwardVector`. Capturas do cockpit e métricas de renderização dependiam de restaurar a inicialização do script.

## Referências de interação

- A navegação horizontal e o posicionamento de naves grandes são referências de pilotagem. [Double Damage Games sobre Rebel Galaxy](https://blog.playstation.com/2014/10/17/rebel-galaxy-on-ps4-a-backwater-universe/comment-page-2/)
- A resposta rápida aos comandos e o boost permitem alternar entre exploração e combate. [ROCKFISH Games sobre EVERSPACE 2](https://store.steampowered.com/news/posts/?appids=1128920&enddate=1611938367&feed=steam_community_announcements)
- As ações contextuais e as opções de controle de Galaxy on Fire 2 são referências para reduzir a carga de comandos. [Manual de Galaxy on Fire 2](https://cdn.akamai.steamstatic.com/steam/apps/212010/manuals/Manual_GoF2FullHD_STEAM_ENG.pdf)
- A assistência de voo e a indicação de velocidade informam o desenho dos controles e do HUD. [Manual de Elite Dangerous](https://hosting.zaonce.net/elite/website/assets/ELITE-DANGEROUS-GAME-MANUAL.pdf)
