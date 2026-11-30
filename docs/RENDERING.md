# Renderização espacial

O cockpit compõe a cena em Canvas 2D. CelestialRenderer usa Three.js local para projetar esferas texturizadas e iluminadas de planetas e luas próximos. O cache limita texturas e imagens, distingue o nível de detalhe selecionado e gera até uma nova imagem por quadro. O renderizador tenta WebGL 2 e depois WebGL 1; se ambos estiverem indisponíveis, o desenho 2D continua como fallback. `dispose()` libera texturas, material, geometria e renderer.

Corpos fora da visão são descartados antes do desenho. Estações distantes usam geometria simplificada; anéis, tubos e elipsoides reduzem a tesselação por faixa de raio projetado. A geometria procedural das estações fica em cache limitado, as cores sombreadas são quantizadas em passos de 1/64, e a transformação e projeção reutilizam registros temporários de triângulos e pontos entre quadros. O pipeline de estações, asteroides, armas e explosões permanece no compositor existente.
