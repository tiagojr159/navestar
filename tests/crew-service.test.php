<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Services/CrewService.php';
use NaveStar\Services\CrewService;

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE ships (id INTEGER PRIMARY KEY,user_id INTEGER,docked_station_id INTEGER,is_active INTEGER)');
$pdo->exec('CREATE TABLE station_occupants (user_id INTEGER PRIMARY KEY,station_id INTEGER,mode TEXT,ship_id INTEGER,room_pos_x REAL,room_pos_z REAL,room_yaw REAL)');
$pdo->exec('CREATE TABLE ship_crew (ship_id INTEGER,captain_id INTEGER,copilot_id INTEGER,station_id INTEGER,status TEXT,request_by TEXT)');
$pdo->exec("INSERT INTO ships VALUES (7,1,3,1),(8,2,3,1)");
$pdo->exec("INSERT INTO station_occupants(user_id,station_id,mode) VALUES (1,3,'station'),(2,3,'station'),(4,3,'station')");
$pdo->exec("INSERT INTO ship_crew VALUES (7,1,2,3,'pending','captain')");
$result=CrewService::respond($pdo,2,7,true);
if ($result['status']!==200 || $pdo->query('SELECT status FROM ship_crew WHERE ship_id=7')->fetchColumn()!=='active' || (int)$pdo->query('SELECT ship_id FROM station_occupants WHERE user_id=2')->fetchColumn()!==7) throw new RuntimeException('Captain invitation must board the actual copilot.');
$pdo->exec("DELETE FROM ship_crew; UPDATE station_occupants SET mode='station',ship_id=NULL WHERE user_id=2; INSERT INTO ship_crew VALUES (7,1,2,3,'pending','copilot')");
$result=CrewService::respond($pdo,1,7,true);
if ($result['status']!==200 || $pdo->query('SELECT status FROM ship_crew WHERE ship_id=7')->fetchColumn()!=='active' || (int)$pdo->query('SELECT ship_id FROM station_occupants WHERE user_id=2')->fetchColumn()!==7) throw new RuntimeException('Captain acceptance of copilot request must board the requester.');
$result=CrewService::leave($pdo,2);
if ($result['status']!==200 || $pdo->query('SELECT COUNT(*) FROM ship_crew')->fetchColumn()!=0 || $pdo->query("SELECT mode FROM station_occupants WHERE user_id=2")->fetchColumn()!=='station') throw new RuntimeException('Copilot leave must return them to the station.');
$pdo->exec("INSERT INTO ship_crew VALUES (7,1,4,3,'pending','copilot')");
$result=CrewService::respond($pdo,1,7,false);
if ($result['status']!==200 || $pdo->query('SELECT COUNT(*) FROM ship_crew')->fetchColumn()!=0) throw new RuntimeException('Declining a request must remove the pending crew row.');
echo "Crew service: both acceptance directions, leave and decline passed.\n";
