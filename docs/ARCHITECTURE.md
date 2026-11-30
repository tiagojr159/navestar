# Arquitetura do NaveStar

`MissionContractService` mantÃ©m o ciclo de contratos multiplayer no servidor. O cliente inicia o contrato na origem, solicita o embarque de cada novo grupo de passageiros e recebe pagamentos apenas nos destinos; o progresso restaurado vem da tabela de estado.


`WreckLootService` concentra a reivindicaÃ§Ã£o transacional de destroÃ§os: resolve a nave do piloto ou copiloto, valida alcance/capacidade, transfere recursos e marca o destroÃ§o concluÃ­do. O controlador HTTP mantÃ©m mÃ©todo e formato de resposta.

`RareMiningService` concentra a extraÃ§Ã£o de asteroides raros, incluindo estado de trÃ¢nsito, alcance, casco, estoque e liquidaÃ§Ã£o transacional. O limite de carga agora inclui gelo armazenado e peso de equipamento/combustÃ­vel antes de conceder minÃ©rio.

`IceMiningService` concentra a extraÃ§Ã£o em asteroides de gelo e luas autorizadas, validando nave, alcance planar e capacidade e atualizando estoque e carga na mesma transaÃ§Ã£o. O endpoint mantÃ©m os contratos JSON existentes; a verificaÃ§Ã£o concorrente de bloqueios ainda requer MySQL.

`CargoJettisonService` valida o minÃ©rio disponÃ­vel, a posiÃ§Ã£o do contÃªiner e a condiÃ§Ã£o da nave, transferindo a carga para um destroÃ§o com expiraÃ§Ã£o de 24 horas na mesma transaÃ§Ã£o.

`AsteroidImpactService` valida o identificador, aplica o cooldown por nave da sessÃ£o e atualiza casco/velocidade sob transaÃ§Ã£o e bloqueio de linha no MySQL.

`TowEquipmentService` atende compra e instalaÃ§Ã£o do rebocador, verificando estaÃ§Ã£o, proximidade, saldo, minÃ©rio e capacidade e liquidando crÃ©ditos, inventÃ¡rio e equipamento em uma transaÃ§Ã£o.

O runtime de voo agora mantÃ©m um estado explÃ­cito por `GameStateManager`; transiÃ§Ãµes sÃ£o emitidas pelo `EventBus` e nÃ£o mudam a identidade nem a autoridade dos serviÃ§os existentes. `FlightBootstrap` continua sendo o adaptador entre o motor novo e o cockpit legado.

## Baseline da evoluÃ§Ã£o

O cockpit autenticado Ã© servido por `index.php`. Seu JavaScript inline concentra o estado local, a projeÃ§Ã£o do universo em Canvas 2D, o piloto automÃ¡tico, o HUD e os adaptadores multiplayer. Os scripts de combate, mineraÃ§Ã£o, tripulaÃ§Ã£o, reboque, Ã¡udio e comandos mÃ³veis usam esse estado. As visualizaÃ§Ãµes de cabine e tripulaÃ§Ã£o jÃ¡ usam Three.js em cenas independentes. `world-catalog.php` fornece os identificadores, coordenadas e propriedades de corpos e estaÃ§Ãµes. O catÃ¡logo tambÃ©m alimenta o mapa e os destinos de missÃµes.

`multiplayer-api.php` expÃµe as aÃ§Ãµes existentes via `action`. `communications-api.php` atende mensagens e sinalizaÃ§Ã£o. A API de jogo autentica a sessÃ£o, usa CSRF para operaÃ§Ãµes protegidas e acessa o banco via PDO. `src/` jÃ¡ contÃ©m repositÃ³rio de posiÃ§Ãµes, serviÃ§os de banco e sala de estaÃ§Ã£o, controle de layout e carregamento de recursos privados. PosiÃ§Ãµes de voo chegam de snapshots locais e persistidos, atualizaÃ§Ãµes remotas, atracaÃ§Ã£o, reconstruÃ§Ã£o e reboque. O destino visual de uma base lunar depende das coordenadas originais em relaÃ§Ã£o Ã  lua.

