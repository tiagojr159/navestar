# Controles móveis

O menu CONTROLES abre um editor para reposicionar HUD, joystick, painel de ações e botões superiores. O arranjo fica salvo no dispositivo. A zona morta do analógico é ajustável entre 0 e 35% e também se aplica aos eixos do gamepad. Restaurar posições preserva a calibração.

O eixo horizontal do joystick vira a nave e empurrar para cima ou para baixo acelera ou desacelera. Esse movimento do dedo controla apenas a velocidade; a nave permanece em Y = 0. Joystick, boost e armas têm capturas independentes por ponteiro. Cancelamento, perda de captura e mudança de visibilidade liberam os comandos. Arraste na área direita do espaço para observar horizontalmente.

O tutorial pode ser aberto em CONTROLES. Ele indica uma ação por vez. Ao abrir o menu de sistemas ou um painel que suspende o voo, os ponteiros ativos do joystick e das ações são liberados.

O editor de posicionamento, persistência local e calibração de deadzone estão implementados em `js/game/ui/MobileControlLayout.js`; a verificação cobre limites e valores inválidos. Teste visual em dispositivo físico permanece pendente.


O tutorial apresenta as ações equivalentes de teclado e toque e destaca o controle mobile correspondente durante cada etapa de alvo, mineração, rota, atracação e mercado. O destaque desaparece ao concluir ou encerrar o tutorial.


A raiz HTML e o body do cockpit agora bloqueiam rolagem da viewport, mantendo o canvas fixo no tamanho da tela. A regressão automatizada verifica a regra base; teste completo nos nove tamanhos do roteiro continua pendente.


A regressão de combate exercita aceleração e direção pelo analógico enquanto um disparo é processado e confirma dano, munição e altitude zero. Outra asserção protege a separação do ponteiro do joystick e do evento de tiro mobile.

Posi��es personalizadas s�o reaplicadas em cada redimensionamento com o centro de cada controle limitado pelas dimens�es reais do elemento. Isso mant�m perfis antigos utiliz�veis sem deixar controles fora do viewport em telas estreitas.

Os controles de c�mera vis�veis oferecem somente giro horizontal. Os bot�es verticais foram removidos porque a c�mera externa mant�m pitch em zero conforme a regra planar.
