<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/ShipyardService.php';

use NaveStar\Services\ShipyardService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, ship_name TEXT, ship_class TEXT, cargo_capacity_kg INTEGER, fuel_capacity_units INTEGER, fuel_units REAL, hull_hp INTEGER, is_active INTEGER, docked_station_id INTEGER, pos_x REAL, pos_y REAL DEFAULT 0, pos_z REAL, speed REAL DEFAULT 0, selected_weapon_code TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, credits INTEGER)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER, captain_id INTEGER, copilot_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY, code TEXT, is_available INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER, equipment_id INTEGER, quantity INTEGER, ammo_current INTEGER, is_equipped INTEGER)');
$pdo->exec('CREATE TABLE station_trades (status TEXT, player_a_id INTEGER, player_b_id INTEGER)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER, mode TEXT)');
$pdo->exec("INSERT INTO space_stations VALUES (1,'porto-aurora','Porto Aurora',0,0,100,1)");
$pdo->exec("INSERT INTO ships (id,user_id,ship_name,ship_class,cargo_capacity_kg,fuel_capacity_units,fuel_units,hull_hp,is_active,docked_station_id,pos_x,pos_z) VALUES (1,12,'Explorer','explorer',2000,1000,500,100,1,NULL,100,100),(2,12,'Stored Atlas','freighter',12000,1800,1600,170,0,1,0,0),(3,13,'Attack','attack',1500,1000,800,180,1,NULL,0,0)");
$pdo->exec('INSERT INTO users VALUES (12,500000),(13,500000)');
$pdo->exec("INSERT INTO equipment VALUES (5,'heavy_plasma_cannon',1)");
$pdo->exec("INSERT INTO station_trades VALUES ('open',12,13)");
$pdo->exec("INSERT INTO station_occupants VALUES (12,'station')");

$invalid = ShipyardService::fleet($pdo, 12, 'bad code');
if ($invalid['status'] !== 400) throw new RuntimeException('Reject malformed station codes.');
$listing = ShipyardService::fleet($pdo, 12, ' PORTO-AURORA ');
if ($listing['status'] !== 200 || $listing['body']['station'] !== 'Porto Aurora') throw new RuntimeException('Return the shipyard view for an active nearby station.');
if ($listing['body']['credits'] !== 500000 || count($listing['body']['fleet']) !== 2) throw new RuntimeException('Preserve wallet and fleet contents in the response.');
if ($listing['body']['fleet'][0]['active'] !== true || $listing['body']['fleet'][1]['availableHere'] !== true) throw new RuntimeException('Mark the active ship and ships stored at this station.');
$invalidPurchase = ShipyardService::purchase($pdo, 12, ['station' => 'porto-aurora', 'model' => 'unknown']);
if ($invalidPurchase['status'] !== 400) throw new RuntimeException('Reject unknown ship models.');
$unavailableStation = ShipyardService::purchase($pdo, 12, ['station' => 'missing-station', 'model' => 'attack']);
if ($unavailableStation['status'] !== 409) throw new RuntimeException('Reject purchases at unavailable stations.');
$invalidActivation = ShipyardService::activate($pdo, 12, ['station' => 'porto-aurora', 'ship_id' => 0]);
if ($invalidActivation['status'] !== 409) throw new RuntimeException('Reject invalid ship activation requests.');

$purchase = ShipyardService::purchase($pdo, 12, ['station' => 'porto-aurora', 'model' => 'freighter']);
if ($purchase['status'] !== 200 || $purchase['body']['price'] !== 220000 || $purchase['body']['credits'] !== 280000) throw new RuntimeException('Purchase a freighter and debit the wallet atomically.');
$poorPurchase = ShipyardService::purchase($pdo, 12, ['station' => 'porto-aurora', 'model' => 'attack']);
if ($poorPurchase['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=12')->fetchColumn() !== 280000 || (int)$pdo->query('SELECT COUNT(*) FROM ships WHERE user_id=12')->fetchColumn() !== 3) throw new RuntimeException('Reject purchases with insufficient credits without changing wallet or fleet.');
$storedActive = $pdo->query('SELECT is_active FROM ships WHERE id=1')->fetchColumn();
$storedDock = $pdo->query('SELECT docked_station_id FROM ships WHERE id=1')->fetchColumn();
$newShip = $pdo->query('SELECT ship_class,pos_y,is_active,docked_station_id FROM ships WHERE id=' . (int)$purchase['body']['shipId'])->fetch(PDO::FETCH_ASSOC);
if ((int)$storedActive !== 0 || (int)$storedDock !== 1 || $newShip['ship_class'] !== 'freighter' || (float)$newShip['pos_y'] !== 0.0 || (int)$newShip['is_active'] !== 1 || $newShip['docked_station_id'] !== null) throw new RuntimeException('Store the old ship and activate the purchased planar ship.');

$activation = ShipyardService::activate($pdo, 12, ['station' => 'porto-aurora', 'ship_id' => 2]);
if ($activation['status'] !== 200 || (int)$pdo->query('SELECT is_active FROM ships WHERE id=2')->fetchColumn() !== 1) throw new RuntimeException('Activate a ship stored at the current station.');
if ((int)$pdo->query('SELECT docked_station_id FROM ships WHERE id=' . (int)$purchase['body']['shipId'])->fetchColumn() !== 1) throw new RuntimeException('Store the outgoing ship at the station during activation.');
if ($pdo->query("SELECT COUNT(*) FROM station_trades WHERE status='open'")->fetchColumn() != 0 || $pdo->query("SELECT COUNT(*) FROM station_occupants WHERE user_id=12")->fetchColumn() != 0) throw new RuntimeException('Close user trade and station occupancy after changing ships.');

$pdo->exec("INSERT INTO ship_crew VALUES (3,13,14,'active')");
$crewBlocked = ShipyardService::purchase($pdo, 13, ['station' => 'porto-aurora', 'model' => 'attack']);
if ($crewBlocked['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=13')->fetchColumn() !== 500000) throw new RuntimeException('Block a ship purchase while the user has an active crew.');
$pdo->exec('DELETE FROM ship_crew');
$attack = ShipyardService::purchase($pdo, 13, ['station' => 'porto-aurora', 'model' => 'attack']);
if ($attack['status'] !== 200 || $attack['body']['credits'] !== 120000) throw new RuntimeException('Purchase an attack ship at its catalog price.');
$weapon = $pdo->query('SELECT quantity,ammo_current,is_equipped FROM ship_equipment WHERE ship_id=' . (int)$attack['body']['shipId'])->fetch(PDO::FETCH_ASSOC);
if (!$weapon || (int)$weapon['quantity'] !== 1 || (int)$weapon['ammo_current'] !== 90 || (int)$weapon['is_equipped'] !== 1) throw new RuntimeException('Equip the default cannon on a purchased attack ship.');

$pdo->exec('UPDATE ships SET pos_x=3000 WHERE user_id=13 AND is_active=1');
$distant = ShipyardService::fleet($pdo, 13, 'porto-aurora');
if ($distant['status'] !== 409) throw new RuntimeException('Require planar proximity to the station.');

echo "Shipyard service: fleet, purchase, activation, wallet and equipment passed.\n";
