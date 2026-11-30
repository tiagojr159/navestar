<?php
declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require_once __DIR__ . '/src/Security/Csrf.php';
if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST','PUT','PATCH','DELETE'], true)) {
    \NaveStar\Security\Csrf::enforce($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mpResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mpInput(): array
{
    $input = json_decode(file_get_contents('php://input'), true);
    return is_array($input) ? $input : [];
}

function mpSessionSetNested(string $key, $itemKey, $value): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $items = is_array($_SESSION[$key] ?? null) ? $_SESSION[$key] : [];
    $items[$itemKey] = $value;
    $_SESSION[$key] = $items;
    session_write_close();
}

function mpAreFriends(PDO $pdo, int $first, int $second): bool
{
    $query = $pdo->prepare("SELECT 1 FROM friend_requests WHERE status='accepted' AND ((requester_id=? AND recipient_id=?) OR (requester_id=? AND recipient_id=?)) LIMIT 1");
    $query->execute([$first, $second, $second, $first]);
    return (bool)$query->fetchColumn();
}

function mpCallId(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

function mpEnsureFuelDrops(PDO $pdo): void {\NaveStar\Database\SchemaGuard::requireColumn($pdo, 'ship_wrecks', 'fuel_units'); }
function mpEnsurePlayerKillerMarks(PDO $pdo): void
{
    \NaveStar\Database\SchemaGuard::requireColumn($pdo, 'users', 'ship_kills');
    \NaveStar\Database\SchemaGuard::requireColumn($pdo, 'ship_wrecks', 'destroyed_by_user_id');
}
function mpEnsureTowSystem(PDO $pdo): void
{
    foreach (['ship_tows', 'ship_rescue_requests', 'equipment'] as $table) \NaveStar\Database\SchemaGuard::requireTable($pdo, $table);
    if (!$pdo->query("SELECT 1 FROM equipment WHERE code='tractor_array' LIMIT 1")->fetchColumn()) {
        throw new RuntimeException('Equipamento rebocador ausente. Execute php bin/migrate.php migrate.');
    }
}
function mpEnsurePassengerRequests(PDO $pdo): void { \NaveStar\Database\SchemaGuard::requireTable($pdo, 'ship_passenger_requests'); }
$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId < 1) {
    mpResponse(['error' => 'Entre na sua conta para jogar no multiplayer.'], 401);
}
// Release the session lock before database work so slow/offline MySQL cannot
// serialize page loads and the many multiplayer polling requests.
session_write_close();

