<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class StationRepairService
{
    private const COST = 40;
    private const REPAIR_LIMIT = 25;
    private const HULL_LIMITS = ['attack' => 180, 'freighter' => 170];

    /** @return array{body:array<string,mixed>,status:int} */
    public static function repair(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)) {
            return self::response(['error' => 'Estação inválida.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) {
            return self::response(['error' => 'Estação indisponível para reparo.'], 409);
        }

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,ship_class FROM ships WHERE user_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) {
                return self::failure($pdo, ['error' => 'Sua nave precisa estar operacional para reparo.'], 409);
            }

            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se até 2.200 km para reparar.'], 409);
            }

            $maxHull = self::HULL_LIMITS[(string) $ship['ship_class']] ?? 100;
            $hull = (int) $ship['hull_hp'];
            if ($hull >= $maxHull) return self::failure($pdo, ['error' => 'O casco já está íntegro.'], 409);

            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=? FOR UPDATE');
            $walletQuery->execute([$userId]);
            $credits = (int) $walletQuery->fetchColumn();
            if ($credits < self::COST) return self::failure($pdo, ['error' => 'O kit de reparo custa 40 CR.'], 409);

            $repaired = min(self::REPAIR_LIMIT, $maxHull - $hull);
            $hull += $repaired;
            $pdo->prepare('UPDATE ships SET hull_hp=? WHERE id=?')->execute([$hull, (int) $ship['id']]);
            $pdo->prepare('UPDATE users SET credits=credits-? WHERE id=?')->execute([self::COST, $userId]);
            $pdo->commit();

            $balanceQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
            $balanceQuery->execute([$userId]);
            return self::response([
                'ok' => true,
                'hull' => $hull,
                'repaired' => $repaired,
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
