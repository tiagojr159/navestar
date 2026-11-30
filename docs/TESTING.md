# Testes

Ãšltima validaÃ§Ã£o automatizada do cÃ³digo: 42 testes JavaScript e oito scripts PHP passaram. A integraÃ§Ã£o HTTP foi reconhecida, mas pulada porque `NAVESTAR_QA_URL`, os dois pilotos QA e a senha nÃ£o estavam configurados nesta execuÃ§Ã£o. O teste requer banco isolado com duas contas em voo.

Execute `node --test tests/*.test.cjs` e os arquivos `tests/*.test.php` com o PHP do XAMPP. A suÃ­te cobre o ciclo a 60 Hz, colisÃ£o contÃ­nua, desvio local, interpolaÃ§Ã£o planar e os contratos jÃ¡ cobertos por testes existentes.

`tests/multiplayer-planar.integration.cjs` usa `NAVESTAR_QA_URL`, `NAVESTAR_QA_PILOT_A`, `NAVESTAR_QA_PILOT_B` e `NAVESTAR_QA_PASSWORD`. Use um banco isolado com dois pilotos em voo. Execute com `node --test tests/multiplayer-planar.integration.cjs`. O teste autentica as duas sessÃµes, grava o estado do piloto de teste e verifica a posiÃ§Ã£o observada pelo segundo.

O cockpit foi aberto no Chrome local em 1.280 Ã— 800 e 390 Ã— 844. A suÃ­te de comunicaÃ§Ã£o usa dispositivos e servidor simulados.

Em 29 de novembro de 2026, passaram 33 testes JavaScript, seis scripts PHP e a integraÃ§Ã£o HTTP com dois pilotos. O Chrome confirmou movimento XZ durante o voo, joystick e boost simultÃ¢neos e renderizaÃ§Ã£o de uma esfera WebGL. [Desktop](qa/desktop.png) [Mobile](qa/mobile.png) [WebGL](qa/celestial.png)

## VerificaÃ§Ã£o em 30 de novembro de 2026

A suÃ­te local atual passou com 43 testes JavaScript e oito scripts PHP. A integraÃ§Ã£o HTTP multiplayer com dois pilotos nÃ£o foi executada nesta rodada porque depende de duas contas QA e de um ambiente configurado.

AtualizaÃ§Ã£o em 30 de novembro de 2026: apÃ³s extrair `weapon-reload` para serviÃ§o, passaram 43 testes JavaScript e nove scripts PHP.

AtualizaÃ§Ã£o de 30 de novembro de 2026: apÃ³s a extraÃ§Ã£o de `StationFuelService`, passaram 43 testes JavaScript e dez scripts PHP. A integraÃ§Ã£o HTTP com duas contas multiplayer continua sem execuÃ§Ã£o local.

AtualizaÃ§Ã£o em 30 de novembro de 2026: apÃ³s a extraÃ§Ã£o de `StationRepairService`, passaram 43 testes JavaScript e 11 scripts PHP. Nenhum teste falhou. A integraÃ§Ã£o HTTP multiplayer com duas contas segue pendente.

AtualizaÃ§Ã£o de 30 de novembro de 2026: depois da extraÃ§Ã£o de `StationRepairService`, passaram 43 testes JavaScript e 12 scripts PHP. A integraÃ§Ã£o HTTP com dois pilotos ainda nÃ£o foi executada.

AtualizaÃ§Ã£o de 30 de novembro de 2026: depois da extraÃ§Ã£o de `StationSaleService`, passaram 43 testes JavaScript e 13 scripts PHP. A integraÃ§Ã£o HTTP multiplayer com duas contas nÃ£o foi executada.

AtualizaÃ§Ã£o de 30 de novembro de 2026: a versÃ£o de `StationBankService` com leitura do painel e validaÃ§Ã£o de entrada passou nos 43 testes JavaScript e 13 scripts PHP. O caminho transacional POST requer validaÃ§Ã£o HTTP em MySQL dedicado; a suÃ­te local nÃ£o simula suas clÃ¡usulas `FOR UPDATE`.

AtualizaÃ§Ã£o de 30 de novembro de 2026: apÃ³s extrair a consulta do estaleiro, passaram 43 testes JavaScript e 14 scripts PHP. A resposta GET foi verificada com SQLite isolado; as mutaÃ§Ãµes de produÃ§Ã£o que usam `FOR UPDATE` ainda exigem validaÃ§Ã£o em MySQL.