try {
    require_once __DIR__ . '/database/connection.php';
    require_once __DIR__ . '/voice-message-storage.php';
    require_once __DIR__ . '/call-socket-auth.php';
require_once __DIR__ . '/rare-asteroids.php';
require_once __DIR__ . '/src/Database/SchemaGuard.php';
require_once __DIR__ . '/src/Policies/PlanarWorldPolicy.php';
require_once __DIR__ . '/src/Policies/FlightMovementPolicy.php';
require_once __DIR__ . '/src/Services/StationRoomService.php';
require_once __DIR__ . '/src/Services/StationBankService.php';
require_once __DIR__ . '/src/Services/StationWeaponService.php';
require_once __DIR__ . '/src/Services/StationTradeService.php';
require_once __DIR__ . '/src/Services/TowingService.php';
require_once __DIR__ . '/src/Services/StationFuelService.php';
require_once __DIR__ . '/src/Services/StationRepairService.php';
require_once __DIR__ . '/src/Services/StationSaleService.php';
require_once __DIR__ . '/src/Services/ShipyardService.php';
require_once __DIR__ . '/src/Services/DockingService.php';
require_once __DIR__ . '/src/Services/StationCombatService.php';
require_once __DIR__ . '/src/Services/CrewService.php';
require_once __DIR__ . '/src/Services/CommonMiningService.php';
require_once __DIR__ . '/src/Services/RareMiningService.php';
require_once __DIR__ . '/src/Services/IceMiningService.php';
require_once __DIR__ . '/src/Services/CargoJettisonService.php';
require_once __DIR__ . '/src/Services/AsteroidImpactService.php';
require_once __DIR__ . '/src/Services/TowEquipmentService.php';
require_once __DIR__ . '/src/Services/CombatWorldService.php';
require_once __DIR__ . '/src/Services/ShipRespawnService.php';
require_once __DIR__ . '/src/Services/FlightSyncService.php';
require_once __DIR__ . '/src/Services/AsteroidFieldService.php';
require_once __DIR__ . '/src/Services/MultiplayerStateService.php';
require_once __DIR__ . '/src/Services/CommonAsteroidCombatService.php';
require_once __DIR__ . '/src/Services/PassengerService.php';
require_once __DIR__ . '/src/Services/WreckLootService.php';
require_once __DIR__ . '/src/Services/MissionContractService.php';
require_once __DIR__ . '/src/Controllers/UserLayoutController.php';
    require_once __DIR__ . '/combat-rules.php';
    $pdo = db();
    $action = $_GET['action'] ?? '';
    require_once __DIR__ . '/communications-api.php';
    commsHandle($pdo, $userId, (string)$action);

    if (in_array($action, ['control-layout', 'station-panel-layout'], true)) {
        $layoutMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $layoutInput = $layoutMethod === 'POST' ? mpInput() : [];
        $result = \NaveStar\Controllers\UserLayoutController::handle($pdo, $userId, (string) $action, $layoutMethod, $layoutInput);
        mpResponse($result['body'], $result['status']);
    }
    if (in_array($action, ['station-call-status','station-call-signal','station-call-poll'], true)) {
        $here=$pdo->prepare("SELECT so.station_id,so.room_pos_z,ss.code FROM station_occupants so JOIN space_stations ss ON ss.id=so.station_id WHERE so.user_id=? AND so.mode='station' LIMIT 1");
        $here->execute([$userId]); $location=$here->fetch(PDO::FETCH_ASSOC);
        if(!$location) mpResponse(['active'=>false]);
        $stationId=(int)$location['station_id']; $roomZ=(float)$location['room_pos_z'];
        $roomCode=\NaveStar\Services\StationRoomService::roomCode((string)$location['code'],$roomZ);[$roomMin,$roomMax]=\NaveStar\Services\StationRoomService::roomRange((string)$location['code'],$roomZ);
        $pdo->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);
        $peerQuery=$pdo->prepare("SELECT so.user_id,u.username,so.room_pos_z FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.station_id=? AND so.mode='station' AND so.user_id<>? AND so.room_pos_z>=? AND so.room_pos_z<? AND u.is_active=1 AND u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND) ORDER BY so.user_id");
        $peerQuery->execute([$stationId,$userId,$roomMin,$roomMax]); $peers=array_map(static fn($r)=>['id'=>(int)$r['user_id'],'name'=>$r['username']],$peerQuery->fetchAll(PDO::FETCH_ASSOC));
        if($action==='station-call-status') {
            $iceServers=[['urls'=>'stun:stun.l.google.com:19302'],['urls'=>'stun:stun.cloudflare.com:3478']];
            $turnUrl=(string)(getenv('NAVE_TURN_URLS')?:'');$turnUser=(string)(getenv('NAVE_TURN_USERNAME')?:'');$turnPassword=(string)(getenv('NAVE_TURN_PASSWORD')?:'');
            if($turnUrl!==''&&$turnUser!==''&&$turnPassword!=='')$iceServers[]=['urls'=>array_map('trim',explode(',',$turnUrl)),'username'=>$turnUser,'credential'=>$turnPassword];
            mpResponse(['active'=>true,'stationId'=>$stationId,'roomCode'=>$roomCode,'userId'=>$userId,'peers'=>$peers,'iceServers'=>$iceServers]);
        }
        if($action==='station-call-signal') {
            if($_SERVER['REQUEST_METHOD']!=='POST')mpResponse(['error'=>'Use POST para sinalizar a chamada.'],405);
            $input=mpInput();$type=(string)($input['type']??'');$peerId=(int)($input['peer_id']??0);$payload=$input['payload']??null;$mode=(string)($input['mode']??'voice');$isRoomCall=!empty($input['room_call']);
            if(!in_array($type,['offer','answer','ice','close'],true)||!in_array($mode,['voice','video','screen'],true)||($type!=='close'&&!is_array($payload)))mpResponse(['error'=>'Sinal de chamada invalido.'],400);
            $peerIds=array_map(static fn($p)=>(int)$p['id'],$peers);if($peerId===$userId||!in_array($peerId,$peerIds,true))mpResponse(['error'=>'O outro piloto precisa estar no mesmo compartimento.'],403);
            $wrapped=['station_call'=>$isRoomCall?2:1,'mode'=>$mode,'data'=>$payload];if($isRoomCall){$groupId=(string)($input['group_id']??'');if($groupId!==$stationId.':'.$roomCode)mpResponse(['error'=>'A chamada pertence a outro compartimento.'],403);$wrapped['group_id']=$groupId;}$encoded=json_encode($wrapped,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if(strlen($encoded)>16000)mpResponse(['error'=>'Sinal de chamada excede o limite.'],413);
            $pdo->prepare('INSERT INTO station_voice_signals_v2(station_id,sender_id,recipient_id,signal_type,payload) VALUES(?,?,?,?,?)')->execute([$stationId,$userId,$peerId,$type,$encoded]);mpResponse(['ok'=>true]);
        }
        if(random_int(1,120)===1)$pdo->exec("DELETE FROM station_voice_signals_v2 WHERE created_at<DATE_SUB(NOW(),INTERVAL 1 HOUR)");
        $signalsQuery=$pdo->prepare("SELECT id,sender_id,signal_type,payload FROM station_voice_signals_v2 WHERE station_id=? AND recipient_id=? AND read_at IS NULL AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE) AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.station_call')) IN ('1','2') ORDER BY id LIMIT 60");$signalsQuery->execute([$stationId,$userId]);$signals=$signalsQuery->fetchAll(PDO::FETCH_ASSOC);
        if($signals){$signalIds=array_map('intval',array_column($signals,'id'));$pdo->exec('UPDATE station_voice_signals_v2 SET read_at=NOW() WHERE recipient_id='.$userId.' AND id IN ('.implode(',',$signalIds).')');}
        // The signal was authorized when it was sent. Do not discard a pending invite
        // merely because the caller's presence heartbeat expired before this poll.
        foreach($signals as &$signal){$signal['sender_id']=(int)$signal['sender_id'];$signal['payload']=$signal['payload']?json_decode($signal['payload'],true):null;}unset($signal);
        mpResponse(['active'=>true,'stationId'=>$stationId,'roomCode'=>$roomCode,'signals'=>$signals]);
    }

    if (in_array($action, ['station-voice-status','station-voice-signal','station-voice-poll'], true)) {
        $here=$pdo->prepare("SELECT so.station_id,so.room_pos_z,ss.code FROM station_occupants so JOIN space_stations ss ON ss.id=so.station_id WHERE so.user_id=? AND so.mode='station' LIMIT 1");$here->execute([$userId]);$hereRow=$here->fetch(PDO::FETCH_ASSOC);$stationId=(int)($hereRow['station_id']??0);if(!$stationId)mpResponse(['active'=>false]);
        $z=(float)$hereRow['room_pos_z'];$roomCode=\NaveStar\Services\StationRoomService::roomCode((string)$hereRow['code'],$z);[$min,$max]=\NaveStar\Services\StationRoomService::roomRange((string)$hereRow['code'],$z);$pdo->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);
        $q=$pdo->prepare("SELECT so.user_id,u.username FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.station_id=? AND so.mode='station' AND so.user_id<>? AND so.room_pos_z>=? AND so.room_pos_z<? AND u.is_active=1 AND u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND) ORDER BY so.user_id");$q->execute([$stationId,$userId,$min,$max]);$peers=array_map(static fn($r)=>['id'=>(int)$r['user_id'],'name'=>$r['username']],$q->fetchAll(PDO::FETCH_ASSOC));
        if($action==='station-voice-status'){$ice=[['urls'=>'stun:stun.l.google.com:19302'],['urls'=>'stun:stun.cloudflare.com:3478']];$url=(string)(getenv('NAVE_TURN_URLS')?:'');$user=(string)(getenv('NAVE_TURN_USERNAME')?:'');$pass=(string)(getenv('NAVE_TURN_PASSWORD')?:'');if($url!==''&&$user!==''&&$pass!=='')$ice[]=['urls'=>array_map('trim',explode(',',$url)),'username'=>$user,'credential'=>$pass];mpResponse(['active'=>true,'stationId'=>$stationId,'roomCode'=>$roomCode,'userId'=>$userId,'peers'=>$peers,'iceServers'=>$ice]);}
        if($action==='station-voice-signal'){if($_SERVER['REQUEST_METHOD']!=='POST')mpResponse(['error'=>'Use POST.'],405);$in=mpInput();$type=(string)($in['type']??'');$peer=(int)($in['peer_id']??0);$payload=$in['payload']??null;if(!in_array($type,['offer','answer','ice','close'],true)||($type!=='close'&&!is_array($payload)))mpResponse(['error'=>'Sinal invalido.'],400);$ids=array_map(static fn($p)=>(int)$p['id'],$peers);if($peer===$userId||!in_array($peer,$ids,true))mpResponse(['error'=>'Jogador fora destÃ¡ sala.'],403);$encoded=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if($encoded!==false&&strlen($encoded)>16000)mpResponse(['error'=>'Sinal excede limite.'],413);$pdo->prepare('INSERT INTO station_voice_signals_v2(station_id,sender_id,recipient_id,signal_type,payload) VALUES(?,?,?,?,?)')->execute([$stationId,$userId,$peer,$type,$encoded]);mpResponse(['ok'=>true]);}
        $q=$pdo->prepare("SELECT id,sender_id,signal_type,payload FROM station_voice_signals_v2 WHERE station_id=? AND recipient_id=? AND read_at IS NULL AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE) AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.station_call')),'0') NOT IN ('1','2') AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.passenger_voice')),'0')<>'1' ORDER BY id LIMIT 60");$q->execute([$stationId,$userId]);$signals=$q->fetchAll(PDO::FETCH_ASSOC);if($signals){$ids=array_map('intval',array_column($signals,'id'));$pdo->exec('UPDATE station_voice_signals_v2 SET read_at=NOW() WHERE recipient_id='.$userId.' AND id IN ('.implode(',',$ids).')');}foreach($signals as &$signal){$signal['sender_id']=(int)$signal['sender_id'];$signal['payload']=$signal['payload']?json_decode($signal['payload'],true):null;}unset($signal);mpResponse(['active'=>true,'signals'=>$signals]);
    }

    if (in_array($action, ['passenger-voice-status','passenger-voice-signal','passenger-voice-poll'], true)) {
        $here=$pdo->prepare("SELECT so.ship_id,p.ship_id AS passenger_ship_id FROM station_occupants so LEFT JOIN ship_passengers p ON p.passenger_id=so.user_id AND p.status='active' WHERE so.user_id=? AND so.mode='aboard' LIMIT 1");$here->execute([$userId]);$where=$here->fetch(PDO::FETCH_ASSOC);$ship=(int)($where['passenger_ship_id']??$where['ship_id']??0);if(!$ship)mpResponse(['active'=>false]);$pdo->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);
        $q=$pdo->prepare("SELECT so.user_id,u.username FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.ship_id=? AND so.mode='aboard' AND so.user_id<>? AND u.is_active=1 AND u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND) ORDER BY so.user_id");$q->execute([$ship,$userId]);$peers=array_map(static fn($r)=>['id'=>(int)$r['user_id'],'name'=>$r['username']],$q->fetchAll(PDO::FETCH_ASSOC));
        if($action==='passenger-voice-status'){$ice=[['urls'=>'stun:stun.l.google.com:19302'],['urls'=>'stun:stun.cloudflare.com:3478']];$url=(string)(getenv('NAVE_TURN_URLS')?:'');$user=(string)(getenv('NAVE_TURN_USERNAME')?:'');$pass=(string)(getenv('NAVE_TURN_PASSWORD')?:'');if($url!==''&&$user!==''&&$pass!=='')$ice[]=['urls'=>array_map('trim',explode(',',$url)),'username'=>$user,'credential'=>$pass];mpResponse(['active'=>true,'shipId'=>$ship,'userId'=>$userId,'peers'=>$peers,'iceServers'=>$ice]);}
        if($action==='passenger-voice-signal'){if($_SERVER['REQUEST_METHOD']!=='POST')mpResponse(['error'=>'Use POST.'],405);$in=mpInput();$type=(string)($in['type']??'');$peer=(int)($in['peer_id']??0);$payload=$in['payload']??null;if(!in_array($type,['offer','answer','ice','close'],true)||($type!=='close'&&!is_array($payload)))mpResponse(['error'=>'Sinal invalido.'],400);$ids=array_map(static fn($p)=>(int)$p['id'],$peers);if($peer===$userId||!in_array($peer,$ids,true))mpResponse(['error'=>'Jogador fora destÃ¡ nave.'],403);$encoded=json_encode(['passenger_voice'=>1,'signal_type'=>$type,'data'=>$payload],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if(strlen($encoded)>16000)mpResponse(['error'=>'Sinal excede limite.'],413);$pdo->prepare('INSERT INTO station_voice_signals_v2(station_id,sender_id,recipient_id,signal_type,payload) VALUES(?,?,?,?,?)')->execute([$ship,$userId,$peer,$type,$encoded]);mpResponse(['ok'=>true]);}
        $q=$pdo->prepare("SELECT id,sender_id,signal_type,payload FROM station_voice_signals_v2 WHERE station_id=? AND recipient_id=? AND read_at IS NULL AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE) AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.passenger_voice'))='1' ORDER BY id LIMIT 60");$q->execute([$ship,$userId]);$signals=$q->fetchAll(PDO::FETCH_ASSOC);if($signals){$ids=array_map('intval',array_column($signals,'id'));$pdo->exec('UPDATE station_voice_signals_v2 SET read_at=NOW() WHERE recipient_id='.$userId.' AND id IN ('.implode(',',$ids).')');}foreach($signals as &$signal){$signal['sender_id']=(int)$signal['sender_id'];$wrap=$signal['payload']?json_decode($signal['payload'],true):null;$signal['signal_type']=$wrap['signal_type']??$signal['signal_type'];$signal['payload']=$wrap['data']??null;}unset($signal);mpResponse(['active'=>true,'signals'=>$signals]);
    }

    if (in_array($action, ['crew-voice-status','crew-voice-signal','crew-voice-poll'], true)) {
        $crewQuery = $pdo->prepare("SELECT sc.ship_id,sc.captain_id,sc.copilot_id FROM ship_crew sc WHERE sc.status='active' AND (sc.captain_id=? OR sc.copilot_id=?) LIMIT 1");
        $crewQuery->execute([$userId,$userId]); $crew=$crewQuery->fetch(PDO::FETCH_ASSOC); $shipId=0; $role=''; $memberIds=[];
        if($crew){$shipId=(int)$crew['ship_id'];$role=(int)$crew['captain_id']===$userId?'pilot':'copilot';$memberIds=[(int)$crew['captain_id'],(int)$crew['copilot_id']];}
        else{
            $passengerCheck=$pdo->prepare("SELECT ship_id FROM ship_passengers WHERE passenger_id=? AND status='active' LIMIT 1");$passengerCheck->execute([$userId]);$shipId=(int)$passengerCheck->fetchColumn();
            if($shipId)$role='passenger';else{$pilotCheck=$pdo->prepare("SELECT s.id FROM ships s WHERE s.user_id=? AND s.is_active=1 AND EXISTS(SELECT 1 FROM ship_passengers p WHERE p.ship_id=s.id AND p.status='active') LIMIT 1");$pilotCheck->execute([$userId]);$shipId=(int)$pilotCheck->fetchColumn();if($shipId)$role='pilot';}
            if(!$shipId)mpResponse(['active'=>false]);
            $captainQuery=$pdo->prepare('SELECT user_id FROM ships WHERE id=?');$captainQuery->execute([$shipId]);$memberIds[]=(int)$captainQuery->fetchColumn();
            $copilotQuery=$pdo->prepare("SELECT copilot_id FROM ship_crew WHERE ship_id=? AND status='active'");$copilotQuery->execute([$shipId]);$copilotId=(int)$copilotQuery->fetchColumn();if($copilotId)$memberIds[]=$copilotId;
        }
        $passengersQuery=$pdo->prepare("SELECT passenger_id FROM ship_passengers WHERE ship_id=? AND status='active'");$passengersQuery->execute([$shipId]);foreach($passengersQuery->fetchAll(PDO::FETCH_COLUMN) as $passengerId)$memberIds[]=(int)$passengerId;
        $memberIds=array_values(array_unique(array_filter($memberIds,static fn($id)=>$id>0)));if(!in_array($userId,$memberIds,true))mpResponse(['active'=>false]);
        $copilotCheck=$pdo->prepare("SELECT 1 FROM ship_crew WHERE ship_id=? AND status='active' LIMIT 1");$copilotCheck->execute([$shipId]);$hasCopilot=(bool)$copilotCheck->fetchColumn();
        $ids=implode(',',array_map('intval',$memberIds));$onlineRows=$pdo->query("SELECT id,username FROM users WHERE is_active=1 AND id IN ($ids) AND last_seen_at>=DATE_SUB(NOW(),INTERVAL 20 SECOND)")->fetchAll(PDO::FETCH_ASSOC);$onlineMap=[];foreach($onlineRows as $row)$onlineMap[(int)$row['id']]=$row['username'];
        $peers=[];foreach($memberIds as $memberId)if($memberId!==$userId&&isset($onlineMap[$memberId]))$peers[]=['id'=>$memberId,'name'=>$onlineMap[$memberId]];
        if ($action === 'crew-voice-status') {
            $pdo->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);
            $iceServers=[['urls'=>'stun:stun.l.google.com:19302'],['urls'=>'stun:stun.cloudflare.com:3478']];
            $turnUrl=(string)(getenv('NAVE_TURN_URLS')?:''); $turnUser=(string)(getenv('NAVE_TURN_USERNAME')?:''); $turnPassword=(string)(getenv('NAVE_TURN_PASSWORD')?:'');
            if($turnUrl!==''&&$turnUser!==''&&$turnPassword!=='')$iceServers[]=['urls'=>array_map('trim',explode(',',$turnUrl)),'username'=>$turnUser,'credential'=>$turnPassword];
            mpResponse(['active'=>true,'shipId'=>$shipId,'userId'=>$userId,'role'=>$role,'hasCopilot'=>$hasCopilot,'peers'=>$peers,'iceServers'=>$iceServers]);
        }
        if (random_int(1,120)===1) $pdo->exec("DELETE FROM crew_voice_signals WHERE created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        if ($action === 'crew-voice-signal') {
            if ($_SERVER['REQUEST_METHOD']!=='POST') mpResponse(['error'=>'Use POST para sinalizar o intercom.'],405);
            $input=mpInput(); $type=(string)($input['type']??''); $payload=$input['payload']??null; $peerId=(int)($input['peer_id']??0);
            if (!in_array($type,['offer','answer','ice','close'],true) || ($type!=='close' && !is_array($payload))) mpResponse(['error'=>'Sinal WebRTC invÃ¡lido.'],400);
            $encoded=$payload===null?null:json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if ($encoded!==null && strlen($encoded)>16000) mpResponse(['error'=>'Sinal WebRTC excede o limite.'],413);
            $stmt=$pdo->prepare('INSERT INTO crew_voice_signals(ship_id,sender_id,recipient_id,signal_type,payload) VALUES(?,?,?,?,?)');
            if($peerId===$userId||!in_array($peerId,$memberIds,true))mpResponse(['error'=>'Este jogador nao faz parte da tripulacao destÃ¡ nave.'],403);
            $stmt->execute([$shipId,$userId,$peerId,$type,$encoded]); mpResponse(['ok'=>true]);
        }
        $q=$pdo->prepare("SELECT id,sender_id,signal_type,payload FROM crew_voice_signals WHERE ship_id=? AND recipient_id=? AND read_at IS NULL AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE) ORDER BY id LIMIT 40");
        $q->execute([$shipId,$userId]); $signals=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($signals) { $ids=array_map('intval',array_column($signals,'id')); $pdo->exec('UPDATE crew_voice_signals SET read_at=NOW() WHERE recipient_id='.$userId.' AND id IN ('.implode(',',$ids).')'); }
        foreach($signals as &$signal){$signal['sender_id']=(int)$signal['sender_id'];$signal['payload']=$signal['payload']?json_decode($signal['payload'],true):null;} unset($signal);
        mpResponse(['active'=>true,'shipId'=>$shipId,'signals'=>$signals]);
    }

    if ($action === 'call-socket-token') {
        $socketConfig = require __DIR__ . '/call-socket-config.php';
        mpResponse(['token' => callSocketIssueToken($userId), 'expires_in' => 90, 'url'=>(string)(getenv('NAVE_CALL_SOCKET_URL')?:''), 'port'=>(int)$socketConfig['port']]);
    }

    if ($action === 'rare-asteroids') {
        ensureRareAsteroids($pdo);
        $result = \NaveStar\Services\AsteroidFieldService::listForPilot($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'rare-mine') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') mpResponse(['error'=>'Use POST para minerar.'],405);
        ensureRareAsteroids($pdo);
        $result = \NaveStar\Services\RareMiningService::mine($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'common-mine') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para minerar.'],405);
        $result = \NaveStar\Services\CommonMiningService::mine($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'ice-asteroids') {
        ensureIceAsteroids($pdo);
        $result = \NaveStar\Services\AsteroidFieldService::listIceForPilot($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'ice-mine') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') mpResponse(['error'=>'Use POST para coletar gelo.'],405);
        ensureIceAsteroids($pdo);
        $result = \NaveStar\Services\IceMiningService::mineAsteroid($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'moon-ice-mine') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') mpResponse(['error'=>'Use POST para extrair gelo da lua.'],405);
        $result = \NaveStar\Services\IceMiningService::mineMoon($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'state') {
        mpEnsureTowSystem($pdo);
        $result = \NaveStar\Services\MultiplayerStateService::state($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'sync') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') mpResponse(['error' => 'Use POST para sincronizar a nave.'], 405);
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) mpResponse(['error' => 'Dados de nave inválidos.'], 400);
        $result = \NaveStar\Services\FlightSyncService::sync($pdo, $userId, $data, (string)($_SESSION['username'] ?? 'piloto'));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'asteroid-impact') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') mpResponse(['error' => 'Use POST para registrar impacto.'], 405);
        $last = is_array($_SESSION['asteroid_impact_at'] ?? null) ? $_SESSION['asteroid_impact_at'] : [];
        $result = \NaveStar\Services\AsteroidImpactService::apply($pdo, $userId, mpInput(), $last);
        if ($result['impacted']) mpSessionSetNested('asteroid_impact_at', (int)$result['ship_id'], time());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'cargo-jettison') {
        mpEnsureFuelDrops($pdo);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') mpResponse(['error' => 'Use POST para descartar a carga.'], 405);
        $result = \NaveStar\Services\CargoJettisonService::jettison($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'combat-world') {
        mpEnsureTowSystem($pdo);
        mpEnsureFuelDrops($pdo);
        $result = \NaveStar\Services\CombatWorldService::state($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'weapon-reload') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para recarregar.'],405);
        $result = \NaveStar\Services\StationWeaponService::reload($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'ship-attack' || $action === 'weapon-fire') {
        mpEnsurePlayerKillerMarks($pdo);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST para atacar.'], 405);
        $attackInput=mpInput(); $targetUserId=(int)($attackInput['user_id']??0); $requestedKind=(string)($attackInput['kind']??''); $asteroidCode=trim((string)($attackInput['asteroid_id']??'')); $weaponCodes=['pulse'=>'pulse_cannon','ion'=>'ion_cannon','heavy'=>'heavy_plasma_cannon','singularity'=>'singularity_cannon'];
        if ($targetUserId < 0 || ($targetUserId === 0 && $action === 'ship-attack') || $targetUserId === $userId) mpResponse(['error' => 'Alvo invÃ¡lido.'], 400);
        $crewAttackQuery=$pdo->prepare("SELECT captain_id FROM ship_crew WHERE copilot_id=? AND status='active' LIMIT 1"); $crewAttackQuery->execute([$userId]);
        $attackerUserId=(int)($crewAttackQuery->fetchColumn() ?: $userId);
        if ($asteroidCode !== '' && ($action !== 'weapon-fire' || $targetUserId !== 0 || !preg_match('/^asteroide_\d{3}$/', $asteroidCode))) mpResponse(['error'=>'Alvo de asteroide invalido.'],400);
        // A row per ship/weapon serializes cadence across pilot, copilot and browser tabs.
        \NaveStar\Database\SchemaGuard::requireTable($pdo, 'ship_weapon_cooldowns');
        $pdo->beginTransaction();
        $shipsQuery = $pdo->prepare('SELECT id,user_id,pos_x,pos_y,pos_z,heading,pitch,hull_hp,ship_class,iron_kg,nickel_kg,cobalt_kg,energy_units,docked_station_id,last_flight_sync_at,TIMESTAMPDIFF(MICROSECOND,last_flight_sync_at,CURRENT_TIMESTAMP(6))/1000000 AS sync_elapsed_seconds FROM ships WHERE user_id IN (?,?) AND is_active=1 ORDER BY user_id FOR UPDATE');
        $shipsQuery->execute([$attackerUserId,$targetUserId]);
        $ships = [];
        foreach ($shipsQuery->fetchAll(PDO::FETCH_ASSOC) as $row) $ships[(int)$row['user_id']] = $row;
        $attacker = $ships[$attackerUserId] ?? null;
        $target = $ships[$targetUserId] ?? null;
        if (!$attacker || $attacker['docked_station_id'] !== null || (int)$attacker['hull_hp'] < 1 || ($attacker['ship_class'] ?? '') === 'freighter') mpResponse(['error'=>'Sua nave não está disponível para combate.'], 409);
        if ($targetUserId && (!$target || (int)$attacker['id'] === (int)$target['id'] || $target['docked_station_id'] !== null || (int)$target['hull_hp'] < 1)) mpResponse(['error'=>'Alvo indisponível para combate.'], 409);
        if (!isset($weaponCodes[$requestedKind])) mpResponse(['error'=>'Selecione uma arma equipada.'], 400);
        $shotYaw = $attackInput['yaw'] ?? $attacker['heading'];
        $shotPitch = $attackInput['pitch'] ?? $attacker['pitch'];
        if (!is_numeric($shotYaw) || !is_numeric($shotPitch) || !is_finite((float)$shotYaw) || !is_finite((float)$shotPitch) || abs((float)$shotPitch) > 1.35) mpResponse(['error'=>'Direcao de tiro invalida.'], 400);
        if (!\NaveStar\Policies\FlightMovementPolicy::allowsHeading((float)$attacker['heading'], (float)$shotYaw, (float)$attacker['sync_elapsed_seconds'])) mpResponse(['error'=>'A direcao do disparo nao corresponde a rotacao possivel da nave.'],409);
        $asteroidTarget = null;
        $worldCatalog = null;
        $commonAsteroids = [];
        if ($asteroidCode !== '') {
            \NaveStar\Database\SchemaGuard::requireTable($pdo, 'world_asteroid_combat_state');
            $worldCatalog = require_once __DIR__ . '/world-catalog.php';
            $commonAsteroids = worldGenerateAsteroids();
            foreach ($commonAsteroids as $body) if ($body['id'] === $asteroidCode) { $asteroidTarget = $body + ['pos_x'=>$body['x'],'pos_z'=>$body['z']]; break; }
            if (!$asteroidTarget) mpResponse(['error'=>'Asteroide indisponivel.'],404);
        }
        $distance = $target ? hypot((float)$attacker['pos_x'] - (float)$target['pos_x'], (float)$attacker['pos_z'] - (float)$target['pos_z']) : 0;
        $hitTarget = $target ?: $asteroidTarget;
        $hit = $hitTarget && combatAlignedHit($attacker, $hitTarget, (float)$shotYaw, 0.0);
        if ($hit) {
            if ($worldCatalog === null) $worldCatalog=require_once __DIR__ . '/world-catalog.php';
            $obstacles=[];
            foreach (($worldCatalog['bodies'] ?? []) as $body) {
                $type=strtolower((string)($body['type']??''));
                if ($type==='lua'||$type==='estrela'||$type==='planeta'||strpos($type,'planeta ')===0) $obstacles[]=['x'=>(float)$body['x'],'z'=>(float)$body['z'],'r'=>(float)$body['r']];
            }
            $stationObstacles=$pdo->query('SELECT pos_x,pos_z,radius FROM space_stations WHERE is_active=1 AND hull_hp>0')->fetchAll(PDO::FETCH_ASSOC);
            if (!$commonAsteroids) $commonAsteroids=worldGenerateAsteroids();
            foreach ($commonAsteroids as $body) if ($body['id'] !== $asteroidCode) $obstacles[]=['x'=>(float)$body['x'],'z'=>(float)$body['z'],'r'=>(float)$body['r']];
            $nearbyShips=$pdo->prepare('SELECT id,pos_x AS x,pos_z AS z FROM ships WHERE is_active=1 AND hull_hp>0 AND docked_station_id IS NULL AND ABS(pos_x-?)<=25000 AND ABS(pos_z-?)<=25000');
            $nearbyShips->execute([(float)$attacker['pos_x'],(float)$attacker['pos_z']]);
            foreach ($nearbyShips->fetchAll(PDO::FETCH_ASSOC) as $shipObstacle) {
                if ((int)$shipObstacle['id'] !== (int)$attacker['id'] && (!$target || (int)$shipObstacle['id'] !== (int)$target['id'])) $obstacles[]=['x'=>(float)$shipObstacle['x'],'z'=>(float)$shipObstacle['z'],'r'=>60];
            }
            $hit=combatPathIsClear($attacker,$hitTarget,array_merge($obstacles,$stationObstacles));
        }
        $nowMs = (int)floor(microtime(true)*1000);
        $pdo->prepare('INSERT IGNORE INTO ship_weapon_cooldowns(ship_id,weapon_kind) VALUES (?,?)')->execute([(int)$attacker['id'],$requestedKind]);
        $cooldownQuery=$pdo->prepare('SELECT fired_at_ms FROM ship_weapon_cooldowns WHERE ship_id=? AND weapon_kind=? FOR UPDATE');
        $cooldownQuery->execute([(int)$attacker['id'],$requestedKind]);
        $waitMs = combatWeaponInterval($requestedKind) - ($nowMs-(int)$cooldownQuery->fetchColumn());
        if ($waitMs > 0) mpResponse(['error'=>'Arma recarregando.', 'retryAfterMs'=>$waitMs],429);
        $requestedCode=$weaponCodes[$requestedKind]??'';
        $weaponQuery = $pdo->prepare("SELECT e.id,e.code,se.ammo_current FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type='weapon' AND (?='' OR e.code=?) ORDER BY e.id LIMIT 1 FOR UPDATE");
        $weaponQuery->execute([(int)$attacker['id'],$requestedCode,$requestedCode]);
        $weapon = $weaponQuery->fetch(PDO::FETCH_ASSOC);
        if (!$weapon || !in_array($weapon['code'],['pulse_cannon','ion_cannon','heavy_plasma_cannon','singularity_cannon'],true)) mpResponse(['error'=>'Equipe um canhÃ£o na estaÃ§Ã£o antes de atacar.'], 409);
        if ((int)$weapon['ammo_current'] < 1) mpResponse(['error'=>'MuniÃ§Ã£o esgotada.'], 409);
        $damage = ['pulse_cannon'=>5,'ion_cannon'=>25,'heavy_plasma_cannon'=>55,'singularity_cannon'=>150][$weapon['code']];
        if ($weapon['code']==='pulse_cannon') {
            $upgrade=$pdo->prepare("SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND e.code='pulse_capacitor_mk2' AND se.quantity>0 LIMIT 1");
            $upgrade->execute([(int)$attacker['id']]);
            if ($upgrade->fetchColumn()) $damage=10;
        }
        if (($attacker['ship_class']??'explorer')==='attack') $damage=(int)round($damage*1.35);
        $asteroidState = null;
        if ($asteroidTarget && $hit) {
            $asteroidState=\NaveStar\Services\CommonAsteroidCombatService::applyHit($pdo,$asteroidCode,$damage,$nowMs,(float)$asteroidTarget['x'],(float)$asteroidTarget['z']);
            if (!$asteroidState['available']) {
                $pdo->rollBack();
                mpResponse(['error'=>'O asteroide esta destruido e ainda nao se regenerou.','retryAfterMs'=>max(1,$asteroidState['respawnAtMs']-$nowMs)],409);
            }
        }
        $pdo->prepare('UPDATE ship_equipment SET ammo_current=ammo_current-1 WHERE ship_id=? AND equipment_id=? AND ammo_current>0')->execute([(int)$attacker['id'],(int)$weapon['id']]);
        $pdo->prepare('UPDATE ship_weapon_cooldowns SET fired_at_ms=? WHERE ship_id=? AND weapon_kind=?')->execute([$nowMs,(int)$attacker['id'],$requestedKind]);
        if ($asteroidTarget) {
            $visibleAsteroidState = $asteroidState;
            if (!$visibleAsteroidState) {
                $currentStates=\NaveStar\Services\CommonAsteroidCombatService::states($pdo,[$asteroidCode]);
                $visibleAsteroidState=$currentStates[$asteroidCode]??['damage'=>0,'respawnAtMs'=>0];
            }
            $pdo->commit();
            mpResponse(['ok'=>true,'hit'=>(bool)$hit,'damage'=>$hit?$damage:0,'ammo'=>max(0,(int)$weapon['ammo_current']-1),'destroyed'=>(bool)($visibleAsteroidState['destroyed']??false),'asteroid'=>['id'=>$asteroidCode,'damage'=>(int)($visibleAsteroidState['damage']??0),'respawnAtMs'=>(int)($visibleAsteroidState['respawnAtMs']??0)]]);
        }
        if (!$hit) {
            $pdo->commit();
            mpResponse(['ok'=>true,'hit'=>false,'damage'=>0,'ammo'=>max(0,(int)$weapon['ammo_current']-1),'destroyed'=>false]);
        }
        $hull=max(0,(int)$target['hull_hp']-$damage);
        $wreckId=null;
        if ($hull===0) {
            $pdo->prepare('INSERT INTO ship_wrecks (destroyed_ship_id,owner_user_id,pos_x,pos_z,iron_kg,nickel_kg,cobalt_kg,energy_units,destroyed_by_user_id) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([(int)$target['id'],$targetUserId,(float)$target['pos_x'],(float)$target['pos_z'],25+(int)$target['iron_kg'],(int)$target['nickel_kg'],(int)$target['cobalt_kg'],50+(int)$target['energy_units'],$attackerUserId]);
            $wreckId=(int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE users SET ship_kills=ship_kills+1 WHERE id=?')->execute([$attackerUserId]);
            $pdo->prepare('UPDATE ships SET hull_hp=0,iron_kg=0,nickel_kg=0,cobalt_kg=0,energy_units=0,speed=0 WHERE id=?')->execute([(int)$target['id']]);
            $memberIds=[$targetUserId];
            $crewMembers=$pdo->prepare("SELECT captain_id,copilot_id FROM ship_crew WHERE ship_id=? AND status='active'");
            $crewMembers->execute([(int)$target['id']]);
            $crew=$crewMembers->fetch(PDO::FETCH_ASSOC);
            if($crew){$memberIds[]=(int)$crew['captain_id'];$memberIds[]=(int)$crew['copilot_id'];}
            $passengerMembers=$pdo->prepare("SELECT passenger_id FROM ship_passengers WHERE ship_id=? AND status='active'");
            $passengerMembers->execute([(int)$target['id']]);
            foreach($passengerMembers->fetchAll(PDO::FETCH_COLUMN) as $passengerId)$memberIds[]=(int)$passengerId;
            $memberIds=array_values(array_unique(array_filter($memberIds,static fn($id)=>$id>0)));
            if($memberIds){$placeholders=implode(',',array_fill(0,count($memberIds),'?'));$pdo->prepare("UPDATE station_occupants SET station_id=(SELECT id FROM space_stations WHERE is_active=1 AND hull_hp>0 ORDER BY POW(pos_x-?,2)+POW(pos_z-?,2),id LIMIT 1),mode='station',ship_id=NULL WHERE user_id IN ($placeholders) AND mode='aboard'")->execute(array_merge([(float)$target['pos_x'],(float)$target['pos_z']],$memberIds));}
            $pdo->prepare("DELETE FROM ship_crew WHERE ship_id=?")->execute([(int)$target['id']]);
            $pdo->prepare("UPDATE ship_passengers SET status='cancelled' WHERE ship_id=? AND status='active'")->execute([(int)$target['id']]);
        } else $pdo->prepare('UPDATE ships SET hull_hp=? WHERE id=?')->execute([$hull,(int)$target['id']]);
        $ammoQuery=$pdo->prepare("SELECT se.ammo_current FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=? AND se.is_equipped=1 AND e.code=? LIMIT 1");
        $ammoQuery->execute([(int)$attacker['id'],(string)$weapon['code']]);
        $ammo=(int)$ammoQuery->fetchColumn();
        $pdo->commit();
        mpResponse(['ok'=>true,'hit'=>true,'damage'=>$damage,'hull'=>$hull,'ammo'=>$ammo,'destroyed'=>$hull===0,'wreckId'=>$wreckId,'distance'=>round($distance)]);
    }

    if ($action === 'loot-claim') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para recolher o destro?o.'],405);
        $wreckId=(int)(mpInput()['wreck_id'] ?? 0);
        $result = \NaveStar\Services\WreckLootService::claim($pdo, $userId, $wreckId);
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'ship-respawn') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') mpResponse(['error' => 'Use POST para respawn.'], 405);
        $result = \NaveStar\Services\ShipRespawnService::respawn($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if (in_array($action, ['mission-start', 'mission-pickup', 'mission-payout', 'mission-cancel', 'mission-state'], true)) {
        \NaveStar\Database\SchemaGuard::requireTable($pdo, 'mission_payouts');
        \NaveStar\Database\SchemaGuard::requireTable($pdo, 'mission_contract_state');
        if ($action === 'mission-state') {
            $result = \NaveStar\Services\MissionContractService::current($pdo, $userId);
        } else {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST para controlar o contrato.'], 405);
            $input = mpInput();
            $missionId = substr(trim((string) ($input['id'] ?? '')), 0, 100);
            if ($action === 'mission-start') $result = \NaveStar\Services\MissionContractService::start($pdo, $userId, $input);
            elseif ($action === 'mission-pickup') $result = \NaveStar\Services\MissionContractService::pickup($pdo, $userId, $missionId);
            elseif ($action === 'mission-cancel') $result = \NaveStar\Services\MissionContractService::cancel($pdo, $userId, $missionId);
            else $result = \NaveStar\Services\MissionContractService::payout($pdo, $userId, $missionId);
        }
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'tow-purchase' || $action === 'tow-toggle') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') mpResponse(['error' => 'Use POST para gerenciar o rebocador.'], 405);
        mpEnsureTowSystem($pdo);
        $result = \NaveStar\Services\TowEquipmentService::handle($pdo, $userId, $action, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'tow-rescue-request') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para solicitar o resgate.'],405);
        mpEnsureTowSystem($pdo);
        $result = \NaveStar\Services\TowingService::requestRescue($pdo, $userId, (int) (mpInput()['user_id'] ?? 0));
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'tow-rescue-response') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para responder ao resgate.'],405);
        mpEnsureTowSystem($pdo);
        $input = mpInput();
        $result = \NaveStar\Services\TowingService::respondToRescue($pdo, $userId, (int) ($input['request_id'] ?? 0), !empty($input['accept']));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'tow-world') {
        mpEnsureTowSystem($pdo);
        $result = \NaveStar\Services\TowingService::worldState($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'weapon-toggle') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para montar ou retirar o canhão.'],405);
        $result = \NaveStar\Services\StationWeaponService::toggleMount($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'weapon-purchase') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para adquirir o canhão.'],405);
        $result = \NaveStar\Services\StationWeaponService::purchaseSingularity($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'weapon-upgrade') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para instalar a melhoria.'],405);
        $result = \NaveStar\Services\StationWeaponService::upgradeCapacitor($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'station-bank') {
        $input = mpInput();
        $stationOverride = array_key_exists('station', $_GET) ? (string) $_GET['station'] : null;
        $result = \NaveStar\Services\StationBankService::handle(
            $pdo,
            $userId,
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $input,
            $stationOverride
        );
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-shipyard') {
        $result = \NaveStar\Services\ShipyardService::fleet($pdo, $userId, (string) ($_GET['station'] ?? ''));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-ship-purchase') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para adquirir uma nave.'],405);
        $result = \NaveStar\Services\ShipyardService::purchase($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }

    if ($action === 'station-ship-activate') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para selecionar uma nave.'],405);
        $result = \NaveStar\Services\ShipyardService::activate($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-refuel') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para abastecer a nave.'],405);
        $result = \NaveStar\Services\StationFuelService::refuel($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-repair') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para reparar o casco.'],405);
        $result = \NaveStar\Services\StationRepairService::repair($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-sale') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para vender recursos.'],405);
        $stationOverride = array_key_exists('station', $_GET) ? (string) $_GET['station'] : null;
        $result = \NaveStar\Services\StationSaleService::sell($pdo, $userId, mpInput(), $stationOverride);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'weapon-sale') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para vender equipamento.'],405);
        $result = \NaveStar\Services\StationWeaponService::sell($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-dock') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $input = mpInput();
        $code = strtolower(trim((string) ($input['station'] ?? '')));
        if (\NaveStar\Services\StationRoomService::isMoonBase($code)) { require_once __DIR__ . '/database/moon-bases.php'; ensureMoonBases($pdo); }
        if ($code === 'luna-base') { require_once __DIR__ . '/database/lunar-base.php'; ensureLunarBase($pdo); }
        $result = \NaveStar\Services\DockingService::dock($pdo, $userId, $code);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'passenger-request') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para pedir carona.'],405);
        mpEnsurePassengerRequests($pdo);
        $input=mpInput();
        $result=\NaveStar\Services\PassengerService::requestRide(
            $pdo,
            $userId,
            (int)($input['ship_id']??0),
            (int)($input['destination_station_id']??0)
        );
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'passenger-request-respond') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para responder ao pedido.'],405);
        mpEnsurePassengerRequests($pdo);
        $input=mpInput();
        $result=\NaveStar\Services\PassengerService::respondToRide(
            $pdo,
            $userId,
            (int)($input['request_id']??0),
            !empty($input['accept'])
        );
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'passenger-book') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para comprar uma passagem.'],405);
        $input=mpInput();
        $result=\NaveStar\Services\PassengerService::book(
            $pdo,
            $userId,
            (int)($input['ship_id']??0),
            (int)($input['destination_station_id']??0)
        );
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'station-room') {
        mpEnsurePlayerKillerMarks($pdo);
        $q=$pdo->prepare("SELECT so.mode,so.station_id,so.ship_id,ss.code,ss.name,ss.hull_hp,ss.pos_x,ss.pos_z FROM station_occupants so JOIN space_stations ss ON ss.id=so.station_id WHERE so.user_id=? LIMIT 1"); $q->execute([$userId]); $location=$q->fetch(PDO::FETCH_ASSOC);
        if (!$location) mpResponse(['inside'=>false,'pending'=>[]]);
        if ($location['mode'] === 'station') {
            $dockedStationQuery=$pdo->prepare('SELECT docked_station_id FROM ships WHERE user_id=? AND is_active=1 AND docked_station_id IS NOT NULL LIMIT 1');
            $dockedStationQuery->execute([$userId]); $dockedStationId=(int)$dockedStationQuery->fetchColumn();
            if ($dockedStationId > 0 && $dockedStationId !== (int)$location['station_id']) {
                $pdo->prepare("UPDATE station_occupants SET station_id=?,mode='station',ship_id=NULL WHERE user_id=? AND mode='station'")->execute([$dockedStationId,$userId]);
                $q->execute([$userId]); $location=$q->fetch(PDO::FETCH_ASSOC);
            }
        }
        $pdo->prepare('UPDATE users SET last_seen_at=NOW() WHERE id=?')->execute([$userId]);
        $q=$pdo->prepare("SELECT so.user_id,u.username,u.avatar_code,so.mode,so.room_pos_x,so.room_pos_z,so.room_yaw,s.ship_name,s.hull_hp AS ship_hull,EXISTS(SELECT 1 FROM ships own_ship WHERE own_ship.user_id=so.user_id AND own_ship.is_active=1 AND own_ship.docked_station_id=so.station_id) AS has_ship FROM station_occupants so JOIN users u ON u.id=so.user_id LEFT JOIN ships s ON s.id=so.ship_id WHERE so.station_id=? AND so.mode='station' AND (u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND) OR so.user_id=?) ORDER BY u.username"); $q->execute([(int)$location['station_id'],$userId]); $occupants=$q->fetchAll(PDO::FETCH_ASSOC);         $attachPlayerShipStatus=static function(array &$people)use($pdo):void{$ids=array_values(array_unique(array_map(static fn($person)=>(int)$person['user_id'],$people)));if(!$ids)return;$placeholders=implode(',',array_fill(0,count($ids),'?'));$statusQuery=$pdo->prepare("SELECT u.id AS user_id,(u.ship_kills>0) AS has_pk,EXISTS(SELECT 1 FROM ships s JOIN ship_equipment se ON se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 JOIN equipment e ON e.id=se.equipment_id AND e.equipment_type='weapon' WHERE s.user_id=u.id AND s.is_active=1) AS has_weapons FROM users u WHERE u.id IN ($placeholders)");$statusQuery->execute($ids);$statuses=[];foreach($statusQuery->fetchAll(PDO::FETCH_ASSOC) as $status)$statuses[(int)$status['user_id']]=$status;foreach($people as &$person){$status=$statuses[(int)$person['user_id']]??null;$person['has_weapons']=(bool)($status['has_weapons']??false);$person['has_pk']=(bool)($status['has_pk']??false);}unset($person);};$attachPlayerShipStatus($occupants);
        $separateCrowd=static function(array &$people,float $scaleX,float $scaleZ):void{usort($people,static fn($a,$b)=>(int)$a['user_id']<=>(int)$b['user_id']);$placed=[];$offsets=[[4.2,0],[-4.2,0],[0,2.3],[0,-2.3],[4.2,2.3],[-4.2,2.3],[4.2,-2.3],[-4.2,-2.3],[8.4,0],[-8.4,0],[0,4.6],[0,-4.6]];foreach($people as &$person){$x=(float)$person['room_pos_x'];$z=(float)$person['room_pos_z'];$collides=static function(float $cx,float $cz)use($placed,$scaleX,$scaleZ):bool{foreach($placed as $point){if(hypot(($cx-$point[0])*$scaleX,($cz-$point[1])*$scaleZ)<.92)return true;}return false;};if($collides($x,$z)){foreach($offsets as [$dx,$dz]){$nx=max(8,min(92,$x+$dx));$nz=max(27.1,min(220,$z+$dz));if(!$collides($nx,$nz)){$x=$nx;$z=$nz;break;}}}$person['room_pos_x']=$x;$person['room_pos_z']=$z;$placed[]=[$x,$z];}unset($person);};
        $separateCrowd($occupants,.244,.434);
        $dockedQuery=$pdo->prepare("SELECT s.id,s.ship_name,s.ship_class,s.is_active,s.hull_hp,s.fuel_units,s.fuel_capacity_units,s.energy_units,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.cargo_capacity_kg,u.id AS owner_id,u.username,u.avatar_code,EXISTS(SELECT 1 FROM station_occupants pilot WHERE pilot.user_id=u.id AND pilot.station_id=s.docked_station_id AND pilot.mode='station' AND u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND)) AS pilot_present,(SELECT COUNT(*) FROM ship_passengers p WHERE p.ship_id=s.id AND p.status='active') AS passenger_count FROM ships s JOIN users u ON u.id=s.user_id WHERE s.docked_station_id=? AND s.hull_hp>0 ORDER BY s.is_active DESC,s.ship_name"); $dockedQuery->execute([(int)$location['station_id']]); $dockedShips=$dockedQuery->fetchAll(PDO::FETCH_ASSOC);
        $q=$pdo->prepare("SELECT sc.ship_id,sc.captain_id,u.username AS captain_name,s.ship_name,ss.name AS station_name FROM ship_crew sc JOIN users u ON u.id=sc.captain_id JOIN ships s ON s.id=sc.ship_id JOIN space_stations ss ON ss.id=sc.station_id WHERE sc.copilot_id=? AND sc.request_by='captain' AND sc.status='pending'"); $q->execute([$userId]); $pending=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$pdo->prepare("SELECT sc.ship_id,sc.copilot_id,sc.captain_id,sc.status,sc.request_by,uc.username AS copilot_name,up.username AS captain_name FROM ship_crew sc JOIN users uc ON uc.id=sc.copilot_id JOIN users up ON up.id=sc.captain_id WHERE (sc.captain_id=? OR sc.copilot_id=?) AND sc.status IN ('pending','active')"); $q->execute([$userId,$userId]); $crew=$q->fetchAll(PDO::FETCH_ASSOC);
        $requests=array_values(array_filter($crew,static fn($row)=>$row['status']==='pending' && $row['request_by']==='copilot' && (int)$row['captain_id']===$userId));
        mpEnsurePassengerRequests($pdo);$rideQuery=$pdo->prepare("SELECT r.id,r.ship_id,r.passenger_id,u.username AS passenger_name,dest.name AS destination_name FROM ship_passenger_requests r JOIN ships s ON s.id=r.ship_id JOIN users u ON u.id=r.passenger_id JOIN space_stations dest ON dest.id=r.destination_station_id WHERE s.user_id=? AND s.docked_station_id=? AND r.status='pending' ORDER BY r.created_at");$rideQuery->execute([$userId,(int)$location['station_id']]);$rideRequests=$rideQuery->fetchAll(PDO::FETCH_ASSOC);
        $passengerQuery=$pdo->prepare("SELECT p.ship_id,p.fare_credits,p.origin_station_id,p.destination_station_id,s.ship_name,s.docked_station_id,s.iron_kg,s.nickel_kg,s.cobalt_kg,s.ice_kg,s.fuel_units,s.fuel_capacity_units,s.cargo_capacity_kg,origin.name AS origin_name,dest.name AS destination_name,pilot.id AS pilot_id,pilot.username AS pilot_name,pilot.avatar_code AS pilot_avatar,copilot.id AS copilot_id,copilot.username AS copilot_name,copilot.avatar_code AS copilot_avatar FROM ship_passengers p JOIN ships s ON s.id=p.ship_id JOIN space_stations origin ON origin.id=p.origin_station_id JOIN space_stations dest ON dest.id=p.destination_station_id JOIN users pilot ON pilot.id=s.user_id LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.status='active' LEFT JOIN users copilot ON copilot.id=sc.copilot_id WHERE p.passenger_id=? AND p.status='active' LIMIT 1");$passengerQuery->execute([$userId]);$passenger=$passengerQuery->fetch(PDO::FETCH_ASSOC);
          $passengerOccupants=[]; if($passenger){$shipCrewQuery=$pdo->prepare("SELECT members.user_id,members.username,members.avatar_code,members.mode,members.room_pos_x,members.room_pos_z,members.room_yaw FROM (SELECT u.id AS user_id,u.username,u.avatar_code,'pilot' AS mode,50.0 AS room_pos_x,30.0 AS room_pos_z,0.0 AS room_yaw,s.id AS ship_id FROM ships s JOIN users u ON u.id=s.user_id UNION ALL SELECT u.id,u.username,u.avatar_code,'copilot',50.0,34.0,0.0,sc.ship_id FROM ship_crew sc JOIN users u ON u.id=sc.copilot_id WHERE sc.status='active' UNION ALL SELECT so.user_id,u.username,u.avatar_code,'passenger',so.room_pos_x,so.room_pos_z,so.room_yaw,so.ship_id FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.mode='aboard' AND NOT EXISTS(SELECT 1 FROM ship_crew crew_member WHERE crew_member.ship_id=so.ship_id AND crew_member.copilot_id=so.user_id AND crew_member.status='active')) members WHERE members.ship_id=? AND (members.user_id=? OR EXISTS(SELECT 1 FROM users active_user WHERE active_user.id=members.user_id AND active_user.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND))) ORDER BY members.user_id");$shipCrewQuery->execute([(int)$passenger['ship_id'],$userId]);$passengerOccupants=$shipCrewQuery->fetchAll(PDO::FETCH_ASSOC);$attachPlayerShipStatus($passengerOccupants);$separateCrowd($passengerOccupants,.089,.055);}
        $role=$passenger?'passenger':($location['mode']==='aboard'?'copilot':'pilot');
        if($passenger){$location['ship_id']=$passenger['ship_id'];}
        $manifestQuery=$pdo->prepare("SELECT p.passenger_id,u.username,p.fare_credits,dest.name AS destination_name FROM ship_passengers p JOIN users u ON u.id=p.passenger_id JOIN space_stations dest ON dest.id=p.destination_station_id WHERE p.ship_id=? AND p.status='active' ORDER BY p.boarded_at");$manifestShip=(int)($location['ship_id']??0);if(!$manifestShip){$ownShip=$pdo->prepare('SELECT id FROM ships WHERE user_id=? AND is_active=1 AND docked_station_id=? LIMIT 1');$ownShip->execute([$userId,(int)$location['station_id']]);$manifestShip=(int)$ownShip->fetchColumn();}$manifestQuery->execute([$manifestShip]);$passengerManifest=$manifestQuery->fetchAll(PDO::FETCH_ASSOC);
        $stationQuery=$pdo->prepare('SELECT id,name,code,pos_x,pos_z FROM space_stations WHERE is_active=1 AND hull_hp>0 ORDER BY name');$stationQuery->execute();$stationList=$stationQuery->fetchAll(PDO::FETCH_ASSOC);
        $canUndockQuery=$pdo->prepare("SELECT 1 FROM ships WHERE user_id=? AND is_active=1 AND docked_station_id=? AND ?='station' LIMIT 1");$canUndockQuery->execute([$userId,(int)$location['station_id'],$location['mode']]);$canUndock=(bool)$canUndockQuery->fetchColumn();$myShipQuery=$pdo->prepare('SELECT ship_name,ship_class,fuel_units,fuel_capacity_units,energy_units,iron_kg,nickel_kg,cobalt_kg,ice_kg,cargo_capacity_kg,hull_hp FROM ships WHERE user_id=? AND docked_station_id=? AND is_active=1 LIMIT 1');$myShipQuery->execute([$userId,(int)$location['station_id']]);$myShip=$myShipQuery->fetch(PDO::FETCH_ASSOC)?:null;
        mpResponse(['inside'=>true,'selfId'=>$userId,'mode'=>$location['mode'],'role'=>$role,'canUndock'=>$canUndock,'passenger'=>$passenger?['ship'=>(string)$passenger['ship_name'],'pilot'=>(string)$passenger['pilot_name'],'pilotId'=>(int)$passenger['pilot_id'],'pilotAvatar'=>(string)$passenger['pilot_avatar'],'copilot'=>(string)($passenger['copilot_name']??''),'copilotId'=>(int)($passenger['copilot_id']??0),'copilotAvatar'=>(string)($passenger['copilot_avatar']??''),'origin'=>(string)$passenger['origin_name'],'destination'=>(string)$passenger['destination_name'],'fare'=>(int)$passenger['fare_credits'],'shipId'=>(int)$passenger['ship_id'],'capacity'=>10,'fuel'=>(float)$passenger['fuel_units'],'fuelCapacity'=>(int)$passenger['fuel_capacity_units'],'cargoCapacity'=>(int)$passenger['cargo_capacity_kg'],'cargoWeightKg'=>(int)$passenger['iron_kg']+(int)$passenger['nickel_kg']+(int)$passenger['cobalt_kg']+(int)$passenger['ice_kg']+(float)$passenger['fuel_units']*0.5,'cargo'=>['iron'=>(int)$passenger['iron_kg'],'nickel'=>(int)$passenger['nickel_kg'],'cobalt'=>(int)$passenger['cobalt_kg'],'ice'=>(int)$passenger['ice_kg'],'fuelWeightKg'=>(float)$passenger['fuel_units']*0.5],'canDisembark'=>$passenger['docked_station_id']!==null,'dockedStationId'=>$passenger['docked_station_id']===null?null:(int)$passenger['docked_station_id'],'occupants'=>array_map(static fn($r)=>['id'=>(int)$r['user_id'],'name'=>$r['username'],'avatar'=>(string)$r['avatar_code'],'mode'=>(string)$r['mode'],'roomX'=>(float)$r['room_pos_x'],'roomZ'=>(float)$r['room_pos_z'],'roomYaw'=>(float)$r['room_yaw'],'hasWeapons'=>(bool)$r['has_weapons'],'hasPk'=>(bool)$r['has_pk']],$passengerOccupants)]:null,'station'=>['id'=>(int)$location['station_id'],'code'=>$location['code'],'name'=>$location['name'],'hull'=>(int)$location['hull_hp'],'x'=>(float)$location['pos_x'],'z'=>(float)$location['pos_z']],'stations'=>array_map(static fn($r)=>['id'=>(int)$r['id'],'name'=>$r['name'],'code'=>$r['code'],'x'=>(float)$r['pos_x'],'z'=>(float)$r['pos_z']],$stationList),'occupants'=>array_map(static fn($r)=>['id'=>(int)$r['user_id'],'name'=>$r['username'],'avatar'=>(string)$r['avatar_code'],'mode'=>$r['mode'],'ship'=>$r['ship_name'],'hasShip'=>(bool)$r['has_ship'],'shipHull'=>$r['ship_hull'],'hasWeapons'=>(bool)$r['has_weapons'],'hasPk'=>(bool)$r['has_pk'],'roomX'=>(float)$r['room_pos_x'],'roomZ'=>(float)$r['room_pos_z'],'roomYaw'=>(float)$r['room_yaw'],'roomCode'=>\NaveStar\Services\StationRoomService::roomCode((string)$location['code'],(float)$r['room_pos_z'])],$occupants),'myShip'=>$myShip?['name'=>$myShip['ship_name'],'class'=>$myShip['ship_class'],'fuel'=>(float)$myShip['fuel_units'],'fuelCapacity'=>(int)$myShip['fuel_capacity_units'],'energy'=>(int)$myShip['energy_units'],'iron'=>(int)$myShip['iron_kg'],'nickel'=>(int)$myShip['nickel_kg'],'cobalt'=>(int)$myShip['cobalt_kg'],'ice'=>(int)$myShip['ice_kg'],'cargoCapacity'=>(int)$myShip['cargo_capacity_kg'],'hull'=>(int)$myShip['hull_hp']]:null,'ships'=>array_map(static fn($r)=>['id'=>(int)$r['id'],'name'=>$r['ship_name'],'class'=>$r['ship_class'],'active'=>(bool)$r['is_active'],'hull'=>(int)$r['hull_hp'],'fuel'=>(float)$r['fuel_units'],'fuelCapacity'=>(int)$r['fuel_capacity_units'],'energy'=>(int)$r['energy_units'],'iron'=>(int)$r['iron_kg'],'nickel'=>(int)$r['nickel_kg'],'cobalt'=>(int)$r['cobalt_kg'],'ice'=>(int)$r['ice_kg'],'cargoCapacity'=>(int)$r['cargo_capacity_kg'],'ownerId'=>(int)$r['owner_id'],'owner'=>$r['username'],'avatar'=>(string)$r['avatar_code'],'pilotPresent'=>(bool)$r['pilot_present'],'passengers'=>(int)$r['passenger_count'],'passengerCapacity'=>10],$dockedShips),'passengerManifest'=>array_map(static fn($r)=>['id'=>(int)$r['passenger_id'],'name'=>$r['username'],'fare'=>(int)$r['fare_credits'],'destination'=>$r['destination_name']],$passengerManifest),'pending'=>$pending,'requests'=>$requests,'rideRequests'=>array_map(static fn($r)=>['id'=>(int)$r['id'],'shipId'=>(int)$r['ship_id'],'passengerId'=>(int)$r['passenger_id'],'passengerName'=>$r['passenger_name'],'destination'=>$r['destination_name']],$rideRequests),'crew'=>$crew]);
    }

    if ($action === 'passenger-disembark') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST para desembarcar.'],405);
        $result = \NaveStar\Services\PassengerService::disembark($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-walk' || $action === 'passenger-walk') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $result = \NaveStar\Services\StationRoomService::move($pdo, $userId, (string) $action, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-trade-start') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $result=\NaveStar\Services\StationTradeService::start($pdo,$userId,(int)(mpInput()['user_id']??0));
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'station-trade-list') {
        $result=\NaveStar\Services\StationTradeService::list($pdo,$userId);
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'station-trade-update' || $action === 'station-trade-lock' || $action === 'station-trade-cancel' || $action === 'station-trade-get') {
        if(in_array($action,['station-trade-update','station-trade-lock','station-trade-cancel'],true)&&$_SERVER['REQUEST_METHOD']!=='POST') mpResponse(['error'=>'Use POST.'],405);
        $input=mpInput();
        $tradeId=(int)($_GET['trade_id']??$input['trade_id']??0);
        $result=\NaveStar\Services\StationTradeService::handle($pdo,$userId,(string)$action,$tradeId,$input);
        mpResponse($result['body'],$result['status']);
    }
    if ($action === 'crew-request') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $result = \NaveStar\Services\CrewService::request($pdo, $userId, (int)(mpInput()['user_id'] ?? 0));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'crew-invite') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $result = \NaveStar\Services\CrewService::invite($pdo, $userId, (int)(mpInput()['user_id'] ?? 0));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'crew-respond') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $input = mpInput();
        $result = \NaveStar\Services\CrewService::respond($pdo, $userId, (int)($input['ship_id'] ?? 0), !empty($input['accept']));
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'crew-leave') {
        $result = \NaveStar\Services\CrewService::leave($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-undock') {
        $result = \NaveStar\Services\DockingService::undock($pdo, $userId);
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'station-attack') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error'=>'Use POST.'],405);
        $result = \NaveStar\Services\StationCombatService::attack($pdo, $userId, mpInput());
        mpResponse($result['body'], $result['status']);
    }
    if ($action === 'profile') {
        $targetId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT) ?: 0;
        if ($targetId < 1 || $targetId === $userId) mpResponse(['error' => 'Piloto invÃ¡lido.'], 400);
        $pilotQuery = $pdo->prepare("SELECT id, username, avatar_code, created_at, is_active, (last_seen_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)) AS online FROM users WHERE id=? LIMIT 1");
        $pilotQuery->execute([$targetId]);
        $pilot = $pilotQuery->fetch();
        if (!$pilot) mpResponse(['error' => 'Piloto nÃ£o encontrado.'], 404);

        $fleetQuery = $pdo->prepare(
            'SELECT s.id, s.ship_name, s.is_active,
                    e.name AS item_name, e.code AS item_code, e.equipment_type, e.price_credits,
                    se.quantity, se.ammo_current, se.is_equipped
             FROM ships s
             LEFT JOIN ship_equipment se ON se.ship_id=s.id AND se.quantity>0
             LEFT JOIN equipment e ON e.id=se.equipment_id
             WHERE s.user_id=? ORDER BY s.id, e.name'
        );
        $fleetQuery->execute([$targetId]);
        $ships = [];
        $inventoryValue = 0;
        foreach ($fleetQuery->fetchAll() as $row) {
            $shipId = (int)$row['id'];
            if (!isset($ships[$shipId])) $ships[$shipId] = ['name' => $row['ship_name'], 'active' => (bool)$row['is_active'], 'items' => [], 'value' => 0];
            if ($row['item_code'] !== null) {
                $quantity = max(1, (int)$row['quantity']);
                $itemValue = (int)$row['price_credits'] * $quantity;
                $ships[$shipId]['items'][] = [
                    'name' => $row['item_name'], 'type' => $row['equipment_type'], 'quantity' => $quantity,
                    'price' => (int)$row['price_credits'], 'value' => $itemValue,
                    'equipped' => (bool)$row['is_equipped'], 'ammo' => (int)$row['ammo_current']
                ];
                $ships[$shipId]['value'] += $itemValue;
                $inventoryValue += $itemValue;
            }
        }
        $relationQuery = $pdo->prepare('SELECT id, requester_id, recipient_id, status FROM friend_requests WHERE (requester_id=? AND recipient_id=?) OR (requester_id=? AND recipient_id=?) ORDER BY id DESC LIMIT 1');
        $relationQuery->execute([$userId, $targetId, $targetId, $userId]);
        $relation = $relationQuery->fetch();
        $friendStatus = 'none';
        if ($relation) {
            if ($relation['status'] === 'accepted') $friendStatus = 'friend';
            elseif ($relation['status'] === 'pending') $friendStatus = (int)$relation['requester_id'] === $userId ? 'sent_pending' : 'incoming_pending';
        }
        mpResponse([
            'pilot' => ['id' => (int)$pilot['id'], 'username' => $pilot['username'], 'avatar' => $pilot['avatar_code'], 'online' => (bool)$pilot['online'], 'createdAt' => $pilot['created_at']],
            'shipCount' => count($ships), 'inventoryValue' => $inventoryValue, 'ships' => array_values($ships),
            'friendStatus' => $friendStatus, 'friendRequestId' => $relation ? (int)$relation['id'] : null
        ]);
    }

    if ($action === 'friends') {
        $friendsQuery = $pdo->prepare(
            "SELECT DISTINCT u.id, u.username, u.last_seen_at,
                    (u.last_seen_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)) AS online,
                    (SELECT s.ship_name FROM ships s WHERE s.user_id=u.id ORDER BY s.is_active DESC,s.id ASC LIMIT 1) AS ship_name,
                    (SELECT COUNT(*) FROM ships sf WHERE sf.user_id=u.id) AS ship_count
             FROM friend_requests fr
             JOIN users u ON u.id=IF(fr.requester_id=?,fr.recipient_id,fr.requester_id)
             WHERE fr.status='accepted' AND (fr.requester_id=? OR fr.recipient_id=?) ORDER BY online DESC,u.username"
        );
        $friendsQuery->execute([$userId, $userId, $userId]);
        $incomingQuery = $pdo->prepare("SELECT fr.id, u.id AS user_id, u.username FROM friend_requests fr JOIN users u ON u.id=fr.requester_id WHERE fr.recipient_id=? AND fr.status='pending' ORDER BY fr.created_at");
        $incomingQuery->execute([$userId]);
        $outgoingQuery = $pdo->prepare("SELECT fr.id, u.id AS user_id, u.username FROM friend_requests fr JOIN users u ON u.id=fr.recipient_id WHERE fr.requester_id=? AND fr.status='pending' ORDER BY fr.created_at");
        $outgoingQuery->execute([$userId]);
        mpResponse(['friends' => $friendsQuery->fetchAll(), 'incoming' => $incomingQuery->fetchAll(), 'outgoing' => $outgoingQuery->fetchAll()]);
    }

    if ($action === 'friend-request') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST para enviar o pedido.'], 405);
        $targetId = (int)(mpInput()['user_id'] ?? 0);
        if ($targetId < 1 || $targetId === $userId) mpResponse(['error' => 'NÃ£o Ã© possÃ­vel adicionar essa conta.'], 400);
        $userExists = $pdo->prepare('SELECT 1 FROM users WHERE id=? AND is_active=1');
        $userExists->execute([$targetId]);
        if (!$userExists->fetchColumn()) mpResponse(['error' => 'Esse piloto nÃ£o foi encontrado.'], 404);
        $exists = $pdo->prepare('SELECT id,requester_id,status FROM friend_requests WHERE (requester_id=? AND recipient_id=?) OR (requester_id=? AND recipient_id=?) ORDER BY id DESC LIMIT 1');
        $exists->execute([$userId, $targetId, $targetId, $userId]);
        $relation = $exists->fetch();
        if ($relation && $relation['status'] === 'accepted') mpResponse(['ok' => true, 'status' => 'friend']);
        if ($relation && $relation['status'] === 'pending') {
            if ((int)$relation['requester_id'] === $userId) mpResponse(['ok' => true, 'status' => 'sent_pending']);
            $pdo->prepare("UPDATE friend_requests SET status='accepted' WHERE id=?")->execute([(int)$relation['id']]);
            mpResponse(['ok' => true, 'status' => 'friend']);
        }
        if ($relation && (int)$relation['requester_id'] === $userId) {
            $pdo->prepare("UPDATE friend_requests SET status='pending',created_at=NOW() WHERE id=?")->execute([(int)$relation['id']]);
        } else {
            $pdo->prepare("INSERT INTO friend_requests (requester_id,recipient_id,status) VALUES (?,?,'pending') ON DUPLICATE KEY UPDATE status='pending',created_at=NOW()")->execute([$userId, $targetId]);
        }
        mpResponse(['ok' => true, 'status' => 'sent_pending']);
    }

    if ($action === 'friend-response') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST para responder ao pedido.'], 405);
        $input = mpInput();
        $requestId = (int)($input['request_id'] ?? 0);
        $accept = !empty($input['accept']);
        $status = $accept ? 'accepted' : 'rejected';
        $respond = $pdo->prepare("UPDATE friend_requests SET status=? WHERE id=? AND recipient_id=? AND status='pending'");
        $respond->execute([$status, $requestId, $userId]);
        if (!$respond->rowCount()) mpResponse(['error' => 'Esse pedido nÃ£o estÃ¡ mais aguardando resposta.'], 404);
        mpResponse(['ok' => true, 'status' => $status]);
    }

    if ($action === 'voice-message-send') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST to send audio.'], 405);
        $requestedChannel=(string)($_POST['channel']??'');
        $channelType=in_array($requestedChannel,['open','station'],true)?$requestedChannel:'private';
        $recipientId = (int)($_POST['user_id'] ?? 0);
        if ($channelType === 'private') {
            if ($recipientId < 1 || $recipientId === $userId || !mpAreFriends($pdo, $userId, $recipientId)) mpResponse(['error' => 'O audio privado so pode ser enviado para amigos.'], 403);
            $online = $pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1 AND last_seen_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)');
            $online->execute([$recipientId]);
            if (!$online->fetchColumn()) mpResponse(['error' => 'Esse amigo estÃ¡ offline no momento.'], 409);
            $recipientIds = [$recipientId];
        } elseif ($channelType === 'station') {
            $stationQuery=$pdo->prepare('SELECT station_id FROM station_occupants WHERE user_id=? LIMIT 1'); $stationQuery->execute([$userId]); $stationId=(int)$stationQuery->fetchColumn();
            if (!$stationId) mpResponse(['error'=>'Entre em uma estaÃ§Ã£o para usar a comunicacao interna.'],409);
            $rate=$pdo->prepare("SELECT COUNT(DISTINCT storage_path) FROM voice_messages WHERE sender_id=? AND channel_type='station' AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE)"); $rate->execute([$userId]);
            if ((int)$rate->fetchColumn()>=5) mpResponse(['error'=>'Aguarde um pouco antes de transmitir novamente.'],429);
            $occupantsQuery=$pdo->prepare('SELECT so.user_id FROM station_occupants so JOIN users u ON u.id=so.user_id WHERE so.station_id=? AND so.user_id<>? AND u.is_active=1 AND u.last_seen_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND)'); $occupantsQuery->execute([$stationId,$userId]);
            $recipientIds=array_map('intval',$occupantsQuery->fetchAll(PDO::FETCH_COLUMN));
            if (!$recipientIds) mpResponse(['error'=>'Nao ha outros jogadores na estaÃ§Ã£o para ouvir.'],409);
        } else {
            $senderShipQuery = $pdo->prepare("SELECT s.pos_x,s.pos_z FROM ships s LEFT JOIN ship_crew sc ON sc.ship_id=s.id AND sc.copilot_id=? AND sc.status='active' WHERE ((s.user_id=? AND NOT EXISTS (SELECT 1 FROM ship_crew own_crew WHERE own_crew.copilot_id=? AND own_crew.status='active')) OR sc.ship_id=s.id) AND s.is_active=1 AND s.hull_hp>0 LIMIT 1");
            $senderShipQuery->execute([$userId,$userId,$userId]);
            $senderShip = $senderShipQuery->fetch(PDO::FETCH_ASSOC);
            if (!$senderShip) mpResponse(['error' => 'Sua nave ativa nao foi encontrada.'], 409);
            $rate = $pdo->prepare("SELECT COUNT(DISTINCT storage_path) FROM voice_messages WHERE sender_id=? AND channel_type='open' AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)");
            $rate->execute([$userId]);
            if ((int)$rate->fetchColumn() >= 5) mpResponse(['error' => 'Aguarde um pouco antes de transmitir novamente.'], 429);
            $nearby = $pdo->prepare('SELECT u.id FROM users u JOIN ships s ON s.user_id=u.id AND s.is_active=1 AND s.hull_hp>0 AND s.docked_station_id IS NULL WHERE u.id<>? AND u.is_active=1 AND u.last_seen_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND) AND ABS(s.pos_x-?)<=5000 AND ABS(s.pos_z-?)<=5000 AND SQRT(POW(s.pos_x-?,2)+POW(s.pos_z-?,2))<=5000 ORDER BY SQRT(POW(s.pos_x-?,2)+POW(s.pos_z-?,2)) LIMIT 32');
            $x = (float)$senderShip['pos_x']; $z = (float)$senderShip['pos_z'];
            $nearby->execute([$userId,$x,$z,$x,$z,$x,$z]);
            $recipientIds = array_map('intval', $nearby->fetchAll(PDO::FETCH_COLUMN));
            if (!$recipientIds) mpResponse(['error' => 'Nenhuma nave online foi localizada no alcance de 5.000 km.'], 409);
        }
        $upload = $_FILES['audio'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($upload['size'] ?? 0) < 1 || ($upload['size'] ?? 0) > 4 * 1024 * 1024) mpResponse(['error' => 'O audio deve ter ate 4 MB.'], 400);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
        if (!is_string($mime) || !preg_match('#^(audio/(webm|ogg|mp4|mpeg|wav|x-wav)|video/(webm|mp4))$#i', $mime)) mpResponse(['error' => 'Formato de audio nao suportado. Grave novamente no navegador.'], 415);
        $duration = max(1, min(30000, (int)($_POST['duration_ms'] ?? 0)));
        $extensions = ['audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav'];
        $extension = $extensions[$mime] ?? 'webm';
        $day = date('Y-m-d');
        $relativePath = $day . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        $dayDirectory = voiceMessageStorageRoot() . DIRECTORY_SEPARATOR . $day;
        if (is_link($dayDirectory) || (!is_dir($dayDirectory) && !@mkdir($dayDirectory, 0770, true) && !is_dir($dayDirectory))) mpResponse(['error' => 'Nao foi possivel preparar a pasta de mensagens de audio.'], 500);
        $absolutePath = voiceMessageAbsolutePath($relativePath);
        if ($absolutePath === null) mpResponse(['error' => 'Nao foi possivel preparar a pasta de mensagens de audio.'], 500);
        if (!move_uploaded_file($upload['tmp_name'], $absolutePath)) mpResponse(['error' => 'Nao foi possivel guardar o arquivo de audio.'], 500);
        @chmod($absolutePath, 0660);
        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO voice_messages (sender_id,recipient_id,channel_type,mime_type,duration_ms,storage_path) VALUES (?,?,?,?,?,?)');
            foreach ($recipientIds as $targetId) $insert->execute([$userId, $targetId, $channelType, $mime, $duration, $relativePath]);
            $lastMessageId = (int)$pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            @unlink($absolutePath);
            throw $error;
        }
        mpResponse(['ok' => true, 'message_id' => $lastMessageId, 'recipients' => count($recipientIds), 'channel' => $channelType]);
    }

    if ($action === 'voice-message-poll') {
        cleanupExpiredVoiceMessages($pdo);
        $messages = $pdo->prepare("SELECT vm.id,vm.duration_ms,vm.channel_type,vm.created_at,u.username AS sender_name FROM voice_messages vm JOIN users u ON u.id=vm.sender_id WHERE vm.recipient_id=? AND vm.status='pending' AND vm.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) ORDER BY vm.id LIMIT 5");
        $messages->execute([$userId]);
        mpResponse(['messages' => array_map(static fn($message) => ['id'=>(int)$message['id'],'duration_ms'=>(int)$message['duration_ms'],'created_at'=>$message['created_at'],'sender_name'=>$message['sender_name'],'channel_type'=>$message['channel_type']], $messages->fetchAll())]);
    }

    if ($action === 'voice-message-audio') {
        $messageId = (int)($_GET['id'] ?? 0);
        $audio = $pdo->prepare("SELECT mime_type,storage_path FROM voice_messages WHERE id=? AND recipient_id=? AND status='pending' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1");
        $audio->execute([$messageId, $userId]);
        $message = $audio->fetch();
        if (!$message) mpResponse(['error' => 'Mensagem de Ã¡udio nÃ£o encontrada.'], 404);
        $absolutePath = voiceMessageAbsolutePath((string)$message['storage_path']);
        if ($absolutePath === null || !is_file($absolutePath)) mpResponse(['error' => 'Arquivo de Ã¡udio indisponÃ­vel.'], 404);
        $size = @filesize($absolutePath);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
        if (!is_int($size) || $size < 1 || $size > 4 * 1024 * 1024 || !is_string($mime) || $mime !== (string)$message['mime_type'] || !preg_match('#^(audio/(webm|ogg|mp4|mpeg|wav|x-wav)|video/(webm|mp4))$#i', $mime)) mpResponse(['error' => 'Audio file unavailable.'], 404);
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . $size);
        header('Content-Disposition: inline; filename="mensagem-de-voz"');
        readfile($absolutePath);
        exit;
    }

    if ($action === 'voice-message-status') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') mpResponse(['error' => 'Use POST para atualizar a mensagem.'], 405);
        $input = mpInput();
        $messageId = (int)($input['message_id'] ?? 0);
        $status = (string)($input['status'] ?? '');
        if ($messageId < 1 || !in_array($status, ['listened','dismissed'], true)) mpResponse(['error' => 'Estado da mensagem invÃ¡lido.'], 400);
        $update = $pdo->prepare("UPDATE voice_messages SET status=? WHERE id=? AND recipient_id=? AND status='pending'");
        $update->execute([$status, $messageId, $userId]);
        mpResponse(['ok' => true]);
    }

    if ($action === 'players') {
        $pdo->prepare('UPDATE users SET last_seen_at = NOW() WHERE id = ?')->execute([$userId]);
        $playersQuery = $pdo->prepare(
            "SELECT u.id AS user_id, u.username, s.ship_name, s.ship_class, s.fuel_units, s.hull_hp, s.pos_x AS x, s.pos_z AS z, s.heading AS yaw,
                    EXISTS(SELECT 1 FROM ship_equipment se JOIN equipment e ON e.id=se.equipment_id WHERE se.ship_id=s.id AND se.is_equipped=1 AND se.quantity>0 AND e.equipment_type=1) AS pk
             FROM users u JOIN ships s ON s.user_id = u.id AND s.is_active = 1
             WHERE u.id <> ? AND NOT EXISTS (SELECT 1 FROM ship_crew crew_self WHERE crew_self.copilot_id=? AND crew_self.captain_id=u.id AND crew_self.status='active') AND u.is_active = 1 AND s.hull_hp > 0 AND s.docked_station_id IS NULL AND u.last_seen_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)"
        );
        $playersQuery->execute([$userId,$userId]);
        $players = array_map(static fn($row) => [
            'id' => (int)$row['user_id'], 'username' => $row['username'], 'name' => $row['ship_name'], 'shipClass' => $row['ship_class'],
            'x' => (float)$row['x'], 'y' => 0.0, 'z' => (float)$row['z'], 'yaw' => (float)$row['yaw'], 'fuel' => (float)$row['fuel_units'], 'hull' => (int)$row['hull_hp'], 'pk' => (bool)$row['pk']
        ], $playersQuery->fetchAll());
        mpResponse(['players' => $players, 'count' => count($players)]);
    }

    mpResponse(['error' => 'AÃ§Ã£o multiplayer desconhecida.'], 404);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Multiplayer: ' . $error->getMessage());
    mpResponse(['error' => 'NÃ£o foi possÃ­vel atualizar o multiplayer. Confira se o banco nave estÃ¡ instalado.'], 503);
}
