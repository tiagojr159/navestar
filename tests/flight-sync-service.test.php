<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/FlightSyncService.php';

use NaveStar\Services\FlightSyncService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,last_seen_at TEXT)');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,ship_name TEXT,hull_hp INTEGER DEFAULT 100,fuel_capacity_units INTEGER DEFAULT 1000,ship_class TEXT DEFAULT "explorer",selected_weapon_code TEXT DEFAULT "pulse_cannon",pos_x REAL DEFAULT 0,pos_y REAL DEFAULT 0,pos_z REAL DEFAULT 0,heading REAL DEFAULT 0,pitch REAL DEFAULT 0,roll REAL DEFAULT 0,docked_station_id INTEGER DEFAULT NULL,last_flight_sync_at TEXT DEFAULT "2000-01-01 00:00:00",fuel_units REAL DEFAULT 1000,speed REAL DEFAULT 0,is_active INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,captain_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE ship_rescue_requests(id INTEGER PRIMARY KEY,target_ship_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE equipment(id INTEGER PRIMARY KEY,code TEXT,equipment_type TEXT,is_available INTEGER,damage INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,quantity INTEGER DEFAULT 1,ammo_current INTEGER DEFAULT 0,is_equipped INTEGER DEFAULT 0,PRIMARY KEY(ship_id,equipment_id))');
$pdo->exec("INSERT INTO users VALUES(7,'2000'),(8,'2000'),(9,'2000'),(10,'2000'),(11,'2000'),(12,'2000'),(13,'2000')");
$pdo->exec("INSERT INTO ships(id,user_id,ship_name,hull_hp,ship_class,pos_x,pos_y,pos_z,heading,pitch,roll,fuel_units,speed,last_flight_sync_at) VALUES(1,7,'Pilot 7',100,'explorer',0,115,0,0,.7,.4,850,0,'2000-01-01 00:00:00'),(2,9,'Pilot 9',0,'explorer',0,0,0,0,0,0,0,0,'2000-01-01 00:00:00'),(3,10,'Pilot 10',100,'freighter',0,0,0,0,0,0,400,0,'2000-01-01 00:00:00')");
$pdo->exec("INSERT INTO ship_crew VALUES(1,7,8,'active')");
$pdo->exec("INSERT INTO equipment VALUES(1,'pulse_cannon','weapon',1,5),(2,'ion_cannon','weapon',1,25)");
$pdo->exec('INSERT INTO ship_equipment VALUES(1,1,1,12,0),(1,2,1,4,0),(3,1,1,40,1)');