Recontagem em 30 de novembro de 2026: passaram 43 testes JavaScript e 13 scripts PHP. O teste do estaleiro verificou a listagem real em SQLite e a limpeza da transaÃ§Ã£o quando o driver rejeita a sintaxe MySQL `FOR UPDATE`; as mutaÃ§Ãµes ainda precisam de teste de integraÃ§Ã£o em MySQL.

AtualizaÃ§Ã£o de 30 de novembro de 2026: depois da migraÃ§Ã£o de docking, passaram 43 testes JavaScript e 14 scripts PHP. O teste de docking cobre precondiÃ§Ãµes e rollback quando SQLite recusa `FOR UPDATE`; o fluxo de escrita ainda precisa ser exercitado em MySQL.

AtualizaÃ§Ã£o em 30 de novembro de 2026: depois da extraÃ§Ã£o de `StationCombatService`, passaram 43 testes JavaScript e 15 scripts PHP. O teste do serviÃ§o exercita dano e muniÃ§Ã£o em SQLite isolado; o combate multiplayer de produÃ§Ã£o ainda precisa de validaÃ§Ã£o integrada em MySQL.

AtualizaÃ§Ã£o de 30 de novembro de 2026: depois de extrair a venda de armas, passaram 43 testes JavaScript e 15 scripts PHP. Os testes SQLite cobrem reload, venda de muniÃ§Ã£o, venda de equipamento, troca da arma ativa e limites de alcance; ainda nÃ£o substituem concorrÃªncia e integraÃ§Ã£o em MySQL.

AtualizaÃ§Ã£o em 30 de novembro de 2026: apÃ³s extrair `CrewService`, passaram 43 testes JavaScript e 16 scripts PHP. O teste de tripulaÃ§Ã£o em SQLite cobre aceite do convite pelo copiloto, aceite do pedido pelo capitÃ£o, recusa e desembarque. O fluxo concorrente em ambiente MySQL ainda precisa de validaÃ§Ã£o integrada.

AtualizaÃ§Ã£o em 30 de novembro de 2026: `CommonMiningService` passou em SQLite cobrindo validaÃ§Ã£o de ID, ganho limitado ao veio individual, gravaÃ§Ã£o de carga, rejeiÃ§Ã£o de ciclo repetido e limite de alcance XZ. A suÃ­te local tem 43 testes JavaScript e 17 scripts PHP. O caminho de escrita MySQL e a migraÃ§Ã£o ainda precisam ser aplicados e validados em banco de integraÃ§Ã£o.

Auditoria do MySQL local em 30 de novembro de 2026: a conexÃ£o de leitura funcionou, mas o banco existente nÃ£o possui `schema_migrations`; o runner lista as migraÃ§Ãµes histÃ³ricas como pendentes. A inspeÃ§Ã£o encontrou ausentes `station_voice_signals_v2` e `ship_weapon_cooldowns`, alÃ©m da nova `player_asteroid_reserves`. TambÃ©m hÃ¡ divergÃªncia entre a posiÃ§Ã£o atual de HÃ©lios no banco (`pos_z=22500`) e o catÃ¡logo/migraÃ§Ã£o do setor (`pos_z=292500`). NÃ£o executei `baseline-legacy` nem apliquei migraÃ§Ãµes porque isso registraria histÃ³rico sem confirmar o estado de todas as alteraÃ§Ãµes de dados. A migraÃ§Ã£o de reserva fica pendente atÃ© reconciliar o esquema legado e a posiÃ§Ã£o persistida da estaÃ§Ã£o.

ValidaÃ§Ã£o apÃ³s regras de combate em 30 de novembro de 2026: `node --test tests/*.test.cjs` passou com 43 casos; os 17 scripts `tests/*.test.php` passaram. TambÃ©m passaram os testes focados `combat-rules`, `flight-movement-policy` e `station-combat-service`, alÃ©m de `php -l` no serviÃ§o e na API. A integraÃ§Ã£o HTTP com dois pilotos QA e a inspeÃ§Ã£o visual em navegador nÃ£o foram realizadas nesta rodada.

Teste complementar do combate a estaÃ§Ãµes: heading desalinhado Ã© rejeitado sem gastar muniÃ§Ã£o; uma estaÃ§Ã£o entre nave e alvo bloqueia o tiro; heading alinhado continua aplicando dano e consumindo exatamente um disparo.

