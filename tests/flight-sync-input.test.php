<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/DTO/FlightSyncInput.php';

use NaveStar\DTO\FlightSyncInput;
use NaveStar\Policies\PlanarWorldPolicy;

function expectFlightSync(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$input = FlightSyncInput::fromArray([
    'x' => 12,
    'y' => 200,
    'z' => -18,
    'yaw' => 7,
    'pitch' => 0.7,
    'roll' => -1.2,
    'speed' => 80,
    'cargo' => ['Ferro' => 1000001, 'Niquel' => -4, 'Cobalto' => 'invalid', 'Gelo' => 13.8],
    'fuel' => 4000,
    'weapon' => [
        'kind' => 'singularity',
        'owned' => ['singularity', 'invalid', 'singularity'],
        'installed' => true,
        'ammo' => 80,
        'mounts' => [
            ['kind' => 'singularity', 'ammo' => 70],
            ['kind' => 'invalid', 'ammo' => 12],
            'malformed',
        ],
    ],
]);

expectFlightSync($input->x === 12.0 && $input->z === -18.0, 'Preserve planar coordinates.');
expectFlightSync($input->yaw >= -M_PI && $input->yaw <= M_PI, 'Normalize heading.');
$pose = PlanarWorldPolicy::normalizeFlightState(['x' => 1, 'y' => 9999, 'z' => 2, 'yaw' => 0, 'pitch' => 1, 'roll' => 1]);
expectFlightSync($pose['y'] === 0.0 && $pose['pitch'] === 0.0 && $pose['roll'] === 0.0, 'Normalize altitude and vertical attitude to the planar world.');
$service = file_get_contents(__DIR__ . '/../src/Services/FlightSyncService.php');
expectFlightSync(is_string($service) && strpos($service, 'pos_y=0,pos_z=IF(docked_station_id IS NULL,?,pos_z)') !== false && strpos($service, 'pos_y=0,pos_z=CASE WHEN docked_station_id IS NULL') !== false, 'Flight sync persists altitude zero even for ships stored at a station on both database drivers.');
expectFlightSync($input->speed === 50.0, 'Clamp speed to sync limit.');
expectFlightSync($input->iron === 1000000 && $input->nickel === 0 && $input->cobalt === 0 && $input->ice === 13, 'Clamp cargo quantities.');
expectFlightSync($input->fuel === 4000.0, 'Preserve fuel input for server capacity check.');
expectFlightSync($input->weapon['owned'] === ['singularity'], 'Filter and deduplicate owned weapons.');
expectFlightSync($input->weapon['ammo'] === 30, 'Clamp singularity ammunition.');
expectFlightSync($input->weapon['mounts'] === [['kind' => 'singularity', 'ammo' => 30]], 'Filter invalid mounts and clamp mount ammunition.');

$defaults = FlightSyncInput::fromArray(['x' => 0, 'z' => 0, 'yaw' => 0, 'speed' => INF, 'fuel' => INF]);
expectFlightSync($defaults->speed === 50.0 && $defaults->fuel === PHP_FLOAT_MAX, 'Clamp positive infinity to safe upper bounds.');
$malformed = FlightSyncInput::fromArray(['x' => 0, 'z' => 0, 'yaw' => 0, 'speed' => 'bad', 'fuel' => 'bad']);
expectFlightSync($malformed->speed === 0.0 && $malformed->fuel === 0.0, 'Replace malformed numeric fields safely.');

$rejected = false;
try {
    FlightSyncInput::fromArray(['x' => 450001, 'z' => 0, 'yaw' => 0]);
} catch (InvalidArgumentException $error) {
    $rejected = true;
}
expectFlightSync($rejected, 'Reject positions outside the world bounds.');

echo "Flight sync input: all checks passed.\n";
