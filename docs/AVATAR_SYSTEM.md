# Avatares

`AvatarRegistry` mantém os dez códigos públicos e encaminha cada identidade para `createCrewAvatarModel`. `setAvatar` preserva a instância quando o código não muda; ao trocar ou remover um ocupante, chama `dispose()` nos modelos que possuem recursos próprios e libera a geometria dos modelos antigos.

crew-avatar-models.js fornece os modelos e materiais existentes. crew-3d-three.js cria os ocupantes com o código de avatar recebido e delega a animação ao módulo AvatarAnimation. O módulo suaviza caminhada e repouso. Os ocupantes remotos aparecem nas posições recebidas, interpolam o deslocamento e giram pelo arco mais curto.

O código `comms` já usa o modelo 3D PBR revisado. Os outros nove ainda usam os modelos legados; proporções, rostos e variedade de animações continuam pendentes de revisão visual.
