# Multiplayer

O endpoint `sync` limita deslocamentos usando a velocidade máxima do jogo e o intervalo medido pelo servidor. A coluna `ships.last_flight_sync_at` é incluída no schema novo e criada em instalações existentes pela migração idempotente `20261123_runtime_flight_sync_guard.php`.

## Autoridade do sync

`src/DTO/FlightSyncInput.php` normaliza o snapshot recebido pelo action `sync`. O endpoint persiste posicao, rumo, velocidade, selecao de arma e apenas reducoes de combustivel. Carga e energia permanecem no banco e mudam pelas acoes de mineracao, coleta, comercio e estacao. Copilotos enviam somente deltas positivos de carga, limitados pelo espaco restante no porao.

O snapshot pode escolher armas e montar municao somente para armas ja registradas no inventario da nave. O cliente nao cria canhoes nem o capacitor MK-II. A compra do capacitor passa pelo action `weapon-upgrade`, que valida nave, proximidade da estacao, canhao de pulso, saldo e compra duplicada numa transacao.

A API conserva os contratos action, a autenticação e as transações existentes. A política planar normaliza posições de voo e valida limites no servidor. RemoteShipInterpolation faz a transição visual em até 300 ms, ignora a transição em saltos acima de 5.000 km e remove pilotos ausentes.

O estado usado para alvos e navegação continua sendo o último snapshot. Predição, reconciliação por sequência e autoridade integral de inventário permanecem pendentes.
