# Testes

Última validação automatizada do código: 42 testes JavaScript e oito scripts PHP passaram. A integração HTTP foi reconhecida, mas pulada porque `NAVESTAR_QA_URL`, os dois pilotos QA e a senha não estavam configurados nesta execução. O teste requer banco isolado com duas contas em voo.

Execute `node --test tests/*.test.cjs` e os arquivos `tests/*.test.php` com o PHP do XAMPP. A suíte cobre o ciclo a 60 Hz, colisão contínua, desvio local, interpolação planar e os contratos já cobertos por testes existentes.

`tests/multiplayer-planar.integration.cjs` usa `NAVESTAR_QA_URL`, `NAVESTAR_QA_PILOT_A`, `NAVESTAR_QA_PILOT_B` e `NAVESTAR_QA_PASSWORD`. Use um banco isolado com dois pilotos em voo. Execute com `node --test tests/multiplayer-planar.integration.cjs`. O teste autentica as duas sessões, grava o estado do piloto de teste e verifica a posição observada pelo segundo.

O cockpit foi aberto no Chrome local em 1.280 × 800 e 390 × 844. A suíte de comunicação usa dispositivos e servidor simulados.

Em 29 de novembro de 2026, passaram 33 testes JavaScript, seis scripts PHP e a integração HTTP com dois pilotos. O Chrome confirmou movimento XZ durante o voo, joystick e boost simultâneos e renderização de uma esfera WebGL. [Desktop](qa/desktop.png) [Mobile](qa/mobile.png) [WebGL](qa/celestial.png)
