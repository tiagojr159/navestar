# Recursos e licenças

Three.js r161 está em `js/three.module.js` com licença MIT conforme o cabeçalho. O pipeline de planetas e os modelos procedurais do projeto não carregam imagens externas.

## Inventário do repositório

| Recurso | Quantidade observada | Procedência registrada | Situação |
| --- | ---: | --- | --- |
| Efeitos `assets/audio/sfx/*.ogg` | 22 | Pacote Sci-Fi Sounds, Kenney; CC0 segundo `assets/audio/README.md` | Referência de licença incluída no repositório |
| Miniaturas `assets/hangar3d/*.webp` | 10 | `assets/_hangar_import/NaveStar_Hangar_3D/LEIA-ME.txt` descreve imagens conceituais da prancha de referência | A afirmação de originalidade está registrada, mas ainda sem autor, data ou licença individual confirmada |
| Miniaturas na cópia `assets/_hangar_import/.../assets/*.webp` | 10 | Cópia idêntica em nome e quantidade ao hangar ativo | Retida junto ao pacote importado; não apagar sem confirmar dependências e necessidade de preservação |
| Texturas `assets/textures/cabin-*.png` | 4 | Sem manifesto de origem encontrado no repositório | Proveniência e licença ainda precisam ser identificadas antes de redistribuir |
| Ícones e ilustrações `midia/*.png` | 386 (376 de 256×256; 10 de 1254×1254) | Nenhum manifesto ou atribuição encontrada | Licença/procedência não confirmada; manter como pendência para redistribuição |
| `download.svg` | 1 | Nenhuma atribuição ou licença encontrada | Licença/procedência não confirmada |

Os valores acima refletem a inspeção local do repositório em 30 de novembro de 2026. As 393 imagens PNG não contêm blocos de texto PNG com metadados de autoria; os WebP examinados contêm apenas o chunk `VP8 `, sem EXIF/XMP. Essa ausência não comprova autoria nem licença. A declaração de que as miniaturas foram produzidas a partir de uma prancha é metadado do pacote e não uma verificação independente de direitos. Nenhuma licença foi inferida para as quatro texturas de cabine, os 386 arquivos em `midia` ou `download.svg`.

Os jogos de referência orientam os controles e a pilotagem, mas o repositório não contém um manifesto que relacione a arte de `midia` às suas fontes. Por isso, não é possível confirmar que todos os recursos legados sejam originais ou licenciados para redistribuição pública.
