# Desempenho

Os perfis ajustam DPR, densidade estelar, detalhe das texturas e o nível de representação das estações. A seleção automática reduz a qualidade após duas amostras consecutivas abaixo de 28 FPS e exige uma série mais longa para aumentá-la.

Use ?diagnostics=1 no cockpit para exibir FPS, tempo médio de quadro, tempo da física e perfil. No Chrome headless com GPU desativada, uma amostra de 1.280 × 800 passou de 3 para 22 FPS após descartar desenho fora da tela. A meta de desempenho exige validação em hardware físico e testes prolongados.

O painel também registra operações que desenham no Canvas 2D principal, corpos espaciais efetivamente desenhados, partículas de mineração, requisições fetch por minuto, latência média das respostas e bytes do último snapshot enviado por `action=sync`. Os contadores WebGL mostram somente a última renderização auxiliar de textura do renderizador celeste; não representam custo total da GPU, memória, nem draw calls do cockpit Canvas 2D. A instrumentação Canvas/rede só é instalada quando o parâmetro está ativo, e seus próprios hooks acrescentam algum custo de medição. Métricas inexistentes aparecem como `n/d`, nunca como zero fabricado.

A renderização de uma esfera WebGL foi confirmada no Chrome com SwiftShader. A emulação por software ficou abaixo da meta de desempenho. A captura documenta o caminho de renderização usado no teste. [Terra renderizada em WebGL](qa/celestial.png)

A rodada final em outra posição do setor registrou 26 FPS e tempo de quadro de 50 ms no percentil 95. O teste de 2,5 segundos usou Chrome headless com GPU desativada e resolução de 1.280 × 800.

## Geometria procedural das estações — 30 de novembro de 2026

Reproduza a medição com `node scripts/benchmark-station-geometry.cjs`. O benchmark executa a geometria procedural isolada em Node v24.17.0, Windows x64, Intel Core i7-10510U, oito processadores lógicos. Cada valor é a mediana de sete amostras, exceto a montagem dos quatro níveis de detalhe, que usa cinco.

| Operação | Resultado | Escopo |
| --- | ---: | --- |
| Construção fria das 24 variantes em detalhe alto | 2,544 s | 392.480 faces geradas |
| Consulta com cache aquecido | 3,750 µs por chamada | 240.000 consultas por amostra |
| Construção fria de 24 variantes em quatro níveis | 7,362 s | 96 geometrias, 1.225.836 faces |

Esta medição cobre apenas a geração e consulta das faces, sem projeção Canvas, ordenação por profundidade, desenho, rasterização ou GPU. No jogo, as geometrias são geradas sob demanda e reutilizadas pelo cache limitado a 24 entradas; portanto, os tempos frios em lote não representam o custo de um quadro. Os resultados não substituem o perfil de FPS do navegador em hardware físico.

Durante uma rodada anterior da montagem fria dos quatro níveis, o processo Node mostrou cerca de 683 MB de memória residente em uma amostra. Esse valor foi observado durante o benchmark em lote; não é uma medição do pico nem do uso de memória de uma sessão normal do jogo.

O desenho das estações reutiliza os registros transformados e os pontos projetados dos triângulos entre quadros, evitando seis objetos temporários por face no caminho principal de desenho. O teste automatizado confirma a reutilização dos objetos; ainda falta medir o impacto em FPS e alocações no navegador, em hardware físico.

### Custo do desenho procedural das estações

Reproduza com `node scripts/benchmark-station-draw.cjs`. O script usa o renderizador real e Canvas simulado com funções vazias. Em Node v24.17.0 no Intel Core i7-10510U, a mediana de cinco amostras de 12 quadros foi:

| Modelo / raio projetado | Faces | Antes da redução de tesselação e cache de sombra | Depois | Vazão JS estimada depois |
| --- | ---: | ---: | ---: | ---: |
| Aurora / 48 px | 3.092 | 133,417 ms/quadro | 20,085 ms/quadro | 49,8 quadros/s |
| Bastião / 120 px | 4.790 | 143,121 ms/quadro | 30,654 ms/quadro | 32,6 quadros/s |
| Mercado / 280 px | 9.016 | 256,425 ms/quadro | 61,803 ms/quadro | 16,2 quadros/s |
| Bastilha / 120 px | 1.036 | 13,539 ms/quadro | 6,755 ms/quadro | 148,0 quadros/s |
| Base lunar / 48 px | 4.160 | 71,844 ms/quadro | 26,994 ms/quadro | 37,0 quadros/s |

O benchmark mede transformação, ordenação, projeção e despacho das chamadas Canvas em Node; as chamadas de Canvas não rasterizam. “Vazão JS estimada” é o inverso do tempo nesse harness, não FPS do jogo. A redução de geometria e o cache de cores melhoraram a amostra em até 6,6 vezes, mas modelos complexos ainda excedem 16,7 ms no harness. Isso não prova o desempenho no navegador e também não demonstra que a meta de 60 FPS foi atingida; a medição com rasterização real e GPU permanece pendente. Os resultados anteriores são uma linha de base histórica da mesma máquina, medida antes desta otimização; apenas os resultados atuais podem ser reproduzidos diretamente com o script no código presente.