$input = ['x'=>120,'y'=>800,'z'=>-40,'yaw'=>.4,'pitch'=>.6,'roll'=>.8,'speed'=>30,'fuel'=>500,'cargo'=>['Ferro'=>999], 'weapon'=>['kind'=>'pulse','owned'=>['pulse','ion'],'installed'=>true,'mounts'=>[['kind'=>'pulse','ammo'=>5],['kind'=>'ion','ammo'=>2]]]];
$synced = FlightSyncService::sync($pdo, 7, $input, 'Piloto Sete');
if ($synced['status'] !== 200 || empty($synced['body']['ok'])) throw new RuntimeException('Accept a valid planar flight snapshot.');
$ship = $pdo->query('SELECT pos_x,pos_y,pos_z,heading,pitch,roll,speed,fuel_units FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
if ((float)$ship['pos_x'] !== 120.0 || (float)$ship['pos_y'] !== 0.0 || (float)$ship['pos_z'] !== -40.0 || (float)$ship['pitch'] !== 0.0 || (float)$ship['roll'] !== 0.0 || (float)$ship['fuel_units'] !== 850.0) throw new RuntimeException('Persist only XZ/yaw physics and never let the client increase fuel.');
$weapons = $pdo->query('SELECT e.code,se.ammo_current,se.is_equipped FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=1 ORDER BY e.id')->fetchAll(PDO::FETCH_ASSOC);
if ((int)$weapons[0]['ammo_current'] !== 5 || (int)$weapons[0]['is_equipped'] !== 1 || (int)$weapons[1]['ammo_current'] !== 2 || (int)$weapons[1]['is_equipped'] !== 1) throw new RuntimeException('Sync only server-owned weapons and clamp ammo to the submitted mount state.');

$fast = FlightSyncService::sync($pdo, 7, array_replace($input, ['x'=>10000]), 'Piloto Sete');
if ($fast['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject impossible movement and roll back.');
$pdo->exec("INSERT INTO ship_rescue_requests VALUES(1,1,'active')");
$towed = FlightSyncService::sync($pdo, 7, array_replace($input, ['x'=>10000]), 'Piloto Sete');
if (empty($towed['body']['beingTowed']) || (float)$pdo->query('SELECT pos_x FROM ships WHERE id=1')->fetchColumn() !== 120.0) throw new RuntimeException('Do not let flight sync move a ship during active towing.');
$pdo->exec('DELETE FROM ship_rescue_requests');
$invalid = FlightSyncService::sync($pdo, 7, ['x'=>INF,'z'=>0,'yaw'=>0], 'Piloto Sete');
if ($invalid['status'] !== 400) throw new RuntimeException('Reject non-finite flight coordinates.');

$copilot = FlightSyncService::sync($pdo, 8, ['x'=>400000,'z'=>-400000,'yaw'=>2,'speed'=>50], 'Copiloto');
if ($copilot['status'] !== 200 || ($copilot['body']['role']??'') !== 'copilot' || $copilot['body']['x'] !== 120.0) throw new RuntimeException('Do not allow a copilot to override the captain flight snapshot.');

$dead = FlightSyncService::sync($pdo, 9, ['x'=>1,'z'=>1,'yaw'=>0], 'Piloto');
if (empty($dead['body']['destroyed']) || (float)$pdo->query('SELECT pos_x FROM ships WHERE id=2')->fetchColumn() !== 0.0) throw new RuntimeException('Do not move a destroyed ship through flight sync.');
$freighter = FlightSyncService::sync($pdo, 10, ['x'=>10,'z'=>0,'yaw'=>0,'weapon'=>['kind'=>'pulse','owned'=>['pulse'],'installed'=>true]], 'Cargueiro');
if ($freighter['status'] !== 200 || (int)$pdo->query('SELECT is_equipped FROM ship_equipment WHERE ship_id=3 AND equipment_id=1')->fetchColumn() !== 0) throw new RuntimeException('Keep freight ships disarmed during sync.');

$pdo->exec("INSERT INTO ships(id,user_id,ship_name,hull_hp,ship_class,pos_x,pos_y,pos_z,heading,pitch,roll,fuel_units,speed,docked_station_id) VALUES(4,12,'Nave Atracada',100,'explorer',500,115,700,.2,.5,.6,650,0,99)");
$docked = FlightSyncService::sync($pdo, 12, ['x'=>400000,'y'=>12,'z'=>-400000,'yaw'=>2,'pitch'=>1,'roll'=>1,'speed'=>50,'fuel'=>1000], 'Piloto Atracado');
$dockedShip = $pdo->query('SELECT pos_x,pos_y,pos_z,heading,pitch,roll,speed,fuel_units FROM ships WHERE id=4')->fetch(PDO::FETCH_ASSOC);
if ($docked['status'] !== 200 || (float)$dockedShip['pos_x'] !== 500.0 || (float)$dockedShip['pos_y'] !== 0.0 || (float)$dockedShip['pos_z'] !== 700.0 || (float)$dockedShip['heading'] !== .2 || (float)$dockedShip['pitch'] !== .5 || (float)$dockedShip['roll'] !== .6 || (float)$dockedShip['speed'] !== 0.0 || (float)$dockedShip['fuel_units'] !== 650.0) throw new RuntimeException('Keep docked position and orientation while normalizing altitude on sync.');

$newShip = FlightSyncService::sync($pdo, 13, ['x'=>100,'z'=>200,'yaw'=>.1,'speed'=>3], 'Novo Piloto');
if ($newShip['status'] !== 200 || (int)$pdo->query('SELECT COUNT(*) FROM ships WHERE user_id=13 AND is_active=1')->fetchColumn() !== 1) throw new RuntimeException('Create a missing pilot ship on its first valid sync.');

echo "Flight sync service: planar authority, movement limits, crew role and equipment reconciliation passed.\n";
