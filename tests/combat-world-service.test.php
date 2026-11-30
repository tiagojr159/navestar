<?php
declare(strict_types=1);

namespace NaveStar\Database {
    final class SchemaGuard
    {
        public static function requireTable(\PDO $pdo, string $table): void { $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1'); }
    }
}

namespace {
    require_once __DIR__ . '/../src/Services/CommonAsteroidCombatService.php';
    require_once __DIR__ . '/../src/Services/CombatWorldService.php';

    use NaveStar\Services\CombatWorldService;

    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,is_active INTEGER)');
    $pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,status TEXT)');
    $pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT)');
    $pdo->exec('CREATE TABLE ship_wrecks(id INTEGER PRIMARY KEY,destroyed_ship_id INTEGER,owner_user_id INTEGER,pos_x REAL,pos_z REAL,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,energy_units INTEGER,created_at TEXT,drop_type TEXT,expires_at TEXT,claimed_by INTEGER)');
    $pdo->exec('CREATE TABLE ship_tows(id INTEGER PRIMARY KEY,wreck_id INTEGER,status TEXT)');
    $pdo->exec('CREATE TABLE world_asteroid_combat_state(asteroid_code TEXT PRIMARY KEY,damage INTEGER,respawn_at_ms INTEGER,pos_x REAL,pos_z REAL)');
    $pdo->exec("INSERT INTO ships VALUES(1,7,100,200,83,NULL,1)");
    $pdo->exec("INSERT INTO users VALUES(7,'pilot'),(8,'rescuer')");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(1,NULL,8,150,240,10,20,30,40,CURRENT_TIMESTAMP,'wreck',NULL,NULL)");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(2,NULL,8,300,400,1,0,0,0,'2000-01-01 00:00:00','wreck',NULL,NULL)");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(3,NULL,8,350,450,2,0,0,0,CURRENT_TIMESTAMP,'jettison','2999-01-01 00:00:00',NULL)");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(4,NULL,8,350,450,2,0,0,0,CURRENT_TIMESTAMP,'jettison','2000-01-01 00:00:00',NULL)");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(5,NULL,8,350,450,2,0,0,0,CURRENT_TIMESTAMP,'jettison','2999-01-01 00:00:00',7)");
    $pdo->exec("INSERT INTO ship_wrecks VALUES(6,NULL,8,200000,200000,2,0,0,0,CURRENT_TIMESTAMP,'wreck',NULL,NULL)");
    $pdo->exec("INSERT INTO ship_tows VALUES(1,1,'active')");
    $pdo->exec("INSERT INTO world_asteroid_combat_state VALUES('asteroide_001',35,123456,1000,2000)");
    $pdo->exec("INSERT INTO world_asteroid_combat_state VALUES('asteroide_002',20,123456,200000,200000)");

    $result = CombatWorldService::state($pdo, 7);
    if ($result['status'] !== 200 || $result['body']['hull'] !== 83 || $result['body']['x'] !== 100.0 || count($result['body']['wrecks']) !== 2) throw new RuntimeException('Return the active combat world around the pilot.');
    if (!$result['body']['wrecks'][0]['towing'] || $result['body']['wrecks'][0]['username'] !== 'rescuer') throw new RuntimeException('Return owner and active tow state for a nearby wreck.');
    if ($result['body']['asteroids'] !== ['asteroide_001' => ['damage' => 35, 'respawnAtMs' => 123456]]) throw new RuntimeException('Limit asteroid combat state to the current planar sector.');
    if ((int)$pdo->query('SELECT COUNT(*) FROM ship_wrecks WHERE id IN (2,4)')->fetchColumn() !== 0) throw new RuntimeException('Clean up expired wrecks and jettison drops.');

    $missing = CombatWorldService::state($pdo, 99);
    if ($missing['status'] !== 404) throw new RuntimeException('Reject a pilot without an active ship.');
    echo "Combat world service: nearby wrecks, expiry, towing and asteroid bounds passed.\n";
}
