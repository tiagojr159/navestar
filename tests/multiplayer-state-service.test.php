<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/MultiplayerStateService.php';

use NaveStar\Services\MultiplayerStateService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,username TEXT,credits INTEGER,last_seen_at TEXT)');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,ship_name TEXT,ship_class TEXT,cargo_capacity_kg INTEGER,fuel_capacity_units INTEGER,selected_weapon_code TEXT,docked_station_id INTEGER,pos_x REAL,pos_z REAL,heading REAL,energy_units INTEGER,fuel_units REAL,hull_hp INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew(ship_id INTEGER,copilot_id INTEGER,captain_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE equipment(id INTEGER PRIMARY KEY,code TEXT,equipment_type TEXT,ammo_capacity INTEGER,weight_kg INTEGER,damage INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,quantity INTEGER,is_equipped INTEGER,ammo_current INTEGER,acquired_at TEXT)');
$pdo->exec("INSERT INTO users VALUES(1,'Pilot',340,'old'),(2,'Copilot',0,'old')");
$pdo->exec("INSERT INTO ships VALUES(10,1,'Wayfarer','attack',2200,1200,'ion_cannon',NULL,25,-70,1.5,80,600,90,12,8,3,2,1)");
$pdo->exec("INSERT INTO ship_crew VALUES(10,2,1,'active')");
$pdo->exec("INSERT INTO equipment VALUES(1,'pulse_cannon','weapon',90,40,5),(2,'ion_cannon','weapon',60,80,25),(3,'tractor_array','utility',0,120,0),(4,'pulse_capacitor_mk2','upgrade',0,10,0)");
$pdo->exec('INSERT INTO ship_equipment VALUES(10,1,1,0,70,\'2025-01-01\'),(10,2,1,1,22,\'2025-01-02\'),(10,3,1,1,0,\'2025-01-03\'),(10,4,1,0,0,\'2025-01-04\')');

$pilot = MultiplayerStateService::state($pdo, 1);
if ($pilot['status'] !== 200 || $pilot['body']['role'] !== 'pilot' || $pilot['body']['id'] !== 10) throw new RuntimeException('Return the owner state with pilot role.');
$body = $pilot['body'];
if ($body['y'] !== 0.0 || $body['pitch'] !== 0.0 || $body['roll'] !== 0.0 || $body['cargo']['Ferro'] !== 12) throw new RuntimeException('Preserve planar transform and cargo snapshot.');
if ($body['weapon']['kind'] !== 'ion' || $body['weapon']['damage'] !== 34 || $body['weapon']['ammo'] !== 22 || count($body['weapon']['mounts']) !== 1) throw new RuntimeException('Reconcile equipped weapon, attack class damage and mounted ammunition.');
if (!$body['weapon']['upgraded'] || !$body['tow']['owned'] || !$body['tow']['installed'] || $body['tow']['weightKg'] !== 120) throw new RuntimeException('Return installed upgrades and tractor state.');
if ($pdo->query("SELECT last_seen_at FROM users WHERE id=1")->fetchColumn() === 'old') throw new RuntimeException('Refresh authenticated pilot activity.');

$copilot = MultiplayerStateService::state($pdo, 2);
if ($copilot['status'] !== 200 || $copilot['body']['role'] !== 'copilot') throw new RuntimeException('Return the shared ship state to its active copilot.');
$missing = MultiplayerStateService::state($pdo, 99);
if ($missing['status'] !== 404) throw new RuntimeException('Return not-found for a player without an active ship.');

echo "Multiplayer state service: pilot/copilot snapshot, equipment and planar state passed.\n";
