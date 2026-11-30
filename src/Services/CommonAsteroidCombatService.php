<?php
declare(strict_types=1);

namespace NaveStar\Services;

use InvalidArgumentException;
use LogicException;
use PDO;

final class CommonAsteroidCombatService
{
    public const RESPAWN_MS = 1200000;

    /** Must run inside the caller's shot transaction. */
    public static function applyHit(PDO $pdo, string $code, int $damage, int $nowMs, float $x, float $z): array
    {
        if (!preg_match('/^asteroide_\d{3}$/', $code) || $damage < 1 || $damage > 150 || $nowMs < 0 || !is_finite($x) || !is_finite($z) || abs($x)>450000 || abs($z)>450000) {
            throw new InvalidArgumentException('Impacto de asteroide invalido.');
        }
        if (!$pdo->inTransaction()) throw new LogicException('Impacto deve participar da transacao do disparo.');

        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $insert = $driver === 'sqlite'
            ? 'INSERT OR IGNORE INTO world_asteroid_combat_state(asteroid_code,pos_x,pos_z) VALUES (?,?,?)'
            : 'INSERT IGNORE INTO world_asteroid_combat_state(asteroid_code,pos_x,pos_z) VALUES (?,?,?)';
        $pdo->prepare($insert)->execute([$code,$x,$z]);
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT damage,respawn_at_ms FROM world_asteroid_combat_state WHERE asteroid_code=?' . $lock);
        $query->execute([$code]);
        $current = $query->fetch(PDO::FETCH_ASSOC);
        if (!$current) throw new LogicException('Estado de asteroide nao foi criado.');

        $previousDamage = (int) $current['damage'];
        $respawnAt = (int) $current['respawn_at_ms'];
        if ($respawnAt > $nowMs) {
            return ['available' => false, 'damage' => $previousDamage, 'respawnAtMs' => $respawnAt];
        }
        if ($previousDamage >= 100 || $respawnAt > 0) $previousDamage = 0;

        $nextDamage = min(100, $previousDamage + $damage);
        $nextRespawn = $nextDamage >= 100 ? $nowMs + self::RESPAWN_MS : 0;
        $pdo->prepare('UPDATE world_asteroid_combat_state SET damage=?,respawn_at_ms=?,pos_x=?,pos_z=? WHERE asteroid_code=?')
            ->execute([$nextDamage, $nextRespawn, $x, $z, $code]);

        return ['available' => true, 'damage' => $nextDamage, 'respawnAtMs' => $nextRespawn, 'destroyed' => $nextDamage >= 100];
    }

    /** @return array<string,array{damage:int,respawnAtMs:int}> */
    public static function states(PDO $pdo, array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, static fn($code): bool => is_string($code) && preg_match('/^asteroide_\d{3}$/', $code))));
        if (!$codes) return [];
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $query = $pdo->prepare('SELECT asteroid_code,damage,respawn_at_ms FROM world_asteroid_combat_state WHERE asteroid_code IN (' . $placeholders . ') AND damage>0');
        $query->execute($codes);
        $states = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $states[$row['asteroid_code']] = ['damage' => (int) $row['damage'], 'respawnAtMs' => (int) $row['respawn_at_ms']];
        }
        return $states;
    }

    /** @return array<string,array{damage:int,respawnAtMs:int}> */
    public static function statesInBounds(PDO $pdo, float $minX, float $maxX, float $minZ, float $maxZ): array
    {
        $query=$pdo->prepare('SELECT asteroid_code,damage,respawn_at_ms FROM world_asteroid_combat_state WHERE pos_x BETWEEN ? AND ? AND pos_z BETWEEN ? AND ? AND damage>0');
        $query->execute([$minX,$maxX,$minZ,$maxZ]);
        $states=[];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!preg_match('/^asteroide_\d{3}$/',(string)$row['asteroid_code'])) continue;
            $states[$row['asteroid_code']]=['damage'=>(int)$row['damage'],'respawnAtMs'=>(int)$row['respawn_at_ms']];
        }
        return $states;
    }
}
