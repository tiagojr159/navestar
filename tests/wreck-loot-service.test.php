<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/WreckLootService.php';

use NaveStar\Services\WreckLootService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,energy_units INTEGER,fuel_units REAL,cargo_capacity_kg INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY,weight_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER,equipment_id INTEGER,is_equipped INTEGER,quantity INTEGER)');
$pdo->exec('CREATE TABLE ship_wrecks (id INTEGER PRIMARY KEY,pos_x REAL,pos_z REAL,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,energy_units INTEGER,drop_type TEXT,created_at TEXT,expires_at TEXT,claimed_by INTEGER)');
$pdo->exec("INSERT INTO ships VALUES (1,7,0,0,100,5,0,0,0,0,20,1)");
$pdo->exec("INSERT INTO ship_wrecks VALUES (1,0,0,12,10,0,4,'wreck',datetime('now'),NULL,NULL)");

$partial = WreckLootService::claim($pdo, 7, 1);
if ($partial['status'] !== 200 || $partial['body']['cargo'] !== ['Ferro' => 12, 'Niquel' => 3, 'Cobalto' => 0] || $partial['body']['energy'] !== 4 || $partial['body']['complete']) {
    throw new RuntimeException('Collect available cargo by material order and capacity.');
}
if ((int) $pdo->query('SELECT nickel_kg FROM ship_wrecks WHERE id=1')->fetchColumn() !== 7 || (int) $pdo->query('SELECT energy_units FROM ship_wrecks WHERE id=1')->fetchColumn() !== 0) {
    throw new RuntimeException('Persist partial cargo and transfer energy only once.');
}
$full = WreckLootService::claim($pdo, 7, 1);
if ($full['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject collection when cargo capacity is exhausted.');

$pdo->exec('UPDATE ships SET cargo_capacity_kg=100 WHERE id=1');
$completed = WreckLootService::claim($pdo, 7, 1);
if ($completed['status'] !== 200 || !$completed['body']['complete'] || $completed['body']['cargo']['Niquel'] !== 7) {
    throw new RuntimeException('Collect the remaining wreck cargo and claim it when empty.');
}
$claimed = WreckLootService::claim($pdo, 7, 1);
if ($claimed['status'] !== 409) throw new RuntimeException('Prevent collecting an already claimed wreck.');

$pdo->exec("INSERT INTO ship_wrecks VALUES (2,3000,0,2,0,0,0,'jettison',datetime('now'),datetime('now','+1 hour'),NULL)");
$far = WreckLootService::claim($pdo, 7, 2);
if ($far['status'] !== 409 || (int) $pdo->query('SELECT iron_kg FROM ship_wrecks WHERE id=2')->fetchColumn() !== 2) {
    throw new RuntimeException('Reject distant wrecks without mutating their contents.');
}

echo "Wreck loot service: partial collection, capacity, claimed state and range passed.\n";
