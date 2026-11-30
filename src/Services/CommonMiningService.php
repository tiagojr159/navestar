<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class CommonMiningService
{
    private const REGEN_SECONDS = 1200;
    private const MINE_INTERVAL_SECONDS = 5;

    /** @return array{body:array<string,mixed>,status:int} */
    public static function mine(PDO $pdo, int $userId, array $input, ?int $now = null): array
    {
        $code = (string)($input['asteroid'] ?? '');
        if (!preg_match('/^asteroide_(\d{3})$/', $code, $match) || (int)$match[1] < 1 || (int)$match[1] > 550) {
            return self::result(['error'=>'Asteroide invalido.'],400);
        }
        require_once dirname(__DIR__, 2) . '/world-catalog.php';
        $body = null;
        foreach (\worldGenerateAsteroids(550) as $candidate) {
            if ($candidate['id'] === $code) { $body = $candidate; break; }
        }
        if (!$body) return self::result(['error'=>'Asteroide nao encontrado.'],404);
        $now ??= time();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
            require_once dirname(__DIR__, 2) . '/src/Database/SchemaGuard.php';
            \NaveStar\Database\SchemaGuard::requireTable($pdo, 'player_asteroid_reserves');
            \NaveStar\Database\SchemaGuard::requireTable($pdo, 'world_asteroid_combat_state');
        }

        try {
            $pdo->beginTransaction();
            $shipQuery=$pdo->prepare("SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.docked_station_id,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.cargo_capacity_kg,s.fuel_units FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR sc.ship_id=s.id) AND s.is_active=1 LIMIT 1".self::lock($pdo));
            $shipQuery->execute([$userId,$userId,$userId]); $ship=$shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int)$ship['hull_hp']<1 || $ship['docked_station_id']!==null) return self::failure($pdo,['error'=>'Nave indisponivel para mineracao.'],409);
            if (PlanarWorldPolicy::distance(['x'=>(float)$ship['pos_x'],'z'=>(float)$ship['pos_z']],['x'=>(float)$body['x'],'z'=>(float)$body['z']])>1800) return self::failure($pdo,['error'=>'Aproxime-se ate 1.800 km para minerar.'],409);

            $combatState=$pdo->prepare('SELECT damage,respawn_at_ms FROM world_asteroid_combat_state WHERE asteroid_code=?'.self::lock($pdo));
            $combatState->execute([$code]); $combat=$combatState->fetch(PDO::FETCH_ASSOC);
            if ($combat && (int)$combat['damage']>=100 && (int)$combat['respawn_at_ms']>$now*1000) return self::failure($pdo,['error'=>'Asteroide destruido; aguarde a regeneracao.','retry_after'=>(int)ceil(((int)$combat['respawn_at_ms']-$now*1000)/1000)],409);

            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
                $pdo->prepare('INSERT OR IGNORE INTO player_asteroid_reserves(user_id,asteroid_code,iron_kg,available_at_epoch,next_mine_at_epoch) VALUES(?,?,?,?,0)')->execute([$userId,$code,self::initialOre($code),0]);
            } else {
                $pdo->prepare('INSERT IGNORE INTO player_asteroid_reserves(user_id,asteroid_code,iron_kg,available_at_epoch,next_mine_at_epoch) VALUES(?,?,?,?,0)')->execute([$userId,$code,self::initialOre($code),0]);
            }
            $reserveQuery=$pdo->prepare('SELECT iron_kg,available_at_epoch,next_mine_at_epoch FROM player_asteroid_reserves WHERE user_id=? AND asteroid_code=?'.self::lock($pdo));
            $reserveQuery->execute([$userId,$code]); $reserve=$reserveQuery->fetch(PDO::FETCH_ASSOC);
            if ((int)$reserve['next_mine_at_epoch']>$now) return self::failure($pdo,['error'=>'Aguarde o ciclo de extracao terminar.','retry_after'=>(int)$reserve['next_mine_at_epoch']-$now],409);
            $stock=(int)$reserve['iron_kg']; $availableAt=(int)$reserve['available_at_epoch'];
            if ($stock<1 && $availableAt>$now) return self::failure($pdo,['error'=>'Veio esgotado.','available_at'=>$availableAt],409);
            if ($stock<1) { $stock=self::respawnOre($code,$now); $availableAt=0; }

            $weight=$pdo->prepare('SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0');
            $weight->execute([(int)$ship['id']]);
            $cargoTotal=(int)$ship['iron_kg']+(int)$ship['nickel_kg']+(int)$ship['cobalt_kg']+(int)$ship['ice_kg'];
            $free=max(0,(int)$ship['cargo_capacity_kg']-$cargoTotal-(int)$weight->fetchColumn()-(int)ceil((float)$ship['fuel_units']*.5));
            $gained=min($stock,$free);
            if ($gained<1) return self::failure($pdo,['error'=>'Compartimento de carga cheio.'],409);
            $stock-=$gained; $availableAt=$stock===0?$now+self::REGEN_SECONDS:0;
            $nextMineAt=$now+self::MINE_INTERVAL_SECONDS;
            $pdo->prepare('UPDATE player_asteroid_reserves SET iron_kg=?,available_at_epoch=?,next_mine_at_epoch=? WHERE user_id=? AND asteroid_code=?')->execute([$stock,$availableAt,$nextMineAt,$userId,$code]);
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg+? WHERE id=?')->execute([$gained,(int)$ship['id']]);
            $pdo->commit();
            return self::result(['ok'=>true,'gained'=>$gained,'cargo'=>['Ferro'=>(int)$ship['iron_kg']+$gained,'Niquel'=>(int)$ship['nickel_kg'],'Cobalto'=>(int)$ship['cobalt_kg'],'Gelo'=>(int)$ship['ice_kg']],'remaining'=>$stock,'available_at'=>$availableAt,'next_mine_at'=>$nextMineAt]);
        } catch (Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
    }

    private static function initialOre(string $code): int { $seed=0; foreach(str_split($code) as $char)$seed=(($seed*31+ord($char))&0xffffffff); return 10+($seed%51); }
    private static function respawnOre(string $code,int $now): int { $seed=0; foreach(str_split($code) as $char)$seed=(($seed*31+ord($char))&0xffffffff); return 10+(($seed+intdiv($now,self::REGEN_SECONDS))%51); }
    private static function lock(PDO $pdo): string { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    private static function failure(PDO $pdo,array $body,int $status):array { if($pdo->inTransaction())$pdo->rollBack(); return self::result($body,$status); }
    private static function result(array $body,int $status=200):array { return ['body'=>$body,'status'=>$status]; }
}
