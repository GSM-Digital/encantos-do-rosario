<?php
declare(strict_types=1);

/* Núcleo compartilhado pelo catálogo, painel de gestão e integração Trello. */

function catalog_document_root(): string
{
    $root = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), DIRECTORY_SEPARATOR);
    return $root !== '' ? $root : dirname(__DIR__);
}

function catalog_private_directory(): string
{
    $custom = getenv('ENCANTOS_PRIVATE_DIR');
    if (is_string($custom) && trim($custom) !== '') {
        return rtrim(trim($custom), DIRECTORY_SEPARATOR);
    }
    return dirname(catalog_document_root()) . DIRECTORY_SEPARATOR . 'private';
}

function catalog_data_file(): string
{
    return catalog_private_directory() . DIRECTORY_SEPARATOR . 'encantos-products.json';
}

function catalog_seed_file(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'products.seed.json';
}

function catalog_clean_text($value, int $max = 240): string
{
    $value = trim((string) $value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}

function catalog_slug($value): string
{
    $value = catalog_clean_text($value, 100);
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($converted)) {
            $value = $converted;
        }
    }
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}

function catalog_public_image($value): string
{
    $value = catalog_clean_text($value, 300);
    return preg_match('#^(assets|uploads)/[a-zA-Z0-9_./-]+$#', $value) ? $value : '';
}

function catalog_normalize_product(array $raw): array
{
    $categories = ['tercos', 'pulseiras', 'escapularios', 'colares', 'chaveiros', 'terco-veiculo', 'conjuntos', 'brincos'];
    $category = in_array(($raw['category'] ?? ''), $categories, true) ? (string) $raw['category'] : 'tercos';
    $title = catalog_clean_text($raw['title'] ?? '', 100);
    $id = catalog_slug($raw['id'] ?? $title);
    $gallery = [];
    foreach ((array) ($raw['gallery'] ?? []) as $image) {
        $image = catalog_clean_text($image, 300);
        if ($image !== '' && preg_match('#^(assets|uploads)/[a-zA-Z0-9_./-]+$#', $image)) {
            $gallery[] = $image;
        }
    }
    return [
        'id' => $id,
        'title' => $title,
        'category' => $category,
        'category_label' => catalog_clean_text($raw['category_label'] ?? '', 50),
        'description' => catalog_clean_text($raw['description'] ?? '', 360),
        'base_price' => round(max(0, min(99999, (float) ($raw['base_price'] ?? 0))), 2),
        'image' => catalog_public_image($raw['image'] ?? ''),
        'thumbnail' => catalog_public_image($raw['thumbnail'] ?? ($raw['image'] ?? '')),
        'alt' => catalog_clean_text($raw['alt'] ?? $title, 180),
        'gallery' => array_values(array_unique($gallery)),
        'featured' => !empty($raw['featured']),
        'active' => array_key_exists('active', $raw) ? !empty($raw['active']) : true,
        'position' => max(0, min(9999, (int) ($raw['position'] ?? 0))),
    ];
}

function catalog_read_json(string $path): ?array
{
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }
    $handle = @fopen($path, 'rb');
    if (!$handle) {
        return null;
    }
    @flock($handle, LOCK_SH);
    $json = stream_get_contents($handle);
    @flock($handle, LOCK_UN);
    fclose($handle);
    $decoded = json_decode(is_string($json) ? $json : '', true);
    return is_array($decoded) ? $decoded : null;
}

function catalog_load_document(): array
{
    $document = catalog_read_json(catalog_data_file());
    if (!is_array($document) || !isset($document['products']) || !is_array($document['products'])) {
        $document = catalog_read_json(catalog_seed_file());
    }
    if (!is_array($document)) {
        return ['version' => 1, 'updated_at' => date(DATE_ATOM), 'products' => []];
    }
    $products = [];
    foreach ((array) ($document['products'] ?? []) as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $product = catalog_normalize_product($raw);
        if ($product['id'] !== '' && $product['title'] !== '') {
            $products[$product['id']] = $product;
        }
    }
    uasort($products, static function (array $a, array $b): int {
        return [$a['position'], $a['title']] <=> [$b['position'], $b['title']];
    });
    return [
        'version' => max(1, (int) ($document['version'] ?? 1)),
        'updated_at' => catalog_clean_text($document['updated_at'] ?? date(DATE_ATOM), 50),
        'products' => array_values($products),
    ];
}

function catalog_load_products(bool $includeInactive = false): array
{
    $products = catalog_load_document()['products'];
    if ($includeInactive) {
        return $products;
    }
    return array_values(array_filter($products, static function (array $product): bool {
        return !empty($product['active']);
    }));
}

function catalog_product_map(bool $includeInactive = false): array
{
    $map = [];
    foreach (catalog_load_products($includeInactive) as $product) {
        $map[$product['id']] = $product;
    }
    return $map;
}

function catalog_save_products(array $products): array
{
    $normalized = [];
    foreach ($products as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $product = catalog_normalize_product($raw);
        if ($product['id'] === '' || $product['title'] === '') {
            continue;
        }
        $normalized[$product['id']] = $product;
    }
    uasort($normalized, static function (array $a, array $b): int {
        return [$a['position'], $a['title']] <=> [$b['position'], $b['title']];
    });
    $directory = catalog_private_directory();
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível criar o armazenamento privado.');
    }
    $path = catalog_data_file();
    if (is_file($path)) {
        @copy($path, $path . '.backup');
    }
    $document = [
        'version' => catalog_load_document()['version'] + 1,
        'updated_at' => date(DATE_ATOM),
        'products' => array_values($normalized),
    ];
    $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        throw new RuntimeException('Não foi possível preparar os dados.');
    }
    $temporary = $path . '.tmp-' . bin2hex(random_bytes(6));
    if (file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível gravar as alterações.');
    }
    @chmod($temporary, 0640);
    if (!@rename($temporary, $path)) {
        @unlink($temporary);
        throw new RuntimeException('Não foi possível publicar as alterações.');
    }
    return $document;
}

function catalog_base_price(array $product, array $config): float
{
    $upgrade = 0.0;
    if (($config['line'] ?? '') === 'premium') {
        $upgrade += 15.0;
    }
    if (($config['assembly'] ?? '') === 'contrapino') {
        $upgrade += 15.0;
    }
    return (float) $product['base_price'] + $upgrade;
}
