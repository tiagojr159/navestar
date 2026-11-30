<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/StationTradeService.php';

use NaveStar\Services\StationTradeService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, credits INTEGER, is_active INTEGER, last_seen_at TEXT)');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY, station_id INTEGER, mode TEXT)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, is_active INTEGER, docked_station_id INTEGER, hull_hp INTEGER, cargo_capacity_kg INTEGER, fuel_units REAL, iron_kg INTEGER, nickel_kg INTEGER, cobalt_kg INTEGER, ice_kg INTEGER)');
$pdo->exec('CREATE TABLE equipment (id INTEGER PRIMARY KEY, weight_kg INTEGER)');
$pdo->exec('CREATE TABLE ship_equipment (ship_id INTEGER, equipment_id INTEGER, is_equipped INTEGER, quantity INTEGER)');
$pdo->exec("CREATE TABLE station_trades (id INTEGER PRIMARY KEY AUTOINCREMENT, station_id INTEGER, player_a_id INTEGER, player_b_id INTEGER, offer_a TEXT, offer_b TEXT, locked_a INTEGER DEFAULT 0, locked_b INTEGER DEFAULT 0, status TEXT DEFAULT 'open', created_at TEXT DEFAULT (datetime('now')), updated_at TEXT DEFAULT (datetime('now')))");
$pdo->exec("INSERT INTO users VALUES (1,'Ari',1000,1,datetime('now')),(2,'Bela',500,1,datetime('now'))");
$pdo->exec('INSERT INTO space_stations VALUES (5)');
$pdo->exec("INSERT INTO station_occupants VALUES (1,5,'station'),(2,5,'station')");
$pdo->exec('INSERT INTO ships VALUES (11,1,1,5,100,1500,0,500,0,0,0),(22,2,1,5,100,1500,0,0,400,0,200)');

$started = StationTradeService::start($pdo, 1, 2);
if ($started['status'] !== 200 || ($started['body']['trade_id'] ?? 0) < 1 || $pdo->inTransaction()) {
    throw new RuntimeException('Start a trade when both players occupy the same station.');
}
$tradeId = (int) $started['body']['trade_id'];
$reverse = StationTradeService::start($pdo, 2, 1);
if (($reverse['body']['trade_id'] ?? 0) !== $tradeId || (int) $pdo->query('SELECT COUNT(*) FROM station_trades')->fetchColumn() !== 1) {
    throw new RuntimeException('Starting from the other side must reuse the same open trade.');
}
$listed = StationTradeService::list($pdo, 1);
if (count($listed['body']['trades'] ?? []) !== 1 || $listed['body']['trades'][0]['partnerId'] !== 2) {
    throw new RuntimeException('List active station trades with the partner and current offers.');
}
$badOffer = StationTradeService::handle($pdo, 1, 'station-trade-update', $tradeId, ['offer' => ['credits' => -1]]);
if ($badOffer['status'] !== 400 || $pdo->inTransaction()) throw new RuntimeException('Reject invalid offers and roll back.');
$read = StationTradeService::handle($pdo, 1, 'station-trade-get', $tradeId);
if ($read['status'] !== 200 || ($read['body']['myAvailable']['credits'] ?? 0) !== 1000) {
    throw new RuntimeException('Read the current balance and trade offer.');
}

$offerA = StationTradeService::handle($pdo, 1, 'station-trade-update', $tradeId, ['offer' => ['credits' => 100, 'iron' => 100]]);
$offerB = StationTradeService::handle($pdo, 2, 'station-trade-update', $tradeId, ['offer' => ['credits' => 50, 'nickel' => 200]]);
if ($offerA['status'] !== 200 || $offerB['status'] !== 200) throw new RuntimeException('Update both sides of a station trade.');
$lockA = StationTradeService::handle($pdo, 1, 'station-trade-lock', $tradeId, ['locked' => true]);
if (($lockA['body']['status'] ?? '') !== 'open') throw new RuntimeException('The first lock must leave the trade open.');
$complete = StationTradeService::handle($pdo, 2, 'station-trade-lock', $tradeId, ['locked' => true]);
if (($complete['body']['status'] ?? '') !== 'completed'
    || (int) $pdo->query('SELECT credits FROM users WHERE id=1')->fetchColumn() !== 950
    || (int) $pdo->query('SELECT credits FROM users WHERE id=2')->fetchColumn() !== 550
    || (int) $pdo->query('SELECT iron_kg FROM ships WHERE id=11')->fetchColumn() !== 400
    || (int) $pdo->query('SELECT nickel_kg FROM ships WHERE id=11')->fetchColumn() !== 200
    || (int) $pdo->query('SELECT iron_kg FROM ships WHERE id=22')->fetchColumn() !== 100
    || (int) $pdo->query('SELECT nickel_kg FROM ships WHERE id=22')->fetchColumn() !== 200) {
    throw new RuntimeException('Locking both offers must transfer credits and minerals atomically.');
}
$cancelCompleted = StationTradeService::handle($pdo, 1, 'station-trade-cancel', $tradeId);
if (($cancelCompleted['body']['status'] ?? '') !== 'completed') throw new RuntimeException('Do not report a completed trade as cancelled.');

$second = StationTradeService::start($pdo, 1, 2);
$secondId = (int) $second['body']['trade_id'];
$pdo->exec('UPDATE ships SET cargo_capacity_kg=550 WHERE id=22');
StationTradeService::handle($pdo, 1, 'station-trade-update', $secondId, ['offer' => ['iron' => 100]]);
StationTradeService::handle($pdo, 1, 'station-trade-lock', $secondId, ['locked' => true]);
$overCapacity = StationTradeService::handle($pdo, 2, 'station-trade-lock', $secondId, ['locked' => true]);
if ($overCapacity['status'] !== 409 || $pdo->inTransaction()
    || $pdo->query('SELECT status FROM station_trades WHERE id=' . $secondId)->fetchColumn() !== 'open'
    || (int) $pdo->query('SELECT iron_kg FROM ships WHERE id=22')->fetchColumn() !== 100) {
    throw new RuntimeException('Reject an offer that exceeds cargo space without transferring items or locking the second offer.');
}
$cancel = StationTradeService::handle($pdo, 1, 'station-trade-cancel', $secondId);
if (($cancel['body']['status'] ?? '') !== 'cancelled') throw new RuntimeException('Cancel an open trade.');

echo "Station trade service: start, list, validation, atomic settlement, capacity and cancellation passed.\n";
