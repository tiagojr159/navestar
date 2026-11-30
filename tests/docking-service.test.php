<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/DockingService.php';

use NaveStar\Services\DockingService;

$pdo = new \PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$pdo->exec('CREATE TABLE ship_crew (captain_id INTEGER, copilot_id INTEGER, ship_id INTEGER, station_id INTEGER, status TEXT)');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY, user_id INTEGER, is_active INTEGER, hull_hp INTEGER, pos_x REAL, pos_z REAL, docked_station_id INTEGER, heading REAL, speed REAL)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER, station_id INTEGER, mode TEXT, ship_id INTEGER)');
$pdo->exec('CREATE TABLE station_trades (player_a_id INTEGER, player_b_id INTEGER, status TEXT)');
$pdo->exec("INSERT INTO space_stations VALUES (1,'porto-aurora','Porto Aurora',0,0,100,1)");

$missing = DockingService::dock($pdo, 12, 'missing-station');
if ($missing['status'] !== 404) throw new RuntimeException('Return not found for an unknown docking destination.');
$pdo->exec("INSERT INTO ship_crew VALUES (3,12,7,1,'active')");
$copilot = DockingService::dock($pdo, 12, 'porto-aurora');
if ($copilot['status'] !== 409) throw new RuntimeException('Do not allow an active copilot to dock a second ship.');
$pdo->exec('DELETE FROM ship_crew');

foreach ([
    static fn() => DockingService::dock($pdo, 12, 'porto-aurora'),
    static fn() => DockingService::undock($pdo, 12),
] as $operation) {
    try {
        $operation();
        throw new RuntimeException('SQLite should reject MySQL FOR UPDATE syntax.');
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) throw new RuntimeException('Failed docking transitions must roll back.');
    }
}

echo "Docking service: preconditions and rollback passed.\n";
