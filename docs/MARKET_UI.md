# Mercado

`market-redesign.js` organiza o terminal em categorias de mercado, naves, minérios, equipamentos, armas, munição e itens. Os cartões compactos preservam os botões de compra existentes e oferecem venda e ficha de informações. A venda de minérios permite escolher quantidade e origem entre a nave e o cofre da estação.

`market-trading-pattern.js` apresenta valores estimados e limites por operação. A cotação da venda de munição acompanha o total de munição da arma ativa e aplica a regra do servidor de metade do total de unidades. O inventário não anuncia mais uma unidade de estoque que a API não fornece.

O cliente apresenta estimativas; as APIs continuam responsáveis por preço, saldo, capacidade e resultado. O tutorial só avança após uma resposta de venda bem-sucedida. Ainda faltam cobertura HTTP de compras concorrentes e submissões duplicadas, e validação visual manual em desktop e celular.
