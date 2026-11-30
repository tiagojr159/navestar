<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/PassengerService.php';

use NaveStar\Services\PassengerService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, last_seen_at TEXT)');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, is_active INTEGER, hull_hp INTEGER)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, is_active INTEGER, docked_station_id INTEGER, hull_hp INTEGER)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY, station_id INTEGER, mode TEXT, ship_id INTEGER, room_pos_x REAL, room_pos_z REAL, room_yaw REAL)');
$pdo->exec('CREATE TABLE ship_crew (captain_id INTEGER, copilot_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE ship_passengers (ship_id INTEGER, passenger_id INTEGER, origin_station_id INTEGER, destination_station_id INTEGER, fare_credits INTEGER, status TEXT)');
$pdo->exec("CREATE TABLE ship_passenger_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, ship_id INTEGER, passenger_id INTEGER, origin_station_id INTEGER, destination_station_id INTEGER, status TEXT DEFAULT 'pending')");
$pdo->exec("INSERT INTO users VALUES (10,datetime('now')),(20,datetime('now')),(30,datetime('now'))");
$pdo->exec('INSERT INTO space_stations VALUES (1,1,100),(2,1,100)');
$pdo->exec('INSERT INTO ships VALUES (7,10,1,1,100)');
$pdo->exec("INSERT INTO station_occupants(user_id,station_id,mode) VALUES (10,1,'station'),(20,1,'station'),(30,1,'station')");

$request = PassengerService::requestRide($pdo, 20, 7, 2);
if ($request['status'] !== 200 || ($request['body']['request_id'] ?? 0) < 1 || $pdo->inTransaction()) {
    throw new RuntimeException('A valid passenger request must be persisted and committed.');
}
$duplicate = PassengerService::requestRide($pdo, 20, 7, 2);
if ($duplicate['status'] !== 200 || $duplicate['body']['request_id'] !== $request['body']['request_id']
    || (int) $pdo->query('SELECT COUNT(*) FROM ship_passenger_requests')->fetchColumn() !== 1) {
    throw new RuntimeException('Repeated requests must reuse the existing pending request.');
}
$unauthorized = PassengerService::respondToRide($pdo, 30, (int) $request['body']['request_id'], true);
if ($unauthorized['status'] !== 409 || $pdo->inTransaction()) {
    throw new RuntimeException('Only the ship pilot may accept a passenger request.');
}
$accepted = PassengerService::respondToRide($pdo, 10, (int) $request['body']['request_id'], true);
if ($accepted['status'] !== 200 || ($accepted['body']['accepted'] ?? false) !== true
    || (int) $pdo->query('SELECT COUNT(*) FROM ship_passengers WHERE passenger_id=20 AND status=\'active\'')->fetchColumn() !== 1) {
    throw new RuntimeException('Accepting a request must create an active passenger record.');
}
$aboard = $pdo->query('SELECT mode,ship_id FROM station_occupants WHERE user_id=20')->fetch(PDO::FETCH_ASSOC);
if ($aboard['mode'] !== 'aboard' || (int) $aboard['ship_id'] !== 7) {
    throw new RuntimeException('Accepting a request must move the passenger aboard atomically.');
}

$declinedRequest = PassengerService::requestRide($pdo, 30, 7, 2);
$declined = PassengerService::respondToRide($pdo, 10, (int) $declinedRequest['body']['request_id'], false);
if ($declined['status'] !== 200 || ($declined['body']['accepted'] ?? true) !== false
    || $pdo->query('SELECT status FROM ship_passenger_requests WHERE id=' . (int) $declinedRequest['body']['request_id'])->fetchColumn() !== 'declined') {
    throw new RuntimeException('Declining a request must update its status without boarding the requester.');
}

$lastSeatRequest = PassengerService::requestRide($pdo, 30, 7, 2);
if ($lastSeatRequest['status'] !== 200) throw new RuntimeException('A request may be opened while the ship still has a seat.');
$fillSeats = $pdo->prepare("INSERT INTO ship_passengers(ship_id,passenger_id,origin_station_id,destination_station_id,fare_credits,status) VALUES(7,?,1,2,0,'active')");
for ($passengerId = 100; $passengerId < 109; $passengerId++) $fillSeats->execute([$passengerId]);
$full = PassengerService::respondToRide($pdo, 10, (int) $lastSeatRequest['body']['request_id'], true);
if ($full['status'] !== 409 || $pdo->query('SELECT status FROM ship_passenger_requests WHERE id=' . (int) $lastSeatRequest['body']['request_id'])->fetchColumn() !== 'pending'
    || $pdo->inTransaction()) {
    throw new RuntimeException('An acceptance after the last seat is taken must fail and leave the request pending.');
}
$noSeat = PassengerService::requestRide($pdo, 30, 7, 2);
if ($noSeat['status'] !== 409 || $pdo->inTransaction()) {
    throw new RuntimeException('A full ship must not accept new passenger requests.');
}

echo "Passenger requests: duplicate, authorization, acceptance, boarding, decline and capacity passed.\n";
