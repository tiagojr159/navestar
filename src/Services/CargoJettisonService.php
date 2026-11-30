<?php
declare(strict_types=1);

namespace NaveStar\Services;

use NaveStar\Policies\PlanarWorldPolicy;
use PDO;
use Throwable;

require_once dirname(__DIR__) . '/Policies/PlanarWorldPolicy.php';

final class CargoJettisonService
{
    /** @return array{body:array<string,mixed>,status:int} */
    public static function jettison(PDO $pdo, int $userId, array $input, ?int $now = null): array
    {
        $cargo = is_array($input['cargo'] ?? null) ? $input['cargo'] : [];
        $amounts = [
            'iron' => max(0, (int)($cargo['Ferro'] ?? 0)),
            'nickel' => max(0, (int)($cargo['Niquel'] ?? 0)),
            'cobalt' => max(0, (int)($cargo['Cobalto'] ?? 0)),
        ];
        if (array_sum($amounts) < 1) return self::result(['error' => 'Escolha ao menos 1 kg de minério para descartar.'], 400);

        $position = is_array($input['position'] ?? null) ? $input['position'] : [];
        $hasX = isset($position['x']) && is_numeric($position['x']) && is_finite((float)$position['x']);
        $hasZ = isset($position['z']) && is_numeric($position['z']) && is_finite((float)$position['z']);
        $dropX = $hasX ? (float)$position['x'] : null;
        $dropZ = $hasZ ? (float)$position['z'] : null;

        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $query = $pdo->prepare('SELECT id,pos_x,pos_z,hull_hp,docked_station_id,iron_kg,nickel_kg,cobalt_kg FROM ships WHERE user_id=? AND is_active=1 LIMIT 1' . $lock);
            $query->execute([$userId]);
            $ship = $query->fetch(PDO::FETCH_ASSOC);
            if (!$ship || (int)$ship['hull_hp'] < 1) return self::failure($pdo, ['error' => 'Sua nave precisa estar operacional para liberar carga.'], 409);
            if ($ship['docked_station_id'] !== null) return self::failure($pdo, ['error' => 'Desacople a nave antes de descartar carga no espaço.'], 409);
            foreach (['iron' => 'iron_kg', 'nickel' => 'nickel_kg', 'cobalt' => 'cobalt_kg'] as $key => $column) {
                if ($amounts[$key] > (int)$ship[$column]) return self::failure($pdo, ['error' => 'A quantidade escolhida excede o minério disponível no compartimento.'], 409);
            }

            $shipPosition = ['x' => (float)$ship['pos_x'], 'z' => (float)$ship['pos_z']];
            if ($dropX !== null && $dropZ !== null) {
                try { PlanarWorldPolicy::normalizePosition($dropX, $dropZ); }
                catch (\InvalidArgumentException $positionError) { return self::failure($pdo, ['error' => 'Posição inválida para liberar o contêiner.'], 400); }
                if (PlanarWorldPolicy::distance($shipPosition, ['x' => $dropX, 'z' => $dropZ]) > 30000) {
                    return self::failure($pdo, ['error' => 'Escolha um ponto mais próximo da nave para liberar o contêiner.'], 409);
                }
            }
            $dropX ??= $shipPosition['x'];
            $dropZ ??= $shipPosition['z'];
            $pdo->prepare('UPDATE ships SET iron_kg=iron_kg-?,nickel_kg=nickel_kg-?,cobalt_kg=cobalt_kg-? WHERE id=?')
                ->execute([$amounts['iron'], $amounts['nickel'], $amounts['cobalt'], (int)$ship['id']]);
            $expiresAt = date('Y-m-d H:i:s', ($now ?? time()) + 86400);
            $pdo->prepare("INSERT INTO ship_wrecks(destroyed_ship_id,owner_user_id,pos_x,pos_z,iron_kg,nickel_kg,cobalt_kg,energy_units,drop_type,expires_at) VALUES(NULL,?,?,?,?,?,?,0,'jettison',?)")
                ->execute([$userId, $dropX, $dropZ, $amounts['iron'], $amounts['nickel'], $amounts['cobalt'], $expiresAt]);
            $dropId = (int)$pdo->lastInsertId();
            $pdo->commit();
            return self::result(['ok' => true, 'drop_id' => $dropId, 'cargo' => ['Ferro' => $amounts['iron'], 'Niquel' => $amounts['nickel'], 'Cobalto' => $amounts['cobalt']], 'expiresIn' => 86400, 'position' => ['x' => $dropX, 'z' => $dropZ]]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function failure(PDO $pdo, array $body, int $status): array
    {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return self::result($body, $status);
    }

    private static function result(array $body, int $status = 200): array { return ['body' => $body, 'status' => $status]; }
}