VerificaÃ§Ã£o HTTP local em 30 de novembro de 2026: servidor temporÃ¡rio PHP 7.4.33 em loopback serviu `login.php` com HTTP 200, HTML de 8.074 bytes, token CSRF presente e sem avisos PHP quando o caminho de sessÃ£o foi apontado para `%TEMP%`. `index.php` sem autenticaÃ§Ã£o respondeu 302 para login. A visualizaÃ§Ã£o autenticada no navegador nÃ£o foi verificada porque o navegador nÃ£o estava acessÃ­vel; o teste multiplayer foi pulado por ausÃªncia das quatro variÃ¡veis QA.

Teste complementar de cadÃªncia: chamada repetida antes do intervalo retorna 429 e conserva a muniÃ§Ã£o restante. O caminho usa `ship_weapon_cooldowns`, compartilhando a cadÃªncia entre ataques a estaÃ§Ãµes e a naves.

ValidaÃ§Ã£o local do combate compartilhado de asteroides: serviÃ§o SQLite cobriu dano acumulado, destruiÃ§Ã£o, espera de regeneraÃ§Ã£o e reinÃ­cio apÃ³s 20 minutos; `common-mine` recusa a rocha destruÃ­da; o controlador JavaScript aplica somente dano retornado pelo servidor e reconcilia o estado recebido no polling. IntegraÃ§Ã£o MySQL continua pendente com a reconciliaÃ§Ã£o do esquema legado.

Recontagem apÃ³s combate compartilhado de asteroides: 44 testes JavaScript e 18 scripts PHP passaram. A integraÃ§Ã£o com dois pilotos continuou pulada por ausÃªncia de `NAVESTAR_QA_URL`, `NAVESTAR_QA_PILOT_A`, `NAVESTAR_QA_PILOT_B` e `NAVESTAR_QA_PASSWORD`. O servidor de aplicaÃ§Ã£o local nÃ£o ficou ativo apÃ³s a verificaÃ§Ã£o HTTP anterior; navegador autenticado, concorrÃªncia MySQL e mÃ©tricas de hardware seguem sem validaÃ§Ã£o.

Cobertura de oclusÃ£o atualizada: testes do serviÃ§o verificam que outra nave entre o atacante e a estaÃ§Ã£o bloqueia o tiro sem consumir muniÃ§Ã£o. O endpoint de disparo verifica tambÃ©m naves prÃ³ximas no corredor do alvo.

Recontagem apÃ³s indexaÃ§Ã£o espacial e bloqueio por naves intermediÃ¡rias: 44 casos JavaScript e 18 scripts PHP passaram; sintaxe da API/serviÃ§os e `git diff --check` passaram. A integraÃ§Ã£o com duas contas e a concorrÃªncia MySQL seguem pendentes atÃ© a reconciliaÃ§Ã£o do banco local.

VerificaÃ§Ã£o de 30 de novembro de 2026 apÃ³s a limpeza de ponteiros mobile: todos os 44 testes JavaScript e 18 scripts PHP passaram; `git diff --check` passou. A cobertura local exercita a liberaÃ§Ã£o de voo por foco/modal e o contrato de controles, mas nÃ£o substitui um teste fÃ­sico multitouch. A integraÃ§Ã£o multiplayer com duas contas, concorrÃªncia MySQL e inspeÃ§Ã£o autenticada no navegador continuam pendentes pelas limitaÃ§Ãµes registradas acima.

Teste de regressÃ£o do runner em 30 de novembro de 2026: `tests/migration-runner.test.php` confirma que migraÃ§Ãµes a partir de `20261123_` nÃ£o entram no baseline e continuam elegÃ­veis para execuÃ§Ã£o normal. O teste protege contra registrar uma tabela pendente como se o DDL jÃ¡ tivesse sido aplicado.

ValidaÃ§Ã£o planar do catÃ¡logo em 30 de novembro de 2026: `worldGenerateAsteroids(550)` foi verificado e todos os corpos gerados mantÃªm `y === 0`. O teste estÃ¡ em `tests/common-mining-service.test.php`, junto da validaÃ§Ã£o do contrato real do catÃ¡logo com o serviÃ§o de mineraÃ§Ã£o.

Teste do estaleiro ampliado em 30 de novembro de 2026: compra de cargueiro, saldo insuficiente, bloqueio por tripulaÃ§Ã£o ativa, dÃ©bito de crÃ©ditos, armazenamento da nave anterior, ativaÃ§Ã£o de nave guardada, encerramento de trocas/ocupaÃ§Ã£o e equipamento do canhÃ£o padrÃ£o de ataque sÃ£o exercitados em SQLite. O bloqueio `FOR UPDATE` continua ativo nos caminhos MySQL; SQLite executa a mesma lÃ³gica transacional sem essa clÃ¡usula especÃ­fica do driver. A cobertura revelou e corrigiu a rotina ausente de rollback (`failure()`) usada nas rejeiÃ§Ãµes dentro da transaÃ§Ã£o.

