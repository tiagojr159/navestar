# EvoluÃ§Ã£o do NaveStar

## 30 de novembro de 2026 â€” Perfil de geometria das estaÃ§Ãµes

Adicionado `scripts/benchmark-station-geometry.cjs` para repetir a mediÃ§Ã£o de geraÃ§Ã£o fria e consultas aquecidas no cache de modelos. O resultado e os limites da mediÃ§Ã£o estÃ£o registrados em `docs/PERFORMANCE.md`.

## 30 de novembro de 2026 â€” Progresso autoritativo de contratos

O serviÃ§o de missÃµes agora registra inÃ­cio, embarque, entrega, cancelamento e restauraÃ§Ã£o. Cada grupo de passageiros exige uma ida ao destino e retorno Ã  origem; o servidor calcula pagamento usando seu contador e a posiÃ§Ã£o validada da nave. A migraÃ§Ã£o `20261130_mission_contract_state.sql` adiciona o estado sem atualizar o banco legado.

## 30 de novembro de 2026 â€” Pagamento de contratos

`mission-payout` agora usa `MissionContractService`, que lÃª o ciclo persistido no servidor e calcula crÃ©ditos conforme entregas confirmadas no destino.


## 30 de novembro de 2026 â€” Coleta de destroÃ§os

`loot-claim` agora delega autorizaÃ§Ã£o da nave, alcance planar, capacidade, transferÃªncia parcial e conclusÃ£o do destroÃ§o a `WreckLootService`. A resposta da API foi mantida; o serviÃ§o usa bloqueios de linha em MySQL e pode ser verificado em SQLite isolado.

## 30 de novembro de 2026 â€” Cache grÃ¡fico celestial

As texturas e imagens em cache do `CelestialRenderer` agora incluem o nÃ­vel de detalhe grÃ¡fico. Alterar o perfil de qualidade deixa de reutilizar permanentemente uma textura criada no nÃ­vel anterior.

## 30 de novembro de 2026 â€” Compra de passagem

`passenger-book`, `passenger-request` e `passenger-request-respond` passaram a delegar a regra de passageiros a `PassengerService`. A extraÃ§Ã£o preserva os formatos das respostas e calcula tarifa pela distÃ¢ncia XZ no servidor. Testes SQLite verificam transferÃªncia de crÃ©ditos, autorizaÃ§Ã£o do piloto, capacidade, embarque, duplicidade, recusa e rollback.

## 30 de novembro de 2026 â€” CotaÃ§Ã£o de muniÃ§Ã£o no mercado

A ficha e o cartÃ£o de muniÃ§Ã£o agora mostram o repasse calculado sobre a muniÃ§Ã£o ativa, conforme a regra de metade das unidades no servidor. A venda usa a arma selecionada persistida. Estoque sem fonte de dados foi renomeado para lote por operaÃ§Ã£o. `market-quotes.js` cobre saldo zero, valores Ã­mpares, quantidades inteiras e dados invÃ¡lidos; o serviÃ§o cobre naves com vÃ¡rias armas montadas.

## 30 de novembro de 2026 â€” Trocas entre jogadores

As aÃ§Ãµes `station-trade-*` foram extraÃ­das para `StationTradeService`. A liquidaÃ§Ã£o usa bloqueios por ordem de jogador e valida combustÃ­vel, equipamento montado, minÃ©rios e gelo no porÃ£o; crÃ©ditos e carga sÃ£o transferidos na mesma transaÃ§Ã£o. O cancelamento retorna o estado real quando a troca jÃ¡ foi concluÃ­da.

## ContinuaÃ§Ã£o do roadmap â€” 29 de novembro de 2026

