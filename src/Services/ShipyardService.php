<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class ShipyardService
{
    private const CATALOG = [
        'freighter' => ['name' => 'Atlas Hauler', 'price' => 220000, 'cargo' => 12000, 'fuel' => 1800, 'hull' => 170],
        'attack' => ['name' => 'Viper Interceptor', 'price' => 380000, 'cargo' => 1500, 'fuel' => 1000, 'hull' => 180],
    ];

    /** @return array{body:array<string,mixed>,status:int} */
    public static function fleet(PDO $pdo, int $userId, string $stationCode): array
    {
        $stationCode = strtolower(trim($stationCode));
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)) {
            return self::response(['error' => 'Estacao invalida.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) {
            return self::response(['error' => 'Estacao indisponível.'], 409);
        }

        $activeQuery = $pdo->prepare('SELECT id,pos_x,pos_z FROM ships WHERE user_id=? AND is_active=1 LIMIT 1');
        $activeQuery->execute([$userId]);
        $active = $activeQuery->fetch(PDO::FETCH_ASSOC);
        if (!$active || PlanarWorldPolicy::distance(
            ['x' => (float) $active['pos_x'], 'z' => (float) $active['pos_z']],
            ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
        ) > 2200) {
            return self::response(['error' => 'Aproxime-se da estacao para acessar o estaleiro.'], 409);
        }

        $fleetQuery = $pdo->prepare('SELECT id,ship_name,ship_class,cargo_capacity_kg,fuel_capacity_units,fuel_units,hull_hp,is_active,docked_station_id FROM ships WHERE user_id=? ORDER BY is_active DESC,id');
        $fleetQuery->execute([$userId]);
        $fleet = array_map(static fn(array $ship): array => [
            'id' => (int) $ship['id'],
            'name' => $ship['ship_name'],
            'model' => $ship['ship_class'],
            'cargoCapacity' => (int) $ship['cargo_capacity_kg'],
            'fuelCapacity' => (int) $ship['fuel_capacity_units'],
            'fuel' => (float) $ship['fuel_units'],
            'hull' => (int) $ship['hull_hp'],
            'active' => (bool) $ship['is_active'],
            'storedAt' => (int) ($ship['docked_station_id'] ?? 0),
            'availableHere' => (int) ($ship['docked_station_id'] ?? 0) === (int) $station['id'],
        ], $fleetQuery->fetchAll(PDO::FETCH_ASSOC));

        $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
        $walletQuery->execute([$userId]);
        return self::response(['ok' => true, 'station' => $station['name'], 'credits' => (int) $walletQuery->fetchColumn(), 'fleet' => $fleet]);
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function purchase(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        $model = (string) ($input['model'] ?? '');
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode) || !isset(self::CATALOG[$model])) {
            return self::response(['error' => 'Nave ou estação invalida.'], 400);
        }
        $stationQuery = $pdo->prepare('SELECT id,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) return self::response(['error' => 'Estacao indisponível para venda.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . self::lock($pdo));
            $shipQuery->execute([$userId]);
            $active = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$active || (int) $active['hull_hp'] < 1) {
                return self::failure($pdo, ['error' => 'A nave atual precisa estar operacional para trocar no estaleiro.'], 409);
            }
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $active['pos_x'], 'z' => (float) $active['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se da estação para comprar uma nave.'], 409);
            }
            $crewCheck = $pdo->prepare("SELECT 1 FROM ship_crew WHERE (captain_id=? OR copilot_id=?) AND status='active' LIMIT 1");
            $crewCheck->execute([$userId, $userId]);
            if ($crewCheck->fetchColumn()) return self::failure($pdo, ['error' => 'Encerre a tripulação antes de trocar de nave.'], 409);

            $spec = self::CATALOG[$model];
            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . self::lock($pdo));
            $walletQuery->execute([$userId]);
            $credits = (int) $walletQuery->fetchColumn();
            if ($credits < $spec['price']) {
                $missing = $spec['price'] - $credits;
                return self::failure($pdo, ['error' => 'Compra nao realizada. Saldo atual: ' . $credits . ' CR; faltam ' . $missing . ' CR.'], 409);
            }

            $pdo->prepare('UPDATE ships SET is_active=0,docked_station_id=?,pos_x=?,pos_y=0,pos_z=?,speed=0 WHERE id=? AND user_id=?')
                ->execute([(int) $station['id'], (float) $station['pos_x'], (float) $station['pos_z'], (int) $active['id'], $userId]);
            $weaponCode = $model === 'attack' ? 'heavy_plasma_cannon' : 'pulse_cannon';
            $pdo->prepare('INSERT INTO ships (user_id,ship_name,ship_class,cargo_capacity_kg,fuel_capacity_units,pos_x,pos_y,pos_z,hull_hp,fuel_units,selected_weapon_code,is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,1)')
                ->execute([$userId, $spec['name'], $model, $spec['cargo'], $spec['fuel'], (float) $station['pos_x'], 0, (float) $station['pos_z'], $spec['hull'], $spec['fuel'], $weaponCode]);
            $newShipId = (int) $pdo->lastInsertId();

            if ($model === 'attack') {
                $weaponQuery = $pdo->prepare("SELECT id FROM equipment WHERE code='heavy_plasma_cannon' AND is_available=1 LIMIT 1");
                $weaponQuery->execute();
                $weaponId = (int) $weaponQuery->fetchColumn();
                if (!$weaponId) return self::failure($pdo, ['error' => 'Canhao padrao indisponivel no catalogo.'], 503);
                $pdo->prepare('INSERT INTO ship_equipment (ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES (?,?,1,90,1)')->execute([$newShipId, $weaponId]);
            }

            $pdo->prepare('UPDATE users SET credits=credits-? WHERE id=?')->execute([$spec['price'], $userId]);
            $pdo->commit();
            return self::response(['ok' => true, 'shipId' => $newShipId, 'model' => $model, 'name' => $spec['name'], 'price' => $spec['price'], 'credits' => $credits - $spec['price']]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function activate(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        $shipId = (int) ($input['ship_id'] ?? 0);
        $stationQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1 || $shipId < 1) {
            return self::response(['error' => 'Estacao ou nave indisponivel.'], 409);
        }

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,docked_station_id FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . self::lock($pdo));
            $shipQuery->execute([$userId]);
            $active = $shipQuery->fetch(PDO::FETCH_ASSOC);
            $storedQuery = $pdo->prepare('SELECT id FROM ships WHERE id=? AND user_id=? AND is_active=0 AND docked_station_id=?' . self::lock($pdo));
            $storedQuery->execute([$shipId, $userId, (int) $station['id']]);
            $stored = $storedQuery->fetchColumn();
            if (!$active || !$stored || PlanarWorldPolicy::distance(
                ['x' => (float) $active['pos_x'], 'z' => (float) $active['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Nave guardada nao encontrada neste estaleiro ou nave atual fora de alcance.'], 409);
            }

            $crewCheck = $pdo->prepare("SELECT 1 FROM ship_crew WHERE ship_id=? AND status='active' LIMIT 1");
            $crewCheck->execute([(int) $active['id']]);
            if ($crewCheck->fetchColumn()) return self::failure($pdo, ['error' => 'Encerre a tripulação antes de trocar de nave.'], 409);

            $pdo->prepare('UPDATE ships SET is_active=0,docked_station_id=?,pos_x=?,pos_y=0,pos_z=?,speed=0 WHERE id=?')
                ->execute([(int) $station['id'], (float) $station['pos_x'], (float) $station['pos_z'], (int) $active['id']]);
            $pdo->prepare('UPDATE ships SET is_active=1,docked_station_id=NULL,pos_x=?,pos_y=0,pos_z=?,speed=0 WHERE id=? AND user_id=?')
                ->execute([(float) $station['pos_x'], (float) $station['pos_z'], $shipId, $userId]);
            $pdo->prepare("UPDATE station_trades SET status='cancelled' WHERE status='open' AND (player_a_id=? OR player_b_id=?)")->execute([$userId, $userId]);
            $pdo->prepare("DELETE FROM station_occupants WHERE user_id=? AND mode='station'")->execute([$userId]);
            $pdo->commit();
            return self::response(['ok' => true, 'shipId' => $shipId]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    private static function response(array $body, int $status = 200): array
    {
        return ['body' => $body, 'status' => $status];
    }

    private static function lock(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::response($body, $status);
    }
}
