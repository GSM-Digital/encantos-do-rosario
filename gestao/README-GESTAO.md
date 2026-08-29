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

## O que é atualizado pelo botão Salvar

- cards e filtros da Home;
- grade e filtros do Catálogo;
- valor inicial e cálculo das personalizações;
- nome e valores enviados ao Trello;
- imagens, descrições, categorias, ordem e visibilidade.

O painel e os arquivos privados não devem integrar sitemap, `llms.txt` ou indexação.
