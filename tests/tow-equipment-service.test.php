<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/TowEquipmentService.php';

use NaveStar\Services\TowEquipmentService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,credits INTEGER)');
$pdo->exec('CREATE TABLE space_stations(id INTEGER PRIMARY KEY,code TEXT,is_active INTEGER,hull_hp INTEGER,pos_x REAL,pos_z REAL)');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,is_active INTEGER,hull_hp INTEGER,docked_station_id INTEGER,pos_x REAL,pos_z REAL,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,cargo_capacity_kg INTEGER,fuel_units REAL)');
$pdo->exec('CREATE TABLE equipment(id INTEGER PRIMARY KEY,code TEXT,is_available INTEGER,weight_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment(ship_id INTEGER,equipment_id INTEGER,quantity INTEGER,ammo_current INTEGER,is_equipped INTEGER,UNIQUE(ship_id,equipment_id))');
$pdo->exec("INSERT INTO users VALUES(7,15000),(8,11000),(9,15000)");
$pdo->exec("INSERT INTO space_stations VALUES(1,'orbital',1,100,100,200)");
$pdo->exec("INSERT INTO ships VALUES(1,7,1,100,NULL,150,250,500,100,50,0,3000,0),(2,8,1,100,NULL,100,200,500,0,0,0,3000,0),(3,9,1,100,NULL,100,200,500,0,0,0,700,0)");
$pdo->exec("INSERT INTO equipment VALUES(1,'tractor_array',1,380)");

$purchase = TowEquipmentService::handle($pdo, 7, 'tow-purchase', ['station' => 'ORBITAL']);
if ($purchase['status'] !== 200 || !$purchase['body']['owned'] || !$purchase['body']['installed']) throw new RuntimeException('Purchase and install the tractor array.');
$account = $pdo->query('SELECT credits FROM users WHERE id=7')->fetchColumn();
$ship = $pdo->query('SELECT iron_kg FROM ships WHERE id=1')->fetchColumn();
$equipment = $pdo->query('SELECT quantity,is_equipped FROM ship_equipment WHERE ship_id=1')->fetch(PDO::FETCH_ASSOC);
if ((int)$account !== 3000 || (int)$ship !== 250 || (int)$equipment['quantity'] !== 1 || (int)$equipment['is_equipped'] !== 1) throw new RuntimeException('Charge credits/iron and install atomically.');

$toggleOff = TowEquipmentService::handle($pdo, 7, 'tow-toggle', ['station' => 'orbital', 'installed' => false]);
if ($toggleOff['status'] !== 200 || $toggleOff['body']['installed'] || (int)$pdo->query('SELECT is_equipped FROM ship_equipment WHERE ship_id=1')->fetchColumn() !== 0) throw new RuntimeException('Allow toggling owned tractor equipment off.');
$toggleOn = TowEquipmentService::handle($pdo, 7, 'tow-toggle', ['station' => 'orbital', 'installed' => true]);
if ($toggleOn['status'] !== 200 || !$toggleOn['body']['installed']) throw new RuntimeException('Allow toggling owned tractor equipment on.');

$poor = TowEquipmentService::handle($pdo, 8, 'tow-purchase', ['station' => 'orbital']);
if ($poor['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=8')->fetchColumn() !== 11000 || (int)$pdo->query('SELECT iron_kg FROM ships WHERE id=2')->fetchColumn() !== 500) throw new RuntimeException('Reject insufficient credits without partial charges.');
$overweight = TowEquipmentService::handle($pdo, 9, 'tow-purchase', ['station' => 'orbital']);
if ($overweight['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=9')->fetchColumn() !== 15000 || $pdo->query('SELECT 1 FROM ship_equipment WHERE ship_id=3')->fetchColumn() !== false) throw new RuntimeException('Reject insufficient cargo capacity without purchase.');

echo "Tow equipment service: purchase, installation, capacity and rollback passed.\n";
