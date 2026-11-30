<?php
declare(strict_types=1);

namespace NaveStar\Services;

use PDO;
use Throwable;

final class StationRoomService
{
    private const MOON_BASES = ['luna-base','ganymede-base','titan-base','callisto-base','io-base','europa-base','triton-base','titania-base','rhea-base','oberon-base','iapetus-base'];
    private const MOON_ROOMS = ['airlock','command','observatory','geology','workshop','medical','quarters','hydroponics','communications','surface-hangar'];

    public static function isMoonBase(string $stationCode): bool
    {
        return in_array($stationCode, self::MOON_BASES, true);
    }

    public static function roomCode(string $stationCode, float $roomZ): string
    {
        if (self::isMoonBase($stationCode)) {
            $index = max(0, min(9, (int) floor(($roomZ - 24.8) / 19.0)));
            return self::MOON_ROOMS[$index];
        }
        return $roomZ < 109 ? 'observatory' : ($roomZ < 143 ? 'corridor' : 'habitat');
    }

    public static function roomRange(string $stationCode, float $roomZ): array
    {
        if (self::isMoonBase($stationCode)) {
            $index = max(0, min(9, (int) floor(($roomZ - 24.8) / 19.0)));
            return [24.8 + $index * 19.0, $index === 9 ? 221.0 : 24.8 + ($index + 1) * 19.0];
        }
        return $roomZ < 109 ? [0.0,109.0] : ($roomZ < 143 ? [109.0,143.0] : [143.0,221.0]);
    }

    /** @return array{body:array<string,mixed>,status:int} */
    public static function move(PDO $pdo, int $userId, string $action, array $input): array
    {
        if (!in_array($action, ['station-walk', 'passenger-walk'], true)) {
            return self::response(['error' => 'Ação de movimentação inválida.'], 400);
        }
        $x = $input['x'] ?? null;
        $z = $input['z'] ?? null;
        $yaw = $input['yaw'] ?? 0;
        if (!is_numeric($x) || !is_numeric($z) || !is_numeric($yaw)
            || !is_finite((float) $x) || !is_finite((float) $z) || !is_finite((float) $yaw)) {
            return self::response(['error' => 'Posição ou orientação do avatar inválida.'], 400);
        }

        try {
            $pdo->beginTransaction();
            $lock = self::lockSuffix($pdo);
            $occupant = $pdo->prepare('SELECT station_id,ship_id,mode,room_pos_x,room_pos_z FROM station_occupants WHERE user_id=? LIMIT 1' . $lock);
            $occupant->execute([$userId]);
            $where = $occupant->fetch(PDO::FETCH_ASSOC);
            if (!$where || ($action === 'station-walk' && $where['mode'] !== 'station')
                || ($action === 'passenger-walk' && $where['mode'] !== 'aboard')) {
                return self::failure($pdo, ['error' => 'Você não está na sala correta para mover o avatar.'], 409);
            }

            if ($action === 'passenger-walk') {
                $access = $pdo->prepare("SELECT 1 FROM ship_passengers WHERE passenger_id=? AND ship_id=? AND status='active' LIMIT 1" . $lock);
                $access->execute([$userId, (int) $where['ship_id']]);
                if (!$access->fetchColumn()) return self::failure($pdo, ['error' => 'Somente passageiros ativos podem andar no compartimento.'], 403);
            }

            $nextX = max(8.0, min(92.0, (float) $x));
            $nextZ = max(27.1, min(220.0, (float) $z));
            if ($action === 'passenger-walk') {
                $others = $pdo->prepare("SELECT user_id,room_pos_x,room_pos_z FROM station_occupants WHERE ship_id=? AND mode='aboard' ORDER BY user_id" . $lock);
                $others->execute([(int) $where['ship_id']]);
                $scaleX = .089; $scaleZ = .055; $centerX = 50.0; $centerZ = 123.55;
                $collisionError = 'Outro passageiro ocupa esse espaço.';
            } else {
                $others = $pdo->prepare("SELECT user_id,room_pos_x,room_pos_z FROM station_occupants WHERE station_id=? AND mode='station' ORDER BY user_id" . $lock);
                $others->execute([(int) $where['station_id']]);
                $scaleX = .244; $scaleZ = .434; $centerX = 50.0; $centerZ = 66.5;
                $collisionError = 'Outro jogador ocupa esse espaço.';
            }

            $targetX = ($nextX - $centerX) * $scaleX;
            $targetZ = ($nextZ - $centerZ) * $scaleZ;
            $startX = ((float) $where['room_pos_x'] - $centerX) * $scaleX;
            $startZ = ((float) $where['room_pos_z'] - $centerZ) * $scaleZ;
            foreach ($others->fetchAll(PDO::FETCH_ASSOC) as $other) {
                if ((int) $other['user_id'] === $userId) continue;
                $otherX = ((float) $other['room_pos_x'] - $centerX) * $scaleX;
                $otherZ = ((float) $other['room_pos_z'] - $centerZ) * $scaleZ;
                $distance = hypot($targetX - $otherX, $targetZ - $otherZ);
                $startDistance = hypot($startX - $otherX, $startZ - $otherZ);
                if ($distance < .92 && ($startDistance >= .92 || $distance < $startDistance - .002)) {
                    return self::failure($pdo, ['error' => $collisionError], 409);
                }
            }

            $update = $pdo->prepare('UPDATE station_occupants SET room_pos_x=?,room_pos_z=?,room_yaw=? WHERE user_id=?');
            $update->execute([$nextX, $nextZ, (float) $yaw, $userId]);
            if ($update->rowCount() !== 1) return self::failure($pdo, ['error' => 'A posição do avatar não pôde ser salva.'], 409);
            $pdo->commit();
            return self::response(['ok' => true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function lockSuffix(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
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
