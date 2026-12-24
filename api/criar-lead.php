<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog-core.php';

/*
 * Endpoint same-origin para criar um contato no Trello.
 * Compatível com PHP 7.4+ e pensado para hospedagem compartilhada/cPanel.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function crop_text(string $value, int $length): string
{
    return function_exists('mb_substr')
        ? mb_substr($value, 0, $length, 'UTF-8')
        : substr($value, 0, $length);
}

function clean_line($value, int $length = 160): string
{
    $value = trim((string) $value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return crop_text($value, $length);
}

function configured_value(string $value): bool
{
    return $value !== '' && strpos($value, 'COLE_') !== 0 && strpos($value, 'PREENCHER_') !== 0;
}

function normalize_origin(string $origin): string
{
    $parts = parse_url(trim($origin));
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    $normalized = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
    if (!empty($parts['port'])) {
        $normalized .= ':' . (int) $parts['port'];
    }
    return $normalized;
}

function load_config(): array
{
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], DIRECTORY_SEPARATOR) : '';
    $envPath = getenv('ENCANTOS_TRELLO_CONFIG');
    $paths = array_filter([
        is_string($envPath) ? $envPath : '',
        $documentRoot !== '' ? dirname($documentRoot) . '/private/trello-config.php' : '',
        __DIR__ . '/trello-config.local.php', // Somente desenvolvimento; bloqueado pelo .htaccess.
    ]);

    foreach ($paths as $path) {
        if (!is_file($path) || !is_readable($path)) {
            continue;
        }
        $config = require $path;
        if (is_array($config)) {
            return $config;
        }
    }

    return [];
}

function check_rate_limit(int $seconds): void
{
    if ($seconds < 1) {
        return;
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'encantos-lead-' . hash('sha256', $ip) . '.lock';
    $handle = @fopen($path, 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        return;
    }

    rewind($handle);
    $last = (int) trim((string) stream_get_contents($handle));
    $now = time();
    if ($last > 0 && ($now - $last) < $seconds) {
        flock($handle, LOCK_UN);
        fclose($handle);
        respond(429, [
            'ok' => false,
            'message' => 'Aguarde alguns segundos antes de enviar novamente.',
        ]);
    }

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) $now);
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
}

function money_brl(float $value): string
{
    return 'R$ ' . number_format($value, 2, ',', '.');
}

function personalization_choice(string $groupId, $value, string $fallback): string
{
    $group = catalog_personalization_group(catalog_load_personalizations(), $groupId);
    $id = catalog_slug($value);
    if ($id !== '' && catalog_personalization_item($group, $id)) {
        return $id;
    }
    $default = catalog_personalization_default_id($group);
    return $default !== '' ? $default : $fallback;
}

function normalize_config(array $raw): array
{
    $line = personalization_choice('line', $raw['line'] ?? '', 'classica');
    $assembly = personalization_choice('assembly', $raw['assembly'] ?? '', 'cordao');
    $metal = personalization_choice('metal', $raw['metal'] ?? '', 'dourado');
    $nameType = personalization_choice('nameType', $raw['nameType'] ?? '', 'nenhum');
    $personalizedName = strtoupper(clean_line($raw['personalizedName'] ?? '', 20));
    $personalizedName = preg_replace('/[^A-ZÀ-ÖØ-Ý]/u', '', $personalizedName) ?? '';

    return [
        'line' => $line,
        'assembly' => $assembly,
        'metal' => $metal,
        'nameType' => $nameType,
        'personalizedName' => $personalizedName,
        'photo' => !empty($raw['photo']),
        'mysteries' => !empty($raw['mysteries']),
        'pendants' => min(20, max(0, (int) ($raw['pendants'] ?? 0))),
    ];
}

function price_for(array $config, array $product): float
{
    $personalizations = catalog_load_personalizations();
    $total = catalog_base_price($product, $config);
    $letters = function_exists('mb_strlen')
        ? mb_strlen($config['personalizedName'], 'UTF-8')
        : strlen($config['personalizedName']);
    $nameItem = catalog_personalization_item(catalog_personalization_group($personalizations, 'nameType'), $config['nameType'], false);
    if ($nameItem && $config['nameType'] !== 'nenhum') {
        $total += catalog_item_price($nameItem, $letters);
    }
    foreach (['photo', 'mysteries'] as $extraId) {
        if (empty($config[$extraId])) {
            continue;
        }
        $item = catalog_personalization_item(catalog_personalization_group($personalizations, 'extras'), $extraId, false);
        if ($item) {
            $total += catalog_item_price($item);
        }
    }
    $pendant = catalog_personalization_item(catalog_personalization_group($personalizations, 'pendants'), 'pendant', false);
    if ($pendant) {
        $total += catalog_item_price($pendant, 0, (int) $config['pendants']);
    }
    return $total;
}

function config_description(array $config): string
{
    $personalizations = catalog_load_personalizations();
    $label = static function (string $groupId, string $itemId) use ($personalizations): string {
        $item = catalog_personalization_item(catalog_personalization_group($personalizations, $groupId), $itemId, false);
        return $item['name'] ?? $itemId;
    };
    $parts = [
        $label('line', $config['line']),
        $label('assembly', $config['assembly']),
        $label('metal', $config['metal']),
    ];
    if ($config['nameType'] !== 'nenhum' && $config['personalizedName'] !== '') {
        $parts[] = $label('nameType', $config['nameType']) . ': ' . $config['personalizedName'];
    }
    if ($config['photo']) {
        $parts[] = $label('extras', 'photo');
    }
    if ($config['mysteries']) {
        $parts[] = $label('extras', 'mysteries');
    }
    if ($config['pendants'] > 0) {
        $parts[] = $config['pendants'] . ' ' . $label('pendants', 'pendant');
    }
    return implode(' · ', $parts);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Método não permitido.']);
}

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (strpos($contentType, 'application/json') !== 0) {
    respond(415, ['ok' => false, 'message' => 'Envie os dados em JSON.']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 65536) {
    respond(413, ['ok' => false, 'message' => 'Solicitação muito grande.']);
}

$config = load_config();
$trello = isset($config['trello']) && is_array($config['trello']) ? $config['trello'] : [];
$site = isset($config['site']) && is_array($config['site']) ? $config['site'] : [];
$apiKey = clean_line($trello['api_key'] ?? '', 128);
$apiToken = clean_line($trello['api_token'] ?? '', 256);
$listId = clean_line($trello['list_id'] ?? '', 128);
$labelId = clean_line($trello['label_id'] ?? '', 128);

if (!configured_value($apiKey) || !configured_value($apiToken) || !configured_value($listId)) {
    error_log('Encantos Trello: configuração ausente ou incompleta.');
    respond(503, [
        'ok' => false,
        'message' => 'O atendimento online está sendo configurado. Tente novamente em breve.',
    ]);
}

$allowedOrigins = array_values(array_filter(array_map('normalize_origin', (array) ($site['allowed_origins'] ?? []))));
$requestOrigin = normalize_origin((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
if ($requestOrigin !== '' && !in_array($requestOrigin, $allowedOrigins, true)) {
    respond(403, ['ok' => false, 'message' => 'Origem não autorizada.']);
}

$rawBody = file_get_contents('php://input');
$payload = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($payload)) {
    respond(400, ['ok' => false, 'message' => 'Não foi possível interpretar os dados enviados.']);
}

// Honeypot invisível: bots costumam preencher este campo.
if (clean_line($payload['website'] ?? '', 100) !== '') {
    respond(200, ['ok' => true, 'message' => 'Recebido.']);
}

$name = clean_line($payload['name'] ?? '', 80);
$phoneDigits = preg_replace('/\D+/', '', (string) ($payload['phone'] ?? '')) ?? '';
$consent = !empty($payload['consent']);
$items = isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : [];

if ((function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) < 2) {
    respond(422, ['ok' => false, 'field' => 'name', 'message' => 'Informe seu nome.']);
}
if (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13) {
    respond(422, ['ok' => false, 'field' => 'phone', 'message' => 'Informe um WhatsApp válido com DDD.']);
}
if (!$consent) {
    respond(422, ['ok' => false, 'field' => 'consent', 'message' => 'Confirme a autorização para o atendimento.']);
}
if (!$items || count($items) > 30) {
    respond(422, ['ok' => false, 'message' => 'Sua seleção está vazia ou excede o limite permitido.']);
}

$products = catalog_product_map(false);

$normalizedItems = [];
$totalItems = 0;
$estimatedTotal = 0.0;
foreach ($items as $rawItem) {
    if (!is_array($rawItem)) {
        continue;
    }
    $productId = clean_line($rawItem['productId'] ?? '', 80);
    if (!isset($products[$productId])) {
        continue;
    }
    $quantity = min(99, max(1, (int) ($rawItem['quantity'] ?? 1)));
    $itemConfig = normalize_config(isset($rawItem['config']) && is_array($rawItem['config']) ? $rawItem['config'] : []);
    $unitPrice = price_for($itemConfig, $products[$productId]);
    $subtotal = $unitPrice * $quantity;
    $normalizedItems[] = [
        'title' => $products[$productId]['title'],
        'quantity' => $quantity,
        'config' => $itemConfig,
        'unit_price' => $unitPrice,
        'subtotal' => $subtotal,
    ];
    $totalItems += $quantity;
    $estimatedTotal += $subtotal;
}

if (!$normalizedItems) {
    respond(422, ['ok' => false, 'message' => 'Nenhum produto válido foi enviado.']);
}

check_rate_limit((int) ($site['rate_limit_seconds'] ?? 20));

$phoneDisplay = strlen($phoneDigits) === 11
    ? sprintf('(%s) %s-%s', substr($phoneDigits, 0, 2), substr($phoneDigits, 2, 5), substr($phoneDigits, 7, 4))
    : $phoneDigits;
$sourceUrl = clean_line($payload['sourceUrl'] ?? '', 300);
$receivedDateTime = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
$receivedDate = $receivedDateTime->format('d/m/Y');
$receivedAt = $receivedDateTime->format('d/m/Y \à\s H:i');

$description = "## Contato\n"
    . "- **Nome:** {$name}\n"
    . "- **WhatsApp:** {$phoneDisplay}\n"
    . "- **Origem:** " . ($sourceUrl !== '' ? $sourceUrl : 'Catálogo do site') . "\n"
    . "- **Recebido em:** {$receivedAt}\n"
    . "- **Consentimento:** atendimento solicitado no formulário do catálogo\n\n"
    . "## Produtos de interesse\n";

foreach ($normalizedItems as $index => $item) {
    $number = $index + 1;
    $description .= "\n### {$number}. {$item['title']}\n"
        . "- **Quantidade:** {$item['quantity']}\n"
        . "- **Configuração:** " . config_description($item['config']) . "\n"
        . "- **Valor unitário estimado:** " . money_brl($item['unit_price']) . "\n"
        . "- **Subtotal estimado:** " . money_brl($item['subtotal']) . "\n";
}

$description .= "\n---\n"
    . "**Total de itens:** {$totalItems}\n\n"
    . "**Valor total estimado:** " . money_brl($estimatedTotal) . "\n\n"
    . "_O valor final, a disponibilidade, a produção e a entrega devem ser confirmados pelo WhatsApp._";

$cardName = crop_text($receivedDate . ' · ' . $name . ' · ' . $totalItems . ($totalItems === 1 ? ' item' : ' itens'), 160);
$cardData = [
    'idList' => $listId,
    'name' => $cardName,
    'desc' => $description,
    'pos' => 'top',
];
if ($labelId !== '') {
    $cardData['idLabels'] = $labelId;
}

if (!function_exists('curl_init')) {
    error_log('Encantos Trello: extensão cURL indisponível.');
    respond(503, ['ok' => false, 'message' => 'O servidor ainda não está pronto para enviar o atendimento.']);
}

$curl = curl_init('https://api.trello.com/1/cards');
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 18,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded; charset=utf-8',
        'Authorization: OAuth oauth_consumer_key="' . addcslashes($apiKey, "\\\"")
            . '", oauth_token="' . addcslashes($apiToken, "\\\"") . '"',
    ],
    CURLOPT_POSTFIELDS => http_build_query($cardData, '', '&', PHP_QUERY_RFC3986),
]);
$trelloBody = curl_exec($curl);
$curlError = curl_error($curl);
$trelloStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($trelloBody === false || $trelloStatus < 200 || $trelloStatus >= 300) {
    error_log('Encantos Trello: falha HTTP ' . $trelloStatus . ($curlError !== '' ? ' - ' . $curlError : ''));
    respond(502, [
        'ok' => false,
        'message' => 'Não foi possível registrar sua seleção agora. Tente novamente em instantes.',
    ]);
}

$trelloResponse = json_decode((string) $trelloBody, true);
$leadId = is_array($trelloResponse) ? clean_line($trelloResponse['id'] ?? '', 128) : '';

respond(201, [
    'ok' => true,
    'leadId' => $leadId,
    'estimatedTotal' => $estimatedTotal,
    'message' => 'Seleção enviada. A Aline continuará o atendimento pelo WhatsApp.',
]);
