# Navegação planar

A navegação física usa o plano XZ. A coordenada Y é sempre zero para a nave controlada e para estados de voo gravados pelo endpoint multiplayer. O pitch e roll recebidos por sync são neutralizados; yaw continua representando o rumo. A geometria visual de mundos e naves pode manter volume 3D e offsets locais.

`js/planar-world-policy.js` expõe normalização de posição/rotação e distância horizontal no navegador. `src/Policies/PlanarWorldPolicy.php` valida limites X/Z no servidor. O endpoint `action=sync` aplica a política ao persistir o estado físico.

Os fluxos de voo, sincronização, combate, mineração, atracação e reboque usam coordenadas XZ; os testes cobrem movimento, interpolação, política do servidor e ciclo de reboque. Os campos legados `pos_y`, `pitch` e `roll` permanecem no banco por compatibilidade e são normalizados nos caminhos de voo. A concorrência e as migrações ainda precisam ser verificadas no banco MySQL reconciliado.

## Controles e cobertura desta etapa
O modelo de voo agora fixa pitch/lift em zero e produz deslocamento vertical zero, inclusive quando recebe comando de pitch. Os testes automatizados `tests/planar-world-policy.test.cjs` cobrem normalização, limites, distância XZ e movimento sem componente Y.

## Integração no cockpit

`save-position` e `sync` utilizam a mesma política PHP. Leituras de snapshots legados, estados de naves remotas, mira de armas, mineração e reboque projetam o voo no plano. As três perspectivas externas usam apenas rotação horizontal.

O catálogo mantém as alturas visuais originais das bases. O cockpit armazena essa altura em `visualOffsetY` e preserva a geometria de contato da lua. Consulte [Física de voo](FLIGHT_PHYSICS.md) para os limites do desvio por obstáculos.

Os 550 asteroides navegáveis do catálogo são gerados com centro físico em `Y = 0`; a posição aleatória vertical foi removida. Altura de detalhes pode existir apenas como deslocamento visual local, sem alterar coordenadas usadas por voo, mira ou mineração.

## Validação planar adicional — 30 de novembro de 2026

A checagem de proximidade da ação `station-refuel` agora usa distância XZ pela `PlanarWorldPolicy`. A altura armazenada em `space_stations.pos_y` é visual e não pode impedir a validação física de alcance. O teste PHP de política de movimento cobre uma estação com Y visual elevado; passou localmente.


Atualização em 30 de novembro de 2026: os pontos de conexão de reboque e resgate entre pilotos usam distância XZ por PlanarWorldPolicy. Os endpoints e o ciclo tow-world delegam regras e transações a TowingService; integração e concorrência MySQL permanecem pendentes.


Em 30 de novembro de 2026, a sincronização também passou a gravar Y=0 incondicionalmente para naves acopladas. Isso limpa altitude legada ao sincronizar, sem permitir que a posição lateral ou o acoplamento sejam alterados pelo cliente. O teste PHP verifica a política e o SQL do caminho de gravação.


A rotina `ensureLunarBase()` grava agora a base lunar com Y físico zero e normaliza para Y=0 as naves acopladas a ela. `visualOffsetY` continua vindo do catálogo no cliente e mantém a geometria de superfície; a migração `20261130_planar_lunar_base.sql` corrige dados existentes após a reconciliação do histórico legado.
