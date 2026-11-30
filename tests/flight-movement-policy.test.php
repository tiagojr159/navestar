<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/../src/Policies/FlightMovementPolicy.php';

use NaveStar\Policies\FlightMovementPolicy;
use NaveStar\Policies\PlanarWorldPolicy;

function expectFlightMovement(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$origin = ['x' => 0.0, 'z' => 0.0];
expectFlightMovement(FlightMovementPolicy::allows($origin, ['x' => 2800.0, 'z' => 0.0], 1.0), 'Allow motion within the maximum speed envelope.');
expectFlightMovement(!FlightMovementPolicy::allows($origin, ['x' => 4000.0, 'z' => 0.0], 1.0), 'Reject a teleport that exceeds elapsed-time travel.');
expectFlightMovement(FlightMovementPolicy::allows($origin, ['x' => 60000.0, 'z' => 0.0], 20.0), 'Allow ordinary movement after a delayed sync.');
expectFlightMovement(!FlightMovementPolicy::allows($origin, ['x' => 360151.0, 'z' => 0.0], 1000.0), 'Cap the movement allowance after very long delays.');
expectFlightMovement(FlightMovementPolicy::maximumDistance(-1.0) === FlightMovementPolicy::POSITION_TOLERANCE, 'Negative elapsed time is treated as zero.');
expectFlightMovement(FlightMovementPolicy::allowsHeading(0.0,0.7,0.2), 'Allow heading changes within the elapsed turn envelope.');
expectFlightMovement(!FlightMovementPolicy::allowsHeading(0.0,0.9,0.2), 'Reject heading changes beyond the server turn rate.');
expectFlightMovement(FlightMovementPolicy::allowsHeading(M_PI-0.05,-M_PI+0.05,0.1), 'Measure turn rate across the normalized angle boundary.');
expectFlightMovement(!FlightMovementPolicy::allowsHeading(0.0,NAN,1.0), 'Reject non-finite heading updates.');
expectFlightMovement(PlanarWorldPolicy::distance(
    ['x' => 0.0, 'y' => 0.0, 'z' => 0.0],
    ['x' => 1000.0, 'y' => 90000.0, 'z' => 0.0]
) === 1000.0, 'Visual altitude must not affect planar station proximity.');

echo "Flight movement policy: all checks passed.\n";
