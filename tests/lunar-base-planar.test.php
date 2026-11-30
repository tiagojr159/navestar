<?php
declare(strict_types=1);

require_once __DIR__ . '/../database/lunar-base.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE space_stations(id INTEGER PRIMARY KEY AUTOINCREMENT,code TEXT UNIQUE,name TEXT,pos_x REAL,pos_y REAL,pos_z REAL,radius REAL,color TEXT,design INTEGER,services TEXT,is_active INTEGER DEFAULT 1)');
$pdo->exec('CREATE TABLE ships(id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_y REAL,pos_z REAL,docked_station_id INTEGER)');
$pdo->exec("INSERT INTO space_stations(code,name,pos_x,pos_y,pos_z,radius,color,design,services,is_active) VALUES('luna-base','Base Lunar',76500,115,-67500,180,'#d8e3ef',23,'[]',1)");
$baseId = (int)$pdo->query("SELECT id FROM space_stations WHERE code='luna-base'")->fetchColumn();
$pdo->exec("INSERT INTO ships VALUES(1,7,76500,115,-67500,$baseId),(2,8,76500,80,-67500,$baseId),(3,9,50,99,60,NULL)");

$base = ensureLunarBase($pdo);
if ((float)$base['pos_y'] !== 0.0) throw new RuntimeException('Store the lunar base on the physical Y=0 plane.');
$docked = $pdo->query('SELECT pos_x,pos_y,pos_z FROM ships WHERE docked_station_id=' . $baseId)->fetchAll(PDO::FETCH_ASSOC);
foreach ($docked as $ship) {
    if ((float)$ship['pos_y'] !== 0.0 || (float)$ship['pos_x'] !== 76500.0 || (float)$ship['pos_z'] !== -67500.0) throw new RuntimeException('Synchronize docked ships to physical base XZ with Y=0.');
}
$freeY = (float)$pdo->query('SELECT pos_y FROM ships WHERE id=3')->fetchColumn();
if ($freeY !== 99.0) throw new RuntimeException('Do not move ships docked elsewhere.');

$pdo->exec("UPDATE ships SET pos_y=115 WHERE docked_station_id=$baseId");
ensureLunarBase($pdo);
if ((int)$pdo->query('SELECT COUNT(*) FROM ships WHERE docked_station_id=' . $baseId . ' AND pos_y<>0')->fetchColumn() !== 0) throw new RuntimeException('Repair legacy docked altitude each time the base is ensured.');

echo "Lunar base planar invariant: physical station and docked ships remain at Y=0.\n";
