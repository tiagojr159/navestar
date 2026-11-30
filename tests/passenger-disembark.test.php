<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/PassengerService.php';

use NaveStar\Services\PassengerService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY,user_id INTEGER,docked_station_id INTEGER)');
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,hull_hp INTEGER)');
$pdo->exec('CREATE TABLE ship_passengers (id INTEGER PRIMARY KEY AUTOINCREMENT,ship_id INTEGER,passenger_id INTEGER,destination_station_id INTEGER,status TEXT,arrived_at TEXT)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY,station_id INTEGER,mode TEXT,ship_id INTEGER,room_pos_x REAL,room_pos_z REAL)');
$pdo->exec("INSERT INTO ships VALUES(7,10,1),(8,11,NULL)");
$pdo->exec("INSERT INTO space_stations VALUES(1,'Origem',1,100),(2,'Destino',1,100),(3,'Inativa',0,100)");
$pdo->exec("INSERT INTO ship_passengers(ship_id,passenger_id,destination_station_id,status) VALUES(7,20,2,'active'),(7,21,2,'active'),(8,22,2,'active'),(7,23,3,'active')");
$pdo->exec("INSERT INTO station_occupants VALUES(20,1,'aboard',7,42,120),(21,1,'aboard',7,58,120),(22,1,'aboard',8,50,120),(23,1,'aboard',7,50,120)");

$earlyExit = PassengerService::disembark($pdo, 20);
$occupant = $pdo->query('SELECT station_id,mode,ship_id,room_pos_x,room_pos_z FROM station_occupants WHERE user_id=20')->fetch(PDO::FETCH_ASSOC);
if ($earlyExit['status'] !== 200 || ($earlyExit['body']['destination'] ?? true) !== false
    || $pdo->query("SELECT status FROM ship_passengers WHERE passenger_id=20")->fetchColumn() !== 'cancelled'
    || (int) $occupant['station_id'] !== 1 || $occupant['mode'] !== 'station' || $occupant['ship_id'] !== null
    || (float) $occupant['room_pos_x'] !== 50.0 || (float) $occupant['room_pos_z'] !== 75.0) {
    throw new RuntimeException('Early disembark must cancel the trip and move the passenger into the current station.');
}

$pdo->exec('UPDATE ships SET docked_station_id=2 WHERE id=7');
$arrived = PassengerService::disembark($pdo, 21);
if ($arrived['status'] !== 200 || ($arrived['body']['destination'] ?? false) !== true
    || $pdo->query("SELECT status FROM ship_passengers WHERE passenger_id=21")->fetchColumn() !== 'completed'
    || !$pdo->query('SELECT arrived_at FROM ship_passengers WHERE passenger_id=21')->fetchColumn()) {
    throw new RuntimeException('Disembark at the booked destination must complete the ride and record arrival.');
}

$pdo->exec('UPDATE ships SET docked_station_id=3 WHERE id=7');
$notDocked = PassengerService::disembark($pdo, 22);
$inactiveStation = PassengerService::disembark($pdo, 23);
$notPassenger = PassengerService::disembark($pdo, 99);
if ($notDocked['status'] !== 409 || $inactiveStation['status'] !== 409 || $notPassenger['status'] !== 409
    || $pdo->inTransaction()
    || $pdo->query("SELECT status FROM ship_passengers WHERE passenger_id=22")->fetchColumn() !== 'active'
    || $pdo->query("SELECT mode FROM station_occupants WHERE user_id=23")->fetchColumn() !== 'aboard') {
    throw new RuntimeException('Reject invalid disembark requests without changing trip or occupant state.');
}

echo "Passenger disembark: destination arrival, early exit and rejection rollback passed.\n";
