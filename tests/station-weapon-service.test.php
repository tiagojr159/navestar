<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationWeaponService.php';

use NaveStar\Services\StationWeaponService;

$pdo = new \PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$invalidKind = StationWeaponService::reload($pdo, 12, ['kind' => 'unknown']);
if ($invalidKind['status'] !== 400 || !isset($invalidKind['body']['error']) || $pdo->inTransaction()) {
    throw new RuntimeException('Reject unsupported weapon kinds before opening a transaction.');
}

$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER, docked_station_id INTEGER, selected_weapon_code TEXT, ship_class TEXT, iron_kg INTEGER DEFAULT 0, nickel_kg INTEGER DEFAULT 0, cobalt_kg INTEGER DEFAULT 0, ice_kg INTEGER DEFAULT 0, cargo_capacity_kg INTEGER DEFAULT 2000, fuel_units REAL DEFAULT 0)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER, copilot_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY, code TEXT, ammo_capacity INTEGER, equipment_type TEXT, weight_kg INTEGER, damage INTEGER, is_available INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (id INTEGER PRIMARY KEY, ship_id INTEGER, equipment_id INTEGER, ammo_current INTEGER, is_equipped INTEGER, quantity INTEGER, acquired_at TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, credits INTEGER)');
$pdo->exec("INSERT INTO space_stations VALUES (1,'porto-aurora',0,0,100,1)");
$pdo->exec("INSERT INTO space_stations VALUES (2,'far-outpost',50000,0,100,1)");
$pdo->exec("INSERT INTO ships (id,user_id,pos_x,pos_z,hull_hp,is_active,docked_station_id,selected_weapon_code,ship_class) VALUES (7,12,100,100,100,1,NULL,'pulse_cannon','explorer')");
$pdo->exec("INSERT INTO ships (id,user_id,pos_x,pos_z,hull_hp,is_active,docked_station_id,selected_weapon_code,ship_class) VALUES (8,13,100,100,100,1,NULL,'pulse_cannon','explorer')");
$pdo->exec("INSERT INTO ships (id,user_id,pos_x,pos_z,hull_hp,is_active,docked_station_id,selected_weapon_code,ship_class,iron_kg,nickel_kg,cobalt_kg,ice_kg,cargo_capacity_kg) VALUES (9,14,0,0,100,1,NULL,'pulse_cannon','explorer',1000,700,300,100,1049),(10,15,0,0,100,1,NULL,'pulse_cannon','explorer',999,700,300,0,5000),(11,16,0,0,100,1,NULL,'pulse_cannon','freighter',1000,700,300,0,5000)");
$pdo->exec("INSERT INTO ship_crew VALUES (7,99,'active')");
$pdo->exec("INSERT INTO equipment VALUES (1,'pulse_cannon',80,'weapon',400,8,1)");
$pdo->exec("INSERT INTO equipment VALUES (2,'ion_cannon',60,'weapon',500,15,1)");
$pdo->exec("INSERT INTO equipment VALUES (3,'pulse_capacitor_mk2',0,'upgrade',80,0,1)");
$pdo->exec("INSERT INTO equipment VALUES (4,'singularity_cannon',30,'weapon',700,150,1)");
$pdo->exec("INSERT INTO equipment VALUES (5,'utility_probe',0,'utility',250,0,1)");
$pdo->exec('INSERT INTO ship_equipment VALUES (1,7,1,60,1,1,\'2026-01-01\')');
$pdo->exec('INSERT INTO ship_equipment VALUES (2,7,2,20,0,1,\'2026-02-01\')');
$pdo->exec("INSERT INTO ship_equipment VALUES (3,8,1,60,1,1,'2026-03-01')");
$pdo->exec("INSERT INTO ship_equipment VALUES (4,9,1,60,1,1,'2026-03-01')");
$pdo->exec("INSERT INTO ship_equipment VALUES (5,9,5,0,1,1,'2026-03-01')");
$pdo->exec("INSERT INTO ship_equipment VALUES (6,8,2,20,0,1,'2026-03-02')");
$pdo->exec("INSERT INTO ship_equipment VALUES (7,8,5,0,1,1,'2026-03-03')");
$pdo->exec("INSERT INTO ship_equipment VALUES (8,11,1,60,0,1,'2026-03-04')");
$pdo->exec('INSERT INTO users VALUES (12,100),(13,200),(14,60000),(15,60000),(16,60000)');

