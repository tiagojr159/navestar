<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

require_once dirname(__DIR__, 2) . '/database/lunar-base.php';

final class ShipRespawnService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function respawn(PDO $pdo, int $userId): array
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $lock = $mysql ? ' FOR UPDATE' : '';
        try {
            $pdo->beginTransaction();
            $moonBase = \ensureLunarBase($pdo);
            $crewQuery = $pdo->prepare("SELECT s.id,s.user_id,s.hull_hp,s.pos_x,s.pos_z FROM ship_crew sc JOIN ships s ON s.id=sc.ship_id WHERE sc.copilot_id=? AND sc.status='active' AND s.hull_hp=0 ORDER BY s.id LIMIT 1" . $lock);
            $crewQuery->execute([$userId]);
            $crewShip = $crewQuery->fetch(PDO::FETCH_ASSOC);
            $passengerQuery = $pdo->prepare("SELECT s.id,s.user_id,s.hull_hp,s.pos_x,s.pos_z FROM ship_passengers sp JOIN ships s ON s.id=sp.ship_id WHERE sp.passenger_id=? AND sp.status='active' AND s.hull_hp=0 ORDER BY s.id LIMIT 1" . $lock);
            $passengerQuery->execute([$userId]);
            $passengerShip = $passengerQuery->fetch(PDO::FETCH_ASSOC);
            $shipQuery = $pdo->prepare('SELECT id,user_id,hull_hp,pos_x,pos_z FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . $lock);
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC) ?: $crewShip ?: $passengerShip;
            if (!$ship) return self::failure($pdo, ['error' => 'Nave não encontrada.'], 404);
            if ((int)$ship['hull_hp'] > 0) return self::failure($pdo, ['error' => 'Sua nave ainda está operacional.'], 409);

            if ((int)$ship['user_id'] === $userId) {
                $pdo->prepare('UPDATE ships SET pos_x=?,pos_y=0,pos_z=?,heading=0,pitch=0,roll=0,speed=0,hull_hp=100,fuel_units=fuel_capacity_units,docked_station_id=?,is_active=1 WHERE id=?')
                    ->execute([(float)$moonBase['pos_x'], (float)$moonBase['pos_z'], (int)$moonBase['id'], (int)$ship['id']]);
            }
            $pdo->prepare('DELETE FROM ship_crew WHERE ship_id=?')->execute([(int)$ship['id']]);
            $pdo->prepare("UPDATE ship_passengers SET status='cancelled' WHERE ship_id=? AND status='active'")->execute([(int)$ship['id']]);
            $stationUpsert = $mysql
                ? "INSERT INTO station_occupants (user_id,station_id,mode,ship_id) VALUES (?,?,'station',NULL) ON DUPLICATE KEY UPDATE station_id=VALUES(station_id),mode='station',ship_id=NULL"
                : "INSERT INTO station_occupants (user_id,station_id,mode,ship_id) VALUES (?,?,'station',NULL) ON CONFLICT(user_id) DO UPDATE SET station_id=excluded.station_id,mode='station',ship_id=NULL";
            $pdo->prepare($stationUpsert)->execute([$userId, (int)$moonBase['id']]);
            $pdo->prepare('UPDATE users SET last_seen_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$userId]);
            $pdo->commit();
            return self::response(['ok'=>true,'x'=>(float)$moonBase['pos_x'],'z'=>(float)$moonBase['pos_z'],'hull'=>100,'station'=>['id'=>(int)$moonBase['id'],'name'=>$moonBase['name'],'code'=>'luna-base']]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::response($body, $status);
    }

    private static function response(array $body, int $status = 200): array { return ['body'=>$body,'status'=>$status]; }
}
