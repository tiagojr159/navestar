<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationCombatService.php';

use NaveStar\Services\StationCombatService;

$pdo = new \PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, name TEXT, pos_x REAL, pos_z REAL, radius INTEGER, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, pos_x REAL, pos_z REAL, heading REAL, hull_hp INTEGER, ship_class TEXT, is_active INTEGER, docked_station_id INTEGER)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER, copilot_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY, code TEXT, damage INTEGER, equipment_type TEXT, weight_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER, equipment_id INTEGER, is_equipped INTEGER, quantity INTEGER, ammo_current INTEGER)');
$pdo->exec('CREATE TABLE ship_weapon_cooldowns (ship_id INTEGER, weapon_kind TEXT, fired_at_ms INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (ship_id,weapon_kind))');
$pdo->exec("INSERT INTO space_stations VALUES (1,'porto-aurora','Porto Aurora',0,0,220,100,1)");
$pdo->exec("INSERT INTO space_stations VALUES (2,'luna-base','Base Lunar',17000,-15000,180,100,1)");
$pdo->exec("INSERT INTO ships VALUES (7,12,1000,0,-1.5707963267948966,100,'explorer',1,NULL)");
$pdo->exec("INSERT INTO equipment VALUES (9,'pulse_cannon',8,'weapon',400)");
$pdo->exec('INSERT INTO ship_equipment VALUES (7,9,1,1,2)');

$protected = StationCombatService::attack($pdo, 12, ['station' => 'luna-base']);
if ($protected['status'] !== 403) throw new RuntimeException('Keep the lunar base protected.');
$pdo->exec("INSERT INTO space_stations VALUES (3,'blocker','Bloqueio',500,0,300,100,1)");
$blocked = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($blocked['status'] !== 409 || (int) $pdo->query('SELECT ammo_current FROM ship_equipment WHERE ship_id=7')->fetchColumn() !== 2) {
    throw new RuntimeException('Reject a station shot blocked by another station without consuming ammunition.');
}
$pdo->exec('DELETE FROM space_stations WHERE id=3');
$pdo->exec("INSERT INTO ships VALUES (8,13,500,0,-1.5707963267948966,100,'explorer',1,NULL)");
$blockedByShip = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($blockedByShip['status'] !== 409 || (int) $pdo->query('SELECT ammo_current FROM ship_equipment WHERE ship_id=7')->fetchColumn() !== 2) {
    throw new RuntimeException('Reject a station shot blocked by another ship without consuming ammunition.');
}
$pdo->exec('DELETE FROM ships WHERE id=8');
$pdo->exec('UPDATE ships SET heading=0 WHERE id=7');
$misaligned = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($misaligned['status'] !== 409 || (int) $pdo->query('SELECT ammo_current FROM ship_equipment WHERE ship_id=7')->fetchColumn() !== 2) {
    throw new RuntimeException('Reject a station shot outside the persisted heading without consuming ammunition.');
}
$pdo->exec('UPDATE ships SET heading=-1.5707963267948966 WHERE id=7');
$hit = StationCombatService::attack($pdo, 12, ['station' => 'PORTO-AURORA']);
if ($hit['status'] !== 200 || $hit['body']['damage'] !== 8 || $hit['body']['hull'] !== 92) {
    throw new RuntimeException('Apply the weapon damage to a nearby station.');
}
if ((int) $pdo->query('SELECT ammo_current FROM ship_equipment WHERE ship_id=7')->fetchColumn() !== 1) {
    throw new RuntimeException('Consume one equipped shot on a successful station attack.');
}
$cooldown = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($cooldown['status'] !== 429 || $cooldown['body']['retryAfterMs'] < 1 || (int) $pdo->query('SELECT ammo_current FROM ship_equipment WHERE ship_id=7')->fetchColumn() !== 1) {
    throw new RuntimeException('Enforce the shared weapon cadence without consuming ammunition on a cooldown.');
}

$pdo->exec('UPDATE ship_weapon_cooldowns SET fired_at_ms=0 WHERE ship_id=7');
$pdo->exec('UPDATE ship_equipment SET ammo_current=0');
$noAmmo = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($noAmmo['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject attacks without ammunition.');
$pdo->exec('UPDATE ship_equipment SET ammo_current=2');
$pdo->exec('UPDATE ships SET pos_x=26000');
$outOfRange = StationCombatService::attack($pdo, 12, ['station' => 'porto-aurora']);
if ($outOfRange['status'] !== 409) throw new RuntimeException('Reject attacks beyond planar range.');

echo "Station combat service: damage, ammunition and range passed.\n";