- O sync multiplayer passou a rejeitar deslocamentos incompatÃ­veis com o tempo e a velocidade mÃ¡xima, usando `last_flight_sync_at` com precisÃ£o de microssegundos.
- O editor mÃ³vel permite reposicionar o HUD e os controles e calibrar a zona morta analÃ³gica; as preferÃªncias ficam no dispositivo.
- `GameStateManager` publica estados de voo e tripulaÃ§Ã£o pelo barramento de eventos.
- `AvatarRegistry` centraliza os dez cÃ³digos de identidade e a troca de modelos libera recursos prÃ³prios sem recriar avatares remotos em cada atualizaÃ§Ã£o.
- VerificaÃ§Ã£o automatizada atualizada: 40 testes JavaScript e oito scripts PHP aprovados; a integraÃ§Ã£o de dois pilotos foi pulada por ausÃªncia das variÃ¡veis QA.

## 29 de novembro de 2026

- Registrado o baseline e corrigido o carregamento do cockpit.
- Unificados os ciclos de fÃ­sica e desenho da cena.
- Integradas a polÃ­tica planar, a colisÃ£o contÃ­nua e a navegaÃ§Ã£o com desvio local.
- Adicionados perfis de pilotagem, controle analÃ³gico de velocidade, cÃ¢mera horizontal e tutorial opcional.
- Integrados renderizaÃ§Ã£o hÃ­brida de corpos celestes, qualidade automÃ¡tica e diagnÃ³stico.
- Adicionadas animaÃ§Ã£o de ocupantes remotos, interpolaÃ§Ã£o de naves e melhorias na janela de chamadas.

Continuam em aberto a separaÃ§Ã£o completa da API em serviÃ§os, o kit de estaÃ§Ãµes e a revisÃ£o de modelos de personagem, a autoridade integral de inventÃ¡rio, a reformulaÃ§Ã£o geral do mercado e os testes de aceitaÃ§Ã£o em hardware fÃ­sico.

## Arquivos principais

| Ãrea | Arquivos novos | IntegraÃ§Ãµes modificadas |
| --- | --- | --- |
| Motor e voo | FlightBootstrap, GameEngine, GameLoop, PlanarCollision, PlanarRoute | index.php, flight-model.js, flight-combat.js, mobile-controls.js |
| PolÃ­tica e multiplayer | PlanarWorldPolicy em JavaScript e PHP, RemoteShipInterpolation | index.php, multiplayer-api.php, combat-rules.php, tractor-system.js |
| RenderizaÃ§Ã£o e interface | CelestialRenderer, FlightQuality, FlightTutorial | index.php, flight-combat.css, charset-repair.js, station-sale.js |
| TripulaÃ§Ã£o e chamadas | AvatarAnimation | crew-3d-three.js, communications.js, communications.css |

Os resultados automatizados e as capturas de cockpit estÃ£o no registro de testes. [Testes e capturas](TESTING.md)

## 30 de novembro de 2026

- A aÃ§Ã£o `station-refuel` passou a medir alcance no plano XZ via `PlanarWorldPolicy`, ignorando a altura visual da estaÃ§Ã£o.
- VerificaÃ§Ã£o local: 43 testes JavaScript e oito scripts PHP passaram; a integraÃ§Ã£o multiplayer com duas contas QA nÃ£o foi executada nesta rodada.

- ExtraÃ­da a lÃ³gica transacional de `weapon-reload` para `StationWeaponService`, mantendo o formato de resposta e centralizando rollback.
- A suÃ­te atual passou com 43 testes JavaScript e nove scripts PHP.

- ExtraÃ­da a operaÃ§Ã£o `station-refuel` para `StationFuelService`, mantendo o alcance XZ e os contratos de crÃ©dito/combustÃ­vel.
- VerificaÃ§Ã£o atual: 43 testes JavaScript e dez scripts PHP passaram. NÃ£o foi executada a integraÃ§Ã£o HTTP com duas contas multiplayer.

- ExtraÃ­da a aÃ§Ã£o `station-repair` para `StationRepairService`, preservando limites de casco, custo e formato de resposta.
- A verificaÃ§Ã£o local atual passou com 43 testes JavaScript e 11 scripts PHP.

- ExtraÃ­da a aÃ§Ã£o `station-repair` para `StationRepairService`, preservando as regras de casco, custo e resposta.
- VerificaÃ§Ã£o local mais recente: 43 testes JavaScript e 12 scripts PHP passaram.

