<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

require_once dirname(__DIR__) . '/Policies/PlanarWorldPolicy.php';

final class TowEquipmentService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function handle(PDO $pdo, int $userId, string $action, array $input): array
    {
        if (!in_array($action, ['tow-purchase', 'tow-toggle'], true)) return self::result(['error' => 'Ação de rebocador inválida.'], 400);
        $stationCode = strtolower(trim((string)($input['station'] ?? '')));
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $lock = $mysql ? ' FOR UPDATE' : '';

        try {
            $pdo->beginTransaction();
            $stationQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp FROM space_stations WHERE code=? AND is_active=1 LIMIT 1' . $lock);
            $stationQuery->execute([$stationCode]);
            $station = $stationQuery->fetch(PDO::FETCH_ASSOC);
            if (!$station || (int)$station['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Estação indisponível.'], 409);

            $shipQuery = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,iron_kg,nickel_kg,cobalt_kg,ice_kg,cargo_capacity_kg,fuel_units FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . $lock);
            $shipQuery->execute([$userId]);
            $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int)$ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave precisa estar operacional.'], 409);
            if (PlanarWorldPolicy::distance(['x'=>(float)$ship['pos_x'],'z'=>(float)$ship['pos_z']], ['x'=>(float)$station['pos_x'],'z'=>(float)$station['pos_z']]) > 2200) {
                return self::failure($pdo, ['error' => 'Aproxime-se a 2.200 km de uma estação para instalar o equipamento.'], 409);
            }

            $userQuery = $pdo->prepare('SELECT credits FROM users WHERE id=?' . $lock);
            $userQuery->execute([$userId]);
            $credits = $userQuery->fetchColumn();
            if ($credits === false) return self::failure($pdo, ['error' => 'Piloto não encontrado.'], 404);
            $itemQuery = $pdo->prepare("SELECT e.id,e.weight_kg,se.quantity,se.is_equipped FROM equipment e LEFT JOIN ship_equipment se ON se.equipment_id=e.id AND se.ship_id=? WHERE e.code='tractor_array' AND e.is_available=1 LIMIT 1" . $lock);
            $itemQuery->execute([(int)$ship['id']]);
            $item = $itemQuery->fetch(PDO::FETCH_ASSOC);
            if (!$item) return self::failure($pdo, ['error' => 'Equipamento rebocador indisponível no catálogo.'], 503);

            $purchase = $action === 'tow-purchase';
            $install = $purchase || !empty($input['installed']);
            $quantity = (int)($item['quantity'] ?? 0);
            if ($purchase && $quantity < 1) {
                if ((int)$credits < 12000) return self::failure($pdo, ['error' => 'Compra não realizada. Saldo atual: '.(int)$credits.' CR; faltam '.(12000-(int)$credits).' CR.'], 409);
                if ((int)$ship['iron_kg'] < 250) return self::failure($pdo, ['error' => 'Faltam '.(250-(int)$ship['iron_kg']).' kg de ferro para comprar o rebocador.'], 409);
                if (!self::hasCapacity($pdo, $ship, (int)$item['weight_kg'])) return self::failure($pdo, ['error' => 'O rebocador pesa 380 kg. Libere espaço na nave.'], 409);
                $pdo->prepare('UPDATE users SET credits=credits-12000 WHERE id=?')->execute([$userId]);
                $pdo->prepare('UPDATE ships SET iron_kg=iron_kg-250 WHERE id=?')->execute([(int)$ship['id']]);
                $upsert = $mysql
                    ? 'INSERT INTO ship_equipment(ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES(?,?,1,0,1) ON DUPLICATE KEY UPDATE quantity=GREATEST(quantity,1),is_equipped=1'
                    : 'INSERT INTO ship_equipment(ship_id,equipment_id,quantity,ammo_current,is_equipped) VALUES(?,?,1,0,1) ON CONFLICT(ship_id,equipment_id) DO UPDATE SET quantity=MAX(quantity,1),is_equipped=1';
                $pdo->prepare($upsert)->execute([(int)$ship['id'], (int)$item['id']]);
            } else {
                if ($quantity < 1) return self::failure($pdo, ['error' => 'Compre o rebocador antes de instalar.'], 409);
                if ($install && !(int)$item['is_equipped'] && !self::hasCapacity($pdo, $ship, (int)$item['weight_kg'])) {
                    return self::failure($pdo, ['error' => 'O rebocador pesa 380 kg. Libere espaço na nave.'], 409);
                }
                $pdo->prepare('UPDATE ship_equipment SET is_equipped=? WHERE ship_id=? AND equipment_id=?')->execute([$install ? 1 : 0, (int)$ship['id'], (int)$item['id']]);
            }

            $pdo->commit();
            return self::result(['ok'=>true,'owned'=>true,'installed'=>$install,'weightKg'=>$install?(int)$item['weight_kg']:0,'credits'=>$purchase&&$quantity<1?(int)$credits-12000:(int)$credits,'iron'=>max(0,(int)$ship['iron_kg']-($purchase&&$quantity<1?250:0))]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function hasCapacity(PDO $pdo, array $ship, int $additionalWeight): bool
    {
        $query = $pdo->prepare('SELECT COALESCE(SUM(e.weight_kg),0) FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0');
        $query->execute([(int)$ship['id']]);
        $load = (int)$ship['iron_kg']+(int)$ship['nickel_kg']+(int)$ship['cobalt_kg']+(int)$ship['ice_kg']+(int)$query->fetchColumn()+$additionalWeight+(int)ceil((float)$ship['fuel_units']*.5);
        return $load <= (int)$ship['cargo_capacity_kg'];
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::result($body, $status);
    }

    private static function result(array $body, int $status = 200): array { return ['body'=>$body,'status'=>$status]; }
}
