<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/StationRoomService.php';

use NaveStar\Services\StationRoomService;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY,station_id INTEGER,ship_id INTEGER,mode TEXT,room_pos_x REAL,room_pos_z REAL,room_yaw REAL)');
$pdo->exec('CREATE TABLE ship_passengers (passenger_id INTEGER,ship_id INTEGER,status TEXT)');
$pdo->exec("INSERT INTO station_occupants VALUES (1,5,NULL,'station',20,50,0),(2,5,NULL,'station',30,50,0),(10,NULL,42,'aboard',40,120,0),(11,NULL,42,'aboard',50,120,0),(12,NULL,42,'aboard',60,120,0)");
$pdo->exec("INSERT INTO ship_passengers VALUES (10,42,'active'),(11,42,'active'),(12,42,'declined')");

$clamped = StationRoomService::move($pdo, 1, 'station-walk', ['x' => 120, 'z' => 300, 'yaw' => 7]);
$position = $pdo->query('SELECT room_pos_x,room_pos_z,room_yaw FROM station_occupants WHERE user_id=1')->fetch(PDO::FETCH_ASSOC);
if ($clamped['status'] !== 200 || (float) $position['room_pos_x'] !== 92.0 || (float) $position['room_pos_z'] !== 220.0
    || (float) $position['room_yaw'] !== 7.0 || $pdo->inTransaction()) {
    throw new RuntimeException('Station room movement must clamp the room bounds and preserve yaw.');
}

$collision = StationRoomService::move($pdo, 1, 'station-walk', ['x' => 30, 'z' => 50, 'yaw' => 0]);
if ($collision['status'] !== 409 || $pdo->inTransaction()
    || (float) $pdo->query('SELECT room_pos_x FROM station_occupants WHERE user_id=1')->fetchColumn() !== 92.0) {
    throw new RuntimeException('Prevent a station avatar from entering another occupant collision radius.');
}

$wrongRoom = StationRoomService::move($pdo, 1, 'passenger-walk', ['x' => 30, 'z' => 50]);
$notPassenger = StationRoomService::move($pdo, 12, 'passenger-walk', ['x' => 30, 'z' => 50]);
if ($wrongRoom['status'] !== 409 || $notPassenger['status'] !== 403 || $pdo->inTransaction()) {
    throw new RuntimeException('Restrict passenger movement to active passengers aboard the requested ship.');
}

$passengerCollision = StationRoomService::move($pdo, 10, 'passenger-walk', ['x' => 50, 'z' => 120]);
if ($passengerCollision['status'] !== 409 || $pdo->inTransaction()) {
    throw new RuntimeException('Prevent passenger avatars from overlapping in the ship interior.');
}
$escapeCollision = StationRoomService::move($pdo, 10, 'passenger-walk', ['x' => 35, 'z' => 120]);
$passengerPosition = $pdo->query('SELECT room_pos_x,room_pos_z FROM station_occupants WHERE user_id=10')->fetch(PDO::FETCH_ASSOC);
if ($escapeCollision['status'] !== 200 || (float) $passengerPosition['room_pos_x'] !== 35.0 || $pdo->inTransaction()) {
    throw new RuntimeException('Allow an avatar already inside the collision radius to move away.');
}

$invalid = StationRoomService::move($pdo, 10, 'passenger-walk', ['x' => INF, 'z' => 120]);
if ($invalid['status'] !== 400 || $pdo->inTransaction()) throw new RuntimeException('Reject non-finite avatar positions before opening a transaction.');

echo "Station room movement: bounds, collision avoidance, passenger authorization and escape passed.\n";