ReexecuÃ§Ã£o completa apÃ³s os ajustes do catÃ¡logo, runner e estaleiro em 30 de novembro de 2026: 44 testes JavaScript e 19 scripts PHP passaram; `git diff --check` passou. O teste multiplayer com dois pilotos segue sem configuraÃ§Ã£o QA e nÃ£o foi contado como executado.

O teste de `StationWeaponService` agora percorre a instalaÃ§Ã£o do capacitor MK-II em SQLite, cobrindo rejeiÃ§Ã£o de estaÃ§Ã£o invÃ¡lida, saldo baixo, classe cargueira, instalaÃ§Ã£o duplicada e dÃ©bito/criaÃ§Ã£o do item em sucesso. A rota mantÃ©m a resposta HTTP jÃ¡ consumida pelo cockpit.

Compra do canhÃ£o de singularidade passou a ser testada no mesmo serviÃ§o: rejeita nave cargueira, carga mineral incompleta, peso total acima da capacidade e segunda compra; no sucesso, desconta crÃ©ditos/minÃ©rios, instala e equipa a arma. A regressÃ£o de peso considera gelo e equipamento utilitÃ¡rio que permanecem a bordo, alÃ©m do combustÃ­vel.

ReexecuÃ§Ã£o em 30 de novembro de 2026 apÃ³s mover as duas compras de armas para `StationWeaponService`: passaram 44 testes JavaScript e 19 scripts PHP. `multiplayer-api.php` e `StationWeaponService.php` passaram em `php -l`; `git diff --check` passou.

O teste de armas foi ampliado para montagem/remoÃ§Ã£o: cobre inventÃ¡rio ausente, nave cargueira, limite de capacidade com arma e equipamento utilitÃ¡rio, dano do capacitor MK-II e remoÃ§Ã£o de cada canhÃ£o sem apagar muniÃ§Ã£o ou as outras montagens.

ReexecuÃ§Ã£o completa em 30 de novembro de 2026 apÃ³s migrar `weapon-toggle`: 44 testes JavaScript e 19 scripts PHP passaram. A sintaxe PHP da API e do serviÃ§o foi confirmada; `git diff --check` passou.

AnimaÃ§Ã£o de avatares em 30 de novembro de 2026: testes isolados cobrem flexÃ£o de joelho em caminhada, escala base por espÃ©cie, respiraÃ§Ã£o ociosa e estabilidade da escala na pose sentada. A inspeÃ§Ã£o visual das nove identidades legadas ainda requer execuÃ§Ã£o da cena 3D no navegador.

ReexecuÃ§Ã£o apÃ³s a alteraÃ§Ã£o de avatares em 30 de novembro de 2026: 46 testes JavaScript e 19 scripts PHP passaram; sintaxe da API e do serviÃ§o de armas vÃ¡lida; `git diff --check` passou.

ApÃ³s a extraÃ§Ã£o de `PassengerService`, os 46 testes JavaScript e os 21 scripts PHP passaram. Os testes SQLite verificam cÃ¡lculo e transferÃªncia de tarifa, embarque, pedidos e aceite, autorizaÃ§Ã£o do piloto, recusa, duplicidade, saldo insuficiente e rollback completo quando o repasse ao piloto falha. A consulta e a concorrÃªncia ainda precisam de validaÃ§Ã£o no MySQL reconciliado.

ValidaÃ§Ã£o da cotaÃ§Ã£o do mercado em 30 de novembro de 2026: o helper calcula a venda de muniÃ§Ã£o para quantidades pares, Ã­mpares, zero e entradas invÃ¡lidas. `StationWeaponService` usa a arma selecionada persistida para determinar quais unidades sÃ£o vendidas; o teste cobre mÃºltiplas armas montadas com muniÃ§Ã£o.

ReexecuÃ§Ã£o completa apÃ³s a cotaÃ§Ã£o de mercado: 47 testes JavaScript e 21 scripts PHP passaram. A API, `StationWeaponService` e `PassengerService` passaram no lint PHP; os scripts de cotaÃ§Ã£o passaram no `node --check`; `git diff --check` passou. A revisÃ£o visual em navegador permanece pendente.

