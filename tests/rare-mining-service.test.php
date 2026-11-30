<?php
declare(strict_types=1);

require_once __DIR__ . '/../rare-asteroids.php';
require_once __DIR__ . '/../src/Services/RareMiningService.php';

use NaveStar\Services\RareMiningService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,cargo_capacity_kg INTEGER,fuel_units REAL,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,is_equipped INTEGER,quantity INTEGER)');
$pdo->exec('CREATE TABLE equipment(id INTEGER PRIMARY KEY,weight_kg INTEGER)');
$pdo->exec('CREATE TABLE asteroids(code TEXT PRIMARY KEY,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,is_depleted INTEGER,is_visible INTEGER,pos_x REAL,pos_z REAL)');
$pdo->exec('INSERT INTO equipment VALUES(1,50)');
$pdo->exec('INSERT INTO ship_equipment VALUES(1,1,1,1)');

$now = 120.0;
for ($number = 1; $number <= RARE_ASTEROID_COUNT; $number++) {
    $position = rareAsteroidMotion($number, $now);
    $insert = $pdo->prepare('INSERT INTO asteroids VALUES(?,?,?,0,0,?,?,?)');
    $insert->execute([sprintf('rare_%03d', $number), 10000, 5000, 1, $position['x'], $position['z']]);
}
$motion = rareAsteroidMotion(1, $now);
$pdo->prepare('INSERT INTO ships VALUES(1,7,?,?,100,NULL,200,100,50,300,1000,0,1)')->execute([$motion['x'], $motion['z']]);

$invalid = RareMiningService::mine($pdo, 7, ['code' => 'rare_000'], $now);
if ($invalid['status'] !== 400) throw new RuntimeException('Reject malformed rare asteroid IDs.');
$moving = RareMiningService::mine($pdo, 7, ['code' => 'rare_001'], 0.0);
if ($moving['status'] !== 409) throw new RuntimeException('Reject rare asteroids while they are jumping.');

$result = RareMiningService::mine($pdo, 7, ['code' => 'rare_001'], $now);
if ($result['status'] !== 200) throw new RuntimeException('Mine a stopped rare asteroid.');
$gained = array_sum($result['body']['gained']);
if ($gained < 1 || $gained > 300) throw new RuntimeException('Rare mining must respect free cargo after equipment and fuel weight.');
$ship = $pdo->query('SELECT iron_kg,nickel_kg,cobalt_kg,ice_kg,cargo_capacity_kg FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$cargo = (int)$ship['iron_kg'] + (int)$ship['nickel_kg'] + (int)$ship['cobalt_kg'] + (int)$ship['ice_kg'];
if ($cargo + 50 > (int)$ship['cargo_capacity_kg']) throw new RuntimeException('Rare mining must include ice already in the cargo hold.');
if ($result['body']['cargo']['Ferro'] !== (int)$ship['iron_kg']) throw new RuntimeException('Return the committed ship cargo.');
$remaining = $pdo->query("SELECT iron_kg+nickel_kg+cobalt_kg FROM asteroids WHERE code='rare_001'")->fetchColumn();
if ((int)$remaining !== 15000 - $gained) throw new RuntimeException('Deduct exactly the resources awarded to the ship.');

$pdo->exec('UPDATE ships SET iron_kg=700,nickel_kg=0,cobalt_kg=0,ice_kg=300 WHERE id=1');
$stockBefore = (int)$pdo->query("SELECT iron_kg+nickel_kg+cobalt_kg FROM asteroids WHERE code='rare_001'")->fetchColumn();
$full = RareMiningService::mine($pdo, 7, ['code' => 'rare_001'], $now);
$stockAfter = (int)$pdo->query("SELECT iron_kg+nickel_kg+cobalt_kg FROM asteroids WHERE code='rare_001'")->fetchColumn();
if ($full['status'] !== 409 || $stockAfter !== $stockBefore || $pdo->inTransaction()) throw new RuntimeException('Reject a full ship and roll back resource changes.');

$pdo->exec('UPDATE ships SET iron_kg=0,nickel_kg=0,cobalt_kg=0,ice_kg=0,pos_x=pos_x+5000 WHERE id=1');
$range = RareMiningService::mine($pdo, 7, ['code' => 'rare_001'], $now);
if ($range['status'] !== 409) throw new RuntimeException('Enforce server-side planar mining range.');

$pdo->exec("UPDATE asteroids SET is_depleted=1 WHERE code='rare_001'");
$depleted = RareMiningService::mine($pdo, 7, ['code' => 'rare_001'], $now);
if ($depleted['status'] !== 409) throw new RuntimeException('Reject a depleted rare asteroid.');

echo "Rare mining service: range, motion, transaction, cargo and depletion passed.\n";
