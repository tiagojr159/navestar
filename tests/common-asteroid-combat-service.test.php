<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/CommonAsteroidCombatService.php';

use NaveStar\Services\CommonAsteroidCombatService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE world_asteroid_combat_state (asteroid_code TEXT PRIMARY KEY, pos_x REAL NOT NULL, pos_z REAL NOT NULL, damage INTEGER NOT NULL DEFAULT 0, respawn_at_ms INTEGER NOT NULL DEFAULT 0)');

$pdo->beginTransaction();
$first = CommonAsteroidCombatService::applyHit($pdo, 'asteroide_001', 55, 1000, 100, 200);
$pdo->commit();
if ($first['damage'] !== 55 || $first['destroyed']) throw new RuntimeException('Persist partial shared damage.');

$pdo->beginTransaction();
$destroyed = CommonAsteroidCombatService::applyHit($pdo, 'asteroide_001', 55, 1100, 100, 200);
$pdo->commit();
if ($destroyed['damage'] !== 100 || !$destroyed['destroyed'] || $destroyed['respawnAtMs'] !== 1201100) {
    throw new RuntimeException('Destroy the shared asteroid and schedule its respawn.');
}

$pdo->beginTransaction();
$unavailable = CommonAsteroidCombatService::applyHit($pdo, 'asteroide_001', 5, 1200, 100, 200);
$pdo->rollBack();
if ($unavailable['available'] || $unavailable['damage'] !== 100) throw new RuntimeException('Reject hits during the shared respawn window.');

$states = CommonAsteroidCombatService::states($pdo, ['asteroide_001', 'asteroide_002', 'invalid']);
if (($states['asteroide_001']['damage'] ?? 0) !== 100 || count($states) !== 1) throw new RuntimeException('Read filtered shared asteroid states.');
$nearby = CommonAsteroidCombatService::statesInBounds($pdo, 50, 150, 150, 250);
$outside = CommonAsteroidCombatService::statesInBounds($pdo, -10, 10, -10, 10);
if (count($nearby) !== 1 || $outside) throw new RuntimeException('Query only combat states in the requested XZ area.');

$pdo->beginTransaction();
$respawned = CommonAsteroidCombatService::applyHit($pdo, 'asteroide_001', 5, 1201100, 100, 200);
$pdo->commit();
if ($respawned['damage'] !== 5 || $respawned['destroyed']) throw new RuntimeException('Reset shared damage after the respawn period.');

echo "Common asteroid combat service: shared damage, destruction, respawn and state queries passed.\n";
