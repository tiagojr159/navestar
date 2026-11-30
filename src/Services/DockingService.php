<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class DockingService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function dock(PDO $pdo, int $userId, string $stationCode): array
    {
        $stationCode = strtolower(trim($stationCode));
        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station) return self::response(['error' => 'Estacao nao encontrada.'], 404);

        $alreadyCrew = $pdo->prepare("SELECT 1 FROM ship_crew WHERE copilot_id=? AND status='active' LIMIT 1");
        $alreadyCrew->execute([$userId]);
        if ($alreadyCrew->fetchColumn()) return self::response(['error' => 'Desembarque da nave atual antes de acoplar outra.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,docked_station_id FROM ships WHERE user_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) {
                return self::failure($pdo, ['error' => 'Sua nave nao esta operacional.'], 409);
            }
            if ($ship['docked_station_id'] !== null && (int) $ship['docked_station_id'] !== (int) $station['id']) {
                return self::failure($pdo, ['error' => 'Sua nave ja esta acoplada em outra estacao. Desacople antes de trocar de estacao.'], 409);
            }
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se da estacao para acoplar.'], 409);
            }
            if ((int) $station['hull_hp'] < 1) return self::failure($pdo, ['error' => 'A estacao esta inoperante.'], 409);

            $nearestQuery = $pdo->prepare('SELECT id,name FROM space_stations WHERE is_active=1 AND hull_hp>0 ORDER BY POW(pos_x-?,2)+POW(pos_z-?,2),id LIMIT 1');
            $nearestQuery->execute([(float) $ship['pos_x'], (float) $ship['pos_z']]);
            $nearest = $nearestQuery->fetch(PDO::FETCH_ASSOC);
            if (!$nearest || (int) $nearest['id'] !== (int) $station['id']) {
                return self::failure($pdo, ['error' => 'A nave esta mais proxima de outra estacao. Selecione a estacao mais proxima antes de acoplar.'], 409);
            }

            $pdo->prepare('UPDATE ships SET pos_x=?,pos_y=0,pos_z=?,speed=0,docked_station_id=? WHERE id=?')
                ->execute([$station['pos_x'], $station['pos_z'], (int) $station['id'], (int) $ship['id']]);
            $pdo->prepare("INSERT INTO station_occupants(user_id,station_id,mode,ship_id) VALUES(?,?,'station',NULL) ON DUPLICATE KEY UPDATE station_id=VALUES(station_id),mode='station',ship_id=NULL")
                ->execute([$userId, (int) $station['id']]);
            $pdo->prepare("UPDATE ship_crew SET station_id=? WHERE ship_id=? AND status='active'")->execute([(int) $station['id'], (int) $ship['id']]);
            $pdo->prepare("UPDATE station_occupants SET station_id=? WHERE ship_id=? AND mode='aboard'")->execute([(int) $station['id'], (int) $ship['id']]);

            $arrivalQuery = $pdo->prepare("SELECT passenger_id FROM ship_passengers WHERE ship_id=? AND destination_station_id=? AND status='active' FOR UPDATE");
            $arrivalQuery->execute([(int) $ship['id'], (int) $station['id']]);
            $arrivedPassengers = array_map('intval', $arrivalQuery->fetchAll(PDO::FETCH_COLUMN));
            if ($arrivedPassengers) {
                $pdo->prepare("UPDATE ship_passengers SET status='completed',arrived_at=NOW() WHERE ship_id=? AND destination_station_id=? AND status='active'")
                    ->execute([(int) $ship['id'], (int) $station['id']]);
                $placeholders = implode(',', array_fill(0, count($arrivedPassengers), '?'));
                $pdo->prepare("UPDATE station_occupants SET mode='station',ship_id=NULL,station_id=? WHERE user_id IN ($placeholders)")
                    ->execute(array_merge([(int) $station['id']], $arrivedPassengers));
            }

            $pdo->commit();
            return self::response(['ok' => true, 'station' => $station['name'], 'station_id' => (int) $station['id'], 'ship_id' => (int) $ship['id']]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function undock(PDO $pdo, int $userId): array
    {
        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare("SELECT s.id,s.docked_station_id,ss.code FROM ships s JOIN space_stations ss ON ss.id=s.docked_station_id JOIN station_occupants so ON so.user_id=s.user_id AND so.mode='station' WHERE s.user_id=? AND s.is_active=1 AND s.docked_station_id IS NOT NULL LIMIT 1 FOR UPDATE");
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship) return self::failure($pdo, ['error' => 'Sua nave nao esta acoplada.'], 409);

            $pdo->prepare('UPDATE ships SET docked_station_id=NULL,heading=0,speed=0 WHERE id=?')->execute([(int) $ship['id']]);
            $pdo->prepare("DELETE FROM ship_crew WHERE status='pending' AND (ship_id=? OR copilot_id=?)")->execute([(int) $ship['id'], $userId]);
            $pdo->prepare("UPDATE station_trades SET status='cancelled' WHERE status='open' AND (player_a_id=? OR player_b_id=?)")->execute([$userId, $userId]);
            $pdo->prepare('DELETE FROM station_occupants WHERE user_id=?')->execute([$userId]);
            $pdo->commit();
            return self::response(['ok' => true, 'station' => $ship['code']]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::response($body, $status);
    }

    /** @return array{body:array<string,mixed>,status:int} */
    private static function response(array $body, int $status = 200): array
    {
        return ['body' => $body, 'status' => $status];
    }
}