O cockpit tinha dois encadeamentos de `requestAnimationFrame` na mesma cena, para fÃ­sica e desenho. AÃ§Ãµes de interface e partes do estado de combate e mineraÃ§Ã£o jÃ¡ tÃªm mÃ³dulos prÃ³prios, embora ainda acessem variÃ¡veis do cockpit. A API concentra contratos de navegaÃ§Ã£o, economia, combate e tripulaÃ§Ã£o no mesmo arquivo.

No baseline, os seis scripts de testes PHP passaram. A suÃ­te JavaScript acusou trÃªs incompatibilidades entre expectativas de voo vertical e o modelo planar iniciado na cÃ³pia de trabalho, alÃ©m de um erro de sintaxe em `shipForwardVector`. Capturas do cockpit e mÃ©tricas de renderizaÃ§Ã£o dependiam de restaurar a inicializaÃ§Ã£o do script.

## ReferÃªncias de interaÃ§Ã£o

- A navegaÃ§Ã£o horizontal e o posicionamento de naves grandes sÃ£o referÃªncias de pilotagem. [Double Damage Games sobre Rebel Galaxy](https://blog.playstation.com/2014/10/17/rebel-galaxy-on-ps4-a-backwater-universe/comment-page-2/)
- A resposta rÃ¡pida aos comandos e o boost permitem alternar entre exploraÃ§Ã£o e combate. [ROCKFISH Games sobre EVERSPACE 2](https://store.steampowered.com/news/posts/?appids=1128920&enddate=1611938367&feed=steam_community_announcements)
- As aÃ§Ãµes contextuais e as opÃ§Ãµes de controle de Galaxy on Fire 2 sÃ£o referÃªncias para reduzir a carga de comandos. [Manual de Galaxy on Fire 2](https://cdn.akamai.steamstatic.com/steam/apps/212010/manuals/Manual_GoF2FullHD_STEAM_ENG.pdf)
- A assistÃªncia de voo e a indicaÃ§Ã£o de velocidade informam o desenho dos controles e do HUD. [Manual de Elite Dangerous](https://hosting.zaonce.net/elite/website/assets/ELITE-DANGEROUS-GAME-MANUAL.pdf)

## ModularizaÃ§Ã£o do backend â€” 30 de novembro de 2026

A aÃ§Ã£o `weapon-reload` agora delega validaÃ§Ã£o e transaÃ§Ã£o para `src/Services/StationWeaponService.php`. O serviÃ§o mantÃ©m o contrato HTTP, bloqueia nave/inventÃ¡rio/saldo durante a operaÃ§Ã£o, mede alcance no plano XZ e faz rollback em falhas de regra ou exceÃ§Ãµes. O controlador de rota permanece em `multiplayer-api.php`.

## ModularizaÃ§Ã£o do fluxo de abastecimento â€” 30 de novembro de 2026

`station-refuel` agora delega validaÃ§Ã£o, verificaÃ§Ã£o planar, dÃ©bito de crÃ©ditos e atualizaÃ§Ã£o de combustÃ­vel a `src/Services/StationFuelService.php`. O controlador mantÃ©m o mÃ©todo POST e o contrato de resposta JSON. A rota antiga jÃ¡ calculava alcance em XZ; a extraÃ§Ã£o manteve essa regra e passou a centralizÃ¡-la em `PlanarWorldPolicy`.

## ModularizaÃ§Ã£o do reparo â€” 30 de novembro de 2026

`station-repair` passou a delegar sua transaÃ§Ã£o a `src/Services/StationRepairService.php`. O serviÃ§o aplica o limite de casco por classe, custo fixo, reparo mÃ¡ximo por chamada, validaÃ§Ã£o de proximidade em XZ e rollback das falhas. A rota HTTP permanece em `multiplayer-api.php`.

## ModularizaÃ§Ã£o do reparo â€” 30 de novembro de 2026

`station-repair` agora delega a transaÃ§Ã£o para `src/Services/StationRepairService.php`. O serviÃ§o aplica limite de casco por classe, custo fixo, reparo mÃ¡ximo, alcance em XZ e rollback das falhas. A rota continua em `multiplayer-api.php`.

## ModularizaÃ§Ã£o da venda de recursos â€” 30 de novembro de 2026

`station-sale` agora delega a venda do estoque da nave ou do cofre da estaÃ§Ã£o a `src/Services/StationSaleService.php`. O serviÃ§o valida recurso, origem, quantidade e estaÃ§Ã£o; executa a retirada e o crÃ©dito na mesma transaÃ§Ã£o; conserva o preÃ§o de venda em 50% da cotaÃ§Ã£o-base e devolve os dados de carga e cofre no formato anterior.

## ExtraÃ§Ã£o do banco da estaÃ§Ã£o â€” 30 de novembro de 2026

`station-bank` agora delega GET e POST para `StationBankService::handle`. O serviÃ§o centraliza validaÃ§Ã£o, saldo, depÃ³sito em lote, recursos, equipamento, muniÃ§Ã£o e consultas do painel. As retiradas e depÃ³sitos ficam dentro de uma transaÃ§Ã£o, as quantidades usam listas fixas de colunas SQL e a resposta conserva os campos esperados pela interface.

## Consulta do estaleiro â€” 30 de novembro de 2026

A leitura da frota no estaleiro foi movida para `src/Services/ShipyardService.php`. O serviÃ§o valida estaÃ§Ã£o ativa, proximidade horizontal e monta o contrato com saldo, naves armazenadas e disponibilidade por estaÃ§Ã£o. As operaÃ§Ãµes de compra e ativaÃ§Ã£o continuam no endpoint e sÃ£o as prÃ³ximas responsabilidades do estaleiro a migrar.

## Compra e ativaÃ§Ã£o de naves â€” 30 de novembro de 2026

`station-ship-purchase` e `station-ship-activate` agora delegam suas transaÃ§Ãµes ao `ShipyardService`. O serviÃ§o conserva preÃ§os, tripulaÃ§Ã£o ativa como bloqueio, casco e equipamento inicial do interceptor, armazena a nave substituÃ­da na estaÃ§Ã£o e encerra negociaÃ§Ãµes ao ativar outra nave.

O serviÃ§o aplica `FOR UPDATE` nas leituras bloqueantes somente em MySQL; SQLite omite a clÃ¡usula especÃ­fica do servidor e exercita as mesmas transaÃ§Ãµes em testes isolados.

`weapon-upgrade` tambÃ©m delega ao `StationWeaponService`; validaÃ§Ã£o de nave, classe, arma-base, alcance, saldo e instalaÃ§Ã£o Ãºnica ficam no mesmo serviÃ§o dos fluxos de muniÃ§Ã£o e venda.

`weapon-purchase` foi migrado para o mesmo serviÃ§o. O peso pÃ³s-compra considera minÃ©rio restante, gelo, equipamentos nÃ£o armamentistas, remoÃ§Ã£o dos armamentos atualmente montados, combustÃ­vel e os 700 kg do novo canhÃ£o.

`weapon-toggle` tambÃ©m delega montagem e remoÃ§Ã£o a `StationWeaponService`, que centraliza o limite de carga apÃ³s a troca, restriÃ§Ã£o de cargueiro e contrato de mounts consumido pelo cockpit.

## AtracaÃ§Ã£o e desacoplamento â€” 30 de novembro de 2026

`station-dock` e `station-undock` agora delegam as transiÃ§Ãµes a `DockingService`. A atracaÃ§Ã£o mantÃ©m chegada de passageiros, atualizaÃ§Ã£o de tripulaÃ§Ã£o e ocupantes; o desacoplamento cancela convites pendentes e trocas abertas. Ambas as mutaÃ§Ãµes usam transaÃ§Ã£o e preservam as coordenadas fÃ­sicas no plano XZ.

`passenger-book`, `passenger-request` e `passenger-request-respond` delegam o fluxo a `PassengerService`. A tarifa da passagem continua sendo calculada no servidor pela distÃ¢ncia XZ. Pedidos, autorizaÃ§Ã£o do piloto, capacidade, saldo, transferÃªncia e embarque usam transaÃ§Ãµes e preservam os contratos JSON consumidos pela interface.

O terminal adiciona `market-quotes.js` para cÃ¡lculos de apresentaÃ§Ã£o sem autoridade econÃ´mica. A cotaÃ§Ã£o de muniÃ§Ã£o acompanha a quantidade ativa e corresponde Ã  regra de repasse do serviÃ§o; preÃ§o e crÃ©dito final continuam sendo calculados pelo servidor.

`weapon-sale` identifica a muniÃ§Ã£o pela arma selecionada persistida em `ships.selected_weapon_code`. Isso mantÃ©m a quantidade cotada pelo cockpit alinhada ao item consumido pelo serviÃ§o quando hÃ¡ mais de uma arma montada.

`station-trade-start`, `station-trade-list`, `station-trade-get`, `station-trade-update`, `station-trade-lock` e `station-trade-cancel` delegam a `StationTradeService`. A liquidaÃ§Ã£o bloqueia as carteiras e naves em ordem de jogador, confere saldo e peso completo do porÃ£o (incluindo gelo) e transfere crÃ©ditos e minÃ©rios na mesma transaÃ§Ã£o.

## Ataque a estaÃ§Ãµes â€” 30 de novembro de 2026

`station-attack` agora delega elegibilidade, alcance planar, consumo de muniÃ§Ã£o e dano Ã  estaÃ§Ã£o a `StationCombatService`. O dÃ©bito de muniÃ§Ã£o e a atualizaÃ§Ã£o condicional do casco compartilham uma transaÃ§Ã£o; uma estaÃ§Ã£o jÃ¡ destruÃ­da nÃ£o recebe mais dano e o disparo Ã© revertido.

## Venda de armas e muniÃ§Ã£o â€” 30 de novembro de 2026

`weapon-sale` agora delega ao `StationWeaponService`, junto com `weapon-reload`. As duas operaÃ§Ãµes validam estaÃ§Ã£o e alcance XZ, mantÃªm saldo e estoque na mesma transaÃ§Ã£o e usam as regras de inventÃ¡rio e revenda atuais. A venda da arma selecionada escolhe a prÃ³xima arma vÃ¡lida do inventÃ¡rio.

## Tripulacao â€” 30 de novembro de 2026

`crew-request`, `crew-invite`, `crew-respond` e `crew-leave` agora delegam a `CrewService`. Aceitar convite ou pedido verifica a presenÃ§a dos dois jogadores e atualiza o registro de tripulaÃ§Ã£o e o ocupante na mesma transaÃ§Ã£o. O aceite de pedido iniciado pelo copiloto agora embarca corretamente o solicitante como copiloto. O teste SQLite cobre os dois sentidos de aceite, recusa e saÃ­da.

## MineraÃ§Ã£o comum autoritativa â€” 30 de novembro de 2026

A mineraÃ§Ã£o de asteroides comuns no multiplayer agora chama `common-mine`, que valida a identidade da nave (piloto ou copiloto), posiÃ§Ã£o e alcance no plano XZ, reserva individual, capacidade de carga e intervalo da extraÃ§Ã£o antes de gravar minÃ©rio. A reserva individual e os tempos de regeneraÃ§Ã£o/ciclo ficam em `player_asteroid_reserves`, adicionada ao esquema e Ã  migraÃ§Ã£o `20261130_player_asteroid_reserves.sql`. A sincronizaÃ§Ã£o de voo do copiloto deixou de transformar diferenÃ§as de carga fornecidas pelo navegador em recursos no banco. ExtraÃ§Ãµes de gelo, minÃ©rio raro e destroÃ§os seguem pelos fluxos autoritativos existentes.

A validaÃ§Ã£o de banco em 30 de novembro encontrou um MySQL legado sem ledger de migraÃ§Ãµes, duas tabelas de migraÃ§Ãµes anteriores ausentes e uma divergÃªncia de coordenadas de HÃ©lios. `baseline-legacy` nÃ£o foi executado, para nÃ£o registrar como aplicadas migraÃ§Ãµes sem conferir toda a estrutura e os dados atuais. A nova tabela de reserva estÃ¡ definida na migraÃ§Ã£o, aguardando reconciliaÃ§Ã£o desse banco.

AtualizaÃ§Ã£o de 30 de novembro de 2026: `StationCombatService` usa o teste geomÃ©trico de segmento XZ de `combat-rules.php`. Corpos do catÃ¡logo e estaÃ§Ãµes ativas bloqueiam tiros; a estaÃ§Ã£o alvo Ã© excluÃ­da dos obstÃ¡culos. Tiros bloqueados retornam conflito antes de abrir a transaÃ§Ã£o, preservando muniÃ§Ã£o. `multiplayer-api.php` limita yaw de sincronizaÃ§Ã£o e de tiro Ã  taxa de rotaÃ§Ã£o compatÃ­vel com o Ãºltimo estado persistido.

O ataque manual a estaÃ§Ã£o preserva o contrato HTTP existente `{station}`: o cliente nÃ£o escolhe o Ã¢ngulo do disparo. `StationCombatService` lÃª `ships.heading` persistido e exige que a estaÃ§Ã£o esteja dentro do cone de tiro; a validaÃ§Ã£o ocorre antes da transaÃ§Ã£o e do consumo de muniÃ§Ã£o.

Ataques a estaÃ§Ãµes compartilham `ship_weapon_cooldowns` com os disparos contra naves. A linha por nave e tipo de arma Ã© bloqueada e verificada na mesma transaÃ§Ã£o do dÃ©bito de muniÃ§Ã£o e do dano, impedindo que a rota de estaÃ§Ã£o ignore a cadÃªncia ou que chamadas concorrentes passem pelo mesmo intervalo.

Combate multiplayer de asteroides comuns: `weapon-fire` valida IDs do catÃ¡logo, mira e obstÃ¡culos no servidor, aplica dano por nave/arma na transaÃ§Ã£o do tiro e publica estados prÃ³ximos pelo polling `combat-world`. A tabela `world_asteroid_combat_state` mantÃ©m destruiÃ§Ã£o compartilhada por 20 minutos; `common-mine` recusa mineraÃ§Ã£o durante essa janela. MigraÃ§Ã£o nova: `20261130_shared_asteroid_combat.sql`.

A verificaÃ§Ã£o de linha de tiro tambÃ©m inclui naves ativas prÃ³ximas, alÃ©m de corpos celestes, asteroides e estaÃ§Ãµes. O alvo selecionado e a nave atacante sÃ£o excluÃ­dos da lista de obstÃ¡culos.


TowingService concentra elegibilidade, alcance planar, escolha da estaÃ§Ã£o e transaÃ§Ãµes para iniciar reboques ou solicitar e responder a resgate. O mÃ©todo worldState processa expiraÃ§Ã£o, chegada dos reboques e serializaÃ§Ã£o da resposta multiplayer.

Desembarque de passageiros tambÃ©m pertence a PassengerService. O serviÃ§o decide se a viagem foi concluÃ­da ou cancelada por saÃ­da antecipada, atualiza a presenÃ§a na estaÃ§Ã£o e grava o horÃ¡rio de chegada apenas no destino.


A movimentaÃ§Ã£o de avatares em estaÃ§Ãµes e no compartimento de passageiros delega limites, autorizaÃ§Ã£o e prevenÃ§Ã£o de sobreposiÃ§Ã£o a StationRoomService. O serviÃ§o bloqueia as linhas concorrentes no MySQL e mantÃ©m o movimento atual em XZ da sala.


`CombatWorldService` reÃºne a consulta de destroÃ§os prÃ³ximos, a limpeza dos drops expirados e o estado de dano dos asteroides no setor planar do piloto.


`ShipRespawnService` coordena reconstruÃ§Ã£o do proprietÃ¡rio na Base Lunar, encerramento da tripulaÃ§Ã£o/passagens da nave destruÃ­da e retorno do usuÃ¡rio ao modo estaÃ§Ã£o dentro de uma transaÃ§Ã£o.


`FlightSyncService` concentra leitura de snapshots, validaÃ§Ã£o planar e limite de movimento, bloqueios, estado de reboque e reconciliaÃ§Ã£o de armamentos autorizados. O adaptador HTTP preserva mÃ©todo, autenticaÃ§Ã£o e formato JSON.


`AsteroidFieldService` valida a nave de piloto/copiloto e monta os campos de asteroides raros e gelados, aplicando alcance planar e serializando o contrato do cliente; o adaptador mant�m a semeadura dos dados.

`MultiplayerStateService` monta o snapshot autoritativo do jogador, incluindo papel na tripula��o, carga, armas e rebocador. A rota HTTP mant�m autentica��o, prepara��o do esquema e serializa��o JSON.

`EdgeLabelLayout` posiciona r�tulos de marcadores de dire��o dentro do viewport e evita ret�ngulos de controles flutuantes, como o bot�o de comunica��es.
