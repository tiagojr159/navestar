<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class AsteroidImpactService
{
    /** @return array{body:array<string,mixed>,status:int,impacted:bool,ship_id?:int} */
    public static function apply(PDO $pdo, int $userId, array $input, array $lastImpactByShip, ?int $now = null): array
    {
        $asteroidId = (string)($input['asteroid'] ?? '');
        if (!preg_match('/^asteroide_\d{3}$/', $asteroidId)) return self::result(['error' => 'Asteroide inválido.'], 400);

        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $query = $pdo->prepare('SELECT id,hull_hp,docked_station_id FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . $lock);
            $query->execute([$userId]);
            $ship = $query->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int)$ship['hull_hp'] < 1 || $ship['docked_station_id'] !== null) {
                return self::rollbackResult($pdo, ['error' => 'Nave indisponível para receber impacto.'], 409);
            }

            $shipId = (int)$ship['id'];
            $lastImpactAt = (int)($lastImpactByShip[$shipId] ?? 0);
            if (($now ?? time()) - $lastImpactAt < 2) {
                $pdo->rollBack();
                return ['body' => ['hull' => (int)$ship['hull_hp'], 'cooldown' => true], 'status' => 200, 'impacted' => false, 'ship_id' => $shipId];
            }
            $hull = max(0, (int)$ship['hull_hp'] - 8);
            $pdo->prepare('UPDATE ships SET hull_hp=?,speed=0 WHERE id=?')->execute([$hull, $shipId]);
            $pdo->commit();
            return ['body' => ['ok' => true, 'hull' => $hull, 'damage' => 8, 'destroyed' => $hull === 0], 'status' => 200, 'impacted' => true, 'ship_id' => $shipId];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function rollbackResult(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::result($body, $status);
    }

    private static function result(array $body, int $status): array { return ['body' => $body, 'status' => $status, 'impacted' => false]; }
}