`tests/station-trade-service.test.php` cobre inÃ­cio idempotente dos dois lados, lista/leitura, validaÃ§Ã£o, bloqueios, liquidaÃ§Ã£o de crÃ©ditos e minÃ©rios, transaÃ§Ã£o e rollback por capacidade (incluindo gelo), alÃ©m de cancelamento. A rodada completa apÃ³s essa extraÃ§Ã£o fica registrada abaixo.

ReexecuÃ§Ã£o apÃ³s `StationTradeService`: os 47 testes JavaScript e os 22 scripts PHP passaram; a API e o serviÃ§o novo passaram no lint PHP; `git diff --check` passou. A conclusÃ£o de negociaÃ§Ãµes no servidor MySQL e com sessÃµes concorrentes permanece pendente atÃ© a reconciliaÃ§Ã£o do banco legado.






ValidaÃ§Ã£o do ciclo de reboque em 30 de novembro de 2026: TowingService::worldState expira pedidos pendentes e conclui resgates e reboques em uma transaÃ§Ã£o, atualizando posiÃ§Ã£o, acoplamento, casco e destroÃ§o reclamado e mantendo o contrato JSON tow-world. O teste SQLite exercita ambas as conclusÃµes com relÃ³gio expirado; 47 testes JavaScript e 23 scripts PHP passaram, alÃ©m do lint PHP e git diff --check. ConcorrÃªncia e bloqueios ainda precisam de validaÃ§Ã£o no MySQL reconciliado.


O tutorial de voo ganhou cobertura isolada das dez condiÃ§Ãµes de avanÃ§o e de instruÃ§Ãµes para teclado e joystick; os destaques de interface passam a acompanhar alvo, mineraÃ§Ã£o, rota, atracaÃ§Ã£o e mercado. O estado final libera os realces e oferece fechamento explÃ­cito.
A suÃ­te JavaScript completa agora totaliza 48 testes; os 23 scripts PHP tambÃ©m passaram nesta rodada.
A regressÃ£o planar tambÃ©m protege a normalizaÃ§Ã£o do estado vertical e a gravaÃ§Ã£o de Y=0 em toda sincronizaÃ§Ã£o, inclusive quando a nave permanece acoplada.

A correÃ§Ã£o do overflow do cockpit passou no teste de contrato CSS, lint de index.php e rodada completa: 49 casos JavaScript e 23 scripts PHP. A inspeÃ§Ã£o visual observou os controles mobile em uma janela estreita; as nove resoluÃ§Ãµes do roteiro e a leitura do console seguem pendentes.

Cobertura multitouch mobile: o teste da integraÃ§Ã£o de combate confirma que disparar nÃ£o cancela a direÃ§Ã£o nem a aceleraÃ§Ã£o do joystick e que o acerto continua seguindo as regras do controlador; uma verificaÃ§Ã£o adicional protege a ligaÃ§Ã£o dos controles mobile.

O teste passenger-disembark.test.php cobre chegada ao destino, saÃ­da antecipada, data de chegada, posiÃ§Ã£o do avatar na estaÃ§Ã£o e rejeiÃ§Ã£o quando a nave estÃ¡ desacoplada, a estaÃ§Ã£o estÃ¡ inativa ou o usuÃ¡rio nÃ£o Ã© passageiro. O teste revelou e corrigiu a atualizaÃ§Ã£o de timestamp nÃ£o portÃ¡vel para SQLite.

O teste station-room-movement.test.php cobre limites X/Z, preservaÃ§Ã£o de yaw, colisÃµes entre ocupantes, modo incorreto, passageiro inativo, passagem ativa e movimento para fora de uma sobreposiÃ§Ã£o. O bloqueio FOR UPDATE Ã© usado apenas em MySQL.

RevisÃ£o visual dos arquivos docs/qa em 30 de novembro: capturas desktop e mobile foram geradas em 29 de novembro. A imagem mobile ainda exibe a barra horizontal observada antes da correÃ§Ã£o html overflow hidden; por isso ela nÃ£o comprova o resultado pÃ³s-correÃ§Ã£o. Nova captura autenticada em 360Ã—640, 390Ã—844, 412Ã—915, 844Ã—390, 915Ã—412, 768Ã—1024, 1024Ã—768, 1366Ã—768, 1920Ã—1080 e 2560Ã—1440 continua pendente.


ApÃ³s mover `mission-payout` para serviÃ§o e incluir a verificaÃ§Ã£o do destino, a suÃ­te passou com 52 testes JavaScript e 27 scripts PHP. Os dois serviÃ§os novos e `multiplayer-api.php` passaram no lint; `git diff --check` passou. A seguranÃ§a concorrente ainda requer execuÃ§Ã£o no MySQL reconciliado.

