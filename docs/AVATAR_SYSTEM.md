# Avatares

A cadência e a amplitude dos passos acompanham a velocidade de deslocamento na cena. Pernas legadas agora possuem articulação de joelho durante o passo; caminhada, curva e pose sentada preservam a escala específica de cada personagem. A respiração em repouso é sutil e não acumula escala entre quadros.

`AvatarRegistry` mantém os dez códigos públicos e encaminha cada identidade para `createCrewAvatarModel`. `setAvatar` preserva a instância quando o código não muda; ao trocar ou remover um ocupante, chama `dispose()` nos modelos que possuem recursos próprios e libera a geometria dos modelos antigos.

crew-avatar-models.js fornece os modelos e materiais existentes. crew-3d-three.js cria os ocupantes com o código de avatar recebido e delega a animação ao módulo AvatarAnimation. O módulo suaviza caminhada e repouso. Os ocupantes remotos aparecem nas posições recebidas, interpolam o deslocamento e giram pelo arco mais curto.

O código `comms` já usa o modelo 3D PBR revisado. Os outros nove preservam seus modelos e retratos legados, agora com articulação de caminhada; proporções, rostos e variedade de animações ainda precisam de revisão visual em execução no navegador.
