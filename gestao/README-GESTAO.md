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

- O painel existente em `/gestao/` continua sendo o único ponto de escrita. A lista de produtos fica na tela principal. Criar ou editar abre uma tela própria (`?acao=novo` ou `?editar=id`) com **← Voltar para produtos**. **Salvar rascunho** guarda a peça sem mostrá-la no catálogo. **Publicar** deixa a peça visível. De 1 a 5 fotos, nome e categoria bastam para o rascunho. A primeira foto é a capa (`image` e `thumbnail`); as demais ficam em `gallery`. A subcategoria é opcional. A categoria principal continua em `category`; categorias extras entram em `categories` e também aparecem nos filtros do catálogo.
- Os arquivos `gestao.css`, `gestao.js` e `assets/corners.css` saem com `?v=` igual ao `filemtime`, para o celular buscar a versão nova depois do deploy.
- Publicar exige descrição, preço maior que zero, imagem e categoria ativa. Se a descrição acessível da foto ficar vazia, o sistema usa o nome da peça. O valor aceita o formato brasileiro, como `45,50`.
- O catálogo público lista somente peças com status `published`. Produtos antigos, sem esse campo, continuam publicados. Rascunhos já gravados como ocultos (`active` falso) continuam fora do catálogo.
- O limite de cada foto é o menor valor entre `upload_max_filesize` e `post_max_size` do PHP. A mensagem da tela usa esse mesmo limite, em vez de um teto fixo de 6 MB.
- Os oito filtros originais são categorias com IDs estáveis. Subcategorias novas são registradas no JSON privado e aparecem nos filtros da Home, catálogo e gestão. Uma peça sem subcategoria continua aparecendo na categoria.
- Os rótulos legados dos quatro produtos, como “Devoção” e “Noivas”, permanecem em `category_label` como texto livre. Não são convertidos automaticamente. Ao escolher uma subcategoria para um produto antigo, o ID dela passa a dirigir o filtro; o rótulo legado continua preservado nos dados para reversão.
- Renomear uma categoria ou subcategoria altera o nome exibido, mantendo o ID e as associações. Desativar exige primeiro ocultar os produtos publicados que a utilizam. Ocultar não apaga fotos. Excluir um produto apaga as fotos enviadas pelo painel em `uploads/produtos/`, sem mexer nas imagens originais de `assets/`.

## Publicação e reversão

1. Antes do primeiro deploy desta versão, copie o arquivo privado `encantos-products.json` para um backup datado fora da raiz pública. Não o substitua pelo `products.seed.json`, que é apenas fallback inicial.
2. Confirme o repositório `GSM-Digital/encantos-do-rosario`, branch `main`, o document root `/home2/thi75404/encantosdorosario.com.br/` e o estado do Git Version Control no cPanel. Faça push do commit validado e execute **Deploy HEAD Commit**; o `.cpanel.yml` copia a gestão, API, assets e páginas, preservando `uploads/produtos/` e a pasta `private`.
3. Confira o SHA implantado no cPanel, login em `/gestao/`, catálogo público, API sem rascunhos e a raiz “Em breve”. O push sozinho não prova publicação.
4. Se houver falha, volte o checkout do cPanel ao commit anterior e execute o deploy dele. Se houve gravação de dados com esquema novo, restaure também o backup datado do JSON privado antes de liberar o painel antigo. Preserve `uploads/produtos/`; não apague fotos. A cópia `.backup` automática protege somente o salvamento anterior.

## O que os botões do formulário atualizam

- cards e filtros da Home;
- grade e filtros do Catálogo;
- valor inicial e cálculo das personalizações;
- nome e valores enviados ao Trello;
- imagens, descrições, categorias, ordem e visibilidade.

O painel e os arquivos privados não devem integrar sitemap, `llms.txt` ou indexação.
