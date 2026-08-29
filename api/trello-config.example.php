<?php
/**
 * Copie este arquivo para fora de public_html, por exemplo:
 * /home/SEU_USUARIO/private/trello-config.php
 *
 * Nunca publique o token do Trello no HTML, JavaScript, Git ou ZIP do site.
 */
return [
    'trello' => [
        'api_key' => 'COLE_A_CHAVE_DA_API',
        'api_token' => 'COLE_O_TOKEN_MANUAL_DO_USUARIO',
        'list_id' => 'COLE_O_ID_DA_LISTA_DE_ENTRADA',
        'label_id' => '', // Opcional: ID de uma etiqueta, como "Lead do site".
    ],
    'site' => [
        'allowed_origins' => [
            'https://encantosdorosario.com.br',
            'https://www.encantosdorosario.com.br',
            'https://thbarreto.com.br', // Homologação em /encantos.
            'https://www.thbarreto.com.br',
        ],
        'rate_limit_seconds' => 20,
    ],
];
