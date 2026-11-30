<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/MissionContractService.php';

use NaveStar\Services\MissionContractService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,credits INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY,user_id INTEGER,pos_x REAL,pos_z REAL,hull_hp INTEGER,is_active INTEGER,iron_kg INTEGER,nickel_kg INTEGER,cobalt_kg INTEGER,ice_kg INTEGER,fuel_units REAL,cargo_capacity_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER,copilot_id INTEGER,status TEXT)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY,weight_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER,equipment_id INTEGER,is_equipped INTEGER,quantity INTEGER)');
$pdo->exec('CREATE TABLE mission_payouts (user_id INTEGER,mission_id TEXT,paid_credits INTEGER NOT NULL DEFAULT 0,delivered_count INTEGER NOT NULL DEFAULT 0,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(user_id,mission_id))');
$pdo->exec('CREATE TABLE mission_contract_state (user_id INTEGER,mission_id TEXT,ship_id INTEGER,mission_type TEXT,origin_id TEXT,destination_id TEXT,amount INTEGER,reward_credits INTEGER,paid_credits INTEGER NOT NULL DEFAULT 0,delivered_count INTEGER NOT NULL DEFAULT 0,onboard_count INTEGER NOT NULL DEFAULT 0,phase TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(user_id,mission_id))');
$pdo->exec('INSERT INTO users VALUES (7,100)');
$pdo->exec('INSERT INTO ships VALUES (1,7,-13500,40500,100,1,0,0,0,0,0,3000)');

$passenger = ['id' => 'aurora-passengers-orbitalis', 'type' => 'passengers', 'origin' => 'aurora', 'destination' => 'orbitalis', 'amount' => 50, 'reward' => 4200];
$invalid = MissionContractService::start($pdo, 7, array_merge($passenger, ['reward' => 999999]));
if ($invalid['status'] !== 400) throw new RuntimeException('Reject a client-modified offer.');
$started = MissionContractService::start($pdo, 7, $passenger);
if ($started['status'] !== 200 || $started['body']['mission']['onboard'] !== 12 || $started['body']['mission']['phase'] !== 'delivery') {
    throw new RuntimeException('Start a fixed passenger offer at its origin with one server-assigned group.');
}
$secondContract = MissionContractService::start($pdo, 7, ['id' => 'aurora-ore-fobos']);
if ($secondContract['status'] !== 409) throw new RuntimeException('Allow only one active mission per pilot.');
$pdo->exec('UPDATE ships SET is_active=0 WHERE id=2');
$pdo->exec("INSERT INTO ship_crew VALUES (1,8,'active')");
$sameShipContract = MissionContractService::start($pdo, 8, $passenger);
if ($sameShipContract['status'] !== 409) throw new RuntimeException('Prevent a copilot from opening a second contract on the same ship.');
$pdo->exec('DELETE FROM ship_crew WHERE copilot_id=8');
$current = MissionContractService::current($pdo, 7);
if ($current['body']['mission']['id'] !== $passenger['id']) throw new RuntimeException('Restore active mission state from the server.');
$premature = MissionContractService::payout($pdo, 7, $passenger['id']);
if ($premature['status'] !== 409 || (int) $pdo->query('SELECT credits FROM users WHERE id=7')->fetchColumn() !== 100) {
    throw new RuntimeException('Reject payout before the ship reaches the contract destination.');
}

