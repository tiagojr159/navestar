<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class PassengerService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function book(PDO $pdo, int $userId, int $shipId, int $destinationId): array
    {
        if ($shipId < 1 || $destinationId < 1) {
            return self::response(['error' => 'Selecione uma nave e o destino.'], 400);
        }

        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $where = $pdo->prepare('SELECT station_id,mode FROM station_occupants WHERE user_id=?' . $lock);
            $where->execute([$userId]);
            $occupant = $where->fetch(PDO::FETCH_ASSOC);
            if (!$occupant || $occupant['mode'] !== 'station') {
                return self::failure($pdo, ['error' => 'Voce precisa estar dentro da estacao de embarque.'], 409);
            }

            $freshness = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? "pilotUser.last_seen_at >= DATE_SUB(NOW(),INTERVAL 30 SECOND)"
                : "pilotUser.last_seen_at >= datetime('now','-30 seconds')";
            $shipQuery = $pdo->prepare(
                'SELECT s.id,s.user_id,s.ship_name,s.docked_station_id,s.hull_hp,' .
                'destination.id AS destination_id,destination.name AS destination_name,' .
                'destination.pos_x AS destination_x,destination.pos_z AS destination_z,' .
                'origin.pos_x AS origin_x,origin.pos_z AS origin_z,u.credits,u.username AS pilot_name,' .
                '(SELECT COUNT(*) FROM ship_passengers p WHERE p.ship_id=s.id AND p.status=\'active\') AS passenger_count,' .
                'EXISTS(SELECT 1 FROM station_occupants pilot JOIN users pilotUser ON pilotUser.id=pilot.user_id ' .
                'WHERE pilot.user_id=s.user_id AND pilot.station_id=s.docked_station_id AND pilot.mode=\'station\' AND ' . $freshness . ') AS pilot_present ' .
                'FROM ships s JOIN space_stations origin ON origin.id=s.docked_station_id AND origin.hull_hp>0 ' .
                'JOIN space_stations destination ON destination.id=? AND destination.is_active=1 AND destination.hull_hp>0 ' .
                'JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.is_active=1 AND s.docked_station_id=? ' .
                'AND s.user_id<>? AND s.hull_hp>0' . $lock
            );
            $shipQuery->execute([$destinationId, $shipId, (int) $occupant['station_id'], $userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['destination_id'] === (int) $occupant['station_id'] || (int) $ship['pilot_present'] !== 1) {
                return self::failure($pdo, ['error' => 'Essa nave nao esta disponivel para embarque. Escolha uma nave ativa com o piloto presente.'], 409);
            }

            $crewCheck = $pdo->prepare("SELECT 1 FROM ship_crew WHERE (captain_id=? OR copilot_id=?) AND status IN ('active','pending') LIMIT 1");
            $crewCheck->execute([$userId, $userId]);
            if ($crewCheck->fetchColumn()) {
                return self::failure($pdo, ['error' => 'Tripulantes nao podem comprar passagem para outra nave.'], 409);
            }

            $passengerCheck = $pdo->prepare("SELECT 1 FROM ship_passengers WHERE passenger_id=? AND status='active' LIMIT 1");
            $passengerCheck->execute([$userId]);
            if ($passengerCheck->fetchColumn()) {
                return self::failure($pdo, ['error' => 'Voce ja esta em uma viagem como passageiro.'], 409);
            }

            if ((int) $ship['passenger_count'] >= 10) {
                return self::failure($pdo, ['error' => 'A nave ja ocupou todos os assentos de passageiros.'], 409);
            }

            $distance = hypot((float) $ship['origin_x'] - (float) $ship['destination_x'], (float) $ship['origin_z'] - (float) $ship['destination_z']);
            $fare = max(100, min(1000000, (int) ceil($distance / 1000) * 10));
            $wallet = $pdo->prepare('SELECT credits FROM users WHERE id=?' . $lock);
            $wallet->execute([$userId]);
            $credits = (int) $wallet->fetchColumn();
            if ($credits < $fare) {
                return self::failure($pdo, ['error' => 'Creditos insuficientes. A passagem custa ' . $fare . ' CR.'], 409);
            }

            $pdo->prepare("INSERT INTO ship_passengers(ship_id,passenger_id,origin_station_id,destination_station_id,fare_credits,status) VALUES(?,?,?,?,?,'active')")
                ->execute([$shipId, $userId, (int) $occupant['station_id'], $destinationId, $fare]);
            $pdo->prepare('UPDATE users SET credits=credits-? WHERE id=?')->execute([$fare, $userId]);
            $pdo->prepare('UPDATE users SET credits=credits+? WHERE id=?')->execute([$fare, (int) $ship['user_id']]);

            $occupiedSeats = (int) $ship['passenger_count'];
            $spawnX = $occupiedSeats % 2 === 0 ? 38.0 : 62.0;
            $spawnZ = 164.0 - floor($occupiedSeats / 2) * 18.0;
            $pdo->prepare("UPDATE station_occupants SET mode='aboard',ship_id=?,room_pos_x=?,room_pos_z=?,room_yaw=0 WHERE user_id=?")
                ->execute([$shipId, $spawnX, $spawnZ, $userId]);
            $pdo->commit();

            return self::response([
                'ok' => true,
                'ship' => $ship['ship_name'],
                'pilot' => $ship['pilot_name'],
                'destination' => $ship['destination_name'],
                'fare' => $fare,
                'credits' => $credits - $fare,
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function requestRide(PDO $pdo, int $userId, int $shipId, int $destinationId): array
    {
        if ($shipId < 1 || $destinationId < 1) {
            return self::response(['error' => 'Selecione uma nave e o destino.'], 400);
        }

        try {
            $pdo->beginTransaction();
            $lock = self::lockSuffix($pdo);
            $where = $pdo->prepare("SELECT station_id FROM station_occupants WHERE user_id=? AND mode='station'" . $lock);
            $where->execute([$userId]);
            $stationId = (int) $where->fetchColumn();
            if (!$stationId) {
                return self::failure($pdo, ['error' => 'Entre na estacao para pedir carona.'], 409);
            }

            $freshness = self::pilotFreshness($pdo);
            $shipQuery = $pdo->prepare(
                'SELECT s.id,s.user_id,s.docked_station_id,s.hull_hp,' .
                'EXISTS(SELECT 1 FROM station_occupants so JOIN users u ON u.id=so.user_id ' .
                'WHERE so.user_id=s.user_id AND so.station_id=s.docked_station_id AND so.mode=\'station\' AND ' . $freshness . ') AS pilot_present ' .
                'FROM ships s WHERE s.id=? AND s.is_active=1 AND s.docked_station_id=? AND s.user_id<>?' . $lock
            );
            $shipQuery->execute([$shipId, $stationId, $userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1 || (int) $ship['pilot_present'] !== 1) {
                return self::failure($pdo, ['error' => 'A nave ou o piloto nao esta disponivel nesta estacao.'], 409);
            }

            $destination = $pdo->prepare('SELECT 1 FROM space_stations WHERE id=? AND is_active=1 AND hull_hp>0');
            $destination->execute([$destinationId]);
            if (!$destination->fetchColumn() || $destinationId === $stationId) {
                return self::failure($pdo, ['error' => 'Escolha outra estacao como destino.'], 400);
            }

            $inUse = $pdo->prepare("SELECT 1 FROM ship_passengers WHERE passenger_id=? AND status='active' UNION SELECT 1 FROM ship_crew WHERE (captain_id=? OR copilot_id=?) AND status='active' LIMIT 1");
            $inUse->execute([$userId, $userId, $userId]);
            if ($inUse->fetchColumn()) {
                return self::failure($pdo, ['error' => 'Voce ja esta embarcado em outra nave.'], 409);
            }

            $count = $pdo->prepare("SELECT COUNT(*) FROM ship_passengers WHERE ship_id=? AND status='active'");
            $count->execute([$shipId]);
            if ((int) $count->fetchColumn() >= 10) {
                return self::failure($pdo, ['error' => 'Essa nave esta sem assentos disponiveis.'], 409);
            }

            $existing = $pdo->prepare("SELECT id FROM ship_passenger_requests WHERE ship_id=? AND passenger_id=? AND status='pending' ORDER BY id DESC LIMIT 1");
            $existing->execute([$shipId, $userId]);
            $requestId = (int) $existing->fetchColumn();
            if (!$requestId) {
                $insert = $pdo->prepare('INSERT INTO ship_passenger_requests(ship_id,passenger_id,origin_station_id,destination_station_id) VALUES(?,?,?,?)');
                $insert->execute([$shipId, $userId, $stationId, $destinationId]);
                $requestId = (int) $pdo->lastInsertId();
            }

            $pdo->commit();
            return self::response(['ok' => true, 'request_id' => $requestId, 'message' => 'Pedido enviado ao piloto.']);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function respondToRide(PDO $pdo, int $userId, int $requestId, bool $accept): array
    {
        if ($requestId < 1) return self::response(['error' => 'Pedido de carona invalido.'], 400);

        try {
            $candidate = $pdo->prepare("SELECT passenger_id FROM ship_passenger_requests WHERE id=? AND status='pending'");
            $candidate->execute([$requestId]);
            $passengerId = (int) $candidate->fetchColumn();
            if (!$passengerId) return self::response(['error' => 'Esse pedido nao esta disponivel para sua nave.'], 409);

            $pdo->beginTransaction();
            $lock = self::lockSuffix($pdo);
            $occupantLock = $pdo->prepare('SELECT user_id FROM station_occupants WHERE user_id=?' . $lock);
            $occupantLock->execute([$passengerId]);
            $occupantLock->fetchColumn();

            $request = $pdo->prepare("SELECT r.*,s.user_id AS pilot_id,s.is_active,s.docked_station_id,s.hull_hp FROM ship_passenger_requests r JOIN ships s ON s.id=r.ship_id WHERE r.id=? AND r.status='pending'" . $lock);
            $request->execute([$requestId]);
            $ride = $request->fetch(PDO::FETCH_ASSOC);
            if (!$ride || (int) $ride['passenger_id'] !== $passengerId || (int) $ride['pilot_id'] !== $userId) {
                return self::failure($pdo, ['error' => 'Esse pedido nao esta disponivel para sua nave.'], 409);
            }
            if (!$accept) {
                $pdo->prepare("UPDATE ship_passenger_requests SET status='declined' WHERE id=? AND status='pending'")->execute([$requestId]);
                $pdo->commit();
                return self::response(['ok' => true, 'accepted' => false]);
            }

            $present = $pdo->prepare("SELECT 1 FROM station_occupants WHERE user_id=? AND station_id=? AND mode='station'");
            $present->execute([$userId, (int) $ride['origin_station_id']]);
            $pilotPresent = (bool) $present->fetchColumn();
            $present->execute([$passengerId, (int) $ride['origin_station_id']]);
            $passengerPresent = (bool) $present->fetchColumn();
            $fresh = $pdo->prepare('SELECT ' . self::pilotFreshness($pdo) . ' FROM users WHERE id=?');
            $fresh->execute([$userId]);
            $pilotOnline = (bool) $fresh->fetchColumn();

            $count = $pdo->prepare("SELECT COUNT(*) FROM ship_passengers WHERE ship_id=? AND status='active'");
            $count->execute([(int) $ride['ship_id']]);
            $occupiedSeats = (int) $count->fetchColumn();
            $inUse = $pdo->prepare("SELECT 1 FROM ship_passengers WHERE passenger_id=? AND status='active' UNION SELECT 1 FROM ship_crew WHERE (captain_id=? OR copilot_id=?) AND status IN ('active','pending') LIMIT 1");
            $inUse->execute([$passengerId, $passengerId, $passengerId]);
            if (!$pilotPresent || !$pilotOnline || !$passengerPresent || !(bool) $ride['is_active']
                || (int) $ride['hull_hp'] < 1 || (int) $ride['docked_station_id'] !== (int) $ride['origin_station_id']
                || $occupiedSeats >= 10 || $inUse->fetchColumn()) {
                return self::failure($pdo, ['error' => 'A nave, o piloto, o passageiro ou o assento ja nao esta disponivel.'], 409);
            }

            $pdo->prepare("INSERT INTO ship_passengers(ship_id,passenger_id,origin_station_id,destination_station_id,fare_credits,status) VALUES(?,?,?,?,0,'active')")
                ->execute([(int) $ride['ship_id'], $passengerId, (int) $ride['origin_station_id'], (int) $ride['destination_station_id']]);
            $spawnX = $occupiedSeats % 2 === 0 ? 38.0 : 62.0;
            $spawnZ = 164.0 - floor($occupiedSeats / 2) * 18.0;
            $move = $pdo->prepare("UPDATE station_occupants SET mode='aboard',ship_id=?,room_pos_x=?,room_pos_z=?,room_yaw=0 WHERE user_id=? AND station_id=? AND mode='station'");
            $move->execute([(int) $ride['ship_id'], $spawnX, $spawnZ, $passengerId, (int) $ride['origin_station_id']]);
            if ($move->rowCount() !== 1) {
                return self::failure($pdo, ['error' => 'O passageiro nao esta mais na estacao de embarque.'], 409);
            }
            $pdo->prepare("UPDATE ship_passenger_requests SET status='accepted' WHERE id=? AND status='pending'")->execute([$requestId]);
            $pdo->commit();
            return self::response(['ok' => true, 'accepted' => true, 'passenger_id' => $passengerId]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function disembark(PDO $pdo, int $userId): array
    {
        try {
            $pdo->beginTransaction();
            $query = $pdo->prepare("SELECT p.ship_id,p.destination_station_id,s.docked_station_id FROM ship_passengers p JOIN ships s ON s.id=p.ship_id WHERE p.passenger_id=? AND p.status='active' LIMIT 1" . self::lockSuffix($pdo));
            $query->execute([$userId]);
            $passenger = $query->fetch(PDO::FETCH_ASSOC);
            if (!$passenger) return self::failure($pdo, ['error' => 'Você não está a bordo de uma nave.'], 409);
            if ($passenger['docked_station_id'] === null) {
                return self::failure($pdo, ['error' => 'Só é possível desembarcar quando a nave estiver acoplada a uma estação.'], 409);
            }

            $stationId = (int) $passenger['docked_station_id'];
            $stationQuery = $pdo->prepare('SELECT name FROM space_stations WHERE id=? AND is_active=1 AND hull_hp>0 LIMIT 1');
            $stationQuery->execute([$stationId]);
            $stationName = $stationQuery->fetchColumn();
            if (!$stationName) return self::failure($pdo, ['error' => 'A estação não está disponível para desembarque.'], 409);

            $completed = (int) $passenger['destination_station_id'] === $stationId;
            $now = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
            $arrivalUpdate = $completed ? ",arrived_at=$now" : '';
            $pdo->prepare("UPDATE ship_passengers SET status=?$arrivalUpdate WHERE passenger_id=? AND status='active'")
                ->execute([$completed ? 'completed' : 'cancelled', $userId]);
            $pdo->prepare("UPDATE station_occupants SET mode='station',ship_id=NULL,station_id=?,room_pos_x=50,room_pos_z=75 WHERE user_id=?")
                ->execute([$stationId, $userId]);
            $pdo->commit();
            return self::response(['ok' => true, 'station' => ['id' => $stationId, 'name' => $stationName], 'destination' => $completed]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function lockSuffix(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    private static function pilotFreshness(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? "last_seen_at >= DATE_SUB(NOW(),INTERVAL 30 SECOND)"
            : "last_seen_at >= datetime('now','-30 seconds')";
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
