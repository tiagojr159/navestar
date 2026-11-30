<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class CombatWorldService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function state(PDO $pdo, int $userId): array
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $shipQuery = $pdo->prepare("SELECT s.id,s.user_id,s.pos_x,s.pos_z,s.hull_hp,s.docked_station_id FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own WHERE own.copilot_id=? AND own.status='active')) OR sc.ship_id=s.id) AND s.is_active=1 LIMIT 1");
        $shipQuery->execute([$userId, $userId, $userId]);
        $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
        if (!$ship) return self::response(['error' => 'Nave não encontrada.'], 404);

        if ($mysql) {
            $pdo->exec("DELETE FROM ship_wrecks WHERE (drop_type='jettison' AND expires_at<=NOW()) OR (drop_type='wreck' AND created_at<DATE_SUB(NOW(),INTERVAL 24 HOUR))");
            $wreckSql = "SELECT w.id,w.destroyed_ship_id,w.owner_user_id,u.username,w.pos_x AS x,w.pos_z AS z,w.iron_kg,w.nickel_kg,w.cobalt_kg,w.energy_units,w.created_at,w.drop_type,w.expires_at,EXISTS(SELECT 1 FROM ship_tows tow WHERE tow.wreck_id=w.id AND tow.status='active') AS towing FROM ship_wrecks w JOIN users u ON u.id=w.owner_user_id WHERE w.claimed_by IS NULL AND ((w.drop_type='wreck' AND w.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) OR (w.drop_type='jettison' AND w.expires_at>NOW())) AND ABS(w.pos_x-?)<=135000 AND ABS(w.pos_z-?)<=135000 ORDER BY w.id LIMIT 80";
        } else {
            $pdo->exec("DELETE FROM ship_wrecks WHERE (drop_type='jettison' AND expires_at<=CURRENT_TIMESTAMP) OR (drop_type='wreck' AND created_at<datetime('now','-24 hours'))");
            $wreckSql = "SELECT w.id,w.destroyed_ship_id,w.owner_user_id,u.username,w.pos_x AS x,w.pos_z AS z,w.iron_kg,w.nickel_kg,w.cobalt_kg,w.energy_units,w.created_at,w.drop_type,w.expires_at,EXISTS(SELECT 1 FROM ship_tows tow WHERE tow.wreck_id=w.id AND tow.status='active') AS towing FROM ship_wrecks w JOIN users u ON u.id=w.owner_user_id WHERE w.claimed_by IS NULL AND ((w.drop_type='wreck' AND w.created_at>=datetime('now','-24 hours')) OR (w.drop_type='jettison' AND w.expires_at>CURRENT_TIMESTAMP)) AND ABS(w.pos_x-?)<=135000 AND ABS(w.pos_z-?)<=135000 ORDER BY w.id LIMIT 80";
        }
        $wreckQuery = $pdo->prepare($wreckSql);
        $wreckQuery->execute([(float)$ship['pos_x'], (float)$ship['pos_z']]);
        $wrecks = array_map(static fn(array $w): array => [
            'id'=>(int)$w['id'], 'destroyedShipId'=>(int)($w['destroyed_ship_id']??0),
            'owner'=>(int)$w['owner_user_id'], 'username'=>$w['username'],
            'x'=>(float)$w['x'], 'z'=>(float)$w['z'], 'iron'=>(int)$w['iron_kg'],
            'nickel'=>(int)$w['nickel_kg'], 'cobalt'=>(int)$w['cobalt_kg'],
            'energy'=>(int)$w['energy_units'], 'dropType'=>$w['drop_type'],
            'towing'=>(bool)$w['towing'], 'expiresAt'=>$w['expires_at'], 'createdAt'=>$w['created_at'],
        ], $wreckQuery->fetchAll(PDO::FETCH_ASSOC));

        $asteroidStates = [];
        try {
            \NaveStar\Database\SchemaGuard::requireTable($pdo, 'world_asteroid_combat_state');
            $x = (float)$ship['pos_x'];
            $z = (float)$ship['pos_z'];
            $asteroidStates = CommonAsteroidCombatService::statesInBounds($pdo, $x-135000, $x+135000, $z-135000, $z+135000);
        } catch (Throwable $error) {
            $asteroidStates = [];
        }
        return self::response([
            'hull'=>(int)$ship['hull_hp'], 'x'=>(float)$ship['pos_x'], 'z'=>(float)$ship['pos_z'],
            'stationId'=>(int)($ship['docked_station_id']??0), 'wrecks'=>$wrecks, 'asteroids'=>$asteroidStates,
        ]);
    }

    private static function response(array $body, int $status = 200): array { return ['body'=>$body,'status'=>$status]; }
}
