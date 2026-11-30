<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class MissionContractService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function start(PDO $pdo, int $userId, array $input): array
    {
        $offer = self::offer($input);
        if (!$offer) return self::response(['error' => 'Dados do contrato inválidos.'], 400);
        $pdo->beginTransaction();
        try {
            self::lockUser($pdo, $userId);
            $ship = self::shipAt($pdo, $userId, $offer['origin'], true, 2200);
            if (!$ship) return self::failure($pdo, ['error' => 'Aproxime-se da estação de origem para aceitar o contrato.'], 409);
            $activeQuery = $pdo->prepare("SELECT user_id,mission_id FROM mission_contract_state WHERE ship_id=? AND phase IN ('delivery','pickup') LIMIT 1" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
            $activeQuery->execute([(int) $ship['id']]);
            $active = $activeQuery->fetch(PDO::FETCH_ASSOC);
            if ($active && ((int) $active['user_id'] !== $userId || $active['mission_id'] !== $offer['id'])) {
                return self::failure($pdo, ['error' => 'Conclua ou abandone o contrato ativo da nave antes de aceitar outro.'], 409);
            }
            $userMissionQuery = $pdo->prepare("SELECT mission_id FROM mission_contract_state WHERE user_id=? AND phase IN ('delivery','pickup') LIMIT 1" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
            $userMissionQuery->execute([$userId]);
            $userMission = $userMissionQuery->fetchColumn();
            if ($userMission && $userMission !== $offer['id']) return self::failure($pdo, ['error' => 'Conclua ou abandone seu contrato ativo antes de aceitar outro.'], 409);
            $existing = self::contract($pdo, $userId, $offer['id'], true);
            if ($existing && in_array($existing['phase'], ['delivery', 'pickup'], true)) {
                $pdo->commit();
                return self::response(['ok' => true, 'mission' => self::mission($existing)]);
            }
            if ($existing && $existing['phase'] === 'completed') return self::failure($pdo, ['error' => 'Este contrato já foi concluído.'], 409);

            $paidQuery = $pdo->prepare('SELECT paid_credits,delivered_count FROM mission_payouts WHERE user_id=? AND mission_id=?');
            $paidQuery->execute([$userId, $offer['id']]);
            $paid = $paidQuery->fetch(PDO::FETCH_ASSOC) ?: ['paid_credits' => 0, 'delivered_count' => 0];
            $delivered = min($offer['amount'], (int) $paid['delivered_count']);
            if ($offer['type'] === 'material' && $delivered >= $offer['amount']) return self::failure($pdo, ['error' => 'Este contrato já foi concluído.'], 409);
            $phase = $offer['type'] === 'passengers' && $delivered > 0 ? 'pickup' : 'delivery';
            $onboard = $phase === 'delivery' ? min(12, $offer['amount'] - $delivered) : 0;
            if ($onboard > 0 && !self::hasCapacity($ship, $onboard * 75)) return self::failure($pdo, ['error' => 'A nave não tem capacidade para o grupo de passageiros.'], 409);
            if ($offer['type'] === 'material' && !self::hasCapacity($ship, $offer['amount'])) return self::failure($pdo, ['error' => 'A nave não tem capacidade para a carga contratada.'], 409);
            if ($existing) {
                $pdo->prepare('UPDATE mission_contract_state SET ship_id=?,delivered_count=?,onboard_count=?,phase=? WHERE user_id=? AND mission_id=?')
                    ->execute([(int) $ship['id'], $delivered, $onboard, $phase, $userId, $offer['id']]);
            } else {
                $pdo->prepare('INSERT INTO mission_contract_state(user_id,mission_id,ship_id,mission_type,origin_id,destination_id,amount,reward_credits,delivered_count,onboard_count,phase) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$userId, $offer['id'], (int) $ship['id'], $offer['type'], $offer['origin'], $offer['destination'], $offer['amount'], $offer['reward'], $delivered, $onboard, $phase]);
            }
            $contract = self::contract($pdo, $userId, $offer['id'], true);
            $pdo->commit();
            return self::response(['ok' => true, 'mission' => self::mission($contract)]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function pickup(PDO $pdo, int $userId, string $missionId): array
    {
        $pdo->beginTransaction();
        try {
            self::lockUser($pdo, $userId);
            $contract = self::contract($pdo, $userId, $missionId, true);
            if (!$contract || $contract['mission_type'] !== 'passengers' || $contract['phase'] !== 'pickup') {
                return self::failure($pdo, ['error' => 'Não há grupo de passageiros aguardando embarque.'], 409);
            }
            $ship = self::shipAt($pdo, $userId, (string) $contract['origin_id'], true);
            if (!$ship || (int) $ship['id'] !== (int) $contract['ship_id']) {
                return self::failure($pdo, ['error' => 'Retorne à origem para embarcar o próximo grupo.'], 409);
            }
            $onboard = min(12, (int) $contract['amount'] - (int) $contract['delivered_count']);
            if (!self::hasCapacity($ship, $onboard * 75)) return self::failure($pdo, ['error' => 'A nave não tem capacidade para o grupo de passageiros.'], 409);
            $pdo->prepare("UPDATE mission_contract_state SET phase='delivery',onboard_count=? WHERE user_id=? AND mission_id=? AND phase='pickup'")
                ->execute([$onboard, $userId, $missionId]);
            $contract = self::contract($pdo, $userId, $missionId, true);
            $pdo->commit();
            return self::response(['ok' => true, 'mission' => self::mission($contract)]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function payout(PDO $pdo, int $userId, string $missionId): array
    {
        $pdo->beginTransaction();
        try {
            self::lockUser($pdo, $userId);
            $contract = self::contract($pdo, $userId, $missionId, true);
            if (!$contract || $contract['phase'] !== 'delivery') return self::failure($pdo, ['error' => 'Não há entrega válida aguardando pagamento.'], 409);
            $offer = self::offer(['id' => $missionId]);
            $ship = self::shipAt($pdo, $userId, (string) $contract['destination_id'], true);
            if (!$offer || !$ship || (int) $ship['id'] !== (int) $contract['ship_id']) {
                return self::failure($pdo, ['error' => 'A nave precisa estar no destino para concluir a entrega.'], 409);
            }
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $ignore = $driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
            $pdo->prepare($ignore . ' INTO mission_payouts(user_id,mission_id) VALUES(?,?)')->execute([$userId, $missionId]);
            $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $payoutQuery = $pdo->prepare('SELECT paid_credits,delivered_count FROM mission_payouts WHERE user_id=? AND mission_id=?' . $lock);
            $payoutQuery->execute([$userId, $missionId]);
            $payout = $payoutQuery->fetch(PDO::FETCH_ASSOC);
            $previousDelivered = (int) $contract['delivered_count'];
            $delivered = $contract['mission_type'] === 'passengers'
                ? min((int) $contract['amount'], $previousDelivered + (int) $contract['onboard_count'])
                : (int) $contract['amount'];
            $targetPaid = (int) floor((int) $contract['reward_credits'] * $delivered / (int) $contract['amount']);
            $earned = max(0, $targetPaid - (int) $payout['paid_credits']);
            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . $lock);
            $walletQuery->execute([$userId]);
            $wallet = (int) $walletQuery->fetchColumn();
            if ($earned > 0) {
                $pdo->prepare('UPDATE users SET credits=credits+? WHERE id=?')->execute([$earned, $userId]);
                $wallet += $earned;
            }
            $phase = $delivered >= (int) $contract['amount'] ? 'completed' : 'pickup';
            $onboard = 0;
            $pdo->prepare('UPDATE mission_payouts SET paid_credits=?,delivered_count=? WHERE user_id=? AND mission_id=?')
                ->execute([max((int) $payout['paid_credits'], $targetPaid), $delivered, $userId, $missionId]);
            $pdo->prepare('UPDATE mission_contract_state SET paid_credits=?,delivered_count=?,onboard_count=?,phase=? WHERE user_id=? AND mission_id=?')
                ->execute([$targetPaid, $delivered, $onboard, $phase, $userId, $missionId]);
            $contract['paid_credits'] = $targetPaid;
            $contract['delivered_count'] = $delivered;
            $contract['onboard_count'] = $onboard;
            $contract['phase'] = $phase;
            $pdo->commit();
            return self::response(['ok' => true, 'earned' => $earned, 'paid' => $targetPaid, 'delivered' => $delivered, 'credits' => $wallet, 'mission' => self::mission($contract)]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function cancel(PDO $pdo, int $userId, string $missionId): array
    {
        $pdo->beginTransaction();
        try {
            self::lockUser($pdo, $userId);
            $contract = self::contract($pdo, $userId, $missionId, true);
            if ($contract && in_array($contract['phase'], ['delivery', 'pickup'], true)) {
                $pdo->prepare("UPDATE mission_contract_state SET phase='cancelled',onboard_count=0 WHERE user_id=? AND mission_id=? AND phase IN ('delivery','pickup')")
                    ->execute([$userId, $missionId]);
            }
            $pdo->commit();
            return self::response(['ok' => true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function current(PDO $pdo, int $userId): array
    {
        $query = $pdo->prepare("SELECT * FROM mission_contract_state WHERE user_id=? AND phase IN ('delivery','pickup') ORDER BY updated_at DESC LIMIT 1");
        $query->execute([$userId]);
        $contract = $query->fetch(PDO::FETCH_ASSOC);
        $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
        $walletQuery->execute([$userId]);
        return self::response(['ok' => true, 'mission' => $contract ? self::mission($contract) : null, 'credits' => (int) $walletQuery->fetchColumn()]);
    }

    private static function offer(array $input): ?array
    {
        $catalog = self::catalog();
        if (!$catalog) return null;
        $bodyById = [];
        foreach ($catalog['bodies'] as $body) $bodyById[$body['id']] = $body;
        $stations = array_map(static fn($id) => $bodyById[$id], $catalog['stationIds']);
        $moons = array_values(array_filter($catalog['bodies'], static fn(array $body): bool => $body['type'] === 'Lua'));
        $offers = [];
        $stationCount = count($stations); $moonCount = count($moons);
        foreach ($stations as $index => $station) {
            $next = $stations[($index + 1) % $stationCount];
            $first = $moons[($index + 1) % $moonCount];
            $second = $moons[($index + 5) % $moonCount];
            $offers[$station['id'] . '-passengers-' . $next['id']] = ['id' => $station['id'] . '-passengers-' . $next['id'], 'type' => 'passengers', 'origin' => $station['id'], 'destination' => $next['id'], 'amount' => 50, 'reward' => 4200];
            $offers[$station['id'] . '-ore-' . $first['id']] = ['id' => $station['id'] . '-ore-' . $first['id'], 'type' => 'material', 'origin' => $station['id'], 'destination' => $first['id'], 'amount' => 1500, 'reward' => 2850];
            $offers[$station['id'] . '-ammo-' . $second['id']] = ['id' => $station['id'] . '-ammo-' . $second['id'], 'type' => 'material', 'origin' => $station['id'], 'destination' => $second['id'], 'amount' => 1100, 'reward' => 2450];
        }
        $offer = $offers[(string) ($input['id'] ?? '')] ?? null;
        if (!$offer) return null;
        foreach (['type' => 'type', 'origin' => 'origin', 'destination' => 'destination', 'amount' => 'amount', 'reward' => 'reward'] as $field => $key) {
            if (array_key_exists($field, $input) && (string) $input[$field] !== (string) $offer[$key]) return null;
        }
        return $offer;
    }

    private static function shipAt(PDO $pdo, int $userId, string $bodyId, bool $lock = false, int $maxDistance = 1800): ?array
    {
        $offerBody = self::body($bodyId);
        if (!$offerBody) return null;
        $lockClause = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare("SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.fuel_units,s.cargo_capacity_kg,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0) AS equipment_weight FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND sc.ship_id IS NULL) OR sc.copilot_id=?) AND s.is_active=1 AND s.hull_hp>0 LIMIT 1" . $lockClause);
        $query->execute([$userId, $userId, $userId]);
        $ship = $query->fetch(PDO::FETCH_ASSOC);
        if (!$ship || hypot((float) $ship['pos_x'] - (float) $offerBody['x'], (float) $ship['pos_z'] - (float) $offerBody['z']) > $maxDistance) return null;
        return $ship;
    }

    private static function hasCapacity(array $ship, int $additionalWeight): bool
    {
        $loaded = (int) $ship['iron_kg'] + (int) $ship['nickel_kg'] + (int) $ship['cobalt_kg'] + (int) $ship['ice_kg']
            + (int) $ship['equipment_weight'] + (int) ceil((float) $ship['fuel_units'] * 0.5);
        return $loaded + $additionalWeight <= (int) $ship['cargo_capacity_kg'];
    }

    private static function body(string $id): ?array
    {
        static $bodies = null;
        if ($bodies === null) {
            $catalog = self::catalog();
            if (!$catalog) return null;
            foreach ($catalog['bodies'] as $body) $bodies[$body['id']] = $body;
        }
        return $bodies[$id] ?? null;
    }

    private static function catalog(): ?array
    {
        static $catalog = null;
        if ($catalog === null) {
            $loaded = require_once __DIR__ . '/../../world-catalog.php';
            if (is_array($loaded)) $catalog = $loaded;
        }
        return $catalog;
    }

    private static function contract(PDO $pdo, int $userId, string $missionId, bool $lock = false): ?array
    {
        $lockClause = $lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT * FROM mission_contract_state WHERE user_id=? AND mission_id=?' . $lockClause);
        $query->execute([$userId, $missionId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function lockUser(PDO $pdo, int $userId): void
    {
        $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT id FROM users WHERE id=?' . $lockClause);
        $query->execute([$userId]);
    }

    private static function mission(array $contract): array
    {
        $offer = self::offer(['id' => $contract['mission_id']]);
        return ['id' => $contract['mission_id'], 'type' => $contract['mission_type'], 'origin' => $contract['origin_id'], 'destination' => $contract['destination_id'], 'amount' => (int) $contract['amount'], 'reward' => (int) $contract['reward_credits'], 'delivered' => (int) $contract['delivered_count'], 'onboard' => (int) $contract['onboard_count'], 'paid' => (int) ($contract['paid_credits'] ?? 0), 'phase' => $contract['phase'], 'material' => $offer['type'] === 'material' && strpos($offer['id'], '-ammo-') !== false ? 'munição' : ($offer['type'] === 'material' ? 'minério de ferro' : ''), 'acceptedAt' => (string) ($contract['created_at'] ?? '')];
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
