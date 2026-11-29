# Navegação planar

A navegação física usa o plano XZ. A coordenada Y é sempre zero para a nave controlada e para estados de voo gravados pelo endpoint multiplayer. O pitch e roll recebidos por sync são neutralizados; yaw continua representando o rumo. A geometria visual de mundos e naves pode manter volume 3D e offsets locais.

`js/planar-world-policy.js` expõe normalização de posição/rotação e distância horizontal no navegador. `src/Policies/PlanarWorldPolicy.php` valida limites X/Z no servidor. O endpoint `action=sync` aplica a política ao persistir o estado físico.

Limitação desta etapa: a auditoria e migração de todos os sistemas (reboque, órbita, projéteis, câmera, respawn, estações/base lunar e interpolação remota) ainda está em andamento. Os campos de compatibilidade `pos_y`, `pitch` e `roll` permanecem no banco.

## Controles e cobertura desta etapa
O modelo de voo agora fixa pitch/lift em zero e produz deslocamento vertical zero, inclusive quando recebe comando de pitch. Os testes automatizados `tests/planar-world-policy.test.cjs` cobrem normalização, limites, distância XZ e movimento sem componente Y.

## Integração no cockpit

`save-position` e `sync` utilizam a mesma política PHP. Leituras de snapshots legados, estados de naves remotas, mira de armas, mineração e reboque projetam o voo no plano. As três perspectivas externas usam apenas rotação horizontal.

O catálogo mantém as alturas visuais originais das bases. O cockpit armazena essa altura em `visualOffsetY` e preserva a geometria de contato da lua. Consulte [Física de voo](FLIGHT_PHYSICS.md) para os limites do desvio por obstáculos.