$pdo->exec('UPDATE ships SET pos_x=414000,pos_z=333000 WHERE id=1');
$first = MissionContractService::payout($pdo, 7, $passenger['id']);
if ($first['status'] !== 200 || $first['body']['delivered'] !== 12 || $first['body']['earned'] !== 1008 || $first['body']['mission']['phase'] !== 'pickup') {
    throw new RuntimeException('Pay one server-tracked passenger group at the destination.');
}
$repeatAtDestination = MissionContractService::payout($pdo, 7, $passenger['id']);
if ($repeatAtDestination['status'] !== 409 || (int) $pdo->query('SELECT credits FROM users WHERE id=7')->fetchColumn() !== 1108) {
    throw new RuntimeException('Do not pay another passenger group before a return to origin.');
}
$wrongPickup = MissionContractService::pickup($pdo, 7, $passenger['id']);
if ($wrongPickup['status'] !== 409) throw new RuntimeException('Require a return to the origin before boarding more passengers.');
$pdo->exec('UPDATE ships SET pos_x=-13500,pos_z=40500 WHERE id=1');
$pickup = MissionContractService::pickup($pdo, 7, $passenger['id']);
if ($pickup['status'] !== 200 || $pickup['body']['mission']['onboard'] !== 12) throw new RuntimeException('Board the next passenger group only at the origin.');
$pdo->exec('UPDATE ships SET pos_x=414000,pos_z=333000 WHERE id=1');
for ($expected = 24; $expected <= 48; $expected += 12) {
    $settled = MissionContractService::payout($pdo, 7, $passenger['id']);
    if ($settled['status'] !== 200 || $settled['body']['delivered'] !== $expected || $settled['body']['mission']['phase'] !== 'pickup') {
        throw new RuntimeException('Require one origin-destination trip for each passenger group.');
    }
    $pdo->exec('UPDATE ships SET pos_x=-13500,pos_z=40500 WHERE id=1');
    $pickup = MissionContractService::pickup($pdo, 7, $passenger['id']);
    if ($pickup['status'] !== 200) throw new RuntimeException('Allow the next trip after returning to the origin.');
    $pdo->exec('UPDATE ships SET pos_x=414000,pos_z=333000 WHERE id=1');
}
$last = MissionContractService::payout($pdo, 7, $passenger['id']);
if ($last['status'] !== 200 || $last['body']['delivered'] !== 50 || $last['body']['mission']['phase'] !== 'completed' || (int) $pdo->query('SELECT credits FROM users WHERE id=7')->fetchColumn() !== 4300) {
    throw new RuntimeException('Complete the final short passenger group and settle the exact contract reward.');
}
$replay = MissionContractService::payout($pdo, 7, $passenger['id']);
if ($replay['status'] !== 409 || (int) $pdo->query('SELECT credits FROM users WHERE id=7')->fetchColumn() !== 4300) throw new RuntimeException('Reject a completed contract replay.');

$ore = ['id' => 'aurora-ore-fobos', 'type' => 'material', 'origin' => 'aurora', 'destination' => 'fobos', 'amount' => 1500, 'reward' => 2850];
$pdo->exec('INSERT INTO users VALUES (8,0)');
$pdo->exec('INSERT INTO ships VALUES (2,8,-13500,40500,100,1,1000,0,0,0,0,2000)');
$fullHold = MissionContractService::start($pdo, 8, $ore);
if ($fullHold['status'] !== 409) throw new RuntimeException('Reject mission cargo that exceeds the server cargo capacity.');
$pdo->exec('UPDATE ships SET pos_x=-13500,pos_z=40500 WHERE id=1');
$startedOre = MissionContractService::start($pdo, 7, $ore);
if ($startedOre['status'] !== 200) throw new RuntimeException('Start a material contract at its origin.');
$cancelled = MissionContractService::cancel($pdo, 7, $ore['id']);
if ($cancelled['status'] !== 200 || MissionContractService::current($pdo, 7)['body']['mission'] !== null) throw new RuntimeException('Cancel an active mission and clear its active state.');
$restarted = MissionContractService::start($pdo, 7, $ore);
if ($restarted['status'] !== 200) throw new RuntimeException('Allow a cancelled, unpaid contract to be accepted again.');
$pdo->exec('UPDATE ships SET pos_x=-66150,pos_z=-143100 WHERE id=1');
$materialPayout = MissionContractService::payout($pdo, 7, $ore['id']);
if ($materialPayout['status'] !== 200 || $materialPayout['body']['earned'] !== 2850 || $materialPayout['body']['mission']['phase'] !== 'completed') {
    throw new RuntimeException('Complete a material contract once at its catalog destination.');
}

echo "Mission contract service: authoritative start, pickup, delivery, cancellation and payout passed.\n";
