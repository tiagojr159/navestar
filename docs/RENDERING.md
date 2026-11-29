# Renderização espacial

O cockpit compõe a cena em Canvas 2D. CelestialRenderer usa Three.js local para projetar esferas texturizadas e iluminadas de planetas e luas próximos. O cache limita texturas e imagens e gera até uma nova imagem por quadro. O desenho 2D é usado quando WebGL está indisponível.

Corpos fora da visão são descartados antes do desenho. Estações distantes usam geometria simplificada. O pipeline de estações, asteroides, armas e explosões permanece no compositor existente.
