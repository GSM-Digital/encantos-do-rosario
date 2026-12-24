<?php
declare(strict_types=1);

require_once __DIR__ . '/catalog-core.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método não permitido.']);
    exit;
}

$document = catalog_load_personalizations();
$groups = [];
foreach ($document['groups'] as $group) {
    $items = array_values(array_filter($group['items'], static function (array $item): bool {
        return !empty($item['active']);
    }));
    if (!$items) {
        continue;
    }
    $group['items'] = $items;
    $groups[] = $group;
}

echo json_encode([
    'ok' => true,
    'version' => $document['version'],
    'updated_at' => $document['updated_at'],
    'groups' => $groups,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
