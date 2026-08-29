# Encantos do Rosário

Site institucional e catálogo da Encantos do Rosário, desenvolvido em HTML,
CSS, JavaScript e PHP puros.

## Estrutura

- `index.html`: página principal;
- `catalogo.html`: catálogo, personalização e seleção de produtos;
- `privacidade-e-termos.html`: Política de Privacidade e Termos de Uso;
- `assets/`: imagens, vídeo, estilos e scripts;
- `api/criar-lead.php`: integração server-side com o Trello;
- `api/trello-config.example.php`: exemplo sem credenciais.

## Configuração privada do Trello

As credenciais não fazem parte deste repositório. Na hospedagem cPanel, o
arquivo deve ficar fora do diretório público:

```text
/home2/USUARIO/private/trello-config.php
```

Use `api/trello-config.example.php` somente como modelo. Nunca publique o token
do Trello em HTML, JavaScript, commits, issues ou arquivos ZIP públicos.

## Ambiente de homologação

Para testes em uma subpasta, publique os arquivos do repositório diretamente em:

```text
/home2/thi75404/encantosdorosario.com.br/
```

O site ficará disponível em `https://dominio.com.br/encantos/`.
