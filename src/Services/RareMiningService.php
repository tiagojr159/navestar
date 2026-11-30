<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

require_once dirname(__DIR__, 2) . '/src/Policies/PlanarWorldPolicy.php';

final class RareMiningService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function mine(PDO $pdo, int $userId, array $input, ?float $now = null): array
    {
        $code = (string)($input['code'] ?? '');
        if (!preg_match('/^rare_(\d{3})$/', $code, $match)
            || (int)$match[1] < 1 || (int)$match[1] > RARE_ASTEROID_COUNT) {
            return self::result(['error' => 'Asteroide raro invalido.'], 400);
        }

        $now ??= microtime(true);
        $number = (int)$match[1];
        $motion = rareAsteroidMotion($number, $now);
        if ($motion['moving']) {
            return self::result(['error' => 'O asteroide raro esta em transito de alta velocidade. Aguarde ele parar.'], 409);
        }

        try {
            $pdo->beginTransaction();
            $lock = self::lock($pdo);
            $shipQuery = $pdo->prepare(
                "SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.docked_station_id,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.cargo_capacity_kg,s.fuel_units,
                        (SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0) AS equipment_weight
                 FROM ships s LEFT JOIN ship_crew crew ON crew.ship_id=s.id AND crew.copilot_id=? AND crew.status='active'
                 WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR crew.ship_id=s.id)
                   AND s.is_active=1 LIMIT 1" . $lock
            );
            $shipQuery->execute([$userId, $userId, $userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            $asteroidQuery = $pdo->prepare('SELECT iron_kg,nickel_kg,cobalt_kg,is_depleted FROM asteroids WHERE code=? AND is_visible=1' . $lock);
            $asteroidQuery->execute([$code]);
            $asteroid = $asteroidQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || !$asteroid || (int)$ship['hull_hp'] < 1 || $ship['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'Nave ou asteroide indisponivel para mineracao.'], 409);
            }

            $motion = rareAsteroidMotion($number, $now);
            if ($motion['moving']) {
                return self::failure($pdo, ['error' => 'O asteroide raro iniciou o salto. Aguarde a proxima parada de dois minutos.'], 409);
            }
            $distance = PlanarWorldPolicy::distance(
                ['x' => (float)$ship['pos_x'], 'z' => (float)$ship['pos_z']],
                ['x' => $motion['x'], 'z' => $motion['z']],
            );
            if ($distance > 1800) return self::failure($pdo, ['error' => 'O asteroide saiu do alcance de mineracao.'], 409);

            $available = (int)$asteroid['iron_kg'] + (int)$asteroid['nickel_kg'] + (int)$asteroid['cobalt_kg'];
            if ((int)$asteroid['is_depleted'] || $available < 1) {
                return self::failure($pdo, ['error' => 'Este asteroide raro ja foi minerado por completo.'], 409);
            }
            $cargo = (int)$ship['iron_kg'] + (int)$ship['nickel_kg'] + (int)$ship['cobalt_kg'] + (int)$ship['ice_kg'];
            $free = max(0, (int)$ship['cargo_capacity_kg'] - $cargo - (int)$ship['equipment_weight'] - (int)ceil((float)$ship['fuel_units'] * .5));
            if ($free < 1) return self::failure($pdo, ['error' => 'Compartimento de carga cheio.'], 409);

            $iron = min($free, (int)$asteroid['iron_kg'], random_int(90, 210));
            $free -= $iron;
            $nickel = min($free, (int)$asteroid['nickel_kg'], random_int(15, 45));
            $free -= $nickel;
            $cobalt = min($free, (int)$asteroid['cobalt_kg'], random_int(5, 18));
            $depleted = ($available - $iron - $nickel - $cobalt) <= 0;

            $pdo->prepare('UPDATE asteroids SET iron_kg=iron_kg-?,nickel_kg=nickel_kg-?,cobalt_kg=cobalt_kg-?,is_depleted=? WHERE code=?')
                ->execute([$iron, $nickel, $cobalt, (int)$depleted, $code]);
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg+?,nickel_kg=nickel_kg+?,cobalt_kg=cobalt_kg+? WHERE id=?')
                ->execute([$iron, $nickel, $cobalt, (int)$ship['id']]);
            $remainingQuery = $pdo->prepare('SELECT iron_kg,nickel_kg,cobalt_kg FROM asteroids WHERE code=?');
            $remainingQuery->execute([$code]);
            $remaining = $remainingQuery->fetch(PDO::FETCH_ASSOC);
            $pdo->commit();

            return self::result([
                'ok' => true,
                'cargo' => [
                    'Ferro' => (int)$ship['iron_kg'] + $iron,
                    'Niquel' => (int)$ship['nickel_kg'] + $nickel,
                    'Cobalto' => (int)$ship['cobalt_kg'] + $cobalt,
                ],
                'gained' => ['Ferro' => $iron, 'Niquel' => $nickel, 'Cobalto' => $cobalt],
                'remaining' => [
                    'Ferro' => (int)$remaining['iron_kg'],
                    'Niquel' => (int)$remaining['nickel_kg'],
                    'Cobalto' => (int)$remaining['cobalt_kg'],
                ],
                'depleted' => array_sum(array_map('intval', $remaining)) === 0,
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function lock(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::result($body, $status);
    }

    private static function result(array $body, int $status = 200): array
    {
        return ['body' => $body, 'status' => $status];
    }
}
