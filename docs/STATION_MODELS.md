# Estações e bases

O renderizador compartilha a geometria entre quadros e entre as vistas de voo e mercado. O cache mantém até 24 variantes recentes. Quatro faixas de detalhe reduzem reconstruções e tesselação durante a aproximação. Registros transformados/projetados e cores sombreadas são reutilizados por quadro. A orientação e a ordem de desenho continuam sendo calculadas a partir da câmera a cada quadro; o harness Node ainda mostra custo acima da meta em alguns modelos e não substitui o perfil do navegador.

station-model-renderer.js conserva as geometrias procedurais, paletas e luzes de cada design. Estações próximas mantêm o modelo usado durante aproximação, atracação e mercado. As distantes usam indicadores simplificados.

As bases continuam associadas à geometria de suas luas. O catálogo e o banco preservam os códigos e posições lógicas. O StationKit adiciona detalhes por família aos modelos orbitais a partir de 28 px de raio projetado. Os detalhes usam o design do catálogo para manter o mesmo arranjo entre sessões. A revisão visual em jogo ainda está pendente.
