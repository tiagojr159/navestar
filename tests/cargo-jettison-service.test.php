<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/CargoJettisonService.php';

use NaveStar\Services\CargoJettisonService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,docked_station_id INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_wrecks(id INTEGER PRIMARY KEY AUTOINCREMENT,destroyed_ship_id INTEGER,owner_user_id INTEGER,pos_x REAL,pos_z REAL,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,energy_units INTEGER,drop_type TEXT,expires_at TEXT)');
$pdo->exec('INSERT INTO ships VALUES(1,7,100,200,100,NULL,500,300,100,1)');

$empty = CargoJettisonService::jettison($pdo, 7, ['cargo' => []], 1000);
if ($empty['status'] !== 400) throw new RuntimeException('Reject empty jettison requests.');
$result = CargoJettisonService::jettison($pdo, 7, ['cargo' => ['Ferro' => 120, 'Niquel' => 30], 'position' => ['x' => 150, 'z' => 240]], 1000);
if ($result['status'] !== 200 || $result['body']['drop_id'] < 1 || $result['body']['expiresIn'] !== 86400) throw new RuntimeException('Create a cargo drop with the existing response contract.');
$ship = $pdo->query('SELECT iron_kg,nickel_kg,cobalt_kg FROM ships WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$drop = $pdo->query('SELECT * FROM ship_wrecks')->fetch(PDO::FETCH_ASSOC);
if ((int)$ship['iron_kg'] !== 380 || (int)$ship['nickel_kg'] !== 270 || (int)$drop['iron_kg'] !== 120 || (int)$drop['nickel_kg'] !== 30 || $drop['drop_type'] !== 'jettison') throw new RuntimeException('Transfer resources atomically from ship to drop.');
if ($drop['expires_at'] !== date('Y-m-d H:i:s', 87400)) throw new RuntimeException('Expire the drop after 24 hours.');

$far = CargoJettisonService::jettison($pdo, 7, ['cargo' => ['Ferro' => 20], 'position' => ['x' => 50000, 'z' => 200]], 1000);
if ($far['status'] !== 409 || (int)$pdo->query('SELECT iron_kg FROM ships WHERE id=1')->fetchColumn() !== 380 || (int)$pdo->query('SELECT COUNT(*) FROM ship_wrecks')->fetchColumn() !== 1) throw new RuntimeException('Roll back distant drop requests.');
$overdraw = CargoJettisonService::jettison($pdo, 7, ['cargo' => ['Cobalto' => 101]], 1000);
if ($overdraw['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject quantities above the stored cargo.');

echo "Cargo jettison service: validation, transfer, expiry and rollback passed.\n";
