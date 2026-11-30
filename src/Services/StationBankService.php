<?php
declare(strict_types=1);

namespace NaveStar\Services;

use InvalidArgumentException;
use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

final class StationBankService
{
    private const RESOURCE_FIELDS = [
        'iron' => 'iron_kg',
        'nickel' => 'nickel_kg',
        'cobalt' => 'cobalt_kg',
        'ice' => 'ice_kg',
        'energy' => 'energy_units',
        'fuel' => 'fuel_units',
    ];

    /** @return array{operation:string,resource:string,amount:int|null,fields:array<string,string>,bulk:bool,equipmentResource:bool} */
    public static function parseRequest(array $input): array
    {
        $operation = (string) ($input['operation'] ?? '');
        $resource = (string) ($input['resource'] ?? '');
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_INT);
        $bulk = $operation === 'deposit_all';
        $equipmentResource = strpos($resource, 'equipment:') === 0;

        if ((!$bulk && !in_array($operation, ['deposit', 'withdraw'], true))
            || (!$bulk && !isset(self::RESOURCE_FIELDS[$resource]) && $resource !== 'credits' && !$equipmentResource)
            || ($equipmentResource && $operation !== 'withdraw')
            || (!$bulk && ($amount === false || $amount < 1 || $amount > 1000000))) {
            throw new InvalidArgumentException('Operacao, recurso ou quantidade invalida.');
        }

