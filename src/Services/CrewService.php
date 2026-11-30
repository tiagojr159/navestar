<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class CrewService
{
    public static function request(PDO $pdo, int $userId, int $captainId): array
    {
        $own = $pdo->prepare("SELECT s.id,s.docked_station_id FROM ships s JOIN station_occupants so ON so.user_id=s.user_id AND so.station_id=s.docked_station_id AND so.mode='station' WHERE s.user_id=? AND s.is_active=1 AND s.docked_station_id IS NOT NULL LIMIT 1");
        $own->execute([$userId]); $ship = $own->fetch(PDO::FETCH_ASSOC);
        if (!$ship || $captainId < 1 || $captainId === $userId) return self::result(['error'=>'Guarde sua nave e entre no interior da estacao primeiro.'],409);
        $host = $pdo->prepare("SELECT s.id FROM ships s JOIN station_occupants so ON so.user_id=s.user_id AND so.station_id=s.docked_station_id AND so.mode='station' WHERE s.user_id=? AND s.is_active=1 AND s.docked_station_id=? LIMIT 1");
        $host->execute([$captainId,(int)$ship['docked_station_id']]); $hostId=(int)$host->fetchColumn();
        if (!$hostId) return self::result(['error'=>'O piloto nao tem nave guardada nesta estacao.'],409);
        $busy=$pdo->prepare("SELECT 1 FROM ship_crew WHERE (ship_id=? AND status IN ('pending','active')) OR (copilot_id=? AND status IN ('pending','active')) LIMIT 1");
        $busy->execute([$hostId,$userId]); if ($busy->fetchColumn()) return self::result(['error'=>'A vaga da nave ou voce ja esta ocupada.'],409);
        $pdo->prepare("INSERT INTO ship_crew(ship_id,captain_id,copilot_id,station_id,status,request_by) VALUES(?,?,?,?,'pending','copilot')")->execute([$hostId,$captainId,$userId,(int)$ship['docked_station_id']]);
        return self::result(['ok'=>true]);
    }

    public static function invite(PDO $pdo, int $userId, int $targetId): array
    {
        $captain=$pdo->prepare("SELECT s.id,s.docked_station_id FROM ships s JOIN station_occupants so ON so.user_id=s.user_id AND so.station_id=s.docked_station_id AND so.mode='station' WHERE s.user_id=? AND s.is_active=1 AND s.docked_station_id IS NOT NULL LIMIT 1");
        $captain->execute([$userId]); $ship=$captain->fetch(PDO::FETCH_ASSOC);
        if (!$ship || $targetId<1 || $targetId===$userId) return self::result(['error'=>'Acople sua nave e esteja no interior da mesma estacao.'],409);
        $onlineCutoff = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite' ? "datetime('now','-20 seconds')" : 'DATE_SUB(NOW(),INTERVAL 20 SECOND)';
        $target=$pdo->prepare("SELECT 1 FROM station_occupants so JOIN users u ON u.id=so.user_id JOIN ships parked ON parked.user_id=so.user_id AND parked.is_active=1 AND parked.docked_station_id=so.station_id WHERE so.user_id=? AND so.station_id=? AND so.mode='station' AND u.last_seen_at>=$onlineCutoff");
        $target->execute([$targetId,(int)$ship['docked_station_id']]); if (!$target->fetchColumn()) return self::result(['error'=>'O piloto precisa estar nesta estacao e com a nave guardada.'],409);
        $busy=$pdo->prepare("SELECT 1 FROM ship_crew WHERE (ship_id=? AND status IN ('pending','active')) OR ((copilot_id=? OR copilot_id=?) AND status IN ('pending','active')) LIMIT 1");
        $busy->execute([(int)$ship['id'],$targetId,$userId]); if ($busy->fetchColumn()) return self::result(['error'=>'A nave ou piloto ja tem um convite ou copiloto.'],409);
        $pdo->prepare("INSERT INTO ship_crew(ship_id,captain_id,copilot_id,station_id,status) VALUES(?,?,?,?,'pending')")->execute([(int)$ship['id'],$userId,$targetId,(int)$ship['docked_station_id']]);
        return self::result(['ok'=>true]);
    }

    public static function respond(PDO $pdo, int $userId, int $shipId, bool $accept): array
    {
        if ($shipId<1) return self::result(['error'=>'Nave invalida.'],400);
        try {
            $pdo->beginTransaction();
            $q=$pdo->prepare("SELECT sc.station_id,sc.captain_id,sc.copilot_id,sc.request_by FROM ship_crew sc WHERE sc.ship_id=? AND sc.status='pending' AND ((sc.copilot_id=? AND sc.request_by='captain') OR (sc.captain_id=? AND sc.request_by='copilot'))".self::lock($pdo));
            $q->execute([$shipId,$userId,$userId]); $invite=$q->fetch(PDO::FETCH_ASSOC);
            if (!$invite) return self::fail($pdo,['error'=>'Convite expirado ou voce nao pode responder.'],404);
            $boardingUser=(int)$invite['copilot_id'];
            $present=$pdo->prepare("SELECT 1 FROM station_occupants WHERE user_id=? AND station_id=? AND mode='station'");
            $present->execute([$userId,(int)$invite['station_id']]);
            if (!$present->fetchColumn()) return self::fail($pdo,['error'=>'Entre na estacao para responder ao pedido.'],409);
            $present->execute([$boardingUser,(int)$invite['station_id']]);
            if (!$present->fetchColumn()) return self::fail($pdo,['error'=>'O copiloto nao esta mais na estacao.'],409);
            if (!$accept) {
                $pdo->prepare("DELETE FROM ship_crew WHERE ship_id=? AND status='pending'")->execute([$shipId]);
                $pdo->commit(); return self::result(['ok'=>true,'accepted'=>false]);
            }
            $busy=$pdo->prepare("SELECT 1 FROM ship_crew WHERE copilot_id=? AND status='active' LIMIT 1".self::lock($pdo));
            $busy->execute([$boardingUser]); if ($busy->fetchColumn()) return self::fail($pdo,['error'=>'O copiloto ja esta a bordo de outra nave.'],409);
            $update=$pdo->prepare("UPDATE ship_crew SET status='active' WHERE ship_id=? AND copilot_id=? AND status='pending'");
            $update->execute([$shipId,$boardingUser]); if (!$update->rowCount()) return self::fail($pdo,['error'=>'O convite expirou.'],409);
            $occupantUpdate=$pdo->prepare("UPDATE station_occupants SET mode='aboard',ship_id=?,room_pos_x=50,room_pos_z=66.5,room_yaw=0 WHERE user_id=? AND station_id=? AND mode='station'");
            $occupantUpdate->execute([$shipId,$boardingUser,(int)$invite['station_id']]);
            if (!$occupantUpdate->rowCount()) return self::fail($pdo,['error'=>'O copiloto nao esta mais na estacao.'],409);
            $pdo->commit(); return self::result(['ok'=>true,'accepted'=>true]);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function leave(PDO $pdo, int $userId): array
    {
        try {
            $pdo->beginTransaction();
            $q=$pdo->prepare("SELECT sc.ship_id,sc.station_id,s.docked_station_id FROM ship_crew sc JOIN ships s ON s.id=sc.ship_id WHERE sc.copilot_id=? AND sc.status='active' LIMIT 1".self::lock($pdo));
            $q->execute([$userId]); $crew=$q->fetch(PDO::FETCH_ASSOC);
            if (!$crew) return self::fail($pdo,['error'=>'Voce nao esta como copiloto.'],409);
            if ((int)($crew['docked_station_id']??0)!==(int)$crew['station_id']) return self::fail($pdo,['error'=>'Para desembarcar, peca ao piloto que acople a nave em uma estacao.'],409);
            $pdo->prepare("DELETE FROM ship_crew WHERE ship_id=?")->execute([(int)$crew['ship_id']]);
            $pdo->prepare("UPDATE station_occupants SET mode='station',ship_id=NULL,station_id=? WHERE user_id=?")->execute([(int)$crew['station_id'],$userId]);
            $pdo->commit(); return self::result(['ok'=>true]);
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    private static function lock(PDO $pdo): string { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    private static function fail(PDO $pdo,array $body,int $status):array { if($pdo->inTransaction())$pdo->rollBack(); return self::result($body,$status); }
    private static function result(array $body,int $status=200):array { return ['body'=>$body,'status'=>$status]; }
}
