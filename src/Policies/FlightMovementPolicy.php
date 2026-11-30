<?php
declare(strict_types=1);

namespace NaveStar\Policies;

final class FlightMovementPolicy
{
    public const MAX_SPEED_UNITS_PER_SECOND = 3000.0;
    public const POSITION_TOLERANCE = 150.0;
    public const MAX_TRACKED_SECONDS = 120.0;
    public const MAX_TURN_RATE_RADIANS_PER_SECOND = 3.0;
    public const HEADING_TOLERANCE_RADIANS = 0.12;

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

    public static function maximumHeadingDelta(float $elapsedSeconds): float
    {
        if (!is_finite($elapsedSeconds)) $elapsedSeconds = 0.0;
        $elapsed = max(0.0, min(self::MAX_TRACKED_SECONDS, $elapsedSeconds));
        return min(M_PI, self::MAX_TURN_RATE_RADIANS_PER_SECOND * $elapsed + self::HEADING_TOLERANCE_RADIANS);
    }

    public static function allowsHeading(float $previousYaw, float $nextYaw, float $elapsedSeconds): bool
    {
        if (!is_finite($previousYaw) || !is_finite($nextYaw)) return false;
        $delta = atan2(sin($nextYaw - $previousYaw), cos($nextYaw - $previousYaw));
        return abs($delta) <= self::maximumHeadingDelta($elapsedSeconds);
    }
}
