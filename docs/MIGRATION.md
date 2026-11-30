# Migração e reversão

As alterações usam o esquema atual e mantêm os campos legados de posição, rotação e progresso. Snapshots antigos continuam legíveis. Os endpoints neutralizam a altitude em tempo de execução.

Para reverter uma publicação, restaure juntos os arquivos PHP, JavaScript e CSS da revisão anterior. A cópia de trabalho já continha alterações planares antes desta evolução. Preserve essa versão ao escolher a revisão de rollback.

## Estado do sync no banco local

A migracao idempotente `20261123_runtime_flight_sync_guard.php` foi executada isoladamente para criar `ships.last_flight_sync_at`. O banco consultado ainda nao possui `schema_migrations`; a historia das migracoes antigas precisa ser auditada antes de `baseline-legacy`. Depois da auditoria, `migrate` registrara a migracao runtime sem duplicar a coluna.

Estado multiplayer de asteroides comuns: a migração `20261130_shared_asteroid_combat.sql` cria `world_asteroid_combat_state`, com dano compartilhado e timestamp de regeneração. A tabela é nova e precisa ser aplicada junto da migração de reserva de minério antes de habilitar o combate multiplayer a asteroides. A reversão remove apenas o estado compartilhado dessa mecânica; não altera `asteroids`, reservas individuais nem dados de jogadores.

O estado compartilhado armazena `pos_x` e `pos_z` do asteroide e usa índice composto para consultar apenas estados dentro da área de polling. Assim, `combat-world` não precisa regenerar os 550 corpos a cada atualização de cada piloto.

`baseline-legacy` registra somente arquivos anteriores a `20261123_`; migrações dessa data ou posteriores permanecem pendentes para execução por `migrate`. Isso evita marcar DDL recém-adicionado como aplicado sem executá-lo. Em banco existente, ainda é obrigatório conferir manualmente o schema e o histórico antes do baseline.

`20261130_mission_contract_state.sql` cria o estado multiplayer dos contratos. A rota requer essa tabela e `mission_payouts`; aplique-a somente após reconciliar o histórico do banco legado. Ao restaurar uma missão local sem ciclo registrado, o cliente solicita que o piloto retorne à origem e aceite novamente. Os pagamentos já registrados em `mission_payouts` preservam o progresso remunerado.


A migração `20261130_planar_lunar_base.sql` zera a altitude física da base lunar e das naves atracadas a ela, preservando o deslocamento visual no catálogo do cockpit. Não aplique ao banco legado antes de reconciliar as migrações históricas.