$badPurchaseStation = StationWeaponService::purchaseSingularity($pdo, 14, ['station' => 'invalid station']);
if ($badPurchaseStation['status'] !== 400) throw new RuntimeException('Reject malformed singularity purchases.');
$overweightPurchase = StationWeaponService::purchaseSingularity($pdo, 14, ['station' => 'porto-aurora']);
if ($overweightPurchase['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=14')->fetchColumn() !== 60000) throw new RuntimeException('Account for ice, nonweapon equipment and new weapon mass before committing a purchase.');
$pdo->exec('UPDATE ships SET cargo_capacity_kg=1050 WHERE id=9');
$singularity = StationWeaponService::purchaseSingularity($pdo, 14, ['station' => 'porto-aurora']);
if ($singularity['status'] !== 200 || $singularity['body']['credits'] !== 10000 || $singularity['body']['cargo']['Ferro'] !== 0) throw new RuntimeException('Purchase the singularity cannon and debit materials and credits.');
if ($pdo->query('SELECT selected_weapon_code FROM ships WHERE id=9')->fetchColumn() !== 'singularity_cannon') throw new RuntimeException('Select the purchased singularity cannon.');
if ((int)$pdo->query('SELECT COUNT(*) FROM ship_equipment WHERE ship_id=9 AND equipment_id=4 AND ammo_current=30 AND is_equipped=1')->fetchColumn() !== 1) throw new RuntimeException('Install and equip the cannon with its initial ammunition.');
$duplicateSingularity = StationWeaponService::purchaseSingularity($pdo, 14, ['station' => 'porto-aurora']);
if ($duplicateSingularity['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=14')->fetchColumn() !== 10000) throw new RuntimeException('Reject duplicate cannon purchases without charging again.');
$missingOre = StationWeaponService::purchaseSingularity($pdo, 15, ['station' => 'porto-aurora']);
if ($missingOre['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=15')->fetchColumn() !== 60000) throw new RuntimeException('Reject purchases without all required ore.');
$freighterPurchase = StationWeaponService::purchaseSingularity($pdo, 16, ['station' => 'porto-aurora']);
if ($freighterPurchase['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=16')->fetchColumn() !== 60000) throw new RuntimeException('Block singularity cannon purchase on the freighter class.');

$badUpgradeStation = StationWeaponService::upgradeCapacitor($pdo, 13, ['station' => 'bad station']);
if ($badUpgradeStation['status'] !== 400) throw new RuntimeException('Reject malformed capacitor-upgrade stations.');
$pdo->exec('UPDATE users SET credits=40 WHERE id=13');
$poorUpgrade = StationWeaponService::upgradeCapacitor($pdo, 13, ['station' => 'porto-aurora']);
if ($poorUpgrade['status'] !== 409 || (int)$pdo->query('SELECT credits FROM users WHERE id=13')->fetchColumn() !== 40) throw new RuntimeException('Reject capacitor upgrades with insufficient credits.');
$pdo->exec("UPDATE ships SET ship_class='freighter' WHERE id=8");
$freighterUpgrade = StationWeaponService::upgradeCapacitor($pdo, 13, ['station' => 'porto-aurora']);
if ($freighterUpgrade['status'] !== 409) throw new RuntimeException('Reject weapon upgrades on the freighter class.');
$pdo->exec("UPDATE ships SET ship_class='explorer' WHERE id=8");
$pdo->exec('UPDATE users SET credits=200 WHERE id=13');
$capacitor = StationWeaponService::upgradeCapacitor($pdo, 13, ['station' => 'porto-aurora']);
if ($capacitor['status'] !== 200 || $capacitor['body']['credits'] !== 120 || (int)$pdo->query('SELECT credits FROM users WHERE id=13')->fetchColumn() !== 120) throw new RuntimeException('Install the capacitor and debit its price atomically.');
$installed = (int)$pdo->query('SELECT COUNT(*) FROM ship_equipment WHERE ship_id=8 AND equipment_id=3 AND quantity=1 AND is_equipped=0')->fetchColumn();
$duplicateUpgrade = StationWeaponService::upgradeCapacitor($pdo, 13, ['station' => 'porto-aurora']);
if ($installed !== 1 || $duplicateUpgrade['status'] !== 409 || (int)$pdo->query('SELECT COUNT(*) FROM ship_equipment WHERE ship_id=8 AND equipment_id=3')->fetchColumn() !== 1) throw new RuntimeException('Reject duplicate capacitor installations.');
$invalidToggle = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'unknown', 'mounted' => true]);
if ($invalidToggle['status'] !== 400) throw new RuntimeException('Reject unknown weapon kinds before opening a transaction.');
$missingToggle = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'heavy', 'mounted' => true]);
if ($missingToggle['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject weapons absent from the active ship inventory.');
$pdo->exec('UPDATE ships SET cargo_capacity_kg=1149 WHERE id=8');
$overweightMount = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'ion', 'mounted' => true]);
if ($overweightMount['status'] !== 409 || (int)$pdo->query('SELECT is_equipped FROM ship_equipment WHERE id=6')->fetchColumn() !== 0) throw new RuntimeException('Reject a mount that exceeds capacity including existing utility gear.');
$pdo->exec('UPDATE ships SET cargo_capacity_kg=1150 WHERE id=8');
$mountIon = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'ion', 'mounted' => true]);
if ($mountIon['status'] !== 200 || count($mountIon['body']['weapon']['mounts']) !== 2 || $mountIon['body']['weapon']['damage'] !== 10 || $mountIon['body']['weapon']['weightKg'] !== 500) throw new RuntimeException('Mount an owned weapon and return the upgraded primary mount contract.');
$unmountPulse = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'pulse', 'mounted' => false]);
if ($unmountPulse['status'] !== 200 || count($unmountPulse['body']['weapon']['mounts']) !== 1 || $unmountPulse['body']['weapon']['kind'] !== 'ion') throw new RuntimeException('Unmount one weapon while preserving other mounted weapons.');
$unmountIon = StationWeaponService::toggleMount($pdo, 13, ['kind' => 'ion', 'mounted' => false]);
if ($unmountIon['status'] !== 200 || $unmountIon['body']['weapon']['installed'] !== false) throw new RuntimeException('Allow removing the last mounted weapon without deleting owned ammunition.');
$freighterToggle = StationWeaponService::toggleMount($pdo, 16, ['kind' => 'pulse', 'mounted' => true]);
if ($freighterToggle['status'] !== 409 || (int)$pdo->query('SELECT is_equipped FROM ship_equipment WHERE id=8')->fetchColumn() !== 0) throw new RuntimeException('Prevent mounting a cannon on the freighter.');

