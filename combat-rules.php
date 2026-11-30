<?php
declare(strict_types=1);

/** Combat rules are shared by every fire entry point, including misses. */
function combatWeaponInterval(string $kind): int
{
    return ['pulse'=>180, 'ion'=>320, 'heavy'=>650, 'singularity'=>1100][$kind] ?? 1100;
}

function combatAlignedHit(array $origin, array $target, float $yaw, float $pitch): bool
{
    if (!is_finite($yaw) || !is_finite($pitch) || abs($pitch) > 1.35) return false;
    $dx = (float)$target['pos_x'] - (float)$origin['pos_x'];
    $dz = (float)$target['pos_z'] - (float)$origin['pos_z'];
    $distance = hypot($dx, $dz);
    $depth = $dx*sin($yaw) - $dz*cos($yaw);
    $miss = sqrt(max(0, $distance*$distance - $depth*$depth));
    return $distance <= 25000 && $depth > 0 && $miss <= 45 + $depth * .045;
}

/** Returns false when a ship or world obstacle blocks the planar shot segment. */
function combatPathIsClear(array $origin, array $target, array $obstacles): bool
{
    $ox=(float)($origin['pos_x']??$origin['x']??NAN); $oz=(float)($origin['pos_z']??$origin['z']??NAN);
    $tx=(float)($target['pos_x']??$target['x']??NAN); $tz=(float)($target['pos_z']??$target['z']??NAN);
    if (!is_finite($ox)||!is_finite($oz)||!is_finite($tx)||!is_finite($tz)) return false;
    $dx=$tx-$ox; $dz=$tz-$oz; $lengthSquared=$dx*$dx+$dz*$dz;
    if ($lengthSquared<1e-9) return false;
    foreach ($obstacles as $obstacle) {
        if (!is_array($obstacle)) continue;
        $x=(float)($obstacle['pos_x']??$obstacle['x']??NAN); $z=(float)($obstacle['pos_z']??$obstacle['z']??NAN); $radius=(float)($obstacle['radius']??$obstacle['r']??0);
        if (!is_finite($x)||!is_finite($z)||!is_finite($radius)||$radius<=0) continue;
        if (hypot($x-$ox,$z-$oz)<$radius) return false;
        $projection=(($x-$ox)*$dx+($z-$oz)*$dz)/$lengthSquared;
        if ($projection<0.0||$projection>1.0) continue;
        $nearestX=$ox+$projection*$dx; $nearestZ=$oz+$projection*$dz;
        if (hypot($x-$nearestX,$z-$nearestZ)<$radius) return false;
    }
    return true;
}
