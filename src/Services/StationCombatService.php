<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

require_once __DIR__ . '/../../combat-rules.php';

final class StationCombatService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function attack(PDO $pdo, int $userId, array $input): array
    {
        $code = strtolower(trim((string) ($input['station'] ?? '')));
        if ($code === 'luna-base') return self::response(['error' => 'A Base Lunar e protegida.'], 403);

        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,radius,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$code]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) return self::response(['error' => 'Estacao destruida ou indisponivel.'], 409);

        $attackerQuery = $pdo->prepare("SELECT s.id,s.pos_x,s.pos_z,s.heading,s.hull_hp,s.ship_class,e.code,e.damage,se.ammo_current FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' LEFT JOIN ship_equipment se ON se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 AND EXISTS (SELECT 1 FROM equipment weapon_slot WHERE weapon_slot.id=se.equipment_id AND weapon_slot.equipment_type='weapon') LEFT JOIN equipment e ON e.id=se.equipment_id AND e.equipment_type='weapon' WHERE ((s.user_id=? AND sc.ship_id IS NULL) OR sc.copilot_id=?) AND s.is_active=1 AND s.docked_station_id IS NULL LIMIT 1");
        $attackerQuery->execute([$userId, $userId, $userId]);
        $attacker = $attackerQuery->fetch(PDO::FETCH_ASSOC);
        if (!$attacker || (int) $attacker['hull_hp'] < 1 || !$attacker['code'] || (int) $attacker['ammo_current'] < 1) {
            return self::response(['error' => 'E necessario estar na nave, fora da estacao, com canhao e municao.'], 409);
        }
        if (PlanarWorldPolicy::distance(
            ['x' => (float) $attacker['pos_x'], 'z' => (float) $attacker['pos_z']],
            ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
        ) > 25000) {
            return self::response(['error' => 'Aproxime-se a 25.000 km para atacar.'], 409);
        }
        if (!is_numeric($attacker['heading']) || !is_finite((float) $attacker['heading']) || !combatAlignedHit($attacker, $station, (float) $attacker['heading'], 0.0)) {
            return self::response(['error' => 'Aponte a nave para a estacao antes de atacar.'], 409);
        }
        $weaponKinds = ['pulse_cannon' => 'pulse', 'ion_cannon' => 'ion', 'heavy_plasma_cannon' => 'heavy', 'singularity_cannon' => 'singularity'];
        $weaponKind = $weaponKinds[(string) $attacker['code']] ?? null;
        if ($weaponKind === null) return self::response(['error' => 'Selecione um canhao valido.'], 409);

        static $catalog = null;
        if ($catalog === null) $catalog = require __DIR__ . '/../../world-catalog.php';
        $obstacles = [];
        foreach (($catalog['bodies'] ?? []) as $body) {
            $type = strtolower((string) ($body['type'] ?? ''));
            if (in_array($type, ['lua', 'estrela'], true) || strpos($type, 'planeta') === 0) {
                $obstacles[] = ['x' => $body['x'] ?? null, 'z' => $body['z'] ?? null, 'r' => $body['r'] ?? null];
            }
        }
        $otherStations = $pdo->prepare('SELECT pos_x AS x,pos_z AS z,radius AS r FROM space_stations WHERE is_active=1 AND id<>?');
        $otherStations->execute([(int) $station['id']]);
        $obstacles = array_merge($obstacles, $otherStations->fetchAll(PDO::FETCH_ASSOC));
        $otherShips = $pdo->prepare('SELECT pos_x AS x,pos_z AS z,60 AS r FROM ships WHERE is_active=1 AND hull_hp>0 AND docked_station_id IS NULL AND id<>?');
        $otherShips->execute([(int) $attacker['id']]);
        $obstacles = array_merge($obstacles, $otherShips->fetchAll(PDO::FETCH_ASSOC));
        if (!combatPathIsClear($attacker, $station, $obstacles)) {
            return self::response(['error' => 'Linha de tiro bloqueada.'], 409);
        }

        $damage = max(5, (int) $attacker['damage']);
        if (($attacker['ship_class'] ?? 'explorer') === 'attack') $damage = (int) round($damage * 1.35);

        try {
            $pdo->beginTransaction();
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $insertCooldown = $driver === 'sqlite'
                ? 'INSERT OR IGNORE INTO ship_weapon_cooldowns(ship_id,weapon_kind) VALUES (?,?)'
                : 'INSERT IGNORE INTO ship_weapon_cooldowns(ship_id,weapon_kind) VALUES (?,?)';
            $pdo->prepare($insertCooldown)->execute([(int) $attacker['id'], $weaponKind]);
            $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $cooldown = $pdo->prepare('SELECT fired_at_ms FROM ship_weapon_cooldowns WHERE ship_id=? AND weapon_kind=?' . $lockClause);
            $cooldown->execute([(int) $attacker['id'], $weaponKind]);
            $nowMs = (int) floor(microtime(true) * 1000);
            $retryAfterMs = combatWeaponInterval($weaponKind) - ($nowMs - (int) $cooldown->fetchColumn());
            if ($retryAfterMs > 0) return self::failure($pdo, ['error' => 'Arma recarregando.', 'retryAfterMs' => $retryAfterMs], 429);

            $ammo = $pdo->prepare('UPDATE ship_equipment SET ammo_current=ammo_current-1 WHERE ship_id=? AND is_equipped=1 AND ammo_current>0');
            $ammo->execute([(int) $attacker['id']]);
            if (!$ammo->rowCount()) return self::failure($pdo, ['error' => 'Sem municao.'], 409);

            $pdo->prepare('UPDATE ship_weapon_cooldowns SET fired_at_ms=? WHERE ship_id=? AND weapon_kind=?')
                ->execute([$nowMs, (int) $attacker['id'], $weaponKind]);

            $stationDamage = $pdo->prepare('UPDATE space_stations SET hull_hp=CASE WHEN hull_hp-? < 0 THEN 0 ELSE hull_hp-? END WHERE id=? AND hull_hp>0');
            $stationDamage->execute([$damage, $damage, (int) $station['id']]);
            if (!$stationDamage->rowCount()) return self::failure($pdo, ['error' => 'Estacao destruida ou indisponivel.'], 409);
            $remainingQuery = $pdo->prepare('SELECT hull_hp FROM space_stations WHERE id=?');
            $remainingQuery->execute([(int) $station['id']]);
            $remaining = (int) $remainingQuery->fetchColumn();
            $pdo->commit();
            return self::response(['ok' => true, 'damage' => $damage, 'hull' => $remaining, 'destroyed' => $remaining === 0, 'station' => $station['name']]);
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
