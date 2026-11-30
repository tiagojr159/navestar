<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class StationFuelService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function refuel(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_INT);
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode) || $amount === false || $amount < 1 || $amount > 1000) {
            return self::response(['error' => 'Estação ou quantidade de combustível inválida.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) {
            return self::response(['error' => 'Estação indisponível para abastecimento.'], 409);
        }

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,fuel_units,fuel_capacity_units FROM ships WHERE user_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) {
                return self::failure($pdo, ['error' => 'Sua nave não está operacional.'], 409);
            }

            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se até 2.200 km para abastecer.'], 409);
            }

            $quantity = min((float) $amount, max(0, (int) $ship['fuel_capacity_units'] - (float) $ship['fuel_units']));
            if ($quantity <= 0) return self::failure($pdo, ['error' => 'O tanque já está cheio.'], 409);

            $cost = (int) ceil($quantity / 10);
            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=? FOR UPDATE');
            $walletQuery->execute([$userId]);
            $credits = (int) $walletQuery->fetchColumn();
            if ($credits < $cost) return self::failure($pdo, ['error' => 'Créditos insuficientes. Cada 10 unidades custam 1 CR.'], 409);

            $pdo->prepare('UPDATE ships SET fuel_units=LEAST(fuel_capacity_units,fuel_units+?) WHERE id=?')
                ->execute([$quantity, (int) $ship['id']]);
            $pdo->prepare('UPDATE users SET credits=credits-? WHERE id=?')->execute([$cost, $userId]);
            $pdo->commit();

            $fuelQuery = $pdo->prepare('SELECT fuel_units FROM ships WHERE id=?');
            $fuelQuery->execute([(int) $ship['id']]);
            $balanceQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
            $balanceQuery->execute([$userId]);

            return self::response([
                'ok' => true,
                'station' => $station['name'],
                'purchased' => $quantity,
                'cost' => $cost,
                'fuel' => (float) $fuelQuery->fetchColumn(),
                'fuelCapacity' => (int) $ship['fuel_capacity_units'],
                'credits' => (int) $balanceQuery->fetchColumn(),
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
