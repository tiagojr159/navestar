<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class StationWeaponService
{
    private const WEAPON_CODES = [
        'pulse' => 'pulse_cannon',
        'ion' => 'ion_cannon',
        'heavy' => 'heavy_plasma_cannon',
        'singularity' => 'singularity_cannon',
    ];

    /** @return array{body:array<string,mixed>,status:int} */
    public static function reload(PDO $pdo, int $userId, array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        if (!isset(self::WEAPON_CODES[$kind])) {
            return self::response(['error' => 'Selecione uma arma equipada.'], 400);
        }

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare("SELECT s.id,s.user_id,s.pos_x,s.pos_z,s.hull_hp FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR sc.ship_id=s.id) AND s.is_active=1 LIMIT 1" . self::lockClause($pdo));
            $shipQuery->execute([$userId, $userId, $userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);

            $stationQuery = $pdo->prepare('SELECT pos_x,pos_z FROM space_stations WHERE code=? AND is_active=1 AND hull_hp>0 LIMIT 1');
            $stationQuery->execute([(string) ($input['station'] ?? '')]);
            $station = $stationQuery->fetch(PDO::FETCH_ASSOC);

            if (!$ship || !$station || (int) $ship['hull_hp'] < 1 || PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se da estação para recarregar.'], 409);
            }

            $weaponQuery = $pdo->prepare("SELECT e.id,e.ammo_capacity,se.ammo_current FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND se.is_equipped=1 AND se.quantity>0 LIMIT 1" . self::lockClause($pdo));
            $weaponQuery->execute([(int) $ship['id'], self::WEAPON_CODES[$kind]]);
            $weapon = $weaponQuery->fetch(PDO::FETCH_ASSOC);
            if (!$weapon) return self::failure($pdo, ['error' => 'Arma não equipada.'], 409);

            $loaded = min(30, max(0, (int) $weapon['ammo_capacity'] - (int) $weapon['ammo_current']));
            if (!$loaded) return self::failure($pdo, ['error' => 'Munição já está completa.'], 409);

            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . self::lockClause($pdo));
            $walletQuery->execute([(int) $ship['user_id']]);
            $balance = (int) $walletQuery->fetchColumn();
            if ($balance < 30) return self::failure($pdo, ['error' => 'Créditos insuficientes. A recarga custa 30 CR.'], 409);

            $pdo->prepare('UPDATE users SET credits=credits-30 WHERE id=?')->execute([(int) $ship['user_id']]);
            $pdo->prepare('UPDATE ship_equipment SET ammo_current=ammo_current+? WHERE ship_id=? AND equipment_id=?')
                ->execute([$loaded, (int) $ship['id'], (int) $weapon['id']]);
            $pdo->commit();

            return self::response([
                'ok' => true,
                'kind' => $kind,
                'ammo' => (int) $weapon['ammo_current'] + $loaded,
                'loaded' => $loaded,
                'credits' => $balance - 30,
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function upgradeCapacitor(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)) return self::response(['error' => 'Estacao invalida.'], 400);
        $stationQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station) return self::response(['error' => 'Estacao indisponivel.'], 404);
        if ((int) $station['hull_hp'] < 1) return self::response(['error' => 'Terminal offline: estacao desativada.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,ship_class FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . self::lockClause($pdo));
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave nao esta operacional.'], 409);
            if ($ship['ship_class'] === 'freighter') return self::failure($pdo, ['error' => 'O cargueiro Atlas nao pode receber armamento.'], 409);
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) return self::failure($pdo, ['error' => 'Aproxime-se da estacao para comprar.'], 409);

            $pulseQuery = $pdo->prepare("SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='pulse_cannon' AND se.quantity>0 LIMIT 1" . self::lockClause($pdo));
            $pulseQuery->execute([(int) $ship['id']]);
            if (!$pulseQuery->fetchColumn()) return self::failure($pdo, ['error' => 'Instale um canhao de pulso antes da melhoria.'], 409);
            $upgradeQuery = $pdo->prepare("SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='pulse_capacitor_mk2' AND se.quantity>0 LIMIT 1" . self::lockClause($pdo));
            $upgradeQuery->execute([(int) $ship['id']]);
            if ($upgradeQuery->fetchColumn()) return self::failure($pdo, ['error' => 'Sua nave ja possui o capacitor MK-II.'], 409);
            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . self::lockClause($pdo));
            $walletQuery->execute([$userId]);
            $wallet = (int) $walletQuery->fetchColumn();
            if ($wallet < 80) return self::failure($pdo, ['error' => 'O capacitor MK-II custa 80 CR.'], 409);

            $equipmentQuery = $pdo->prepare("SELECT id FROM equipment WHERE code='pulse_capacitor_mk2' AND is_available=1 LIMIT 1");
            $equipmentQuery->execute();
            $equipmentId = (int) $equipmentQuery->fetchColumn();
            if (!$equipmentId) return self::failure($pdo, ['error' => 'Melhoria ausente do catalogo do servidor.'], 503);

            $pdo->prepare('UPDATE users SET credits=credits-80 WHERE id=?')->execute([$userId]);
            $pdo->prepare('INSERT INTO ship_equipment (ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES (?,?,1,0,0)')->execute([(int) $ship['id'], $equipmentId]);
            $pdo->commit();
            return self::response(['ok' => true, 'upgraded' => true, 'credits' => $wallet - 80]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function purchaseSingularity(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)) return self::response(['error' => 'Estação inválida.'], 400);
        $stationQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station) return self::response(['error' => 'Estação indisponível.'], 404);
        if ((int) $station['hull_hp'] < 1) return self::response(['error' => 'Terminal offline: estação desativada.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare("SELECT s.id,s.pos_x,s.pos_z,s.hull_hp,s.ship_class,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.cargo_capacity_kg,s.fuel_units,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0) AS equipped_weight,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type='weapon') AS weapon_weight FROM ships s WHERE s.user_id=? AND s.is_active=1 LIMIT 1" . self::lockClause($pdo));
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave não está operacional.'], 409);
            if ($ship['ship_class'] === 'freighter') return self::failure($pdo, ['error' => 'O cargueiro Atlas não pode receber armamento.'], 409);
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) return self::failure($pdo, ['error' => 'Aproxime-se a até 2.200 km para comprar.'], 409);

            $ownedQuery = $pdo->prepare("SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='singularity_cannon' AND se.quantity>0 LIMIT 1" . self::lockClause($pdo));
            $ownedQuery->execute([(int) $ship['id']]);
            if ($ownedQuery->fetchColumn()) return self::failure($pdo, ['error' => 'Sua nave já possui este canhão.'], 409);
            $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . self::lockClause($pdo));
            $walletQuery->execute([$userId]);
            $wallet = (int) $walletQuery->fetchColumn();
            if ($wallet < 50000) return self::failure($pdo, ['error' => 'Compra não realizada. Saldo atual: ' . $wallet . ' CR; faltam ' . (50000 - $wallet) . ' CR.'], 409);
            if ((int) $ship['iron_kg'] < 1000 || (int) $ship['nickel_kg'] < 700 || (int) $ship['cobalt_kg'] < 300) {
                return self::failure($pdo, ['error' => 'Carga insuficiente. Requisitos: 1.000 kg de ferro, 700 kg de níquel e 300 kg de cobalto.'], 409);
            }

            $cargoAfterTrade = (int) $ship['iron_kg'] + (int) $ship['nickel_kg'] + (int) $ship['cobalt_kg'] + (int) $ship['ice_kg'] - 2000;
            $equipmentAfterTrade = (int) $ship['equipped_weight'] - (int) $ship['weapon_weight'] + 700;
            $fuelMass = (int) ceil((float) $ship['fuel_units'] * .5);
            if ($cargoAfterTrade + $equipmentAfterTrade + $fuelMass > (int) $ship['cargo_capacity_kg']) {
                return self::failure($pdo, ['error' => 'Desocupe espaço para o canhão de 700 kg após pagar o minério.'], 409);
            }

            $equipmentQuery = $pdo->prepare("SELECT id FROM equipment WHERE code='singularity_cannon' AND is_available=1 LIMIT 1");
            $equipmentQuery->execute();
            $equipmentId = (int) $equipmentQuery->fetchColumn();
            if (!$equipmentId) return self::failure($pdo, ['error' => 'Canhão ainda não cadastrado no catálogo do servidor.'], 503);

            $pdo->prepare('UPDATE users SET credits=credits-50000 WHERE id=?')->execute([$userId]);
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg-1000,nickel_kg=nickel_kg-700,cobalt_kg=cobalt_kg-300 WHERE id=?')->execute([(int) $ship['id']]);
            $pdo->prepare("UPDATE ship_equipment SET is_equipped=0 WHERE ship_id=? AND equipment_id IN (SELECT id FROM equipment WHERE equipment_type='weapon')")->execute([(int) $ship['id']]);
            $pdo->prepare('INSERT INTO ship_equipment (ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES (?,?,1,30,1)')->execute([(int) $ship['id'], $equipmentId]);
            $pdo->prepare("UPDATE ships SET selected_weapon_code='singularity_cannon' WHERE id=?")->execute([(int) $ship['id']]);
            $pdo->commit();
            return self::response(['ok' => true, 'weapon' => ['kind' => 'singularity', 'damage' => 150, 'ammo' => 30, 'maxAmmo' => 30, 'weightKg' => 700], 'credits' => $wallet - 50000, 'cargo' => ['Ferro' => (int) $ship['iron_kg'] - 1000, 'Niquel' => (int) $ship['nickel_kg'] - 700, 'Cobalto' => (int) $ship['cobalt_kg'] - 300]]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function toggleMount(PDO $pdo, int $userId, array $input): array
    {
        $kinds = ['pulse' => 'pulse_cannon', 'ion' => 'ion_cannon', 'heavy' => 'heavy_plasma_cannon', 'singularity' => 'singularity_cannon'];
        $kind = (string) ($input['kind'] ?? '');
        if (!isset($kinds[$kind])) return self::response(['error' => 'Canhao invalido.'], 400);
        $mount = !empty($input['mounted']);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,hull_hp,ship_class,cargo_capacity_kg,iron_kg,nickel_kg,cobalt_kg,ice_kg,fuel_units FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . self::lockClause($pdo));
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave nao esta operacional.'], 409);

            $code = $kinds[$kind];
            $itemQuery = $pdo->prepare('SELECT e.id,e.damage,e.ammo_capacity,e.weight_kg,se.ammo_current,se.is_equipped FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND se.quantity>0 LIMIT 1' . self::lockClause($pdo));
            $itemQuery->execute([(int) $ship['id'], $code]);
            $item = $itemQuery->fetch(PDO::FETCH_ASSOC);
            if (!$item) return self::failure($pdo, ['error' => 'Esse canhao nao esta no inventario da nave.'], 409);
            if ($mount && $ship['ship_class'] === 'freighter') return self::failure($pdo, ['error' => 'O cargueiro Atlas nao aceita canhoes.'], 409);

            $mountedWeightQuery = $pdo->prepare("SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type='weapon'");
            $mountedWeightQuery->execute([(int) $ship['id']]);
            $mountedWeight = (int) $mountedWeightQuery->fetchColumn();
            if ($mount && !(int) $item['is_equipped']) {
                $otherEquipmentQuery = $pdo->prepare("SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type<>'weapon'");
                $otherEquipmentQuery->execute([(int) $ship['id']]);
                $cargo = (int) $ship['iron_kg'] + (int) $ship['nickel_kg'] + (int) $ship['cobalt_kg'] + (int) $ship['ice_kg'];
                $after = $cargo + $mountedWeight + (int) $otherEquipmentQuery->fetchColumn() + (int) $item['weight_kg'] + (int) ceil((float) $ship['fuel_units'] * .5);
                if ($after > (int) $ship['cargo_capacity_kg']) return self::failure($pdo, ['error' => 'A carga e o peso deste canhao excedem a capacidade. Venda ou deposite minerio antes de montar.'], 409);
            }

            if ($mount) {
                $pdo->prepare('UPDATE ship_equipment SET is_equipped=1 WHERE ship_id=? AND equipment_id=?')->execute([(int) $ship['id'], (int) $item['id']]);
            } else {
                $pdo->prepare('UPDATE ship_equipment SET is_equipped=0 WHERE ship_id=? AND equipment_id=? AND is_equipped=1')->execute([(int) $ship['id'], (int) $item['id']]);
            }
            $pdo->prepare('UPDATE ships SET selected_weapon_code=? WHERE id=?')->execute([$code, (int) $ship['id']]);
            $upgradeQuery = $pdo->prepare("SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='pulse_capacitor_mk2' AND se.quantity>0 LIMIT 1");
            $upgradeQuery->execute([(int) $ship['id']]);
            $upgraded = (bool) $upgradeQuery->fetchColumn();
            $mountQuery = $pdo->prepare("SELECT e.code,se.quantity,se.ammo_current,e.ammo_capacity,e.damage FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type='weapon' ORDER BY e.id");
            $mountQuery->execute([(int) $ship['id']]);
            $mountedWeapons = [];
            $kindMap = ['pulse_cannon' => 'pulse', 'ion_cannon' => 'ion', 'heavy_plasma_cannon' => 'heavy', 'singularity_cannon' => 'singularity'];
            foreach ($mountQuery->fetchAll(PDO::FETCH_ASSOC) as $mountedRow) {
                $mountedKind = $kindMap[$mountedRow['code']] ?? null;
                if ($mountedKind) for ($copy = 0; $copy < (int) $mountedRow['quantity']; $copy++) $mountedWeapons[] = ['kind' => $mountedKind, 'ammo' => (int) $mountedRow['ammo_current'], 'maxAmmo' => (int) $mountedRow['ammo_capacity'], 'damage' => (int) $mountedRow['damage']];
            }
            $pdo->commit();
            $primary = $mountedWeapons[0] ?? null;
            return self::response(['ok' => true, 'weapon' => ['installed' => (bool) $mountedWeapons, 'kind' => $primary['kind'] ?? $kind, 'damage' => $primary ? ($primary['kind'] === 'pulse' && $upgraded ? 10 : (int) $primary['damage']) : ($kind === 'pulse' && $upgraded ? 10 : (int) $item['damage']), 'ammo' => $primary['ammo'] ?? (int) $item['ammo_current'], 'maxAmmo' => $primary['maxAmmo'] ?? (int) $item['ammo_capacity'], 'weightKg' => $mount ? (int) $item['weight_kg'] : 0, 'upgraded' => $upgraded, 'mounts' => $mountedWeapons]]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function sell(PDO $pdo, int $userId, array $input): array
    {
        $stationCode = strtolower(trim((string) ($input['station'] ?? '')));
        $item = (string) ($input['item'] ?? '');
        $saleMap = [
            'pulse' => ['pulse_cannon', 60],
            'ion' => ['ion_cannon', 130],
            'heavy' => ['heavy_plasma_cannon', 250],
            'singularity' => ['singularity_cannon', 25000],
            'upgrade' => ['pulse_capacitor_mk2', 40],
        ];
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode) || (!isset($saleMap[$item]) && $item !== 'ammo')) {
            return self::response(['error' => 'Estacao ou item invalido.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station || (int) $station['hull_hp'] < 1) return self::response(['error' => 'Terminal indisponivel.'], 409);

        try {
            $pdo->beginTransaction();
            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,selected_weapon_code FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . self::lockClause($pdo));
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int) $ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave nao esta operacional.'], 409);
            if (PlanarWorldPolicy::distance(
                ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
            ) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se ate 2.200 km para vender.'], 409);
            }

            $quantity = 1;
            if ($item === 'ammo') {
                $selectedWeapon = (string) ($ship['selected_weapon_code'] ?? '');
                if ($selectedWeapon === '') return self::failure($pdo, ['error' => 'Selecione uma arma antes de vender municao.'], 409);
                $query = $pdo->prepare("SELECT se.equipment_id,se.ammo_current FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND e.equipment_type='weapon' AND se.quantity>0 AND se.ammo_current>0 LIMIT 1" . self::lockClause($pdo));
                $query->execute([(int) $ship['id'], $selectedWeapon]);
                $equipment = $query->fetch(PDO::FETCH_ASSOC);
                if (!$equipment) return self::failure($pdo, ['error' => 'A nave nao possui municao para vender.'], 409);
                $quantity = (int) $equipment['ammo_current'];
                $payout = intdiv($quantity, 2);
                $pdo->prepare('UPDATE ship_equipment SET ammo_current=0 WHERE ship_id=? AND equipment_id=?')->execute([(int) $ship['id'], (int) $equipment['equipment_id']]);
            } else {
                [$code, $payout] = $saleMap[$item];
                $query = $pdo->prepare('SELECT e.id,se.is_equipped FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND se.quantity>0 LIMIT 1' . self::lockClause($pdo));
                $query->execute([(int) $ship['id'], $code]);
                $equipment = $query->fetch(PDO::FETCH_ASSOC);
                if (!$equipment) return self::failure($pdo, ['error' => 'Esse item nao esta no inventario da nave.'], 409);
                $pdo->prepare('UPDATE ship_equipment SET quantity=0,ammo_current=0,is_equipped=0 WHERE ship_id=? AND equipment_id=?')
                    ->execute([(int) $ship['id'], (int) $equipment['id']]);
                if (!empty($equipment['is_equipped'])) {
                    $fallback = $pdo->prepare("SELECT e.code FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.quantity>0 AND e.equipment_type='weapon' ORDER BY se.acquired_at LIMIT 1");
                    $fallback->execute([(int) $ship['id']]);
                    $fallbackCode = $fallback->fetchColumn();
                    $next = (string) ($fallbackCode ?: 'pulse_cannon');
                    $pdo->prepare('UPDATE ships SET selected_weapon_code=? WHERE id=?')->execute([$next, (int) $ship['id']]);
                    if ($fallbackCode !== false) {
                        $pdo->prepare('UPDATE ship_equipment SET is_equipped=1 WHERE ship_id=? AND equipment_id IN (SELECT id FROM equipment WHERE code=?) AND quantity>0')
                            ->execute([(int) $ship['id'], $next]);
                    }
                }
            }

            $pdo->prepare('UPDATE users SET credits=credits+? WHERE id=?')->execute([$payout, $userId]);
            $pdo->commit();
            $wallet = $pdo->prepare('SELECT credits FROM users WHERE id=?');
            $wallet->execute([$userId]);
            return self::response(['ok' => true, 'item' => $item, 'quantity' => $quantity, 'payout' => $payout, 'credits' => (int) $wallet->fetchColumn()]);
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

    private static function lockClause(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }
}
