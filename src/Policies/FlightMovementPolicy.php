<?php
declare(strict_types=1);

namespace NaveStar\Policies;

final class FlightMovementPolicy
{
    public const MAX_SPEED_UNITS_PER_SECOND = 3000.0;
    public const POSITION_TOLERANCE = 150.0;
    public const MAX_TRACKED_SECONDS = 120.0;

    public static function maximumDistance(float $elapsedSeconds): float
    {
        if (!is_finite($elapsedSeconds)) $elapsedSeconds = 0.0;
        $elapsed = max(0.0, min(self::MAX_TRACKED_SECONDS, $elapsedSeconds));
        return self::MAX_SPEED_UNITS_PER_SECOND * $elapsed + self::POSITION_TOLERANCE;
    }

    public static function allows(array $previous, array $next, float $elapsedSeconds): bool
    {
        return PlanarWorldPolicy::distance($previous, $next) <= self::maximumDistance($elapsedSeconds);
    }
}
