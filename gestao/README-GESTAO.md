# Gestão de produtos — instalação

O painel fica em `https://encantosdorosario.com.br/gestao/` e exige PHP 7.4 ou superior.

## Configuração privada

1. Envie o arquivo local `site/private/admin-config.php` para:
   `/home2/thi75404/private/admin-config.php`
2. Use permissão `0640` no arquivo.
3. Nunca coloque esse arquivo dentro da raiz pública do domínio.

O catálogo editável será criado automaticamente em:
`/home2/thi75404/private/encantos-products.json`

Cada salvamento mantém também a cópia de segurança:
`/home2/thi75404/private/encantos-products.json.backup`

As imagens enviadas pelo painel ficam em `uploads/produtos/`. O deploy cria essa
pasta, bloqueia execução de scripts nela e preserva as fotos em atualizações futuras.

## Cadastro e taxonomia

- O painel existente em `/gestao/` continua sendo o único ponto de escrita. Um produto novo começa oculto. Foto principal, nome, categoria e subcategoria bastam para criar o rascunho.
- Publicar exige descrição, texto acessível da foto, preço real maior que zero, imagem e categoria/subcategoria ativa. O preço inicial alimenta o cálculo e o Trello.
- Os oito filtros originais são categorias com IDs estáveis. Subcategorias novas são registradas no JSON privado e aparecem nos filtros da Home, catálogo e gestão.
- Os rótulos legados dos quatro produtos, como “Devoção” e “Noivas”, permanecem em `category_label` como texto livre. Não são convertidos automaticamente. Ao escolher uma subcategoria para um produto antigo, o ID dela passa a dirigir o filtro; o rótulo legado continua preservado nos dados para reversão.
- Renomear uma categoria ou subcategoria altera o nome exibido, mantendo o ID e as associações. Desativar exige primeiro ocultar os produtos publicados que a utilizam. Produtos ocultos continuam editáveis; seus arquivos de imagem não são excluídos por ações em lote.

## Publicação e reversão

1. Antes do primeiro deploy desta versão, copie o arquivo privado `encantos-products.json` para um backup datado fora da raiz pública. Não o substitua pelo `products.seed.json`, que é apenas fallback inicial.
2. Confirme o repositório `GSM-Digital/encantos-do-rosario`, branch `main`, o document root `/home2/thi75404/encantosdorosario.com.br/` e o estado do Git Version Control no cPanel. Faça push do commit validado e execute **Deploy HEAD Commit**; o `.cpanel.yml` copia a gestão, API, assets e páginas, preservando `uploads/produtos/` e a pasta `private`.
3. Confira o SHA implantado no cPanel, login em `/gestao/`, catálogo público, API sem rascunhos e a raiz “Em breve”. O push sozinho não prova publicação.
4. Se houver falha, volte o checkout do cPanel ao commit anterior e execute o deploy dele. Se houve gravação de dados com esquema novo, restaure também o backup datado do JSON privado antes de liberar o painel antigo. Preserve `uploads/produtos/`; não apague fotos. A cópia `.backup` automática protege somente o salvamento anterior.

## O que é atualizado pelo botão Salvar

- cards e filtros da Home;
- grade e filtros do Catálogo;
- valor inicial e cálculo das personalizações;
- nome e valores enviados ao Trello;
- imagens, descrições, categorias, ordem e visibilidade.

O painel e os arquivos privados não devem integrar sitemap, `llms.txt` ou indexação.
