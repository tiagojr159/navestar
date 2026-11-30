<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationRepairService.php';

use NaveStar\Services\StationRepairService;

$pdo = new \PDO('sqlite::memory:');
$invalid = StationRepairService::repair($pdo, 12, ['station' => 'bad code']);
if ($invalid['status'] !== 400 || !isset($invalid['body']['error'])) {
    throw new RuntimeException('Reject malformed station codes before querying storage.');
}

$pdo->exec('CREATE TABLE space_stations (id INTEGER PRIMARY KEY, code TEXT, name TEXT, pos_x REAL, pos_z REAL, hull_hp INTEGER, is_active INTEGER)');
$unavailable = StationRepairService::repair($pdo, 12, ['station' => 'porto-aurora']);
if ($unavailable['status'] !== 409 || !isset($unavailable['body']['error'])) {
    throw new RuntimeException('Reject unknown stations before opening a transaction.');
}
if ($pdo->inTransaction()) {
    throw new RuntimeException('Precondition failures must not leave a transaction open.');
}

echo "Station repair service: input and station validation passed.\n";
