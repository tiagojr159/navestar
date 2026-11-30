<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Services/StationSaleService.php';

use NaveStar\Services\StationSaleService;

$pdo = new \PDO('sqlite::memory:');
$cases = [
    [['station' => 'bad code', 'resource' => 'iron', 'amount' => 1], null],
    [['station' => 'porto-aurora', 'resource' => 'credits', 'amount' => 1], null],
    [['station' => 'porto-aurora', 'resource' => 'iron', 'source' => 'invalid', 'amount' => 1], null],
    [['station' => 'porto-aurora', 'resource' => 'ice', 'amount' => 1000001], null],
    [['station' => 'porto-aurora', 'resource' => 'iron', 'amount' => 1], 'bad code'],
];
foreach ($cases as [$input, $stationOverride]) {
    $result = StationSaleService::sell($pdo, 12, $input, $stationOverride);
    if ($result['status'] !== 400 || !isset($result['body']['error'])) {
        throw new RuntimeException('Reject invalid resource sale input before querying or mutating storage.');
    }
}
if ($pdo->inTransaction()) {
    throw new RuntimeException('Invalid sale input must not leave a transaction open.');
}

echo "Station sale service: input validation passed.\n";
