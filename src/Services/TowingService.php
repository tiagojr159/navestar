<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class TowingService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function worldState(PDO $pdo, int $userId): array
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $now = $mysql ? 'NOW()' : 'CURRENT_TIMESTAMP';
        $lock = self::lock($pdo);
        $age = static fn(string $column): string => $mysql
            ? "TIMESTAMPDIFF(SECOND,$column,NOW())"
            : "CAST((julianday(CURRENT_TIMESTAMP)-julianday($column))*86400 AS INTEGER)";
        try {
            $pdo->beginTransaction();
            $pdo->exec($mysql
                ? "UPDATE ship_rescue_requests SET status='cancelled' WHERE status='pending' AND created_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)"
                : "UPDATE ship_rescue_requests SET status='cancelled' WHERE status='pending' AND created_at<datetime('now','-10 minutes')");

            $finished = $pdo->query("SELECT r.id,r.target_ship_id,r.target_user_id,r.station_id,r.destination_x,r.destination_z FROM ship_rescue_requests r JOIN ships s ON s.id=r.target_ship_id JOIN space_stations ss ON ss.id=r.station_id WHERE r.status='active' AND {$age('r.accepted_at')}>=r.duration_seconds" . $lock)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($finished as $rescue) {
                $pdo->prepare('UPDATE ships SET pos_x=?,pos_y=0,pos_z=?,speed=0,docked_station_id=? WHERE id=? AND hull_hp>0 AND fuel_units<=0')->execute([
                    (float) $rescue['destination_x'] + ((int) $rescue['target_user_id'] % 2) * 180,
                    (float) $rescue['destination_z'] + ((int) $rescue['target_user_id'] % 3) * 140,
                    (int) $rescue['station_id'], (int) $rescue['target_ship_id'],
                ]);
                $pdo->prepare("UPDATE station_occupants SET station_id=? WHERE user_id=? AND mode='station'")->execute([(int) $rescue['station_id'], (int) $rescue['target_user_id']]);
                $pdo->prepare("UPDATE ship_rescue_requests SET status='completed',completed_at=$now WHERE id=? AND status='active'")->execute([(int) $rescue['id']]);
            }

            $wrecks = $pdo->query("SELECT t.id,t.rescued_ship_id,t.wreck_id,t.rescuer_user_id,t.station_id,t.destination_x,t.destination_z,s.user_id AS rescued_owner_id FROM ship_tows t JOIN ships s ON s.id=t.rescued_ship_id WHERE t.status='active' AND {$age('t.started_at')}>=t.duration_seconds" . $lock)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($wrecks as $tow) {
                $pdo->prepare('UPDATE ships SET pos_x=?+(id%2)*600,pos_y=0,pos_z=?+(id%3)*400,speed=0,hull_hp=CASE WHEN hull_hp<35 THEN 35 ELSE hull_hp END,docked_station_id=? WHERE id=? AND hull_hp=0')->execute([
                    (float) $tow['destination_x'], (float) $tow['destination_z'], (int) $tow['station_id'], (int) $tow['rescued_ship_id'],
                ]);
                $pdo->prepare("UPDATE station_occupants SET station_id=? WHERE user_id=? AND mode='station'")->execute([(int) $tow['station_id'], (int) $tow['rescued_owner_id']]);
                $pdo->prepare('UPDATE ship_wrecks SET claimed_by=? WHERE id=? AND claimed_by IS NULL')->execute([(int) $tow['rescuer_user_id'], (int) $tow['wreck_id']]);
                $pdo->prepare("UPDATE ship_tows SET status='completed',completed_at=$now WHERE id=? AND status='active'")->execute([(int) $tow['id']]);
            }

            $tows = $pdo->query("SELECT t.id,t.wreck_id,t.rescuer_user_id,u.username,t.tug_ship_id,t.origin_x,t.origin_z,t.destination_x,t.destination_z,t.duration_seconds,{$age('t.started_at')} AS elapsed,t.started_at,t.station_id,ss.name AS station_name,ts.pos_x AS tug_x,ts.pos_z AS tug_z FROM ship_tows t JOIN users u ON u.id=t.rescuer_user_id JOIN ships ts ON ts.id=t.tug_ship_id JOIN space_stations ss ON ss.id=t.station_id WHERE t.status='active' ORDER BY t.started_at DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
            $rescues = $pdo->query("SELECT r.id,r.tug_user_id,r.target_user_id,r.tug_ship_id,r.origin_x,r.origin_z,r.destination_x,r.destination_z,r.duration_seconds,{$age('r.accepted_at')} AS elapsed,r.accepted_at,r.status,ss.name AS station_name,tu.username AS tug_username,ts.pos_x AS tug_x,ts.pos_z AS tug_z FROM ship_rescue_requests r JOIN users tu ON tu.id=r.tug_user_id JOIN ships ts ON ts.id=r.tug_ship_id JOIN space_stations ss ON ss.id=r.station_id WHERE r.status='active' ORDER BY r.accepted_at DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
            $incomingQuery = $pdo->prepare("SELECT r.id,r.tug_user_id,u.username AS tug_username,r.target_ship_id,r.station_id,ss.name AS station_name,r.duration_seconds,r.created_at FROM ship_rescue_requests r JOIN users u ON u.id=r.tug_user_id JOIN space_stations ss ON ss.id=r.station_id WHERE r.target_user_id=? AND r.status='pending' ORDER BY r.created_at LIMIT 5");
            $incomingQuery->execute([$userId]);
            $incoming = $incomingQuery->fetchAll(PDO::FETCH_ASSOC);
            $completedQuery = $pdo->prepare("SELECT id,destination_x,destination_z,station_id,completed_at FROM ship_rescue_requests WHERE target_user_id=? AND status='completed' AND completed_at>=" . ($mysql ? 'DATE_SUB(NOW(),INTERVAL 2 MINUTE)' : "datetime('now','-2 minutes')") . ' ORDER BY completed_at DESC LIMIT 5');
            $completedQuery->execute([$userId]);
            $completed = $completedQuery->fetchAll(PDO::FETCH_ASSOC);
            $pdo->commit();

            return self::response([
                'tows' => array_map(static fn($t) => ['id'=>(int)$t['id'],'wreckId'=>(int)$t['wreck_id'],'userId'=>(int)$t['rescuer_user_id'],'username'=>$t['username'],'tugId'=>(int)$t['tug_ship_id'],'tugX'=>(float)$t['tug_x'],'tugZ'=>(float)$t['tug_z'],'originX'=>(float)$t['origin_x'],'originZ'=>(float)$t['origin_z'],'destinationX'=>(float)$t['destination_x'],'destinationZ'=>(float)$t['destination_z'],'duration'=>(int)$t['duration_seconds'],'elapsed'=>(int)$t['elapsed'],'startedAt'=>$t['started_at'],'station'=>$t['station_name']], $tows),
                'rescues' => array_map(static fn($r) => ['id'=>(int)$r['id'],'userId'=>(int)$r['tug_user_id'],'targetUserId'=>(int)$r['target_user_id'],'username'=>$r['tug_username'],'tugId'=>(int)$r['tug_ship_id'],'tugX'=>(float)$r['tug_x'],'tugZ'=>(float)$r['tug_z'],'originX'=>(float)$r['origin_x'],'originZ'=>(float)$r['origin_z'],'destinationX'=>(float)$r['destination_x'],'destinationZ'=>(float)$r['destination_z'],'duration'=>(int)$r['duration_seconds'],'elapsed'=>(int)$r['elapsed'],'station'=>$r['station_name']], $rescues),
                'requests' => array_map(static fn($r) => ['id'=>(int)$r['id'],'tugUserId'=>(int)$r['tug_user_id'],'tugUsername'=>$r['tug_username'],'shipId'=>(int)$r['target_ship_id'],'stationId'=>(int)$r['station_id'],'station'=>$r['station_name'],'duration'=>(int)$r['duration_seconds'],'createdAt'=>$r['created_at']], $incoming),
                'completedRescues' => array_map(static fn($r) => ['id'=>(int)$r['id'],'x'=>(float)$r['destination_x'],'z'=>(float)$r['destination_z'],'stationId'=>(int)$r['station_id'],'completedAt'=>$r['completed_at']], $completed),
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function requestRescue(PDO $pdo, int $userId, int $targetUserId): array
    {
        if ($targetUserId < 1 || $targetUserId === $userId) return self::response(['error' => 'Selecione outro piloto para pedir o reboque.'], 400);
        try {
            $pdo->beginTransaction();
            $lock = self::lock($pdo);
            $tugQuery = $pdo->prepare(
                "SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.docked_station_id FROM ships s " .
                "JOIN ship_equipment se ON se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 " .
                "JOIN equipment e ON e.id=se.equipment_id AND e.code='tractor_array' " .
                'WHERE s.user_id=? AND s.is_active=1 LIMIT 1' . $lock
            );
            $tugQuery->execute([$userId]);
            $tug = $tugQuery->fetch(PDO::FETCH_ASSOC);
            if (!$tug || (int) $tug['hull_hp'] < 1 || $tug['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'Equipe o rebocador e desacople sua nave antes do resgate.'], 409);
            }

            $targetQuery = $pdo->prepare('SELECT id,user_id,pos_x,pos_z,hull_hp,fuel_units,docked_station_id FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . $lock);
            $targetQuery->execute([$targetUserId]);
            $target = $targetQuery->fetch(PDO::FETCH_ASSOC);
            if (!$target || (int) $target['hull_hp'] < 1 || (float) $target['fuel_units'] > 0 || $target['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'A nave precisa estar ativa, fora da estacao e sem combustivel.'], 409);
            }
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $tug['pos_x'], 'z' => (float) $tug['pos_z']],
                ['x' => (float) $target['pos_x'], 'z' => (float) $target['pos_z']]
            ) > 2500) {
                return self::failure($pdo, ['error' => 'Aproxime-se a 2.500 km da nave para conectar o cabo.'], 409);
            }

            $existing = $pdo->prepare("SELECT id FROM ship_rescue_requests WHERE target_ship_id=? AND status IN ('pending','active') LIMIT 1" . $lock);
            $existing->execute([(int) $target['id']]);
            if ($existing->fetchColumn()) return self::failure($pdo, ['error' => 'Esta nave ja tem um pedido ou reboque em andamento.'], 409);

            $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z FROM space_stations WHERE is_active=1 AND hull_hp>0 ORDER BY (pos_x-?)*(pos_x-?)+(pos_z-?)*(pos_z-?),id LIMIT 1' . $lock);
            $stationQuery->execute([(float) $target['pos_x'], (float) $target['pos_x'], (float) $target['pos_z'], (float) $target['pos_z']]);
            $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
            if (!$station) return self::failure($pdo, ['error' => 'Nenhuma estacao operacional foi localizada.'], 409);
            $distance = PlanarWorldPolicy::distance(
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']],
                ['x' => (float) $target['pos_x'], 'z' => (float) $target['pos_z']]
            );
            $duration = max(60, min(300, (int) ceil($distance / 1500)));
            $insert = $pdo->prepare('INSERT INTO ship_rescue_requests(tug_ship_id,target_ship_id,tug_user_id,target_user_id,station_id,origin_x,origin_z,destination_x,destination_z,duration_seconds) VALUES(?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([
                (int) $tug['id'], (int) $target['id'], $userId, $targetUserId, (int) $station['id'],
                (float) $target['pos_x'], (float) $target['pos_z'], (float) $station['pos_x'], (float) $station['pos_z'], $duration,
            ]);
            $requestId = (int) $pdo->lastInsertId();
            $pdo->commit();
            return self::response(['ok' => true, 'requestId' => $requestId, 'station' => $station['name'], 'duration' => $duration]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function respondToRescue(PDO $pdo, int $userId, int $requestId, bool $accept): array
    {
        if ($requestId < 1) return self::response(['error' => 'Pedido de resgate invalido.'], 400);
        try {
            $pdo->beginTransaction();
            $query = $pdo->prepare(
                "SELECT r.*,s.hull_hp,s.fuel_units,s.docked_station_id,s.pos_x AS target_x,s.pos_z AS target_z," .
                't.pos_x AS tug_x,t.pos_z AS tug_z,t.hull_hp AS tug_hull,t.docked_station_id AS tug_docked,' .
                "EXISTS(SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=t.id AND se.is_equipped=1 AND se.quantity>0 AND e.code='tractor_array') AS tug_equipped " .
                "FROM ship_rescue_requests r JOIN ships s ON s.id=r.target_ship_id JOIN ships t ON t.id=r.tug_ship_id " .
                "WHERE r.id=? AND r.target_user_id=? AND r.status='pending'" . self::lock($pdo)
            );
            $query->execute([$requestId, $userId]);
            $request = $query->fetch(PDO::FETCH_ASSOC);
            if (!$request) return self::failure($pdo, ['error' => 'Este pedido ja expirou ou foi respondido.'], 409);
            if (!$accept) {
                $pdo->prepare("UPDATE ship_rescue_requests SET status='declined' WHERE id=? AND status='pending'")->execute([$requestId]);
                $pdo->commit();
                return self::response(['ok' => true, 'accepted' => false]);
            }

            if ((int) $request['hull_hp'] < 1 || (float) $request['fuel_units'] > 0 || $request['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'A nave ja nao esta elegivel para resgate.'], 409);
            }
            if ((int) $request['tug_hull'] < 1 || (int) $request['tug_equipped'] !== 1 || $request['tug_docked'] !== null
                || PlanarWorldPolicy::distance(
                    ['x' => (float) $request['tug_x'], 'z' => (float) $request['tug_z']],
                    ['x' => (float) $request['target_x'], 'z' => (float) $request['target_z']]
                ) > 2500) {
                return self::failure($pdo, ['error' => 'A nave de resgate saiu do alcance ou ja nao tem o rebocador ativo.'], 409);
            }
            $active = $pdo->prepare("SELECT id FROM ship_rescue_requests WHERE target_ship_id=? AND status='active' LIMIT 1" . self::lock($pdo));
            $active->execute([(int) $request['target_ship_id']]);
            if ($active->fetchColumn()) return self::failure($pdo, ['error' => 'Outro resgate ja foi conectado.'], 409);

            $acceptedAt = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
            $pdo->prepare("UPDATE ship_rescue_requests SET status='active',accepted_at=$acceptedAt WHERE id=? AND status='pending'")->execute([$requestId]);
            $pdo->commit();
            return self::response(['ok' => true, 'accepted' => true, 'stationId' => (int) $request['station_id']]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function towWreck(PDO $pdo, int $userId, int $wreckId): array
    {
        if ($wreckId < 1) return self::response(['error' => 'Sinal de destrocos invalido.'], 400);

        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $shipQuery = $pdo->prepare(
                "SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.docked_station_id FROM ships s " .
                "JOIN ship_equipment se ON se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 " .
                "JOIN equipment e ON e.id=se.equipment_id AND e.code='tractor_array' " .
                'WHERE s.user_id=? AND s.is_active=1 LIMIT 1' . $lock
            );
            $shipQuery->execute([$userId]);
            $tug = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$tug || (int) $tug['hull_hp'] < 1 || $tug['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'Instale o rebocador e desacople a nave para iniciar o resgate.'], 409);
            }

            $wreckQuery = $pdo->prepare(
                "SELECT w.id,w.destroyed_ship_id,w.owner_user_id,w.pos_x,w.pos_z,s.hull_hp " .
                "FROM ship_wrecks w JOIN ships s ON s.id=w.destroyed_ship_id " .
                "WHERE w.id=? AND w.drop_type='wreck' AND w.claimed_by IS NULL" . $lock
            );
            $wreckQuery->execute([$wreckId]);
            $wreck = $wreckQuery->fetch(PDO::FETCH_ASSOC);
            if (!$wreck || (int) $wreck['owner_user_id'] === $userId || (int) $wreck['hull_hp'] > 0) {
                return self::failure($pdo, ['error' => 'Este sinal nao pertence a uma nave abandonada que possa ser rebocada.'], 409);
            }
            $distanceToWreck = PlanarWorldPolicy::distance(
                ['x' => (float) $tug['pos_x'], 'z' => (float) $tug['pos_z']],
                ['x' => (float) $wreck['pos_x'], 'z' => (float) $wreck['pos_z']]
            );
            if ($distanceToWreck > 2500) return self::failure($pdo, ['error' => 'Aproxime-se a 2.500 km dos destrocos para conectar o cabo.'], 409);

            $existing = $pdo->prepare("SELECT id FROM ship_tows WHERE wreck_id=? AND status='active' LIMIT 1" . $lock);
            $existing->execute([$wreckId]);
            if ($existing->fetchColumn()) return self::failure($pdo, ['error' => 'Outro piloto ja esta rebocando esta nave.'], 409);

            $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z FROM space_stations WHERE is_active=1 AND hull_hp>0 ORDER BY (pos_x-?)*(pos_x-?)+(pos_z-?)*(pos_z-?),id LIMIT 1' . $lock);
            $stationQuery->execute([(float) $wreck['pos_x'], (float) $wreck['pos_x'], (float) $wreck['pos_z'], (float) $wreck['pos_z']]);
            $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
            if (!$station) return self::failure($pdo, ['error' => 'Nenhuma estacao operacional foi localizada.'], 409);

            $distanceToStation = PlanarWorldPolicy::distance(
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']],
                ['x' => (float) $wreck['pos_x'], 'z' => (float) $wreck['pos_z']]
            );
            $duration = max(30, min(120, (int) ceil($distanceToStation / 1500)));
            $insert = $pdo->prepare(
                'INSERT INTO ship_tows(tug_ship_id,rescued_ship_id,wreck_id,rescuer_user_id,station_id,origin_x,origin_z,destination_x,destination_z,duration_seconds) VALUES(?,?,?,?,?,?,?,?,?,?)'
            );
            $insert->execute([
                (int) $tug['id'], (int) $wreck['destroyed_ship_id'], $wreckId, $userId, (int) $station['id'],
                (float) $wreck['pos_x'], (float) $wreck['pos_z'], (float) $station['pos_x'], (float) $station['pos_z'], $duration,
            ]);
            $towId = (int) $pdo->lastInsertId();
            $pdo->commit();
            return self::response(['ok' => true, 'towId' => $towId, 'duration' => $duration, 'station' => $station['name']]);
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

    private static function lock(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }
}
