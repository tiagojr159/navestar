<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

require_once dirname(__DIR__, 2) . '/src/Policies/PlanarWorldPolicy.php';

final class IceMiningService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function mineAsteroid(PDO $pdo, int $userId, array $input): array
    {
        $code = (string)($input['code'] ?? '');
        if (!preg_match('/^ice_(\d{3})$/', $code, $match) || (int)$match[1] < 1 || (int)$match[1] > ICE_ASTEROID_COUNT) {
            return self::result(['error' => 'Asteroide de gelo invalido.'], 400);
        }
        $position = \iceAsteroidPosition((int)$match[1]);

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
            $asteroidQuery = $pdo->prepare('SELECT ice_kg,is_depleted FROM asteroids WHERE code=? AND is_visible=1' . $lock);
            $asteroidQuery->execute([$code]);
            $asteroid = $asteroidQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || !$asteroid || (int)$ship['hull_hp'] < 1 || $ship['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'Nave ou asteroide de gelo indisponivel.'], 409);
            }
            $distance = PlanarWorldPolicy::distance(
                ['x' => (float)$ship['pos_x'], 'z' => (float)$ship['pos_z']],
                $position,
            );
            if ($distance > 1800) return self::failure($pdo, ['error' => 'Aproxime-se ate 1.800 km para extrair gelo.'], 409);
            if ((int)$asteroid['is_depleted'] || (int)$asteroid['ice_kg'] < 1) {
                return self::failure($pdo, ['error' => 'O gelo deste asteroide ja foi coletado.'], 409);
            }

            $free = self::freeCargo($ship, (int)$ship['equipment_weight']);
            $gained = min($free, (int)$asteroid['ice_kg'], random_int(120, 320));
            if ($gained < 1) return self::failure($pdo, ['error' => 'Compartimento de carga cheio.'], 409);
            $depleted = (int)$asteroid['ice_kg'] <= $gained;
            $pdo->prepare('UPDATE asteroids SET ice_kg=ice_kg-?,is_depleted=? WHERE code=?')->execute([$gained, (int)$depleted, $code]);
            $pdo->prepare('UPDATE ships SET ice_kg=ice_kg+? WHERE id=?')->execute([$gained, (int)$ship['id']]);
            $pdo->commit();

            return self::result([
                'ok' => true,
                'gained' => $gained,
                'cargo' => [
                    'Ferro' => (int)$ship['iron_kg'],
                    'Niquel' => (int)$ship['nickel_kg'],
                    'Cobalto' => (int)$ship['cobalt_kg'],
                    'Gelo' => (int)$ship['ice_kg'] + $gained,
                ],
                'remainingIce' => (int)$asteroid['ice_kg'] - $gained,
                'depleted' => $depleted,
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function mineMoon(PDO $pdo, int $userId, array $input): array
    {
        $bodyCode = (string)($input['body_code'] ?? '');
        if (!in_array($bodyCode, ICE_SOURCE_MOONS, true)) {
            return self::result(['error' => 'Esta lua nao possui uma reserva acessivel de gelo.'], 403);
        }
        if (function_exists('worldGenerateAsteroids')) {
            global $bodies;
            $catalog = ['bodies' => $bodies ?? []];
        } else {
            $catalog = require dirname(__DIR__, 2) . '/world-catalog.php';
        }
        $body = null;
        foreach ($catalog['bodies'] as $candidate) {
            if ($candidate['id'] === $bodyCode && ($candidate['iceSource'] ?? false)) { $body = $candidate; break; }
        }
        if (!$body) return self::result(['error' => 'Lua gelada nao encontrada no catalogo.'], 404);
        \ensureMoonIceReserves($pdo);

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
            $reserveQuery = $pdo->prepare('SELECT ice_kg FROM celestial_resources WHERE body_code=?' . $lock);
            $reserveQuery->execute([$bodyCode]);
            $reserve = $reserveQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || !$reserve || (int)$ship['hull_hp'] < 1 || $ship['docked_station_id'] !== null) {
                return self::failure($pdo, ['error' => 'Nave ou lua indisponivel para extracao.'], 409);
            }
            $distance = PlanarWorldPolicy::distance(
                ['x' => (float)$ship['pos_x'], 'z' => (float)$ship['pos_z']],
                ['x' => (float)$body['x'], 'z' => (float)$body['z']],
            );
            if ($distance > 1800) return self::failure($pdo, ['error' => 'Aproxime-se ate 1.800 km da lua para extrair gelo.'], 409);

            $free = self::freeCargo($ship, (int)$ship['equipment_weight']);
            $gained = min($free, (int)$reserve['ice_kg'], random_int(120, 320));
            if ($gained < 1) return self::failure($pdo, ['error' => 'Compartimento cheio ou reserva lunar esgotada.'], 409);
            $pdo->prepare('UPDATE celestial_resources SET ice_kg=ice_kg-? WHERE body_code=?')->execute([$gained, $bodyCode]);
            $pdo->prepare('UPDATE ships SET ice_kg=ice_kg+? WHERE id=?')->execute([$gained, (int)$ship['id']]);
            $pdo->commit();

            return self::result([
                'ok' => true,
                'gained' => $gained,
                'body' => $body['name'],
                'cargo' => [
                    'Ferro' => (int)$ship['iron_kg'],
                    'Niquel' => (int)$ship['nickel_kg'],
                    'Cobalto' => (int)$ship['cobalt_kg'],
                    'Gelo' => (int)$ship['ice_kg'] + $gained,
                ],
                'remainingIce' => (int)$reserve['ice_kg'] - $gained,
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function freeCargo(array $ship, int $equipmentWeight): int
    {
        $cargo = (int)$ship['iron_kg'] + (int)$ship['nickel_kg'] + (int)$ship['cobalt_kg'] + (int)$ship['ice_kg'];
        return max(0, (int)$ship['cargo_capacity_kg'] - $cargo - $equipmentWeight - (int)ceil((float)$ship['fuel_units'] * .5));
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