Nova rodada apÃ³s tornar o ciclo multiplayer de contratos persistente no servidor: **53 testes JavaScript e 27 scripts PHP passaram**. O contrato foi exercitado do aceite ao destino, incluindo retorno Ã  origem, grupos repetidos, replay, cancelamento e limite de capacidade. `MissionContractService.php`, `WreckLootService.php` e `multiplayer-api.php` passaram no lint; `git diff --check` passou. O banco legado nÃ£o foi migrado e a integraÃ§Ã£o concorrente MySQL segue pendente.

`WreckLootService` foi exercitado em SQLite: coleta parcial por capacidade, transferÃªncia Ãºnica de energia, coleta final, rejeiÃ§Ã£o de destroÃ§o jÃ¡ reclamado e limite de alcance. O fluxo de bloqueio concorrente ainda precisa de execuÃ§Ã£o no MySQL reconciliado.

ReexecuÃ§Ã£o apÃ³s mover `loot-claim` para `WreckLootService`: passaram 52 testes JavaScript e 26 scripts PHP; o serviÃ§o e a API passaram no lint e `git diff --check` passou. A concorrÃªncia real continua pendente no MySQL reconciliado.

ReexecuÃ§Ã£o em 30 de novembro de 2026 apÃ³s separar os caches do renderizador celestial por nÃ­vel de detalhe: 52 testes JavaScript e 25 scripts PHP passaram. `index.php` e `multiplayer-api.php` passaram no lint PHP e `git diff --check` passou. NÃ£o foi possÃ­vel validar multiplayer concorrente em MySQL nem capturar as resoluÃ§Ãµes autenticadas nesta rodada.

Rodada de 30 de novembro de 2026: **54 testes JavaScript e 27 scripts PHP passaram**. `index.php` e `multiplayer-api.php` passaram no lint e `git diff --check` passou (apenas avisos de conversÃ£o LF/CRLF). O teste do renderizador confirma que transformaÃ§Ã£o e projeÃ§Ã£o preservam os registros temporÃ¡rios entre quadros. O benchmark isolado mediu geraÃ§Ã£o/cache de geometria; nÃ£o mediu FPS. ConcorrÃªncia MySQL e captura autenticada em navegador permanecem pendentes.

ReexecuÃ§Ã£o apÃ³s corrigir a tentativa de WebGL 1: **55 testes JavaScript e 27 scripts PHP passaram**; lint PHP e `git diff --check` passaram. O teste isolado confirma fallback WebGL 1 sem `WebGL2RenderingContext` e liberaÃ§Ã£o de textura, material, geometria e renderer. `php bin/migrate.php status` foi executado em modo somente leitura e listou migraÃ§Ãµes histÃ³ricas e runtime pendentes; nenhuma migraÃ§Ã£o foi aplicada. As quatro variÃ¡veis do teste QA multiplayer estÃ£o ausentes, entÃ£o a concorrÃªncia com duas contas ainda nÃ£o pode ser executada nesta configuraÃ§Ã£o.

ApÃ³s a reduÃ§Ã£o de tesselaÃ§Ã£o e cache de cores das estaÃ§Ãµes, a suÃ­te completa passou novamente com **55 testes JavaScript e 27 scripts PHP**; lint e `git diff --check` passaram. O benchmark `benchmark-station-draw.cjs` mediu 1.036â€“9.016 faces nos modelos amostrados e melhora de atÃ© 6,6Ã— no harness Node com Canvas simulado; ele ainda nÃ£o valida FPS em navegador. O teste multiplayer HTTP foi reexecutado e ficou explicitamente pulado pela ausÃªncia das quatro variÃ¡veis QA. O inventÃ¡rio de assets foi ampliado; procedÃªncia/licenÃ§a de 386 ilustraÃ§Ãµes, quatro texturas e `download.svg` nÃ£o foi confirmada.

ApÃ³s mover `rare-mine` para `RareMiningService`, passaram **55 testes JavaScript e 28 scripts PHP**. O teste SQLite confirma estado de trÃ¢nsito, alcance, estoque, rollback e capacidade incluindo gelo/equipamento; `index.php`, `multiplayer-api.php` e o serviÃ§o passaram no lint, e `git diff --check` passou. A concorrÃªncia equivalente ainda requer MySQL com esquema reconciliado.

