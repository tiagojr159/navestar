<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;

final class MultiplayerStateService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function state(PDO $pdo, int $userId): array
    {
        $shipQuery = $pdo->prepare(
            "SELECT s.*,u.username,u.credits,e.code AS equipped_code,se.ammo_current,e.ammo_capacity AS equipped_capacity
             FROM ships s JOIN users u ON u.id=s.user_id
             LEFT JOIN ship_equipment se ON se.ship_id=s.id AND se.is_equipped=1 AND EXISTS (SELECT 1 FROM equipment weapon_slot WHERE weapon_slot.id=se.equipment_id AND weapon_slot.equipment_type='weapon')
             LEFT JOIN equipment e ON e.id=se.equipment_id AND e.equipment_type='weapon'
             LEFT JOIN ship_crew crew ON crew.ship_id=s.id AND crew.copilot_id=? AND crew.status='active'
             WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR crew.ship_id=s.id) AND s.is_active=1 LIMIT 1"
        );
        $shipQuery->execute([$userId, $userId, $userId]);
        $ship = $shipQuery->fetch(PDO::FETCH_ASSOC);
        if (!$ship) return ['body' => ['error' => 'A nave desta conta não foi encontrada.'], 'status' => 404];

        $roleQuery = $pdo->prepare("SELECT captain_id FROM ship_crew WHERE ship_id=? AND copilot_id=? AND status='active'");
        $roleQuery->execute([(int)$ship['id'], $userId]);
        $ship['crew_role'] = $roleQuery->fetchColumn() ? 'copilot' : 'pilot';

        $ownedQuery = $pdo->prepare('SELECT e.code FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.quantity>0');
        $ownedQuery->execute([(int)$ship['id']]);
        $ownedCodes = $ownedQuery->fetchAll(PDO::FETCH_COLUMN);
        $towQuery = $pdo->prepare("SELECT se.is_equipped,e.weight_kg FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='tractor_array' AND se.quantity>0 LIMIT 1");
        $towQuery->execute([(int)$ship['id']]);
        $tow = $towQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        $codeToKind = ['pulse_cannon'=>'pulse','ion_cannon'=>'ion','heavy_plasma_cannon'=>'heavy','singularity_cannon'=>'singularity'];
        $owned = [];
        foreach ($ownedCodes as $code) if (isset($codeToKind[$code])) $owned[] = $codeToKind[$code];

        $selectedCode = (string)($ship['selected_weapon_code'] ?? 'pulse_cannon');
        $weaponSql = 'SELECT e.code,se.ammo_current,e.ammo_capacity,e.weight_kg FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND se.quantity>0 LIMIT 1';
        $selectedQuery = $pdo->prepare($weaponSql);
        $selectedQuery->execute([(int)$ship['id'], $selectedCode]);
        $selected = $selectedQuery->fetch(PDO::FETCH_ASSOC);
        if (!$selected) {
            $selectedQuery = $pdo->prepare("SELECT e.code,se.ammo_current,e.ammo_capacity,e.weight_kg FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.quantity>0 AND e.equipment_type='weapon' ORDER BY se.acquired_at LIMIT 1");
            $selectedQuery->execute([(int)$ship['id']]);
            $selected = $selectedQuery->fetch(PDO::FETCH_ASSOC);
        }

        $activeCode = (string)($ship['equipped_code'] ?? '');
        $mountQuery = $pdo->prepare("SELECT e.code,se.quantity,se.ammo_current,e.ammo_capacity,e.damage FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type='weapon' ORDER BY e.id");
        $mountQuery->execute([(int)$ship['id']]);
        $weaponMounts = [];
        foreach ($mountQuery->fetchAll(PDO::FETCH_ASSOC) as $mounted) {
            $kind = $codeToKind[$mounted['code']] ?? null;
            if ($kind) for ($copy = 0; $copy < (int)$mounted['quantity']; $copy++) $weaponMounts[] = ['kind'=>$kind,'ammo'=>(int)$mounted['ammo_current'],'maxAmmo'=>(int)$mounted['ammo_capacity'],'damage'=>(int)$mounted['damage']];
        }
        if ($activeCode !== '') {
            $activeQuery = $pdo->prepare('SELECT e.code,se.ammo_current,e.ammo_capacity,e.weight_kg FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code=? AND se.is_equipped=1 LIMIT 1');
            $activeQuery->execute([(int)$ship['id'], $activeCode]);
            $selected = $activeQuery->fetch(PDO::FETCH_ASSOC) ?: $selected;
        }
        $equippedKind = $codeToKind[$activeCode !== '' ? $activeCode : ($selected['code'] ?? $selectedCode)] ?? 'pulse';
        $upgraded = in_array('pulse_capacitor_mk2', $ownedCodes, true);
        $damage = $equippedKind === 'pulse' && $upgraded ? 10 : ['pulse'=>5,'ion'=>25,'heavy'=>55,'singularity'=>150][$equippedKind];
        if (($ship['ship_class'] ?? 'explorer') === 'attack' && $activeCode !== '') $damage = (int)round($damage * 1.35);

        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->prepare($driver === 'sqlite' ? "UPDATE users SET last_seen_at=datetime('now') WHERE id=?" : 'UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);

        return ['body' => [
            'id'=>(int)$ship['id'],'name'=>$ship['ship_name'],'shipClass'=>(string)$ship['ship_class'],'cargoCapacity'=>(int)$ship['cargo_capacity_kg'],'fuelCapacity'=>(int)$ship['fuel_capacity_units'],'username'=>$ship['username'],'role'=>$ship['crew_role'],'stationId'=>(int)($ship['docked_station_id'] ?? 0),
            'x'=>(float)$ship['pos_x'],'y'=>0.0,'z'=>(float)$ship['pos_z'],'yaw'=>(float)$ship['heading'],'pitch'=>0.0,'roll'=>0.0,
            'energy'=>(int)$ship['energy_units'],'fuel'=>(float)$ship['fuel_units'],'hull'=>(int)$ship['hull_hp'],'credits'=>(int)$ship['credits'],
            'cargo'=>['Ferro'=>(int)$ship['iron_kg'],'Niquel'=>(int)$ship['nickel_kg'],'Cobalto'=>(int)$ship['cobalt_kg'],'Gelo'=>(int)$ship['ice_kg']],
            'weapon'=>['installed'=>$activeCode !== '' && (string)$ship['ship_class'] !== 'freighter','kind'=>$equippedKind,'owned'=>array_values(array_unique($owned)),'damage'=>$damage,'ammo'=>(int)($selected['ammo_current'] ?? 0),'maxAmmo'=>(int)($selected['ammo_capacity'] ?? 90),'weightKg'=>$activeCode !== '' ? (int)($selected['weight_kg'] ?? 0) : 0,'upgraded'=>$upgraded,'mounts'=>$weaponMounts],
            'tow'=>['owned'=>(bool)$tow,'installed'=>(bool)($tow['is_equipped'] ?? false),'weightKg'=>(int)($tow['weight_kg'] ?? 0)],
            'destroyedAsteroids'=>[],
        ], 'status' => 200];
    }
}
