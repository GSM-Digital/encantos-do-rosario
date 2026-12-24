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
    return preg_match('#^(assets|uploads)/[a-zA-Z0-9_./-]+$#', $value) && !preg_match('#(^|/)\.\.?(/|$)#', $value) ? $value : '';
}

function catalog_product_photos(array $product): array
{
    $photos = [];
    $cover = catalog_public_image($product['image'] ?? '');
    if ($cover !== '') {
        $photos[] = $cover;
    }
    foreach ((array) ($product['gallery'] ?? []) as $image) {
        $image = catalog_public_image($image);
        if ($image !== '' && !in_array($image, $photos, true)) {
            $photos[] = $image;
        }
    }
    return $photos;
}

function catalog_normalize_product_categories(array $raw, string $primary): array
{
    $ids = [];
    if ($primary !== '') {
        $ids[$primary] = true;
    }
    foreach ((array) ($raw['categories'] ?? []) as $item) {
        $id = catalog_slug(is_array($item) ? ($item['id'] ?? '') : $item);
        if ($id !== '') {
            $ids[$id] = true;
        }
    }
    return array_keys($ids);
}

function catalog_product_has_category(array $product, string $category): bool
{
    if ($category === '' || $category === 'todos') {
        return true;
    }
    if (($product['category'] ?? '') === $category) {
        return true;
    }
    return in_array($category, (array) ($product['categories'] ?? []), true);
}

function catalog_default_categories(): array
{
    return array_map(static function (array $item): array {
        return ['id' => $item[0], 'name' => $item[1], 'active' => true, 'subcategories' => []];
    }, [
        ['tercos', 'Terços'], ['pulseiras', 'Pulseiras'], ['escapularios', 'Escapulários'],
        ['colares', 'Colares'], ['chaveiros', 'Chaveiros'], ['terco-veiculo', 'Terço veículo'],
        ['conjuntos', 'Conjuntos'], ['brincos', 'Brincos'],
    ]);
}

function catalog_normalize_categories($raw): array
{
    $categories = [];
    foreach ((array) $raw as $item) {
        if (!is_array($item)) continue;
        $id = catalog_slug($item['id'] ?? '');
        $name = catalog_clean_text($item['name'] ?? '', 60);
        if ($id === '' || $name === '' || isset($categories[$id])) continue;
        $children = [];
        foreach ((array) ($item['subcategories'] ?? []) as $child) {
            if (!is_array($child)) continue;
            $childId = catalog_slug($child['id'] ?? '');
            $childName = catalog_clean_text($child['name'] ?? '', 60);
            if ($childId !== '' && $childName !== '' && !isset($children[$childId])) {
                $children[$childId] = ['id' => $childId, 'name' => $childName, 'active' => !array_key_exists('active', $child) || !empty($child['active'])];
            }
        }
        $categories[$id] = ['id' => $id, 'name' => $name, 'active' => !array_key_exists('active', $item) || !empty($item['active']), 'subcategories' => array_values($children)];
    }
    return array_values($categories);
}

function catalog_category_map(array $categories): array
{
    return array_column($categories, null, 'id');
}

function catalog_parse_price($value): ?float
{
    if (is_int($value) || is_float($value)) {
        if (!is_finite((float) $value)) {
            return null;
        }
        return round(max(0, min(99999, (float) $value)), 2);
    }
    $raw = trim((string) $value);
    $raw = preg_replace('/\s+/u', '', $raw) ?? $raw;
    $raw = preg_replace('/r\$/iu', '', $raw) ?? $raw;
    if ($raw === '') {
        return 0.0;
    }
    if (!preg_match('/^\d[\d.,]*$/', $raw)) {
        return null;
    }
    $hasComma = strpos($raw, ',') !== false;
    $hasDot = strpos($raw, '.') !== false;
    if ($hasComma && $hasDot) {
        if (strrpos($raw, ',') > strrpos($raw, '.')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '', $raw);
        }
    } elseif ($hasComma) {
        $parts = explode(',', $raw);
        $whole = array_shift($parts);
        $cents = implode('', $parts);
        $raw = $cents === '' ? $whole : $whole . '.' . $cents;
    } elseif ($hasDot) {
        $parts = explode('.', $raw);
        if (count($parts) > 2) {
            $raw = implode('', $parts);
        } elseif (strlen((string) $parts[1]) === 3) {
            $raw = $parts[0] . $parts[1];
        }
    }
    if (!is_numeric($raw)) {
        return null;
    }
    return round(max(0, min(99999, (float) $raw)), 2);
}

function catalog_resolve_status(array $raw): string
{
    $status = strtolower(catalog_clean_text($raw['status'] ?? '', 20));
    if ($status === 'published' || $status === 'publicado') {
        return 'published';
    }
    if ($status === 'draft' || $status === 'rascunho') {
        return 'draft';
    }
    if (array_key_exists('active', $raw) && empty($raw['active'])) {
        return 'draft';
    }
    return 'published';
}

function catalog_is_published(array $product): bool
{
    return catalog_resolve_status($product) === 'published';
}

function catalog_apply_status(array $product, string $status): array
{
    $product['status'] = $status === 'published' ? 'published' : 'draft';
    $product['active'] = $product['status'] === 'published';
    return $product;
}