ApÃ³s mover `ice-mine` e `moon-ice-mine` para `IceMiningService`, passaram **55 testes JavaScript e 29 scripts PHP**. O novo teste SQLite cobre asteroides e luas, alcance, capacidade e atualizaÃ§Ã£o transacional das reservas; `index.php`, `multiplayer-api.php` e o serviÃ§o passaram no lint. `git diff --check` nÃ£o apontou erros de whitespace (Git apenas avisou sobre conversÃ£o LF/CRLF). ConcorrÃªncia MySQL, navegaÃ§Ã£o visual autenticada e as resoluÃ§Ãµes completas do roteiro seguem pendentes.

ApÃ³s mover `cargo-jettison` para `CargoJettisonService`, passaram **55 testes JavaScript e 30 scripts PHP**. O teste SQLite cobre validaÃ§Ã£o de carga e alcance, transferÃªncia atÃ´mica, expiraÃ§Ã£o e rollback. `index.php`, `multiplayer-api.php` e os dois serviÃ§os de mineraÃ§Ã£o/descarga passaram no lint; `git diff --check` passou sem erros de whitespace (com avisos do Git sobre LF/CRLF). A concorrÃªncia MySQL, o browser visual autenticado e as resoluÃ§Ãµes completas continuam pendentes.

ApÃ³s mover `asteroid-impact` para `AsteroidImpactService`, passaram **55 testes JavaScript e 31 scripts PHP**. O novo teste cobre identificador, cooldown por nave, dano de casco, parada da nave, destruiÃ§Ã£o e rejeiÃ§Ã£o de nave inoperante. `index.php`, `multiplayer-api.php` e o serviÃ§o passaram no lint; `git diff --check` passou sem erros de whitespace, com os mesmos avisos de conversÃ£o LF/CRLF. A concorrÃªncia real MySQL e a verificaÃ§Ã£o visual seguem pendentes.

ApÃ³s mover `tow-purchase` e `tow-toggle` para `TowEquipmentService`, passaram **55 testes JavaScript e 32 scripts PHP**. A cobertura valida compra, desconto de crÃ©ditos/minÃ©rio, instalaÃ§Ã£o, alternÃ¢ncia e rejeiÃ§Ã£o transacional por saldo/capacidade. `multiplayer-api.php` e o serviÃ§o passaram no lint e `git diff --check` passou sem erros de whitespace (com avisos LF/CRLF). A concorrÃªncia MySQL, a verificaÃ§Ã£o visual do cockpit e os critÃ©rios de FPS em hardware real ainda nÃ£o foram demonstrados.

O modo `?diagnostics=1` foi ampliado e testado: passaram **58 testes JavaScript e 32 scripts PHP**, com mediÃ§Ã£o de operaÃ§Ãµes Canvas do cockpit, corpos e partÃ­culas visÃ­veis, latÃªncia e volume de fetch, bytes do Ãºltimo sync e contadores da renderizaÃ§Ã£o WebGL auxiliar. O teste confirma que os hooks ficam inativos fora do modo explÃ­cito. Ainda Ã© necessÃ¡rio validar a apresentaÃ§Ã£o e a sobrecarga no Chrome e medir desempenho em hardware real.

`CombatWorldService` agora tem cobertura SQLite para busca por setor, limpeza de drops expirados, indicaÃ§Ã£o de reboque ativo e estados de asteroides dentro dos limites X/Z; o resultado da suÃ­te completa serÃ¡ registrado apÃ³s a consolidaÃ§Ã£o.

ApÃ³s a extraÃ§Ã£o de `combat-world` para `CombatWorldService`, passaram **58 testes JavaScript e 33 scripts PHP**. O teste SQLite cobre busca planar, dados de autoria/reboque, limpeza de drops expirados e filtragem dos estados de asteroides. `index.php`, `multiplayer-api.php` e o serviÃ§o passaram no lint; `git diff --check` passou sem erros de whitespace, com avisos de conversÃ£o LF/CRLF. A validaÃ§Ã£o MySQL concorrente e a inspeÃ§Ã£o visual autenticada seguem pendentes.

`tests/lunar-base-planar.test.php` passou em SQLite: gravaÃ§Ã£o da base em Y=0, normalizaÃ§Ã£o de todas as naves nela atracadas e preservaÃ§Ã£o de naves em outras estaÃ§Ãµes.

ConsolidaÃ§Ã£o apÃ³s separar `combat-world` e corrigir a altitude fÃ­sica da base lunar: **58 testes JavaScript e 34 scripts PHP passaram**. `lunar-base-planar.test.php` comprova Y=0 e preservaÃ§Ã£o de naves em outras estaÃ§Ãµes. `php bin/migrate.php status` listou `20261130_planar_lunar_base.sql` e as demais migraÃ§Ãµes como pendentes; nenhuma foi aplicada. `index.php`, `multiplayer-api.php` e os serviÃ§os alterados passaram no lint, e `git diff --check` nÃ£o encontrou erros de whitespace (somente avisos LF/CRLF).

