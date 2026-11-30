<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class WreckLootService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function claim(PDO $pdo, int $userId, int $wreckId): array
    {
        if ($wreckId < 1) return self::response(['error' => 'Destroço inválido.'], 400);
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $wreckExpiry = $driver === 'sqlite'
            ? "(drop_type='wreck' AND created_at>=datetime('now','-24 hours')) OR (drop_type='jettison' AND expires_at>datetime('now'))"
            : "(drop_type='wreck' AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) OR (drop_type='jettison' AND expires_at>NOW())";

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare("SELECT s.id,s.user_id,s.pos_x,s.pos_z,s.hull_hp,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.energy_units,s.fuel_units,s.cargo_capacity_kg,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0) AS weapon_weight FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR sc.ship_id=s.id) AND s.is_active=1 LIMIT 1" . $lock);
            $shipQuery->execute([$userId, $userId, $userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            $wreckQuery = $pdo->prepare("SELECT * FROM ship_wrecks WHERE id=? AND claimed_by IS NULL AND ($wreckExpiry)" . $lock);
            $wreckQuery->execute([$wreckId]);
            $wreck = $wreckQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1 || !$wreck) {
                return self::failure($pdo, ['error' => 'Nave ou destroço indisponível.'], 409);
            }

            $distance = hypot((float) $ship['pos_x'] - (float) $wreck['pos_x'], (float) $ship['pos_z'] - (float) $wreck['pos_z']);
            if ($distance > 1800) return self::failure($pdo, ['error' => 'Aproxime-se a até 1.800 km para coletar.'], 409);
            $capacity = max(0, (int) $ship['cargo_capacity_kg'] - (int) $ship['iron_kg'] - (int) $ship['nickel_kg'] - (int) $ship['cobalt_kg'] - (int) $ship['weapon_weight'] - (int) ceil((float) $ship['fuel_units'] * 0.5));
            $available = (int) $wreck['iron_kg'] + (int) $wreck['nickel_kg'] + (int) $wreck['cobalt_kg'];
            if ($available > 0 && $capacity < 1) return self::failure($pdo, ['error' => 'Compartimento de carga cheio.'], 409);

            $iron = min((int) $wreck['iron_kg'], $capacity); $capacity -= $iron;
            $nickel = min((int) $wreck['nickel_kg'], $capacity); $capacity -= $nickel;
            $cobalt = min((int) $wreck['cobalt_kg'], $capacity);
            $energy = (int) $wreck['energy_units'];
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg+?,nickel_kg=nickel_kg+?,cobalt_kg=cobalt_kg+?,energy_units=energy_units+? WHERE id=?')
                ->execute([$iron, $nickel, $cobalt, $energy, (int) $ship['id']]);
            $remainingIron = (int) $wreck['iron_kg'] - $iron;
            $remainingNickel = (int) $wreck['nickel_kg'] - $nickel;
            $remainingCobalt = (int) $wreck['cobalt_kg'] - $cobalt;
            if ($remainingIron + $remainingNickel + $remainingCobalt === 0) {
                $pdo->prepare('UPDATE ship_wrecks SET claimed_by=? WHERE id=? AND claimed_by IS NULL')->execute([$userId, $wreckId]);
            } else {
                $pdo->prepare('UPDATE ship_wrecks SET iron_kg=?,nickel_kg=?,cobalt_kg=?,energy_units=0 WHERE id=? AND claimed_by IS NULL')
                    ->execute([$remainingIron, $remainingNickel, $remainingCobalt, $wreckId]);
            }
            $pdo->commit();
            return self::response(['ok' => true, 'cargo' => ['Ferro' => $iron, 'Niquel' => $nickel, 'Cobalto' => $cobalt], 'energy' => $energy, 'complete' => $remainingIron + $remainingNickel + $remainingCobalt === 0]);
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

    private static function response(array $body, int $status = 200): array
    {
        return ['body' => $body, 'status' => $status];
    }
}
