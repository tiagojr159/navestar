# Evolução do NaveStar

## Continuação do roadmap — 29 de novembro de 2026

- O sync multiplayer passou a rejeitar deslocamentos incompatíveis com o tempo e a velocidade máxima, usando `last_flight_sync_at` com precisão de microssegundos.
- O editor móvel permite reposicionar o HUD e os controles e calibrar a zona morta analógica; as preferências ficam no dispositivo.
- `GameStateManager` publica estados de voo e tripulação pelo barramento de eventos.
- `AvatarRegistry` centraliza os dez códigos de identidade e a troca de modelos libera recursos próprios sem recriar avatares remotos em cada atualização.
- Verificação automatizada atualizada: 40 testes JavaScript e oito scripts PHP aprovados; a integração de dois pilotos foi pulada por ausência das variáveis QA.

## 29 de novembro de 2026

- Registrado o baseline e corrigido o carregamento do cockpit.
- Unificados os ciclos de física e desenho da cena.
- Integradas a política planar, a colisão contínua e a navegação com desvio local.
- Adicionados perfis de pilotagem, controle analógico de velocidade, câmera horizontal e tutorial opcional.
- Integrados renderização híbrida de corpos celestes, qualidade automática e diagnóstico.
- Adicionadas animação de ocupantes remotos, interpolação de naves e melhorias na janela de chamadas.

Continuam em aberto a separação completa da API em serviços, o kit de estações e a revisão de modelos de personagem, a autoridade integral de inventário, a reformulação geral do mercado e os testes de aceitação em hardware físico.

## Arquivos principais

| Área | Arquivos novos | Integrações modificadas |
| --- | --- | --- |
| Motor e voo | FlightBootstrap, GameEngine, GameLoop, PlanarCollision, PlanarRoute | index.php, flight-model.js, flight-combat.js, mobile-controls.js |
| Política e multiplayer | PlanarWorldPolicy em JavaScript e PHP, RemoteShipInterpolation | index.php, multiplayer-api.php, combat-rules.php, tractor-system.js |
| Renderização e interface | CelestialRenderer, FlightQuality, FlightTutorial | index.php, flight-combat.css, charset-repair.js, station-sale.js |
| Tripulação e chamadas | AvatarAnimation | crew-3d-three.js, communications.js, communications.css |

Os resultados automatizados e as capturas de cockpit estão no registro de testes. [Testes e capturas](TESTING.md)
