<?php
declare(strict_types=1);

namespace NaveStar\DTO;

use NaveStar\Policies\PlanarWorldPolicy;

/**
 * Normalizes the client supplied snapshot used by multiplayer flight sync.
 * Database authority checks remain in the endpoint and repository layer.
 */
final class FlightSyncInput
{
    private const WEAPON_KINDS = ['pulse', 'ion', 'heavy', 'singularity'];

    public float $x;
    public float $z;
    public float $yaw;
    public float $speed;
    public int $iron;
    public int $nickel;
    public int $cobalt;
    public int $ice;
    public float $fuel;
    public array $weapon;

    private function __construct(array $flight, array $cargo, array $weapon, float $speed, float $fuel)
    {
        $this->x = $flight['x'];
        $this->z = $flight['z'];
        $this->yaw = $flight['yaw'];
        $this->speed = $speed;
        $this->iron = self::boundedInt($cargo['Ferro'] ?? 0, 0, 1000000);
        $this->nickel = self::boundedInt($cargo['Niquel'] ?? 0, 0, 1000000);
        $this->cobalt = self::boundedInt($cargo['Cobalto'] ?? 0, 0, 1000000);
        $this->ice = self::boundedInt($cargo['Gelo'] ?? 0, 0, 1000000);
        $this->fuel = $fuel;
        $this->weapon = $weapon;
    }

    public static function fromArray(array $data): self
    {
        $flight = PlanarWorldPolicy::normalizeFlightState($data);
        $cargo = is_array($data['cargo'] ?? null) ? $data['cargo'] : [];
        $rawWeapon = is_array($data['weapon'] ?? null) ? $data['weapon'] : [];

        $kind = in_array($rawWeapon['kind'] ?? '', self::WEAPON_KINDS, true)
            ? $rawWeapon['kind']
            : 'pulse';
        $owned = is_array($rawWeapon['owned'] ?? null)
            ? array_values(array_unique(array_filter(
                $rawWeapon['owned'],
                static fn($item): bool => is_string($item) && in_array($item, self::WEAPON_KINDS, true)
            )))
            : [];
        $installed = !empty($rawWeapon['installed']);
        if ($installed && !$owned) $owned[] = $kind;

        $ammoMax = $kind === 'singularity' ? 30 : 90;
        $weapon = [
            'kind' => $kind,
            'owned' => $owned,
            'installed' => $installed,
            'ammo' => self::boundedInt($rawWeapon['ammo'] ?? 0, 0, $ammoMax),
            'mounts' => self::normalizeMounts($rawWeapon['mounts'] ?? []),
        ];

        return new self(
            $flight,
            $cargo,
            $weapon,
            self::boundedFloat($data['speed'] ?? 0, 0.0, 50.0),
            self::boundedFloat($data['fuel'] ?? 1000, 0.0, PHP_FLOAT_MAX)
        );
    }

    private static function boundedInt($value, int $minimum, int $maximum): int
    {
        if (!is_numeric($value)) return $minimum;
        $number = (float)$value;
        if (is_nan($number) || $number === -INF) return $minimum;
        if ($number === INF) return $maximum;
        return max($minimum, min($maximum, (int)$number));
    }

    private static function boundedFloat($value, float $minimum, float $maximum): float
    {
        if (!is_numeric($value)) return $minimum;
        $number = (float)$value;
        if (is_nan($number) || $number === -INF) return $minimum;
        if ($number === INF) return $maximum;
        return max($minimum, min($maximum, $number));
    }

    private static function normalizeMounts($mounts): array
    {
        if (!is_array($mounts)) return [];
        $normalized = [];
        foreach ($mounts as $mount) {
            if (!is_array($mount) || !in_array($mount['kind'] ?? '', self::WEAPON_KINDS, true)) continue;
            $kind = $mount['kind'];
            $normalized[] = [
                'kind' => $kind,
                'ammo' => self::boundedInt($mount['ammo'] ?? 0, 0, $kind === 'singularity' ? 30 : 90),
            ];
        }
        return $normalized;
    }
}