$reload = StationWeaponService::reload($pdo, 12, ['station' => 'porto-aurora', 'kind' => 'pulse']);
if ($reload['status'] !== 200 || $reload['body']['loaded'] !== 20 || $reload['body']['ammo'] !== 80 || $reload['body']['credits'] !== 70) {
    throw new RuntimeException('Reload only the remaining capacity and charge the fixed fee.');
}
$ammo = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'ammo']);
if ($ammo['status'] !== 200 || $ammo['body']['quantity'] !== 80 || $ammo['body']['payout'] !== 40 || $ammo['body']['credits'] !== 110) {
    throw new RuntimeException('Sell the selected weapon ammunition at half payout.');
}
$pulse = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'pulse']);
if ($pulse['status'] !== 200 || $pulse['body']['payout'] !== 60) throw new RuntimeException('Sell owned equipment at its catalog payout.');
if ($pdo->query('SELECT selected_weapon_code FROM ships WHERE id=7')->fetchColumn() !== 'ion_cannon') {
    throw new RuntimeException('Select and equip the fallback weapon after selling the active weapon.');
}
$pdo->exec("INSERT INTO ship_equipment VALUES (0,7,1,60,1,1,'2026-04-01')");
$remainingAmmo = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'ammo']);
if ($remainingAmmo['status'] !== 200 || $remainingAmmo['body']['quantity'] !== 20) {
    throw new RuntimeException('Sell ammunition from the selected weapon when other mounted weapons also have ammunition.');
}
$pdo->exec("UPDATE ships SET selected_weapon_code='pulse_cannon' WHERE id=7");
$pulseAmmo = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'ammo']);
if ($pulseAmmo['status'] !== 200 || $pulseAmmo['body']['quantity'] !== 60) {
    throw new RuntimeException('Changing the active weapon must change which ammunition is sold.');
}
$noAmmo = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'ammo']);
if ($noAmmo['status'] !== 409 || $pdo->inTransaction()) throw new RuntimeException('Reject ammunition sales when the ship has none.');
$invalidSale = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'unknown']);
if ($invalidSale['status'] !== 400) throw new RuntimeException('Reject unknown sale items.');
$pdo->exec('UPDATE ships SET pos_x=3000 WHERE id=7');
$outOfRange = StationWeaponService::sell($pdo, 12, ['station' => 'porto-aurora', 'item' => 'ion']);
if ($outOfRange['status'] !== 409) throw new RuntimeException('Require planar station proximity for equipment sales.');

echo "Station weapon service: reload, mount, sale, upgrade, purchase and range passed.\n";