        return [
            'operation' => $operation,
            'resource' => $resource,
            'amount' => $amount === false ? null : (int) $amount,
            'fields' => self::RESOURCE_FIELDS,
            'bulk' => $bulk,
            'equipmentResource' => $equipmentResource,
        ];
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function handle(PDO $pdo, int $userId, string $method, array $input, ?string $stationOverride = null): array
    {
        $stationCode = strtolower(trim((string) ($stationOverride ?? ($input['station'] ?? ''))));
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $stationCode)) {
            return self::response(['error' => 'Estação inválida.'], 400);
        }

        $stationQuery = $pdo->prepare('SELECT id,code,name,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1');
        $stationQuery->execute([$stationCode]);
        $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
        if (!$station) return self::response(['error' => 'Banco desta estação não encontrado.'], 404);
        if ((int) $station['hull_hp'] < 1) return self::response(['error' => 'Terminal offline: estação desativada.'], 409);

        if ($method === 'POST') {
            try {
                $request = self::parseRequest($input);
            } catch (InvalidArgumentException $error) {
                return self::response(['error' => $error->getMessage()], 400);
            }

            try {
                $pdo->beginTransaction();
                $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,iron_kg,nickel_kg,cobalt_kg,ice_kg,energy_units,cargo_capacity_kg,fuel_units,fuel_capacity_units,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=ships.id AND se.is_equipped=1 AND se.quantity>0) AS weapon_weight FROM ships WHERE user_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
                $shipQuery->execute([$userId]);
                $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
                if (!$ship || (int) $ship['hull_hp'] < 1) {
                    return self::failure($pdo, ['error' => 'Sua nave nao está operacional.'], 409);
                }
                if (PlanarWorldPolicy::distance(
                    ['x' => (float) $ship['pos_x'], 'z' => (float) $ship['pos_z']],
                    ['x' => (float) $station['pos_x'], 'z' => (float) $station['pos_z']]
                ) > 2200) {
                    return self::failure($pdo, ['error' => 'Aproxime-se a ate 2.200 km para acessar o banco.'], 409);
                }

                $pdo->prepare('INSERT IGNORE INTO station_bank_accounts (user_id,station_id) VALUES (?,?)')->execute([$userId, (int) $station['id']]);
                $bankQuery = $pdo->prepare('SELECT id,credits FROM station_bank_accounts WHERE user_id=? AND station_id=? FOR UPDATE');
                $bankQuery->execute([$userId, (int) $station['id']]);
                $bank = $bankQuery->fetch(PDO::FETCH_ASSOC);
                if (!$bank) return self::failure($pdo, ['error' => 'Banco da estação indisponível.'], 503);
                $bankId = (int) $bank['id'];

                if ($request['bulk']) {
                    self::depositAll($pdo, $userId, $ship, $bankId);
                } elseif ($request['resource'] === 'credits') {
                    self::moveCredits($pdo, $userId, $bank, $bankId, $request);
                } elseif ($request['equipmentResource']) {
                    self::withdrawEquipment($pdo, $ship, $bankId, $request);
                } else {
                    self::moveResource($pdo, $ship, $bankId, $request);
                }
                $pdo->commit();
            } catch (StationBankException $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                return self::response(['error' => $error->getMessage()], $error->getHttpStatus());
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        } elseif ($method !== 'GET') {
            return self::response(['error' => 'Use GET ou POST para acessar o banco.'], 405);
        }

        $accountQuery = $pdo->prepare('SELECT id,credits FROM station_bank_accounts WHERE user_id=? AND station_id=?');
        $accountQuery->execute([$userId, (int) $station['id']]);
        $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
        $items = [];
        if ($account) {
            $itemsQuery = $pdo->prepare('SELECT item_code,quantity FROM station_bank_items WHERE bank_id=?');
            $itemsQuery->execute([(int) $account['id']]);
            foreach ($itemsQuery->fetchAll(PDO::FETCH_ASSOC) as $item) $items[$item['item_code']] = (int) $item['quantity'];
        }

        $walletQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?');
        $walletQuery->execute([$userId]);
        $cargoQuery = $pdo->prepare('SELECT iron_kg,nickel_kg,cobalt_kg,ice_kg,energy_units,fuel_units,fuel_capacity_units,(SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=ships.id AND se.is_equipped=1 AND se.quantity>0) AS weapon_weight FROM ships WHERE user_id=? AND is_active=1 LIMIT 1');
        $cargoQuery->execute([$userId]);
        $cargo = $cargoQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $priceRows = $pdo->query('SELECT code,unit_price_credits FROM mineral_catalog WHERE is_available=1')->fetchAll(PDO::FETCH_ASSOC);
        $prices = [];
        foreach ($priceRows as $row) $prices[$row['code']] = (int) $row['unit_price_credits'];

        return self::response([
            'ok' => true,
            'station' => ['code' => $station['code'], 'name' => $station['name']],
            'prices' => $prices,
            'bank' => ['credits' => (int) ($account['credits'] ?? 0), 'items' => $items],
            'ship' => [
                'credits' => (int) $walletQuery->fetchColumn(),
                'energy' => (int) ($cargo['energy_units'] ?? 0),
                'fuel' => (float) ($cargo['fuel_units'] ?? 0),
                'fuelCapacity' => (int) ($cargo['fuel_capacity_units'] ?? 0),
                'items' => [
                    'iron' => (int) ($cargo['iron_kg'] ?? 0),
                    'nickel' => (int) ($cargo['nickel_kg'] ?? 0),
                    'cobalt' => (int) ($cargo['cobalt_kg'] ?? 0),
                    'ice' => (int) ($cargo['ice_kg'] ?? 0),
                ],
                'weaponWeight' => (int) ($cargo['weapon_weight'] ?? 0),
            ],
        ]);
    }

    private static function depositAll(PDO $pdo, int $userId, array $ship, int $bankId): void
    {
        $balanceQuery = $pdo->prepare('SELECT credits FROM users WHERE id=? FOR UPDATE');
        $balanceQuery->execute([$userId]);
        $wallet = (int) $balanceQuery->fetchColumn();
        if ($wallet > 0) {
            $pdo->prepare('UPDATE users SET credits=0 WHERE id=?')->execute([$userId]);
            $pdo->prepare('UPDATE station_bank_accounts SET credits=credits+? WHERE id=?')->execute([$wallet, $bankId]);
        }

        $fields = ['iron'=>'iron_kg','nickel'=>'nickel_kg','cobalt'=>'cobalt_kg','ice'=>'ice_kg','energy'=>'energy_units','fuel'=>'fuel_units'];
        $moved = [];
        foreach ($fields as $code => $column) {
            $quantity = (int) floor((float) $ship[$column]);
            $moved[$code] = $quantity;
            if ($quantity > 0) self::addBankItem($pdo, $bankId, $code, $quantity);
        }
        $pdo->prepare('UPDATE ships SET iron_kg=0,nickel_kg=0,cobalt_kg=0,ice_kg=0,energy_units=0,fuel_units=fuel_units-? WHERE id=?')
            ->execute([$moved['fuel'], (int) $ship['id']]);

        $gearQuery = $pdo->prepare('SELECT se.equipment_id,se.quantity,se.ammo_current,e.code FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=0 AND se.quantity>0 FOR UPDATE');
        $gearQuery->execute([(int) $ship['id']]);
        foreach ($gearQuery->fetchAll(PDO::FETCH_ASSOC) as $gear) {
            self::addBankItem($pdo, $bankId, 'equipment:' . $gear['code'], (int) $gear['quantity']);
            if ((int) $gear['ammo_current'] > 0) self::addBankItem($pdo, $bankId, 'ammo:' . $gear['code'], (int) $gear['ammo_current']);
            $pdo->prepare('DELETE FROM ship_equipment WHERE ship_id=? AND equipment_id=?')->execute([(int) $ship['id'], (int) $gear['equipment_id']]);
        }
    }

    private static function moveCredits(PDO $pdo, int $userId, array $bank, int $bankId, array $request): void
    {
        $balanceQuery = $pdo->prepare('SELECT credits FROM users WHERE id=? FOR UPDATE');
        $balanceQuery->execute([$userId]);
        $wallet = (int) $balanceQuery->fetchColumn();
        $amount = (int) $request['amount'];
        if ($request['operation'] === 'deposit') {
            if ($wallet < $amount) self::abort($pdo, 'Saldo de creditos insuficiente.');
            $pdo->prepare('UPDATE users SET credits=credits-? WHERE id=?')->execute([$amount, $userId]);
            $pdo->prepare('UPDATE station_bank_accounts SET credits=credits+? WHERE id=?')->execute([$amount, $bankId]);
            return;
        }
        if ((int) $bank['credits'] < $amount) self::abort($pdo, 'Saldo insuficiente no banco desta estação.');
        $pdo->prepare('UPDATE station_bank_accounts SET credits=credits-? WHERE id=?')->execute([$amount, $bankId]);
        $pdo->prepare('UPDATE users SET credits=credits+? WHERE id=?')->execute([$amount, $userId]);
    }

    private static function withdrawEquipment(PDO $pdo, array $ship, int $bankId, array $request): void
    {
        $amount = (int) $request['amount'];
        $resource = (string) $request['resource'];
        $equipmentCode = substr($resource, 10);
        if (!preg_match('/^[a-z0-9_-]{2,40}$/', $equipmentCode)) self::abort($pdo, 'Item invalido.', 400);
        $storedQuery = $pdo->prepare('SELECT quantity FROM station_bank_items WHERE bank_id=? AND item_code=? FOR UPDATE');
        $storedQuery->execute([$bankId, $resource]);
        $stored = (int) $storedQuery->fetchColumn();
        if ($stored < $amount) self::abort($pdo, 'Quantidade insuficiente no cofre.');
        $gearQuery = $pdo->prepare('SELECT id,ammo_capacity FROM equipment WHERE code=? AND is_available=1 LIMIT 1');
        $gearQuery->execute([$equipmentCode]);
        $gear = $gearQuery->fetch(PDO::FETCH_ASSOC);
        if (!$gear) self::abort($pdo, 'Equipamento nao encontrado no catálogo.', 404);
        $ammoKey = 'ammo:' . $equipmentCode;
        $ammoQuery = $pdo->prepare('SELECT quantity FROM station_bank_items WHERE bank_id=? AND item_code=? FOR UPDATE');
        $ammoQuery->execute([$bankId, $ammoKey]);
        $storedAmmo = (int) $ammoQuery->fetchColumn();
        $ammo = min((int) $gear['ammo_capacity'], $storedAmmo);
        $pdo->prepare('INSERT INTO ship_equipment (ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES (?,?,?, ?,0) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity),ammo_current=GREATEST(ammo_current,VALUES(ammo_current))')
            ->execute([(int) $ship['id'], (int) $gear['id'], $amount, $ammo]);
        $pdo->prepare('UPDATE station_bank_items SET quantity=quantity-? WHERE bank_id=? AND item_code=?')->execute([$amount, $bankId, $resource]);
        if ($ammo > 0) $pdo->prepare('UPDATE station_bank_items SET quantity=GREATEST(0,quantity-?) WHERE bank_id=? AND item_code=?')->execute([$ammo, $bankId, $ammoKey]);
    }

    private static function moveResource(PDO $pdo, array $ship, int $bankId, array $request): void
    {
        $resource = (string) $request['resource'];
        $column = self::RESOURCE_FIELDS[$resource];
        $amount = (int) $request['amount'];
        if ($request['operation'] === 'deposit') {
            if ((float) $ship[$column] < $amount) self::abort($pdo, 'Quantidade insuficiente na nave.');
            $pdo->prepare('UPDATE ships SET ' . $column . '=' . $column . '-? WHERE id=?')->execute([$amount, (int) $ship['id']]);
            self::addBankItem($pdo, $bankId, $resource, $amount);
            return;
        }

        $storedQuery = $pdo->prepare('SELECT quantity FROM station_bank_items WHERE bank_id=? AND item_code=? FOR UPDATE');
        $storedQuery->execute([$bankId, $resource]);
        $stored = (int) $storedQuery->fetchColumn();
        if ($stored < $amount) self::abort($pdo, 'Quantidade insuficiente no cofre da estação.');
        if ($resource === 'fuel' && (float) $ship['fuel_units'] + $amount > (int) $ship['fuel_capacity_units']) {
            self::abort($pdo, 'O tanque da nave nao tem espaco para esse combustivel.');
        }
        if (in_array($resource, ['iron','nickel','cobalt','ice'], true)
            && (int) $ship['iron_kg'] + (int) $ship['nickel_kg'] + (int) $ship['cobalt_kg'] + (int) $ship['ice_kg']
                + (int) $ship['weapon_weight'] + (int) ceil((float) $ship['fuel_units'] * 0.5) + $amount > (int) $ship['cargo_capacity_kg']) {
            self::abort($pdo, 'O compartimento da nave nao tem espaco para essa carga.');
        }
        $pdo->prepare('UPDATE station_bank_items SET quantity=quantity-? WHERE bank_id=? AND item_code=?')->execute([$amount, $bankId, $resource]);
        $pdo->prepare('UPDATE ships SET ' . $column . '=' . $column . '+? WHERE id=?')->execute([$amount, (int) $ship['id']]);
    }

    private static function addBankItem(PDO $pdo, int $bankId, string $code, int $quantity): void
    {
        $pdo->prepare('INSERT INTO station_bank_items (bank_id,item_code,quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)')
            ->execute([$bankId, $code, $quantity]);
    }

    private static function abort(PDO $pdo, string $message, int $status = 409): void
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw new StationBankException($message, $status);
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

final class StationBankException extends \RuntimeException
{
    public function getHttpStatus(): int
    {
        return $this->getCode() >= 400 && $this->getCode() <= 599 ? $this->getCode() : 409;
    }
}
