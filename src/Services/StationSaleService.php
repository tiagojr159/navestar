<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class StationSaleService
{
    private const RESOURCE_COLUMNS = [
        'iron' => 'iron_kg',
        'nickel' => 'nickel_kg',
        'cobalt' => 'cobalt_kg',
        'ice' => 'ice_kg',
    ];

    /** @return array{body:array<string,mixed>,status:int} */
    public static function sell(PDO $pdo, int $userId, array $input, ?string $stationOverride = null): array
    {
        $stationCode = strtolower(trim((string) ($stationOverride ?? ($input['station'] ?? ''))));
        $resource = (string) ($input['resource'] ?? '');
        $source = (string) ($input['source'] ?? 'ship');
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_INT);
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)
            || !isset(self::RESOURCE_COLUMNS[$resource])
            || !in_array($source, ['ship', 'bank'], true)
            || $amount === false || $amount < 1 || $amount > 1000000) {
            return self::response(['error' => 'Estação, minério, quantidade ou origem inválida.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,code,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if ($resource === 'ice') {
            $pdo->prepare("INSERT IGNORE INTO mineral_catalog (code,name,unit_price_credits,is_available) VALUES ('ice','Gelo',5,1)")->execute();
        }
        $priceQuery = $pdo->prepare('SELECT name,unit_price_credits FROM mineral_catalog WHERE code=? AND is_available=1');
        $priceQuery->execute([$resource]);
        $mineral = $priceQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || !$mineral) return self::response(['error' => 'Estação ou minério indisponível para venda.'], 404);
        if ((int) $station['hull_hp'] < 1) return self::response(['error' => 'Terminal offline: estação desativada.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,iron_kg,nickel_kg,cobalt_kg,ice_kg FROM ships WHERE user_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) {
                return self::failure($pdo, ['error' => 'Sua nave não está operacional.'], 409);
            }
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se até 2.200 km para negociar.'], 409);
            }

            $column = self::RESOURCE_COLUMNS[$resource];
            $bankId = 0;
            if ($source === 'ship') {
                if ((int) $ship[$column] < $amount) {
                    return self::failure($pdo, ['error' => 'A nave não possui essa quantidade do minério.'], 409);
                }
                $pdo->prepare('UPDATE ships SET ' . $column . '=' . $column . '-? WHERE id=?')->execute([$amount, (int) $ship['id']]);
            } else {
                $pdo->prepare('INSERT IGNORE INTO station_bank_accounts (user_id,station_id) VALUES (?,?)')->execute([$userId, (int) $station['id']]);
                $bankQuery = $pdo->prepare('SELECT id FROM station_bank_accounts WHERE user_id=? AND station_id=? FOR UPDATE');
                $bankQuery->execute([$userId, (int) $station['id']]);
                $bankId = (int) $bankQuery->fetchColumn();
                $itemQuery = $pdo->prepare('SELECT quantity FROM station_bank_items WHERE bank_id=? AND item_code=? FOR UPDATE');
                $itemQuery->execute([$bankId, $resource]);
                if ((int) $itemQuery->fetchColumn() < $amount) {
                    return self::failure($pdo, ['error' => 'O cofre desta estação não possui essa quantidade.'], 409);
                }
                $pdo->prepare('UPDATE station_bank_items SET quantity=quantity-? WHERE bank_id=? AND item_code=?')->execute([$amount, $bankId, $resource]);
            }

            $unitPrice = intdiv((int) $mineral['unit_price_credits'], 2);
            $total = $unitPrice * $amount;
            $pdo->prepare('UPDATE users SET credits=credits+? WHERE id=?')->execute([$total, $userId]);
            $pdo->commit();

            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
            $walletQuery->execute([$userId]);
            $cargoQuery = $pdo->prepare('SELECT iron_kg,nickel_kg,cobalt_kg,ice_kg FROM ships WHERE id=?');
            $cargoQuery->execute([(int) $ship['id']]);
            $cargo = $cargoQuery->fetch(PDO::FETCH_ASSOC);
            $bankCredits = 0;
            $bankItems = [];
            if ($bankId) {
                $bankBalance = $pdo->prepare('SELECT credits FROM station_bank_accounts WHERE id=?');
                $bankBalance->execute([$bankId]);
                $bankCredits = (int) $bankBalance->fetchColumn();
                $bankItemRows = $pdo->prepare('SELECT item_code,quantity FROM station_bank_items WHERE bank_id=?');
                $bankItemRows->execute([$bankId]);
                foreach ($bankItemRows->fetchAll(PDO::FETCH_ASSOC) as $row) $bankItems[$row['item_code']] = (int) $row['quantity'];
            }

            return self::response([
                'ok' => true,
                'sold' => [
                    'resource' => $resource,
                    'source' => $source,
                    'quantity' => $amount,
                    'unitPrice' => $unitPrice,
                    'total' => $total,
                    'basePrice' => (int) $mineral['unit_price_credits'],
                    'rate' => 50,
                ],
                'station' => $station['name'],
                'credits' => (int) $walletQuery->fetchColumn(),
                'cargo' => [
                    'Ferro' => (int) $cargo['iron_kg'],
                    'Niquel' => (int) $cargo['nickel_kg'],
                    'Cobalto' => (int) $cargo['cobalt_kg'],
                    'Gelo' => (int) $cargo['ice_kg'],
                ],
                'bank' => ['credits' => $bankCredits, 'items' => $bankItems],
            ]);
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