- ExtraÃ­da a operaÃ§Ã£o `station-sale` para `StationSaleService`, preservando a venda da nave e do cofre.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 13 scripts PHP passaram.

- `station-bank` foi movido para `StationBankService::handle`; a rota mantÃ©m autenticaÃ§Ã£o e encaminhamento HTTP.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 13 scripts PHP passaram.

- A consulta de frota de `station-shipyard` agora usa `ShipyardService::fleet`.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 14 scripts PHP passaram.

- Compra e ativaÃ§Ã£o do estaleiro migradas para `ShipyardService`.
- Recontagem da execuÃ§Ã£o atual: 43 testes JavaScript e 13 scripts PHP passaram. O arquivo de teste do estaleiro usa SQLite para leitura e valida rollback quando o driver rejeita `FOR UPDATE`; nÃ£o substitui integraÃ§Ã£o MySQL.

- `station-dock` e `station-undock` migrados para `DockingService` com os efeitos associados a tripulaÃ§Ã£o, passageiros e ocupantes.
- ExecuÃ§Ã£o atual recontada: 43 testes JavaScript e 14 scripts PHP passaram.

- AÃ§Ã£o `station-attack` extraÃ­da para `StationCombatService`; a atualizaÃ§Ã£o condicional do casco protege contra disparos concorrentes apÃ³s destruiÃ§Ã£o.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 15 scripts PHP passaram.

- `weapon-sale` extraÃ­da para `StationWeaponService`; reload e venda passaram a ter testes de transaÃ§Ã£o em SQLite, alÃ©m das verificaÃ§Ãµes de sintaxe.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 15 scripts PHP passaram.

- Rotas de pedido/convite, aceite/recusa e saÃ­da da tripulaÃ§Ã£o extraÃ­das para `CrewService`; corrigido o aceite de pedido iniciado pelo copiloto.
- VerificaÃ§Ã£o local atual: 43 testes JavaScript e 16 scripts PHP passaram; sintaxe PHP e `git diff --check` aprovados.

- MineraÃ§Ã£o comum do multiplayer migrada para `CommonMiningService` e reserva individual persistida no banco; removido o incremento de carga baseado em delta enviado pelo copiloto no sync.
- Adicionada a migraÃ§Ã£o `20261130_player_asteroid_reserves.sql`; verificaÃ§Ã£o local atual: 43 testes JavaScript e 17 scripts PHP passaram.

- Ajustado o cache local da mineraÃ§Ã£o multiplayer: reservas antigas do navegador nÃ£o bloqueiam o inÃ­cio; o servidor continua decidindo e persistindo o resultado ao fim do ciclo.
- RevalidaÃ§Ã£o apÃ³s o ajuste: 43 testes JavaScript, 17 scripts PHP, sintaxe PHP e `git diff --check` aprovados.

AtualizaÃ§Ã£o de 30 de novembro de 2026: disparos de naves e ataques a estaÃ§Ãµes agora verificam o corredor planar contra corpos celestes e estaÃ§Ãµes ativas. A rotaÃ§Ã£o possÃ­vel da nave tambÃ©m limita a direÃ§Ã£o do disparo; ataques bloqueados nÃ£o consomem muniÃ§Ã£o. Testes locais: 43 casos JavaScript e 17 scripts PHP passaram. A integraÃ§Ã£o HTTP multiplayer e mediÃ§Ãµes em hardware nÃ£o foram executadas nesta rodada.

CorreÃ§Ã£o de combate em 30 de novembro de 2026: `station-attack` agora exige que o heading persistido esteja alinhado ao alvo antes de debitar muniÃ§Ã£o. O teste SQLite valida a recusa por orientaÃ§Ã£o, bloqueio por estaÃ§Ã£o intermediÃ¡ria e dano apÃ³s alinhamento. O runtime deste ambiente Ã© PHP 7.4.33; as regras usam funÃ§Ãµes compatÃ­veis com essa versÃ£o.

