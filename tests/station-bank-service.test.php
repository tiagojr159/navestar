<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationBankService.php';

use NaveStar\Services\StationBankService;

function stationBankCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$deposit = StationBankService::parseRequest(['operation' => 'deposit', 'resource' => 'iron', 'amount' => '25']);
stationBankCheck($deposit['fields']['iron'] === 'iron_kg' && $deposit['amount'] === 25 && !$deposit['bulk'], 'Normalize mineral deposit');

$equipment = StationBankService::parseRequest(['operation' => 'withdraw', 'resource' => 'equipment:tractor_array', 'amount' => 1]);
stationBankCheck($equipment['equipmentResource'] && $equipment['operation'] === 'withdraw', 'Allow equipment withdrawal');

$bulk = StationBankService::parseRequest(['operation' => 'deposit_all']);
stationBankCheck($bulk['bulk'] && $bulk['amount'] === null, 'Preserve bulk deposit without a quantity');

foreach ([
    ['operation' => 'erase', 'resource' => 'iron', 'amount' => 1],
    ['operation' => 'deposit', 'resource' => 'unknown', 'amount' => 1],
    ['operation' => 'deposit', 'resource' => 'iron', 'amount' => 0],
    ['operation' => 'withdraw', 'resource' => 'iron', 'amount' => '1.5'],
    ['operation' => 'deposit', 'resource' => 'equipment:tractor_array', 'amount' => 1],
    ['operation' => 'withdraw', 'resource' => 'fuel', 'amount' => 1000001],
] as $input) {
    $rejected = false;
    try { StationBankService::parseRequest($input); } catch (InvalidArgumentException $error) { $rejected = true; }
    stationBankCheck($rejected, 'Reject invalid station bank input');
}

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE station_bank_accounts (id INTEGER PRIMARY KEY, user_id INTEGER, station_id INTEGER, credits INTEGER DEFAULT 0)');
$pdo->exec('CREATE TABLE station_bank_items (bank_id INTEGER, item_code TEXT, quantity INTEGER)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, credits INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, is_active INTEGER, hull_hp INTEGER, pos_x REAL, pos_z REAL, iron_kg INTEGER, nickel_kg INTEGER, cobalt_kg INTEGER, ice_kg INTEGER, energy_units INTEGER, cargo_capacity_kg INTEGER, fuel_units REAL, fuel_capacity_units INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER, equipment_id INTEGER, is_equipped INTEGER, quantity INTEGER)');
$pdo->exec('CREATE TABLE equipment (id INTEGER, weight_kg INTEGER)');
$pdo->exec('CREATE TABLE mineral_catalog (code TEXT, unit_price_credits INTEGER, is_available INTEGER)');
$pdo->exec("INSERT INTO space_stations VALUES (1,'porto-aurora','Porto Aurora',0,0,100,1)");
$pdo->exec('INSERT INTO users VALUES (12,250)');
$pdo->exec("INSERT INTO ships VALUES (7,12,1,100,100,150,20,0,0,0,0,2000,50,1000)");
$pdo->exec("INSERT INTO mineral_catalog VALUES ('iron',10,1)");

$badStation = StationBankService::handle($pdo, 12, 'GET', ['station' => 'bad code']);
stationBankCheck($badStation['status'] === 400, 'Reject malformed station before querying data');
$missingStation = StationBankService::handle($pdo, 12, 'GET', ['station' => 'missing-station']);
stationBankCheck($missingStation['status'] === 404, 'Return not found for a missing station');
$queryOverride = StationBankService::handle($pdo, 12, 'GET', ['station' => 'porto-aurora'], 'bad code');
stationBankCheck($queryOverride['status'] === 400, 'Query parameter takes precedence over body station');
$invalidPost = StationBankService::handle($pdo, 12, 'POST', ['station' => 'porto-aurora', 'operation' => 'deposit', 'resource' => 'iron', 'amount' => 0]);
stationBankCheck($invalidPost['status'] === 400 && !$pdo->inTransaction(), 'Reject invalid POST without opening a transaction');
$wrongMethod = StationBankService::handle($pdo, 12, 'PUT', ['station' => 'porto-aurora']);
stationBankCheck($wrongMethod['status'] === 405, 'Reject unsupported HTTP methods');
$snapshot = StationBankService::handle($pdo, 12, 'GET', ['station' => 'porto-aurora']);
stationBankCheck($snapshot['status'] === 200 && $snapshot['body']['ship']['items']['iron'] === 20, 'Return current ship inventory');
stationBankCheck($snapshot['body']['bank']['credits'] === 0 && $snapshot['body']['prices']['iron'] === 10, 'Return bank balance and market prices');

echo "Station bank service: request validation passed.\n";
