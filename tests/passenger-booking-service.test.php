<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/PassengerService.php';

use NaveStar\Services\PassengerService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, credits INTEGER, last_seen_at TEXT)');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, ship_name TEXT, docked_station_id INTEGER, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY, station_id INTEGER, mode TEXT, ship_id INTEGER, room_pos_x REAL, room_pos_z REAL, room_yaw REAL)');
$pdo->exec('CREATE TABLE ship_crew (captain_id INTEGER, copilot_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE ship_passengers (ship_id INTEGER, passenger_id INTEGER, origin_station_id INTEGER, destination_station_id INTEGER, fare_credits INTEGER, status TEXT)');
$pdo->exec("INSERT INTO users VALUES (10,'Pilot',1000,datetime('now')),(20,'Passenger',1000,datetime('now')),(30,'Low funds',50,datetime('now')),(40,'Rollback',1000,datetime('now'))");
$pdo->exec("INSERT INTO space_stations VALUES (1,'Origin',0,0,100,1),(2,'Destination',20000,0,100,1)");
$pdo->exec("INSERT INTO ships VALUES (7,10,'Wayfarer',1,100,1)");
$pdo->exec("INSERT INTO station_occupants(user_id,station_id,mode) VALUES (10,1,'station'),(20,1,'station'),(30,1,'station'),(40,1,'station')");

$booked = PassengerService::book($pdo, 20, 7, 2);
if ($booked['status'] !== 200 || ($booked['body']['fare'] ?? null) !== 200 || ($booked['body']['credits'] ?? null) !== 800) {
    throw new RuntimeException('Ticket purchase must calculate its fare and preserve the response contract.');
}
if ((int) $pdo->query('SELECT credits FROM users WHERE id=20')->fetchColumn() !== 800
    || (int) $pdo->query('SELECT credits FROM users WHERE id=10')->fetchColumn() !== 1200
    || (int) $pdo->query('SELECT fare_credits FROM ship_passengers WHERE passenger_id=20')->fetchColumn() !== 200) {
    throw new RuntimeException('Ticket fare must transfer atomically from passenger to pilot.');
}
$occupant = $pdo->query('SELECT mode,ship_id FROM station_occupants WHERE user_id=20')->fetch(PDO::FETCH_ASSOC);
if ($occupant['mode'] !== 'aboard' || (int) $occupant['ship_id'] !== 7) {
    throw new RuntimeException('Passenger must be moved aboard after the purchase commits.');
}
$duplicate = PassengerService::book($pdo, 20, 7, 2);
if ($duplicate['status'] !== 409 || $pdo->inTransaction()) {
    throw new RuntimeException('A passenger must not purchase another active trip.');
}
$insufficient = PassengerService::book($pdo, 30, 7, 2);
if ($insufficient['status'] !== 409 || (int) $pdo->query('SELECT credits FROM users WHERE id=30')->fetchColumn() !== 50
    || (int) $pdo->query('SELECT COUNT(*) FROM ship_passengers WHERE passenger_id=30')->fetchColumn() !== 0
    || $pdo->inTransaction()) {
    throw new RuntimeException('Insufficient funds must leave credits, seating and transaction state unchanged.');
}
$pdo->exec("CREATE TRIGGER reject_pilot_credit_update BEFORE UPDATE OF credits ON users WHEN OLD.id=10 BEGIN SELECT RAISE(ABORT,'injected payout failure'); END");
try {
    PassengerService::book($pdo, 40, 7, 2);
    throw new RuntimeException('Injected pilot payout failure should abort ticket purchase.');
} catch (PDOException $error) {
    if ($pdo->inTransaction()) throw new RuntimeException('A failed fare transfer must roll back the transaction.');
}
if ((int) $pdo->query('SELECT credits FROM users WHERE id=40')->fetchColumn() !== 1000
    || (int) $pdo->query('SELECT COUNT(*) FROM ship_passengers WHERE passenger_id=40')->fetchColumn() !== 0
    || $pdo->query('SELECT mode FROM station_occupants WHERE user_id=40')->fetchColumn() !== 'station') {
    throw new RuntimeException('A failed payout must roll back the debit and passenger boarding.');
}
$invalid = PassengerService::book($pdo, 30, 7, 2);
if ($invalid['status'] !== 409 || $pdo->inTransaction()) {
    throw new RuntimeException('An unregistered passenger must fail cleanly and close the transaction.');
}

echo "Passenger booking service: fare transfer, boarding, duplicate, insufficient funds and rollback passed.\n";
