# Desempenho

Os perfis ajustam DPR, densidade estelar, detalhe das texturas e o nível de representação das estações. A seleção automática reduz a qualidade após duas amostras consecutivas abaixo de 28 FPS e exige uma série mais longa para aumentá-la.

Use ?diagnostics=1 no cockpit para exibir FPS, tempo médio de quadro, tempo da física e perfil. No Chrome headless com GPU desativada, uma amostra de 1.280 × 800 passou de 3 para 22 FPS após descartar desenho fora da tela. A meta de desempenho exige validação em hardware físico e testes prolongados.

A renderização de uma esfera WebGL foi confirmada no Chrome com SwiftShader. A emulação por software ficou abaixo da meta de desempenho. A captura documenta o caminho de renderização usado no teste. [Terra renderizada em WebGL](qa/celestial.png)

A rodada final em outra posição do setor registrou 26 FPS e tempo de quadro de 50 ms no percentil 95. O teste de 2,5 segundos usou Chrome headless com GPU desativada e resolução de 1.280 × 800.
