<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/CommonMiningService.php';
require_once __DIR__ . '/../src/Services/CommonAsteroidCombatService.php';
require_once __DIR__ . '/../world-catalog.php';
use NaveStar\Services\CommonMiningService;

$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,cargo_capacity_kg INTEGER,fuel_units REAL,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE player_asteroid_reserves(user_id INTEGER,asteroid_code TEXT,iron_kg INTEGER,available_at_epoch INTEGER,next_mine_at_epoch INTEGER,PRIMARY KEY(user_id,asteroid_code))');
$pdo->exec('CREATE TABLE world_asteroid_combat_state(asteroid_code TEXT PRIMARY KEY,pos_x REAL NOT NULL,pos_z REAL NOT NULL,damage INTEGER NOT NULL DEFAULT 0,respawn_at_ms INTEGER NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,is_equipped INTEGER,quantity INTEGER)');
$pdo->exec('CREATE TABLE equipment(id INTEGER,weight_kg INTEGER)');
$asteroid=worldGenerateAsteroids(550)[0];
$generatedAsteroids=worldGenerateAsteroids(550);
foreach($generatedAsteroids as $generatedAsteroid){if($generatedAsteroid['y']!==0)throw new RuntimeException('Every navigable asteroid must remain on the Y=0 plane.');}
$ship=$pdo->prepare('INSERT INTO ships VALUES(1,9,?,?,100,NULL,0,0,0,0,1000,0,1)');$ship->execute([$asteroid['x'],$asteroid['z']]);
$invalid=CommonMiningService::mine($pdo,9,['asteroid'=>'asteroide_999'],100000);
if($invalid['status']!==400)throw new RuntimeException('Reject asteroid IDs outside the generated world.');
$pdo->beginTransaction(); NaveStar\Services\CommonAsteroidCombatService::applyHit($pdo,'asteroide_001',150,100000000,(float)$asteroid['x'],(float)$asteroid['z']); $pdo->commit();
$destroyed=CommonMiningService::mine($pdo,9,['asteroid'=>'asteroide_001'],100000);
if($destroyed['status']!==409)throw new RuntimeException('Reject mining an asteroid destroyed in shared combat.');
$pdo->exec("DELETE FROM world_asteroid_combat_state WHERE asteroid_code='asteroide_001'");
$result=CommonMiningService::mine($pdo,9,['asteroid'=>'asteroide_001'],100000);
if($result['status']!==200||$result['body']['gained']<10||$result['body']['gained']>60||$result['body']['cargo']['Ferro']!==$result['body']['gained'])throw new RuntimeException('Server must award only the per-user asteroid reserve and update ship cargo.');
$retry=CommonMiningService::mine($pdo,9,['asteroid'=>'asteroide_001'],100001);
if($retry['status']!==409||$pdo->query('SELECT iron_kg FROM ships WHERE id=1')->fetchColumn()!=$result['body']['gained'])throw new RuntimeException('Repeated requests must not duplicate a mining cycle.');
$pdo->exec('UPDATE ships SET pos_x=pos_x+5000 WHERE id=1');
$range=CommonMiningService::mine($pdo,9,['asteroid'=>'asteroide_001'],100006);
if($range['status']!==409)throw new RuntimeException('Reject mining outside the server-side planar range.');
echo "Common mining service: reserve, cargo, cooldown and range passed.\n";
