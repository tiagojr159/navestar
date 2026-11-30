<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/AsteroidFieldService.php';

use NaveStar\Services\AsteroidFieldService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE asteroids(code TEXT PRIMARY KEY,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,is_visible INTEGER,is_depleted INTEGER,pos_x REAL,pos_z REAL,radius INTEGER,color TEXT,ice_kg INTEGER)');
$now = 120.0;
$motion = rareAsteroidMotion(1, $now);
$pdo->prepare('INSERT INTO ships VALUES(1,7,?,?,100,1)')->execute([$motion['x'], $motion['z']]);
$pdo->exec("INSERT INTO asteroids VALUES('rare_001',100,50,10,1,0,0,0,92,'#d9a95e',0),('rare_002',20,10,5,0,0,0,0,92,'#d9a95e',0),('bad_code',1,1,1,1,0,0,0,92,'#d9a95e',0),('ice_001',0,0,0,1,0,20,30,60,'#9ddde8',750),('ice_002',0,0,0,0,0,20,30,60,'#9ddde8',500)");

$result = AsteroidFieldService::listForPilot($pdo, 7, $now);
if ($result['status'] !== 200 || count($result['body']['asteroids']) !== 1) throw new RuntimeException('Return only visible, in-range, valid rare asteroids.');
$asteroid = $result['body']['asteroids'][0];
if ($asteroid['code'] !== 'rare_001' || $asteroid['y'] !== 0 || $asteroid['distance'] > 0.001 || $asteroid['remaining']['Ferro'] !== 100) throw new RuntimeException('Preserve the rare asteroid response contract and planar coordinates.');

$pdo->exec('INSERT INTO ships VALUES(2,8,0,0,100,1)');
$pdo->exec("INSERT INTO ship_crew VALUES(2,7,'active')");
$copilot = AsteroidFieldService::listForPilot($pdo, 7, $now);
if ($copilot['status'] !== 200) throw new RuntimeException('Allow an active copilot to read their ship field.');
$ice = AsteroidFieldService::listIceForPilot($pdo, 7);
if ($ice['status'] !== 200 || count($ice['body']['asteroids']) !== 1 || $ice['body']['asteroids'][0]['remainingIce'] !== 750 || $ice['body']['asteroids'][0]['y'] !== 0) throw new RuntimeException('Filter ice field and preserve its planar client contract.');
$missing = AsteroidFieldService::listForPilot($pdo, 99, $now);
if ($missing['status'] !== 404) throw new RuntimeException('Reject callers without an active pilot or copilot ship.');

echo "Rare asteroid field service: authority, range, filtering and planar response passed.\n";
