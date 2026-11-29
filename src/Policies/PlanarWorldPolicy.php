<?php
declare(strict_types=1);

namespace NaveStar\Policies;

final class PlanarWorldPolicy
{
    public const LIMIT = 450000.0;

    public static function normalizeFlightState(array $state): array
    {
        foreach (['x', 'z', 'yaw'] as $field) {
            if (!isset($state[$field]) || !is_numeric($state[$field]) || !is_finite((float)$state[$field])) {
                throw new \InvalidArgumentException('Coordenada inválida.');
            }
        }
        foreach (['y', 'pitch', 'roll'] as $field) {
            if (array_key_exists($field, $state) && (!is_numeric($state[$field]) || !is_finite((float)$state[$field]))) {
                throw new \InvalidArgumentException('Coordenada inválida.');
            }
        }

        $position = self::normalizePosition((float)$state['x'], (float)$state['z']);
        $yaw = (float)$state['yaw'];
        return $position + ['yaw' => atan2(sin($yaw), cos($yaw)), 'pitch' => 0.0, 'roll' => 0.0];
    }

    public static function normalizePosition(float $x, float $z): array
    {
        if (!is_finite($x) || !is_finite($z) || abs($x) > self::LIMIT || abs($z) > self::LIMIT) {
            throw new \InvalidArgumentException('Posição fora dos limites do universo.');
        }
        return ['x' => $x, 'y' => 0.0, 'z' => $z];
    }

    public static function distance(array $a, array $b): float
    {
        return hypot((float)$b['x'] - (float)$a['x'], (float)$b['z'] - (float)$a['z']);
    }
}
