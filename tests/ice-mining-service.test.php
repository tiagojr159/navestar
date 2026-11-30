<?php
declare(strict_types=1);

require_once __DIR__ . '/../rare-asteroids.php';
require_once __DIR__ . '/../src/Services/IceMiningService.php';

use NaveStar\Services\IceMiningService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,cargo_capacity_kg INTEGER,fuel_units REAL,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,is_equipped INTEGER,quantity INTEGER)');
$pdo->exec('CREATE TABLE equipment(id INTEGER PRIMARY KEY,weight_kg INTEGER)');
$pdo->exec('CREATE TABLE asteroids(code TEXT PRIMARY KEY,ice_kg INTEGER,is_depleted INTEGER,is_visible INTEGER,pos_x REAL,pos_z REAL)');
$pdo->exec('CREATE TABLE celestial_resources(body_code TEXT PRIMARY KEY,ice_kg INTEGER)');
$pdo->exec('INSERT INTO equipment VALUES(1,50)');
$pdo->exec('INSERT INTO ship_equipment VALUES(1,1,1,1)');

for ($number = 1; $number <= ICE_ASTEROID_COUNT; $number++) {
    $position = iceAsteroidPosition($number);
    $insert = $pdo->prepare('INSERT INTO asteroids VALUES(?,?,0,1,?,?)');
    $insert->execute([sprintf('ice_%03d', $number), 14000, $position['x'], $position['z']]);
}
$position = iceAsteroidPosition(1);
$pdo->prepare('INSERT INTO ships VALUES(1,7,?,?,100,NULL,200,100,50,300,1000,0,1)')->execute([$position['x'], $position['z']]);

$invalid = IceMiningService::mineAsteroid($pdo, 7, ['code' => 'ice_000']);
if ($invalid['status'] !== 400) throw new RuntimeException('Reject malformed ice asteroid IDs.');
$mined = IceMiningService::mineAsteroid($pdo, 7, ['code' => 'ice_001']);
if ($mined['status'] !== 200 || $mined['body']['gained'] < 120 || $mined['body']['gained'] > 320) throw new RuntimeException('Mine nearby ice and return the committed cargo.');
$ship = $pdo->query('SELECT iron_kg,nickel_kg,cobalt_kg,ice_kg,cargo_capacity_kg FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$cargo = (int)$ship['iron_kg'] + (int)$ship['nickel_kg'] + (int)$ship['cobalt_kg'] + (int)$ship['ice_kg'];
if ($cargo + 50 > (int)$ship['cargo_capacity_kg'] || $mined['body']['cargo']['Gelo'] !== (int)$ship['ice_kg']) throw new RuntimeException('Ice mining must respect equipment weight and report committed cargo.');
$remaining = (int)$pdo->query("SELECT ice_kg FROM asteroids WHERE code='ice_001'")->fetchColumn();
if ($remaining !== 14000 - $mined['body']['gained']) throw new RuntimeException('Deduct exactly the ice awarded to the ship.');

$pdo->exec('UPDATE ships SET iron_kg=700,nickel_kg=0,cobalt_kg=0,ice_kg=300 WHERE id=1');
$full = IceMiningService::mineAsteroid($pdo, 7, ['code' => 'ice_001']);
if ($full['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject a full ship and roll back asteroid mining.');

$catalog = require __DIR__ . '/../world-catalog.php';
$moon = null;
foreach ($catalog['bodies'] as $candidate) if ($candidate['id'] === 'europa') $moon = $candidate;
if (!$moon) throw new RuntimeException('Europa must exist in the catalog.');
$updateMoonPosition = $pdo->prepare('UPDATE ships SET iron_kg=0,nickel_kg=0,cobalt_kg=0,ice_kg=0,pos_x=?,pos_z=? WHERE id=1');
$updateMoonPosition->execute([$moon['x'], $moon['z']]);
$pdo->exec("INSERT INTO celestial_resources VALUES('europa',1000)");
$badMoon = IceMiningService::mineMoon($pdo, 7, ['body_code' => 'lua']);
if ($badMoon['status'] !== 403) throw new RuntimeException('Reject moons without an ice reserve.');
$moonResult = IceMiningService::mineMoon($pdo, 7, ['body_code' => 'europa']);
if ($moonResult['status'] !== 200 || $moonResult['body']['body'] !== $moon['name']) throw new RuntimeException('Mine an allowed ice moon: ' . json_encode($moonResult, JSON_UNESCAPED_UNICODE));
$reserve = (int)$pdo->query("SELECT ice_kg FROM celestial_resources WHERE body_code='europa'")->fetchColumn();
if ($reserve !== 1000 - $moonResult['body']['gained']) throw new RuntimeException('Deduct exactly the lunar ice awarded.');

$pdo->exec('UPDATE ships SET pos_x=0,pos_z=0 WHERE id=1');
$reserveBefore = (int)$pdo->query("SELECT ice_kg FROM celestial_resources WHERE body_code='europa'")->fetchColumn();
$far = IceMiningService::mineMoon($pdo, 7, ['body_code' => 'europa']);
$reserveAfter = (int)$pdo->query("SELECT ice_kg FROM celestial_resources WHERE body_code='europa'")->fetchColumn();
if ($far['status'] !== 409 || $reserveAfter !== $reserveBefore) throw new RuntimeException('Reject distant lunar mining without changing reserves.');

echo "Ice mining service: asteroid/moon range, cargo and transactions passed.\n";
