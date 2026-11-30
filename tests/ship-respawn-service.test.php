<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/ShipRespawnService.php';

use NaveStar\Services\ShipRespawnService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE space_stations(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,name TEXT,pos_x REAL,pos_y REAL,pos_z REAL,radius REAL,color TEXT,design INTEGER,services TEXT,is_active INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_y REAL,pos_z REAL,heading REAL,pitch REAL,roll REAL,speed REAL,hull_hp INTEGER,fuel_units REAL,fuel_capacity_units REAL,docked_station_id INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,captain_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE ship_passengers(ship_id INTEGER,passenger_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE station_occupants(user_id INTEGER PRIMARY KEY,station_id INTEGER,mode TEXT,ship_id INTEGER)');
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,last_seen_at TEXT)');
$pdo->exec("INSERT INTO space_stations(code,name,pos_x,pos_y,pos_z,radius,color,design,services,is_active) VALUES('luna-base','Base Lunar',0,115,0,180,'#d8e3ef',23,'[]',1),('other','Outra',100,0,100,100,'#fff',1,'[]',1)");
$pdo->exec("INSERT INTO ships VALUES(1,7,120,0,130,1,.4,.2,0,0,0,900,2,1),(2,10,10,0,10,0,0,0,3,80,100,900,2,1),(3,12,40,0,50,0,0,0,0,0,0,900,NULL,1)");
$pdo->exec("INSERT INTO users VALUES(7,'2000-01-01'),(8,'2000-01-01'),(9,'2000-01-01'),(10,'2000-01-01'),(12,'2000-01-01'),(13,'2000-01-01')");
$pdo->exec("INSERT INTO ship_crew VALUES(1,7,8,'active'),(3,12,13,'active')");
$pdo->exec("INSERT INTO ship_passengers VALUES(1,9,'active'),(3,14,'active')");
$pdo->exec("INSERT INTO station_occupants VALUES(7,2,'station',NULL),(8,2,'aboard',1),(9,2,'aboard',1),(13,2,'aboard',3)");

$result = ShipRespawnService::respawn($pdo, 7);
if ($result['status'] !== 200 || $result['body']['hull'] !== 100 || $result['body']['station']['code'] !== 'luna-base') throw new RuntimeException('Respawn the destroyed ship at the lunar base.');
$ownerShip = $pdo->query('SELECT pos_x,pos_y,pos_z,heading,pitch,roll,speed,hull_hp,fuel_units,docked_station_id FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
if ((float)$ownerShip['pos_x'] !== 76500.0 || (float)$ownerShip['pos_y'] !== 0.0 || (float)$ownerShip['pos_z'] !== -67500.0 || (int)$ownerShip['hull_hp'] !== 100 || (float)$ownerShip['fuel_units'] !== 900.0 || (int)$ownerShip['docked_station_id'] !== (int)$result['body']['station']['id']) throw new RuntimeException('Restore the ship at the base with physical altitude zero.');
if ((int)$pdo->query('SELECT COUNT(*) FROM ship_crew WHERE ship_id=1')->fetchColumn() !== 0 || (int)$pdo->query("SELECT COUNT(*) FROM ship_passengers WHERE ship_id=1 AND status='active'")->fetchColumn() !== 0) throw new RuntimeException('Clear crew and cancel passengers after ship destruction.');
if ($pdo->query('SELECT mode FROM station_occupants WHERE user_id=7')->fetchColumn() !== 'station' || (int)$pdo->query("SELECT pos_y FROM space_stations WHERE code='luna-base'")->fetchColumn() !== 0) throw new RuntimeException('Return the pilot to the planar lunar station.');

$alive = ShipRespawnService::respawn($pdo, 10);
if ($alive['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject respawn while the active ship is operational.');
$missing = ShipRespawnService::respawn($pdo, 11);
if ($missing['status'] !== 404 || $pdo->inTransaction()) throw new RuntimeException('Reject respawn without an owned, crew or passenger ship.');

$copilot = ShipRespawnService::respawn($pdo, 13);
if ($copilot['status'] !== 200 || (int)$pdo->query('SELECT hull_hp FROM ships WHERE id=3')->fetchColumn() !== 0 || $pdo->query('SELECT mode FROM station_occupants WHERE user_id=13')->fetchColumn() !== 'station') throw new RuntimeException('Preserve crew member respawn behavior without taking ownership of the ship.');

echo "Ship respawn service: owner, crew, passenger and planar-base recovery passed.\n";
