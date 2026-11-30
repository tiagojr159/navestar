<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\DTO\FlightSyncInput;
use NaveStar\Policies\FlightMovementPolicy;
use PDO;
use Throwable;

require_once dirname(__DIR__) . '/Policies/PlanarWorldPolicy.php';
require_once dirname(__DIR__) . '/Policies/FlightMovementPolicy.php';
require_once dirname(__DIR__) . '/DTO/FlightSyncInput.php';

final class FlightSyncService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function sync(PDO $pdo, int $userId, array $data, string $username = 'piloto'): array
    {
        try { $flight = FlightSyncInput::fromArray($data); }
        catch (\InvalidArgumentException $error) { return self::response(['error'=>$error->getMessage()], 400); }

        $x=$flight->x; $z=$flight->z; $yaw=$flight->yaw; $speed=$flight->speed; $fuelInput=$flight->fuel;
        $weapon=$flight->weapon; $kind=$weapon['kind']; $owned=$weapon['owned']; $ammo=$weapon['ammo'];
        $equippedCodes=['pulse'=>'pulse_cannon','ion'=>'ion_cannon','heavy'=>'heavy_plasma_cannon','singularity'=>'singularity_cannon'];
        $mysql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        $lock=$mysql?' FOR UPDATE':'';
        $timestamp=$mysql?'NOW()':'CURRENT_TIMESTAMP';

        $crewQuery=$pdo->prepare("SELECT s.id,s.pos_x,s.pos_z,s.heading,sc.captain_id FROM ship_crew sc JOIN ships s ON s.id=sc.ship_id WHERE sc.copilot_id=? AND sc.status='active' LIMIT 1");
        $crewQuery->execute([$userId]);
        $crewShip=$crewQuery->fetch(PDO::FETCH_ASSOC);
        if ($crewShip) {
            $pdo->prepare('UPDATE users SET last_seen_at='.$timestamp.' WHERE id=?')->execute([$userId]);
            return self::response(['ok'=>true,'role'=>'copilot','x'=>(float)$crewShip['pos_x'],'z'=>(float)$crewShip['pos_z'],'yaw'=>(float)$crewShip['heading']]);
        }

        try {
            $pdo->beginTransaction();
            $elapsedExpression=$mysql
                ? 'TIMESTAMPDIFF(MICROSECOND,last_flight_sync_at,CURRENT_TIMESTAMP(6))/1000000'
                : 'MAX(0,(julianday(CURRENT_TIMESTAMP)-julianday(last_flight_sync_at))*86400.0)';
            $findShip=$pdo->prepare("SELECT id,hull_hp,fuel_capacity_units,ship_class,selected_weapon_code,pos_x,pos_z,heading,docked_station_id,last_flight_sync_at,$elapsedExpression AS sync_elapsed_seconds FROM ships WHERE user_id=? AND is_active=1 LIMIT 1".$lock);
            $findShip->execute([$userId]);
            $foundShip=$findShip->fetch(PDO::FETCH_ASSOC);
            $shipId=(int)($foundShip['id']??0);
            $isNewShip=$shipId===0;
            $fuel=min((int)($foundShip['fuel_capacity_units']??1000),$fuelInput);
            $isFreighter=($foundShip['ship_class']??'')==='freighter';
            if ($isFreighter) { $owned=[]; $weapon['installed']=false; $weapon['mounts']=[]; $kind='pulse'; $ammo=0; }
            if ($shipId && (int)$foundShip['hull_hp']<=0) {
                $pdo->prepare('UPDATE users SET last_seen_at='.$timestamp.' WHERE id=?')->execute([$userId]);
                $pdo->commit();
                return self::response(['ok'=>true,'destroyed'=>true,'hull'=>0]);
            }
            if (!$shipId) {
                $pdo->prepare('INSERT INTO ships (user_id,ship_name) VALUES (?,?)')->execute([$userId,'Nave de '.$username]);
                $shipId=(int)$pdo->lastInsertId();
            }
            $rescue=$pdo->prepare("SELECT id FROM ship_rescue_requests WHERE target_ship_id=? AND status='active' LIMIT 1");
            $rescue->execute([$shipId]);
            if ($rescue->fetchColumn()) {
                $pdo->prepare('UPDATE users SET last_seen_at='.$timestamp.' WHERE id=?')->execute([$userId]);
                $pdo->commit();
                return self::response(['ok'=>true,'beingTowed'=>true,'hull'=>(int)$foundShip['hull_hp']]);
            }
            if (!$isNewShip && $foundShip['docked_station_id']===null) {
                $elapsed=(float)$foundShip['sync_elapsed_seconds'];
                if (!FlightMovementPolicy::allows(['x'=>(float)$foundShip['pos_x'],'z'=>(float)$foundShip['pos_z']],['x'=>$x,'z'=>$z],$elapsed)) {
                    return self::failure($pdo,['error'=>'Movement exceeds the allowed speed.'],409);
                }
                if (!FlightMovementPolicy::allowsHeading((float)$foundShip['heading'],$yaw,$elapsed)) {
                    return self::failure($pdo,['error'=>'Turn rate exceeds the allowed limit.'],409);
                }
            }

            $ownedEquipment=$pdo->prepare("SELECT e.code FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.quantity>0 AND e.equipment_type='weapon' AND e.is_available=1".$lock);
            $ownedEquipment->execute([$shipId]);
            $persistedKinds=[];
            foreach ($ownedEquipment->fetchAll(PDO::FETCH_COLUMN) as $code) {
                $persistedKind=array_search($code,$equippedCodes,true);
                if ($persistedKind!==false) $persistedKinds[]=$persistedKind;
            }
            $owned=$isFreighter?[]:array_values(array_intersect($owned,$persistedKinds));
            if (!$isFreighter&&!in_array($kind,$owned,true)) {
                $selectedKind=array_search((string)($foundShip['selected_weapon_code']??''),$equippedCodes,true);
                $kind=in_array($selectedKind,$owned,true)?$selectedKind:($owned[0]??'pulse');
            }

            $updateSql=$mysql
                ? 'UPDATE ships SET pos_x=IF(docked_station_id IS NULL,?,pos_x),pos_y=0,pos_z=IF(docked_station_id IS NULL,?,pos_z),heading=IF(docked_station_id IS NULL,?,heading),pitch=IF(docked_station_id IS NULL,0,pitch),roll=IF(docked_station_id IS NULL,0,roll),speed=IF(docked_station_id IS NULL,?,speed),last_flight_sync_at=IF(docked_station_id IS NULL,CURRENT_TIMESTAMP(6),last_flight_sync_at),fuel_units=LEAST(fuel_units,?),selected_weapon_code=?,is_active=1 WHERE id=? AND user_id=?'
                : 'UPDATE ships SET pos_x=CASE WHEN docked_station_id IS NULL THEN ? ELSE pos_x END,pos_y=0,pos_z=CASE WHEN docked_station_id IS NULL THEN ? ELSE pos_z END,heading=CASE WHEN docked_station_id IS NULL THEN ? ELSE heading END,pitch=CASE WHEN docked_station_id IS NULL THEN 0 ELSE pitch END,roll=CASE WHEN docked_station_id IS NULL THEN 0 ELSE roll END,speed=CASE WHEN docked_station_id IS NULL THEN ? ELSE speed END,last_flight_sync_at=CASE WHEN docked_station_id IS NULL THEN CURRENT_TIMESTAMP ELSE last_flight_sync_at END,fuel_units=MIN(fuel_units,?),selected_weapon_code=?,is_active=1 WHERE id=? AND user_id=?';
            $pdo->prepare($updateSql)->execute([$x,$z,$yaw,$speed,$fuel,$equippedCodes[$kind],$shipId,$userId]);
            $pdo->prepare('UPDATE users SET last_seen_at='.$timestamp.' WHERE id=?')->execute([$userId]);

            $equipmentId=$pdo->prepare('SELECT id FROM equipment WHERE code=? AND is_available=1');
            $upsert=$mysql
                ? 'INSERT INTO ship_equipment(ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES(?,?,1,?,?) ON DUPLICATE KEY UPDATE quantity=GREATEST(quantity,1),ammo_current=IF(VALUES(is_equipped)=1,LEAST(ammo_current,VALUES(ammo_current)),ammo_current),is_equipped=VALUES(is_equipped)'
                : 'INSERT INTO ship_equipment(ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES(?,?,1,?,?) ON CONFLICT(ship_id,equipment_id) DO UPDATE SET quantity=MAX(quantity,1),ammo_current=CASE WHEN excluded.is_equipped=1 THEN MIN(ship_equipment.ammo_current,excluded.ammo_current) ELSE ship_equipment.ammo_current END,is_equipped=excluded.is_equipped';
            $disarm=$mysql
                ? "UPDATE ship_equipment se JOIN equipment e ON e.id=se.equipment_id SET se.is_equipped=0 WHERE se.ship_id=? AND e.equipment_type='weapon'"
                : "UPDATE ship_equipment SET is_equipped=0 WHERE ship_id=? AND equipment_id IN (SELECT id FROM equipment WHERE equipment_type='weapon')";
            $pdo->prepare($disarm)->execute([$shipId]);
            foreach ($owned as $ownedKind) {
                $code=$equippedCodes[$ownedKind];
                $equipmentId->execute([$code]);
                $id=(int)$equipmentId->fetchColumn();
                if (!$id) continue;
                $mount=null;
                foreach (($weapon['mounts']??[]) as $candidate) if (is_array($candidate)&&($candidate['kind']??'')===$ownedKind) { $mount=$candidate; break; }
                if (!$mount&&!empty($weapon['installed'])&&$ownedKind===$kind) $mount=['ammo'=>$ammo];
                $mountAmmo=$mount?max(0,min($ownedKind==='singularity'?30:90,(int)($mount['ammo']??0))):0;
                $upsertStmt=$pdo->prepare($upsert);
                $upsertStmt->execute([$shipId,$id,$mountAmmo,$mount?1:0]);
            }
            $pdo->commit();
            return self::response(['ok'=>true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::response($body,$status);
    }

    private static function response(array $body, int $status = 200): array { return ['body'=>$body,'status'=>$status]; }
}