function catalog_publish_blocker(array $product, array $categories): string
{
    if (($product['title'] ?? '') === '') {
        return 'Informe o nome da peça.';
    }
    $category = catalog_category_map($categories)[$product['category']] ?? null;
    if (!$category || empty($category['active'])) {
        return 'Selecione uma categoria ativa.';
    }
    $subId = (string) ($product['subcategory_id'] ?? '');
    if ($subId !== '') {
        $sub = catalog_category_map($category['subcategories'])[$subId] ?? null;
        if (!$sub || empty($sub['active'])) {
            return 'Selecione uma subcategoria ativa ou deixe em branco.';
        }
    }
    if (($product['image'] ?? '') === '') {
        return 'Adicione a imagem principal.';
    }
    if (($product['description'] ?? '') === '') {
        return 'Para publicar, preencha a breve descrição.';
    }
    if (($product['alt'] ?? '') === '') {
        return 'Para publicar, preencha a descrição acessível da imagem.';
    }
    if ((float) ($product['base_price'] ?? 0) <= 0) {
        return 'Para publicar, informe o valor inicial. Exemplo: 45,50.';
    }
    return '';
}

function catalog_public_ready(array $product, array $categories): bool
{
    return catalog_publish_blocker($product, $categories) === '';
}

function catalog_normalize_product(array $raw): array
{
    $category = catalog_slug($raw['category'] ?? '');
    $title = catalog_clean_text($raw['title'] ?? '', 100);
    $id = catalog_slug($raw['id'] ?? $title);
    $image = catalog_public_image($raw['image'] ?? '');
    $gallery = [];
    foreach ((array) ($raw['gallery'] ?? []) as $galleryImage) {
        $galleryImage = catalog_public_image($galleryImage);
        if ($galleryImage !== '' && $galleryImage !== $image) {
            $gallery[] = $galleryImage;
        }
    }
    $alt = catalog_clean_text($raw['alt'] ?? '', 180);
    if ($alt === '') {
        $alt = $title;
    }
    $price = catalog_parse_price($raw['base_price'] ?? 0);
    $status = catalog_resolve_status($raw);
    return [
        'id' => $id,
        'title' => $title,
        'category' => $category,
        'categories' => catalog_normalize_product_categories($raw, $category),
        'subcategory_id' => catalog_slug($raw['subcategory_id'] ?? ''),
        'category_label' => catalog_clean_text($raw['category_label'] ?? '', 50),
        'description' => catalog_clean_text($raw['description'] ?? '', 360),
        'base_price' => $price === null ? 0.0 : $price,
        'image' => $image,
        'thumbnail' => catalog_public_image($raw['thumbnail'] ?? ($raw['image'] ?? '')),
        'alt' => $alt,
        'gallery' => array_values(array_unique($gallery)),
        'featured' => !empty($raw['featured']),
        'status' => $status,
        'active' => $status === 'published',
        'position' => max(0, min(9999, (int) ($raw['position'] ?? 0))),
        'created_at' => catalog_clean_text($raw['created_at'] ?? '', 50),
        'updated_at' => catalog_clean_text($raw['updated_at'] ?? '', 50),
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
    if (is_file(catalog_data_file()) && (!is_array($document) || !isset($document['products']) || !is_array($document['products']))) {
        throw new RuntimeException('O catálogo privado não pôde ser lido. Nenhum dado foi substituído.');
    }
    if (!is_array($document) || !isset($document['products']) || !is_array($document['products'])) {
        $document = catalog_read_json(catalog_seed_file());
    }
    if (!is_array($document)) {
        return ['version' => 1, 'updated_at' => date(DATE_ATOM), 'categories' => catalog_default_categories(), 'products' => []];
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
        'categories' => catalog_normalize_categories($document['categories'] ?? catalog_default_categories()),
        'products' => array_values($products),
    ];
}

function catalog_load_products(bool $includeInactive = false): array
{
    $document = catalog_load_document();
    $products = $document['products'];
    if ($includeInactive) {
        return $products;
    }
    return array_values(array_filter($products, static function (array $product) use ($document): bool {
        return catalog_is_published($product) && catalog_public_ready($product, $document['categories']);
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

function catalog_save_document(array $products, array $categories): array
{
    $categories = catalog_normalize_categories($categories);
    $categoryMap = catalog_category_map($categories);
    $normalized = [];
    foreach ($products as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $product = catalog_normalize_product($raw);
        if ($product['id'] === '' || $product['title'] === '' || !isset($categoryMap[$product['category']])) throw new RuntimeException('Informe o nome da peça e selecione uma categoria ativa.');
        foreach ($product['categories'] as $attachedCategory) {
            if (!isset($categoryMap[$attachedCategory])) {
                throw new RuntimeException('Selecione apenas categorias existentes.');
            }
        }
        if ($product['subcategory_id'] !== '' && !isset(catalog_category_map($categoryMap[$product['category']]['subcategories'])[$product['subcategory_id']])) throw new RuntimeException('Selecione uma subcategoria ativa ou deixe em branco.');
        if (catalog_is_published($product)) {
            $blocker = catalog_publish_blocker($product, $categories);
            if ($blocker !== '') {
                throw new RuntimeException($blocker);
            }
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
    if (is_file($path) && !@copy($path, $path . '.backup')) {
        throw new RuntimeException('Não foi possível criar o backup antes de salvar.');
    }
    $document = [
        'version' => catalog_load_document()['version'] + 1,
        'updated_at' => date(DATE_ATOM),
        'categories' => $categories,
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

function catalog_save_products(array $products): array
{
    return catalog_save_document($products, catalog_load_document()['categories']);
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
