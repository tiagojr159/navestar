<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationFuelService.php';

use NaveStar\Services\StationFuelService;

$pdo = new \PDO('sqlite::memory:');
foreach ([
    ['station' => 'bad code', 'amount' => 10],
    ['station' => 'porto-aurora', 'amount' => 0],
    ['station' => 'porto-aurora', 'amount' => 1001],
    ['station' => 'porto-aurora', 'amount' => '1.5'],
] as $input) {
    $result = StationFuelService::refuel($pdo, 12, $input);
    if ($result['status'] !== 400 || !isset($result['body']['error'])) {
        throw new RuntimeException('Reject invalid refuel input before querying or mutating storage.');
    }
}
if ($pdo->inTransaction()) {
    throw new RuntimeException('Invalid refuel input must not leave a transaction open.');
}

echo "Station fuel service: input validation passed.\n";