Teste HTTP local de login e proteÃ§Ã£o da pÃ¡gina autenticada: concluÃ­do sem autenticaÃ§Ã£o em conta real. Verificado GET `/login.php` (200, CSRF presente, sem warnings) e GET `/index.php` (302 para login), usando servidor PHP de desenvolvimento restrito a loopback. SessÃµes gravadas em diretÃ³rio temporÃ¡rio permitido.

CadÃªncia unificada em 30 de novembro de 2026: ataques a estaÃ§Ãµes usam a mesma linha de cooldown por nave/tipo de arma dos disparos contra naves. A leitura bloqueada, o consumo de muniÃ§Ã£o, o timestamp e o dano ficam na mesma transaÃ§Ã£o; repetiÃ§Ã£o dentro do intervalo retorna HTTP 429 com `retryAfterMs` e nÃ£o altera muniÃ§Ã£o.

Estado compartilhado de asteroides comuns em combate: adicionada a migraÃ§Ã£o `20261130_shared_asteroid_combat.sql`. VerificaÃ§Ã£o focada: serviÃ§o novo e serviÃ§o de mineraÃ§Ã£o passaram em SQLite; os 12 casos de `flight-combat.test.cjs` passaram; sintaxe dos serviÃ§os e da API passou. A suÃ­te completa serÃ¡ recontada apÃ³s a integraÃ§Ã£o e a migraÃ§Ã£o permanecem pendentes no banco legado.

Recontagem da suÃ­te em 30 de novembro de 2026 apÃ³s o combate compartilhado: 44 testes JavaScript, 18 scripts PHP, sintaxe dos serviÃ§os/API e `git diff --check` passaram. O teste de integraÃ§Ã£o multiplayer foi executado e pulado por falta da configuraÃ§Ã£o QA.

O Ã­ndice XZ na tabela de combate limita a leitura do polling aos asteroides em estado danificado prÃ³ximos; o catÃ¡logo determinÃ­stico completo sÃ³ Ã© montado em disparos que precisam validar um alvo/oclusÃ£o.

O polling dos estados compartilhados agora usa limites XZ e Ã­ndice composto, sem regenerar o catÃ¡logo de 550 asteroides em cada `combat-world`. Ataques a naves, asteroides e estaÃ§Ãµes tambÃ©m tratam naves ativas no corredor como obstÃ¡culos. RevalidaÃ§Ã£o: 44 testes JavaScript e 18 scripts PHP passaram.






- ExtraÃ­dos para TowingService os fluxos tow-start, tow-rescue-request, tow-rescue-response e tow-world, com distÃ¢ncia planar, regras transacionais, expiraÃ§Ã£o e conclusÃ£o de operaÃ§Ãµes de resgate.


- Completados os destaques mobile nas dez etapas do tutorial e corrigidos os textos acentuados; tutorial encerrado agora deixa a interface sem realces residuais.


- Bloqueado o overflow horizontal da raiz HTML no cockpit; o canvas continua fixo na viewport e a regressÃ£o verifica a regra de layout.


- Ampliada a regressÃ£o mobile para confirmar direÃ§Ã£o, aceleraÃ§Ã£o e disparo simultÃ¢neos usando o controlador de combate real.


- Migrado passenger-disembark para PassengerService e adicionada cobertura de conclusÃ£o no destino, cancelamento antecipado e rejeiÃ§Ãµes sem estado parcial.


- Migradas as aÃ§Ãµes station-walk e passenger-walk para StationRoomService com validaÃ§Ã£o de sala, autorizaÃ§Ã£o de passageiro, limites e prevenÃ§Ã£o de colisÃ£o transacional.

- Reutilizados os pontos de triÃ¢ngulo transformados e projetados no desenho de estaÃ§Ãµes; teste de regressÃ£o verifica estabilidade dos objetos entre quadros e benchmark documenta geraÃ§Ã£o procedural sem alegar ganho de FPS.

