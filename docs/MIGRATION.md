# Migração e reversão

As alterações usam o esquema atual e mantêm os campos legados de posição, rotação e progresso. Snapshots antigos continuam legíveis. Os endpoints neutralizam a altitude em tempo de execução.

Para reverter uma publicação, restaure juntos os arquivos PHP, JavaScript e CSS da revisão anterior. A cópia de trabalho já continha alterações planares antes desta evolução. Preserve essa versão ao escolher a revisão de rollback.

## Estado do sync no banco local

A migracao idempotente `20261123_runtime_flight_sync_guard.php` foi executada isoladamente para criar `ships.last_flight_sync_at`. O banco consultado ainda nao possui `schema_migrations`; a historia das migracoes antigas precisa ser auditada antes de `baseline-legacy`. Depois da auditoria, `migrate` registrara a migracao runtime sem duplicar a coluna.
