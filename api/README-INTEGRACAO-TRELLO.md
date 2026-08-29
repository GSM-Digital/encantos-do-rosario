# Integração do catálogo com o Trello

O navegador envia somente nome, WhatsApp e seleção para `api/criar-lead.php`.
O PHP valida e recalcula os valores no servidor antes de criar o card no Trello.

## Configuração no cPanel

1. Publique o conteúdo da pasta `site` dentro de `public_html`.
2. No Gerenciador de Arquivos, crie `/home/SEU_USUARIO/private` no mesmo nível de `public_html`.
3. Copie `trello-config.example.php` para essa pasta e renomeie para `trello-config.php`.
4. Preencha `api_key`, `api_token` e `list_id`.
5. Mantenha a permissão do arquivo privado em `600` quando a hospedagem permitir.
6. Não use o “Segredo” OAuth nessa configuração. A integração usa chave + token manual.

O endpoint procura automaticamente a configuração em:

`/home/SEU_USUARIO/private/trello-config.php`

Também é possível definir a variável de ambiente `ENCANTOS_TRELLO_CONFIG` com o
caminho absoluto do arquivo, caso a hospedagem ofereça essa opção.

## Dados que ainda precisam ser obtidos no Trello

- Token manual autorizado da conta da Aline;
- ID da lista que receberá os contatos;
- Opcionalmente, o ID de uma etiqueta para identificar leads do site.

O token nunca deve ser enviado para o JavaScript nem armazenado no repositório.