- Corrigida a seleÃ§Ã£o inicial de WebGL para que o fallback existente tambÃ©m seja alcanÃ§ado em navegadores com WebGL 1 sem o construtor WebGL 2; cobertura exercita inicializaÃ§Ã£o, render e liberaÃ§Ã£o de recursos.

- Inventariados Ã¡udio, miniaturas, texturas de cabine, as 386 ilustraÃ§Ãµes de `midia` e `download.svg`; o manifesto separa licenÃ§a registrada de procedÃªncia ainda nÃ£o confirmada.

- Reduzida a tesselaÃ§Ã£o dos anÃ©is, tubos, elipsoides e mÃ³dulos por nÃ­vel de detalhe e armazenadas cores sombreadas em cache fraco; benchmark do caminho de desenho registrou melhora de atÃ© 6,6Ã— no harness Node.

- ExtraÃ­do `rare-mine` para `RareMiningService`, com regra de alcance/pausa transacional e correÃ§Ã£o para contabilizar gelo jÃ¡ armazenado na capacidade de carga.
- ExtraÃ­das as rotas `ice-mine` e `moon-ice-mine` para `IceMiningService`, com testes SQLite de alcance, capacidade e atualizaÃ§Ã£o transacional de reservas.
- ExtraÃ­da a aÃ§Ã£o `cargo-jettison` para `CargoJettisonService`, com validaÃ§Ã£o planar e cobertura de transferÃªncia, expiraÃ§Ã£o e rollback.
- ExtraÃ­da a aÃ§Ã£o `asteroid-impact` para `AsteroidImpactService`, preservando cooldown por nave e dano autoritativo no servidor.
- ExtraÃ­das as aÃ§Ãµes `tow-purchase` e `tow-toggle` para `TowEquipmentService`, com compra e montagem cobertas em SQLite.
- Ampliado o modo `?diagnostics=1` com telemetria Canvas, corpos desenhados, partÃ­culas de mineraÃ§Ã£o, volume/latÃªncia de fetch, tamanho de snapshots e contadores da Ãºltima renderizaÃ§Ã£o WebGL auxiliar.
- ExtraÃ­da a aÃ§Ã£o `cargo-jettison` para `CargoJettisonService`, com validaÃ§Ã£o planar e cobertura de transferÃªncia, expiraÃ§Ã£o e rollback.

- ExtraÃ­da a consulta `combat-world` para `CombatWorldService`, incluindo destroÃ§os, tow ativo, expiraÃ§Ã£o e estados de asteroides prÃ³ximos.

- Corrigido `ensureLunarBase()` para manter a estaÃ§Ã£o lunar e as naves atracadas em Y=0, preservando o offset visual e adicionando migraÃ§Ã£o de correÃ§Ã£o de dados.

- ExtraÃ­da a aÃ§Ã£o `ship-respawn` para `ShipRespawnService`, preservando fluxos de piloto, copiloto e passageiro e a regra fÃ­sica Y=0.

- ExtraÃ­da a aÃ§Ã£o `sync` para `FlightSyncService`, com execuÃ§Ã£o SQL para MySQL/SQLite e cobertura de limites de voo, Y=0, armas e autoridade de tripulaÃ§Ã£o.


- Extra�das as consultas `rare-asteroids` e `ice-asteroids` para `AsteroidFieldService`, preservando autoridade de copiloto, alcance e contratos do campo.

- Extra�da a consulta `state` para `MultiplayerStateService`, preservando o snapshot de piloto/copiloto, equipamentos, recursos e posi��o planar.

- Corrigida a reaplica��o de posi��es personalizadas do cockpit: o centro dos controles agora considera as dimens�es reais do elemento e os limites do viewport.

- Adicionado teste de integra��o do `MobileControlLayout` para restaura��o de perfil e redimensionamento entre resolu��es estreitas.

- Posicionados os r�tulos dos marcadores de dire��o em �reas livres do bot�o de comunica��es e do limite do viewport.

- Removidos os bot�es de inclina��o vertical sem efeito da c�mera; desktop e mobile agora exp�em apenas giro horizontal.
