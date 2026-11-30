<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/AsteroidImpactService.php';

use NaveStar\Services\AsteroidImpactService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,is_active INTEGER,speed REAL)');
$pdo->exec('INSERT INTO ships VALUES(1,7,0,0,20,NULL,1,35)');

$invalid = AsteroidImpactService::apply($pdo, 7, ['asteroid' => 'bad'], [], 100);
if ($invalid['status'] !== 400) throw new RuntimeException('Reject invalid asteroid identifiers.');
$hit = AsteroidImpactService::apply($pdo, 7, ['asteroid' => 'asteroide_001'], [], 100);
if ($hit['status'] !== 200 || !$hit['impacted'] || $hit['body']['hull'] !== 12 || $hit['body']['damage'] !== 8) throw new RuntimeException('Apply the existing eight point collision damage.');
$ship = $pdo->query('SELECT hull_hp,speed FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
if ((int)$ship['hull_hp'] !== 12 || (float)$ship['speed'] !== 0.0) throw new RuntimeException('Commit hull damage and stop the ship.');

$cooldown = AsteroidImpactService::apply($pdo, 7, ['asteroid' => 'asteroide_002'], [1 => 100], 101);
if ($cooldown['status'] !== 200 || $cooldown['impacted'] || empty($cooldown['body']['cooldown']) || (int)$pdo->query('SELECT hull_hp FROM ships WHERE id=1')->fetchColumn() !== 12) throw new RuntimeException('Respect per-ship session cooldown without additional damage.');

$pdo->exec('UPDATE ships SET hull_hp=5,speed=20 WHERE id=1');
$destroyed = AsteroidImpactService::apply($pdo, 7, ['asteroid' => 'asteroide_003'], [1 => 100], 103);
if (!$destroyed['body']['destroyed'] || $destroyed['body']['hull'] !== 0) throw new RuntimeException('Clamp lethal impact damage at zero hull.');
$pdo->exec('UPDATE ships SET hull_hp=0 WHERE id=1');
$unavailable = AsteroidImpactService::apply($pdo, 7, ['asteroid' => 'asteroide_004'], [], 200);
if ($unavailable['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject destroyed ships and close the transaction.');

echo "Asteroid impact service: validation, cooldown, damage and destruction passed.\n";