`tests/ship-respawn-service.test.php` cobre reconstruÃ§Ã£o do proprietÃ¡rio, limpeza da tripulaÃ§Ã£o, cancelamento de passageiros, rejeiÃ§Ã£o de nave ativa/ausente e retorno do copiloto Ã  estaÃ§Ã£o sem tomar posse da nave.

ApÃ³s extrair `ship-respawn` para `ShipRespawnService`, passaram **58 testes JavaScript e 35 scripts PHP**. A cobertura valida reconstruÃ§Ã£o do proprietÃ¡rio, restauraÃ§Ã£o de Y=0 e combustÃ­vel, rejeiÃ§Ã£o de nave ativa/ausente e retorno de copiloto/passageiro Ã  estaÃ§Ã£o sem assumir a nave destruÃ­da. Lint e `git diff --check` passaram; integraÃ§Ã£o simultÃ¢nea continua dependendo do MySQL reconciliado.

A sincronizaÃ§Ã£o foi movida para `FlightSyncService`: o teste SQLite cobre movimento/rotaÃ§Ã£o excessivos, copiloto, reboque ativo, casco destruÃ­do, cargueiro desarmado, nave atracada, primeira nave e normalizaÃ§Ã£o planar. A consolidaÃ§Ã£o completa estÃ¡ em andamento.

Após extrair sync para FlightSyncService, passaram **58 testes JavaScript e 36 scripts PHP**. O teste SQLite cobre validação planar, limites de movimento, autoridade de tripulação e reconciliação de armamentos; os arquivos PHP tocados passaram no lint e git diff --check passou sem erros (avisos LF/CRLF). A integração MySQL concorrente e a verificação visual autenticada permanecem pendentes.


Ap�s extrair `rare-asteroids` e `ice-asteroids` para `AsteroidFieldService`, passaram **58 testes JavaScript e 37 scripts PHP**. A cobertura SQLite valida autoridade de piloto/copiloto, filtragem, alcance e resposta planar dos dois campos. `multiplayer-api.php` e o servi�o passaram no lint; `git diff --check` passou sem erros de whitespace (avisos de LF/CRLF). Integra��o concorrente MySQL e inspe��o visual autenticada seguem pendentes.

Ap�s extrair a leitura `state` para `MultiplayerStateService`, passaram **58 testes JavaScript e 38 scripts PHP**. A cobertura SQLite valida snapshot de piloto/copiloto, recursos, armas montadas, melhoria, rebocador, atualiza��o de atividade e aus�ncia de nave. `multiplayer-api.php` e o servi�o passaram no lint; `git diff --check` passou sem erros de whitespace (avisos LF/CRLF). A valida��o MySQL concorrente e a inspe��o visual autenticada seguem pendentes.

A regress�o de layout adicionou cobertura para posi��es restauradas no limite direito/inferior em viewports de 740�456 e 320�568. A su�te consolidada passou com **59 testes JavaScript e 38 scripts PHP**; lint e `git diff --check` passaram. A captura do navegador ainda precisa ser repetida ap�s a corre��o, pois o acesso visual foi bloqueado pelo controle de URL na sess�o anterior.

A cobertura de controles tamb�m executa `MobileControlLayout` com um perfil salvo no extremo do viewport e dispara o evento de redimensionamento; os estilos restaurados permanecem dentro de 740�456 e 320�568. Su�te atual: **60 testes JavaScript e 38 scripts PHP** passaram.

`EdgeLabelLayout` cobre limites do viewport, colis�o com o bot�o de comunica��es, posi��es sem colis�o e sua integra��o no cockpit. A su�te JavaScript completa passou com **64 testes**; os **38 scripts PHP** passaram na consolida��o desta etapa. `index.php` passou no lint e `git diff --check` n�o encontrou erros de whitespace (avisos de convers�o LF/CRLF). A inspe��o visual real do Chrome segue pendente devido ao bloqueio de verifica��o do URL.

A valida��o dos controles confirma que desktop/mobile exp�em apenas esquerda/direita para a c�mera e que `cameraPitch` permanece normalizado em zero. A su�te consolidada passou com **65 testes JavaScript e 38 scripts PHP**; `index.php` passou no lint e `git diff --check` n�o encontrou erros de whitespace (avisos LF/CRLF).
