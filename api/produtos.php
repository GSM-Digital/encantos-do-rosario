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

$document = catalog_load_document();
$products = array_values(array_filter($document['products'], static function (array $product): bool {
    return catalog_is_published($product);
}));
$categories = array_values(array_filter($document['categories'], static function (array $category): bool { return !empty($category['active']); }));
$categoryMap = catalog_category_map($categories);
$products = array_values(array_filter($products, static function (array $product) use ($categories): bool { return catalog_public_ready($product, $categories); }));
foreach ($products as &$product) {
    $category = $categoryMap[$product['category']] ?? null;
    $sub = $category ? (catalog_category_map($category['subcategories'])[$product['subcategory_id']] ?? null) : null;
    if ($sub) {
        $product['category_label'] = $sub['name'];
    } elseif ($product['category_label'] === '' && $category) {
        $product['category_label'] = $category['name'];
    }
}
unset($product);

$personalizations = catalog_load_personalizations();

echo json_encode([
    'ok' => true,
    'version' => $document['version'],
    'updated_at' => $document['updated_at'],
    'categories' => $categories,
    'products' => $products,
    'personalizations' => $personalizations,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
