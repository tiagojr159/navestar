<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class StationTradeService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function start(PDO $pdo, int $userId, int $targetId): array
    {
        if ($targetId < 1 || $targetId === $userId) return self::response(['error' => 'Selecione outro piloto.'], 400);
        try {
            $pdo->beginTransaction();
            $fresh = self::driver($pdo) === 'mysql'
                ? 'u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND)'
                : "u.last_seen_at>=datetime('now','-20 seconds')";
            $people = $pdo->prepare(
                "SELECT so.user_id,so.station_id FROM station_occupants so JOIN users u ON u.id=so.user_id " .
                "WHERE so.user_id IN (?,?) AND so.mode='station' AND u.is_active=1 AND $fresh ORDER BY so.user_id" . self::lock($pdo)
            );
            $people->execute([$userId, $targetId]);
            $present = $people->fetchAll(PDO::FETCH_ASSOC);
            if (count($present) !== 2 || (int) $present[0]['station_id'] !== (int) $present[1]['station_id']) {
                return self::failure($pdo, ['error' => 'Os dois pilotos precisam estar na mesma estacao.'], 409);
            }
            $stationId = (int) $present[0]['station_id'];
            $stationLock = $pdo->prepare('SELECT id FROM space_stations WHERE id=?' . self::lock($pdo));
            $stationLock->execute([$stationId]);
            if (!$stationLock->fetchColumn()) return self::failure($pdo, ['error' => 'Estacao indisponivel.'], 409);

            $existing = $pdo->prepare("SELECT id FROM station_trades WHERE status='open' AND station_id=? AND ((player_a_id=? AND player_b_id=?) OR (player_a_id=? AND player_b_id=?)) ORDER BY id DESC LIMIT 1");
            $existing->execute([$stationId, $userId, $targetId, $targetId, $userId]);
            $tradeId = (int) $existing->fetchColumn();
            if (!$tradeId) {
                $empty = json_encode(['credits' => 0, 'iron' => 0, 'nickel' => 0, 'cobalt' => 0]);
                $insert = $pdo->prepare('INSERT INTO station_trades(station_id,player_a_id,player_b_id,offer_a,offer_b) VALUES(?,?,?,?,?)');
                $insert->execute([$stationId, $userId, $targetId, $empty, $empty]);
                $tradeId = (int) $pdo->lastInsertId();
            }
            $pdo->commit();
            return self::response(['ok' => true, 'trade_id' => $tradeId]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function list(PDO $pdo, int $userId): array
    {
        $recent = self::driver($pdo) === 'mysql'
            ? 't.updated_at>=DATE_SUB(NOW(),INTERVAL 30 MINUTE)'
            : "t.updated_at>=datetime('now','-30 minutes')";
        $query = $pdo->prepare(
            "SELECT t.id,t.player_a_id,t.player_b_id,t.offer_a,t.offer_b,t.locked_a,t.locked_b,t.status,ua.username AS player_a_name,ub.username AS player_b_name " .
            "FROM station_trades t JOIN users ua ON ua.id=t.player_a_id JOIN users ub ON ub.id=t.player_b_id " .
            "JOIN station_occupants self ON self.user_id=? AND self.station_id=t.station_id AND self.mode='station' " .
            "JOIN station_occupants other ON other.user_id=CASE WHEN t.player_a_id=? THEN t.player_b_id ELSE t.player_a_id END AND other.station_id=t.station_id AND other.mode='station' " .
            "WHERE t.status='open' AND (t.player_a_id=? OR t.player_b_id=?) AND $recent ORDER BY t.updated_at DESC LIMIT 8"
        );
        $query->execute([$userId, $userId, $userId, $userId]);
        $trades = array_map(static function (array $row) use ($userId): array {
            $isA = (int) $row['player_a_id'] === $userId;
            return [
                'id' => (int) $row['id'],
                'partnerId' => $isA ? (int) $row['player_b_id'] : (int) $row['player_a_id'],
                'partner' => $isA ? $row['player_b_name'] : $row['player_a_name'],
                'myOffer' => json_decode($isA ? $row['offer_a'] : $row['offer_b'], true) ?: [],
                'theirOffer' => json_decode($isA ? $row['offer_b'] : $row['offer_a'], true) ?: [],
                'myLocked' => (bool) ($isA ? $row['locked_a'] : $row['locked_b']),
                'theirLocked' => (bool) ($isA ? $row['locked_b'] : $row['locked_a']),
                'status' => $row['status'],
            ];
        }, $query->fetchAll(PDO::FETCH_ASSOC));
        return self::response(['trades' => $trades]);
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function handle(PDO $pdo, int $userId, string $action, int $tradeId, array $input = []): array
    {
        if ($tradeId < 1) return self::response(['error' => 'Troca invalida.'], 400);
        try {
            $pdo->beginTransaction();
            $tradeQuery = $pdo->prepare('SELECT * FROM station_trades WHERE id=?' . self::lock($pdo));
            $tradeQuery->execute([$tradeId]);
            $trade = $tradeQuery->fetch(PDO::FETCH_ASSOC);
            if (!$trade || !in_array($userId, [(int) $trade['player_a_id'], (int) $trade['player_b_id']], true)) {
                return self::failure($pdo, ['error' => 'Troca nao encontrada para esta conta.'], 404);
            }

            $isA = (int) $trade['player_a_id'] === $userId;
            $ownOffer = $isA ? 'offer_a' : 'offer_b';
            $ownLock = $isA ? 'locked_a' : 'locked_b';
            $otherLock = $isA ? 'locked_b' : 'locked_a';
            $otherOffer = $isA ? 'offer_b' : 'offer_a';
            $balanceQuery = $pdo->prepare('SELECT u.credits,s.iron_kg,s.nickel_kg,s.cobalt_kg FROM users u LEFT JOIN ships s ON s.user_id=u.id AND s.is_active=1 AND s.docked_station_id=? WHERE u.id=? LIMIT 1');
            $balanceQuery->execute([(int) $trade['station_id'], $userId]);
            $balance = $balanceQuery->fetch(PDO::FETCH_ASSOC) ?: [];
            $available = ['credits' => (int) ($balance['credits'] ?? 0), 'iron' => (int) ($balance['iron_kg'] ?? 0), 'nickel' => (int) ($balance['nickel_kg'] ?? 0), 'cobalt' => (int) ($balance['cobalt_kg'] ?? 0)];

            if ($trade['status'] === 'open' && in_array($action, ['station-trade-update', 'station-trade-lock'], true)) {
                $fresh = self::driver($pdo) === 'mysql'
                    ? 'u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND)'
                    : "u.last_seen_at>=datetime('now','-20 seconds')";
                $presentQuery = $pdo->prepare("SELECT so.user_id FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.user_id IN (?,?) AND so.station_id=? AND so.mode='station' AND u.is_active=1 AND $fresh");
                $presentQuery->execute([(int) $trade['player_a_id'], (int) $trade['player_b_id'], (int) $trade['station_id']]);
                if (count($presentQuery->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
                    return self::failure($pdo, ['error' => 'As ofertas so podem ser editadas ou travadas com os dois jogadores na mesma estacao.'], 409);
                }
            }

            if ($action === 'station-trade-cancel') {
                if ($trade['status'] === 'open') $pdo->prepare("UPDATE station_trades SET status='cancelled' WHERE id=? AND status='open'")->execute([$tradeId]);
                $pdo->commit();
                return self::response(['ok' => true, 'status' => $trade['status'] === 'open' ? 'cancelled' : $trade['status']]);
            }
            if ($trade['status'] !== 'open') {
                $pdo->commit();
                return self::response(['ok' => true, 'status' => $trade['status'], 'myOffer' => json_decode($trade[$ownOffer], true), 'theirOffer' => json_decode($trade[$otherOffer], true), 'myLocked' => (bool) $trade[$ownLock], 'theirLocked' => (bool) $trade[$otherLock]]);
            }

            if ($action === 'station-trade-update') {
                if ((int) $trade[$ownLock] === 1) return self::failure($pdo, ['error' => 'Destrave sua oferta antes de altera-la.'], 409);
                $offer = self::normalizeOffer($input['offer'] ?? null);
                if ($offer === null) return self::failure($pdo, ['error' => 'A oferta deve conter quantidades inteiras nao negativas.'], 400);
                $pdo->prepare('UPDATE station_trades SET ' . $ownOffer . '=?,locked_a=0,locked_b=0 WHERE id=?')->execute([json_encode($offer), $tradeId]);
                $pdo->commit();
                return self::response(['ok' => true, 'offer' => $offer, 'locked' => false]);
            }

            if ($action === 'station-trade-lock') {
                $lockValue = !empty($input['locked']) ? 1 : 0;
                $pdo->prepare('UPDATE station_trades SET ' . $ownLock . '=? WHERE id=?')->execute([$lockValue, $tradeId]);
                $tradeQuery->execute([$tradeId]);
                $trade = $tradeQuery->fetch(PDO::FETCH_ASSOC);
                if ((int) $trade['locked_a'] !== 1 || (int) $trade['locked_b'] !== 1) {
                    $pdo->commit();
                    return self::response(['ok' => true, 'status' => 'open', 'myLocked' => (bool) $trade[$ownLock], 'theirLocked' => (bool) $trade[$otherLock]]);
                }
                return self::complete($pdo, $trade, $tradeId);
            }

            $partnerQuery = $pdo->prepare('SELECT username FROM users WHERE id=?');
            $partnerQuery->execute([$isA ? (int) $trade['player_b_id'] : (int) $trade['player_a_id']]);
            $partnerName = (string) $partnerQuery->fetchColumn();
            $pdo->commit();
            return self::response(['ok' => true, 'status' => $trade['status'], 'partner' => $partnerName, 'myOffer' => json_decode($trade[$ownOffer], true), 'theirOffer' => json_decode($trade[$otherOffer], true), 'myAvailable' => $available, 'myLocked' => (bool) $trade[$ownLock], 'theirLocked' => (bool) $trade[$otherLock]]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function complete(PDO $pdo, array $trade, int $tradeId): array
    {
        $occupants = $pdo->prepare("SELECT user_id,station_id FROM station_occupants WHERE user_id IN (?,?) AND mode='station' ORDER BY user_id" . self::lock($pdo));
        $occupants->execute([(int) $trade['player_a_id'], (int) $trade['player_b_id']]);
        $present = $occupants->fetchAll(PDO::FETCH_ASSOC);
        if (count($present) !== 2 || (int) $present[0]['station_id'] !== (int) $trade['station_id'] || (int) $present[1]['station_id'] !== (int) $trade['station_id']) {
            return self::failure($pdo, ['error' => 'Ambos precisam continuar na estacao para concluir a troca.'], 409);
        }
        $offerA = json_decode($trade['offer_a'], true) ?: [];
        $offerB = json_decode($trade['offer_b'], true) ?: [];
        if (array_sum($offerA) + array_sum($offerB) < 1) return self::failure($pdo, ['error' => 'Incluam ao menos um credito ou mineral antes de travar a troca.'], 409);

        $participants = [(int) $trade['player_a_id'], (int) $trade['player_b_id']];
        sort($participants, SORT_NUMERIC);
        $wallets = [];
        $ships = [];
        foreach ($participants as $participant) {
            $wallet = $pdo->prepare('SELECT credits FROM users WHERE id=?' . self::lock($pdo));
            $wallet->execute([$participant]);
            $wallets[$participant] = (int) $wallet->fetchColumn();
            $ship = $pdo->prepare('SELECT id,cargo_capacity_kg,fuel_units,iron_kg,nickel_kg,cobalt_kg,ice_kg FROM ships WHERE user_id=? AND is_active=1 AND docked_station_id=? AND hull_hp>0 LIMIT 1' . self::lock($pdo));
            $ship->execute([$participant, (int) $trade['station_id']]);
            $ships[$participant] = $ship->fetch(PDO::FETCH_ASSOC);
            if (!$ships[$participant]) return self::failure($pdo, ['error' => 'Cada piloto precisa de uma nave operacional nesta estacao.'], 409);
        }

        $mineralColumns = ['iron' => 'iron_kg', 'nickel' => 'nickel_kg', 'cobalt' => 'cobalt_kg'];
        foreach ($participants as $participant) {
            $isA = $participant === (int) $trade['player_a_id'];
            $offered = $isA ? $offerA : $offerB;
            $received = $isA ? $offerB : $offerA;
            $ship = $ships[$participant];
            if ($wallets[$participant] < (int) ($offered['credits'] ?? 0)) return self::failure($pdo, ['error' => 'Um piloto nao tem os creditos oferecidos.'], 409);
            foreach ($mineralColumns as $key => $column) {
                if ((int) $ship[$column] < (int) ($offered[$key] ?? 0)) return self::failure($pdo, ['error' => 'Um piloto nao tem o minerio oferecido. Atualizem a proposta.'], 409);
            }
            $load = (int) $ship['iron_kg'] + (int) $ship['nickel_kg'] + (int) $ship['cobalt_kg'] + (int) $ship['ice_kg'];
            $outgoing = (int) ($offered['iron'] ?? 0) + (int) ($offered['nickel'] ?? 0) + (int) ($offered['cobalt'] ?? 0);
            $incoming = (int) ($received['iron'] ?? 0) + (int) ($received['nickel'] ?? 0) + (int) ($received['cobalt'] ?? 0);
            $weight = $pdo->prepare('SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0');
            $weight->execute([(int) $ship['id']]);
            $fixedLoad = (int) $weight->fetchColumn() + (int) ceil((float) $ship['fuel_units'] * 0.5);
            if ($load - $outgoing + $incoming + $fixedLoad > (int) $ship['cargo_capacity_kg']) {
                return self::failure($pdo, ['error' => 'A carga recebida ultrapassa o espaco livre da nave.'], 409);
            }
        }

        foreach ($participants as $participant) {
            $isA = $participant === (int) $trade['player_a_id'];
            $offered = $isA ? $offerA : $offerB;
            $received = $isA ? $offerB : $offerA;
            $ship = $ships[$participant];
            $pdo->prepare('UPDATE users SET credits=credits-?+? WHERE id=?')->execute([(int) $offered['credits'], (int) $received['credits'], $participant]);
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg-?+?,nickel_kg=nickel_kg-?+?,cobalt_kg=cobalt_kg-?+? WHERE id=?')->execute([
                (int) $offered['iron'], (int) $received['iron'], (int) $offered['nickel'], (int) $received['nickel'],
                (int) $offered['cobalt'], (int) $received['cobalt'], (int) $ship['id'],
            ]);
        }
        $pdo->prepare("UPDATE station_trades SET status='completed' WHERE id=? AND status='open'")->execute([$tradeId]);
        $pdo->commit();
        return self::response(['ok' => true, 'status' => 'completed', 'message' => 'Troca concluida. Creditos e minerais transferidos.']);
    }

    private static function normalizeOffer($value): ?array
    {
        if (!is_array($value)) return null;
        $offer = [];
        foreach (['credits', 'iron', 'nickel', 'cobalt'] as $field) {
            $amount = $value[$field] ?? 0;
            if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount < 0 || floor((float) $amount) !== (float) $amount) return null;
            $offer[$field] = min(1000000000, (int) $amount);
        }
        return $offer;
    }

    private static function driver(PDO $pdo): string
    {
        return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    private static function lock(PDO $pdo): string
    {
        return self::driver($pdo) === 'mysql' ? ' FOR UPDATE' : '';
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
