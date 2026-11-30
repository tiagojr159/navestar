<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/TowingService.php';

use NaveStar\Services\TowingService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, is_active INTEGER, pos_x REAL, pos_z REAL, hull_hp INTEGER, docked_station_id INTEGER)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY, code TEXT)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER, equipment_id INTEGER, is_equipped INTEGER, quantity INTEGER)');
$pdo->exec('CREATE TABLE ship_wrecks (id INTEGER PRIMARY KEY, destroyed_ship_id INTEGER, owner_user_id INTEGER, pos_x REAL, pos_z REAL, drop_type TEXT, claimed_by INTEGER)');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_tows (id INTEGER PRIMARY KEY AUTOINCREMENT, tug_ship_id INTEGER, rescued_ship_id INTEGER, wreck_id INTEGER UNIQUE, rescuer_user_id INTEGER, station_id INTEGER, origin_x REAL, origin_z REAL, destination_x REAL, destination_z REAL, duration_seconds INTEGER, status TEXT DEFAULT \'active\',started_at TEXT,completed_at TEXT)');
$pdo->exec('INSERT INTO ships VALUES (11,1,1,0,0,100,NULL),(12,2,1,1500,0,0,NULL),(13,2,1,3000,0,0,NULL),(14,3,1,0,0,100,NULL)');
$pdo->exec("INSERT INTO equipment VALUES (1,'tractor_array')");
$pdo->exec('INSERT INTO ship_equipment VALUES (11,1,1,1)');
$pdo->exec("INSERT INTO ship_wrecks VALUES (5,12,2,1500,0,'wreck',NULL),(6,13,2,3000,0,'wreck',NULL),(7,12,1,1500,0,'wreck',NULL),(8,12,2,1500,0,'jettison',NULL)");
$pdo->exec("INSERT INTO space_stations VALUES (20,'Porto Aurora',10000,0,100,1)");
$pdo->exec('ALTER TABLE ships ADD COLUMN fuel_units REAL NOT NULL DEFAULT 100');
$pdo->exec('ALTER TABLE ships ADD COLUMN pos_y REAL NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE ships ADD COLUMN speed REAL NOT NULL DEFAULT 0');
$pdo->exec('INSERT INTO ships(id,user_id,is_active,pos_x,pos_z,hull_hp,docked_station_id,fuel_units) VALUES (15,4,1,500,0,100,NULL,0)');
$pdo->exec('CREATE TABLE ship_rescue_requests (id INTEGER PRIMARY KEY AUTOINCREMENT,tug_ship_id INTEGER,target_ship_id INTEGER,tug_user_id INTEGER,target_user_id INTEGER,station_id INTEGER,origin_x REAL,origin_z REAL,destination_x REAL,destination_z REAL,duration_seconds INTEGER,status TEXT DEFAULT \'pending\',accepted_at TEXT,completed_at TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$declineRequest = TowingService::requestRescue($pdo, 1, 4);
if ($declineRequest['status'] !== 200 || ($declineRequest['body']['duration'] ?? null) !== 60) throw new RuntimeException('Create a valid pending rescue using planar station distance.');
$declined = TowingService::respondToRescue($pdo, 4, (int) $declineRequest['body']['requestId'], false);
if ($declined['status'] !== 200 || ($declined['body']['accepted'] ?? null) !== false || $pdo->inTransaction()) throw new RuntimeException('Allow the rescue target to decline a request.');
$acceptRequest = TowingService::requestRescue($pdo, 1, 4);
$accepted = TowingService::respondToRescue($pdo, 4, (int) $acceptRequest['body']['requestId'], true);
if ($accepted['status'] !== 200 || ($accepted['body']['accepted'] ?? null) !== true || $pdo->inTransaction()) throw new RuntimeException('Allow the rescue target to accept an eligible request.');
$duplicateRequest = TowingService::requestRescue($pdo, 1, 4);
if ($duplicateRequest['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Prevent concurrent rescue requests for a target already being rescued.');
$started = TowingService::towWreck($pdo, 1, 5);
if ($started['status'] !== 200 || ($started['body']['duration'] ?? null) !== 30
    || ($started['body']['station'] ?? '') !== 'Porto Aurora' || $pdo->inTransaction()) {
    throw new RuntimeException('Connect a valid nearby wreck to the nearest active station.');
}
$duplicate = TowingService::towWreck($pdo, 1, 5);
if ($duplicate['status'] !== 409 || $pdo->inTransaction() || (int) $pdo->query('SELECT COUNT(*) FROM ship_tows')->fetchColumn() !== 1) {
    throw new RuntimeException('Do not create multiple active tows for the same wreck.');
}
$outOfRange = TowingService::towWreck($pdo, 1, 6);
if ($outOfRange['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject wrecks outside the planar towing range.');
$owned = TowingService::towWreck($pdo, 1, 7);
if ($owned['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Do not allow a player to tow their own wreck.');
$jettisoned = TowingService::towWreck($pdo, 1, 8);
if ($jettisoned['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Only destroyed ship wrecks may be towed.');
$unequipped = TowingService::towWreck($pdo, 3, 5);
if ($unequipped['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Require an operational, undocked ship with the installed tow array.');

$pdo->exec("UPDATE ship_rescue_requests SET accepted_at=datetime('now','-5 minutes'),duration_seconds=60 WHERE id=" . (int) $acceptRequest['body']['requestId']);
$pdo->exec("UPDATE ship_tows SET started_at=datetime('now','-5 minutes') WHERE wreck_id=5");
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT)');
$pdo->exec("INSERT INTO users VALUES (1,'rescue'),(2,'pilot'),(4,'stranded')");
$pdo->exec("CREATE TABLE station_occupants (user_id INTEGER,station_id INTEGER,mode TEXT)");
$pdo->exec("INSERT INTO station_occupants VALUES (2,NULL,'station'),(4,NULL,'station')");
$pdo->exec("INSERT INTO ship_rescue_requests(tug_ship_id,target_ship_id,tug_user_id,target_user_id,station_id,origin_x,origin_z,destination_x,destination_z,duration_seconds,status,created_at) VALUES(11,15,1,4,20,500,0,10000,0,60,'pending',datetime('now','-15 minutes'))");
$world = TowingService::worldState($pdo, 4);
if (count($world['body']['completedRescues'] ?? []) !== 1
    || (int) $pdo->query("SELECT status='completed' FROM ship_rescue_requests WHERE id=" . (int) $acceptRequest['body']['requestId'])->fetchColumn() !== 1
    || (int) $pdo->query('SELECT hull_hp FROM ships WHERE id=12')->fetchColumn() < 35
    || (int) $pdo->query('SELECT claimed_by FROM ship_wrecks WHERE id=5')->fetchColumn() !== 1
    || (int) $pdo->query('SELECT status=\'completed\' FROM ship_tows WHERE wreck_id=5')->fetchColumn() !== 1
    || (int) $pdo->query("SELECT status='cancelled' FROM ship_rescue_requests WHERE status='cancelled'")->fetchColumn() !== 1
    || $pdo->inTransaction()) throw new RuntimeException('Complete expired rescue and wreck tows atomically and publish the rescue completion.');

echo "Towing service: planar wreck towing, rescue request/response, completion and eligibility passed.\n";

