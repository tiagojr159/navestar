<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;

require_once dirname(__DIR__, 2) . '/rare-asteroids.php';

final class AsteroidFieldService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function listForPilot(PDO $pdo, int $userId, ?float $now = null): array
    {
        $shipQuery = $pdo->prepare("SELECT s.pos_x,s.pos_z FROM ships s LEFT JOIN ship_crew crew ON crew.ship_id=s.id AND crew.copilot_id=? AND crew.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR crew.ship_id=s.id) AND s.is_active=1 AND s.hull_hp>0 LIMIT 1");
        $shipQuery->execute([$userId, $userId, $userId]);
        $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
        if (!$ship) return ['body' => ['error' => 'Nave não encontrada.'], 'status' => 404];

        $now ??= microtime(true);
        $query = $pdo->query("SELECT code,iron_kg,nickel_kg,cobalt_kg FROM asteroids WHERE substr(code,1,5)='rare_' AND is_visible=1 AND is_depleted=0 ORDER BY code");
        $asteroids = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $asteroid) {
            if (!preg_match('/^rare_(\d{3})$/', (string)$asteroid['code'], $match)) continue;
            $number = (int)$match[1];
            $motion = rareAsteroidMotion($number, $now);
            $distance = hypot($motion['x'] - (float)$ship['pos_x'], $motion['z'] - (float)$ship['pos_z']);
            if ($distance > 108000) continue;
            $asteroids[] = [
                'id' => 'asteroide_raro_' . sprintf('%03d', $number), 'code' => $asteroid['code'],
                'name' => 'Asteroide rico em minério', 'type' => 'Asteroide', 'x' => $motion['x'], 'y' => 0,
                'z' => $motion['z'], 'r' => 92, 'color' => '#d9a95e', 'texture' => 'rock', 'rare' => true,
                'moving' => $motion['moving'], 'vx' => $motion['vx'], 'vz' => $motion['vz'],
                'phaseRemaining' => $motion['phaseRemaining'], 'distance' => $distance,
                'remaining' => ['Ferro' => (int)$asteroid['iron_kg'], 'Niquel' => (int)$asteroid['nickel_kg'], 'Cobalto' => (int)$asteroid['cobalt_kg']],
            ];
        }
        return ['body' => ['asteroids' => $asteroids, 'serverTime' => $now], 'status' => 200];
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function listIceForPilot(PDO $pdo, int $userId): array
    {
        $shipQuery = $pdo->prepare("SELECT s.pos_x,s.pos_z FROM ships s LEFT JOIN ship_crew crew ON crew.ship_id=s.id AND crew.copilot_id=? AND crew.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR crew.ship_id=s.id) AND s.is_active=1 LIMIT 1");
        $shipQuery->execute([$userId, $userId, $userId]);
        $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
        if (!$ship) return ['body' => ['error' => 'Nave não encontrada.'], 'status' => 404];

        $query = $pdo->query("SELECT code,pos_x,pos_z,radius,color,ice_kg FROM asteroids WHERE substr(code,1,4)='ice_' AND is_visible=1 AND is_depleted=0 ORDER BY code");
        $asteroids = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $distance = hypot((float)$row['pos_x'] - (float)$ship['pos_x'], (float)$row['pos_z'] - (float)$ship['pos_z']);
            if ($distance > 99000 || !preg_match('/^ice_(\d{3})$/', (string)$row['code'], $match)) continue;
            $number = (int)$match[1];
            $asteroids[] = [
                'id' => 'asteroide_gelo_' . sprintf('%03d', $number), 'code' => $row['code'],
                'name' => 'Asteroide gelado', 'type' => 'Asteroide', 'x' => (float)$row['pos_x'], 'y' => 0,
                'z' => (float)$row['pos_z'], 'r' => (int)$row['radius'], 'color' => $row['color'],
                'texture' => 'ice', 'ice' => true, 'moving' => false, 'distance' => $distance,
                'remainingIce' => (int)$row['ice_kg'],
            ];
        }
        return ['body' => ['asteroids' => $asteroids], 'status' => 200];
    }
}
