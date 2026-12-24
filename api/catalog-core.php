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

function catalog_personalizations_file(): string
{
    return catalog_private_directory() . DIRECTORY_SEPARATOR . 'encantos-personalizacoes.json';
}

function catalog_default_personalizations(): array
{
    return [
        'version' => 1,
        'updated_at' => date(DATE_ATOM),
        'groups' => [
            [
                'id' => 'line',
                'name' => 'Linha',
                'type' => 'choice',
                'items' => [
                    ['id' => 'classica', 'name' => 'Clássica', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => true],
                    ['id' => 'premium', 'name' => 'Premium', 'price' => 15.0, 'pricing' => 'fixed', 'active' => true, 'default' => false],
                ],
            ],
            [
                'id' => 'assembly',
                'name' => 'Montagem',
                'type' => 'choice',
                'items' => [
                    ['id' => 'cordao', 'name' => 'Cordão', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => true],
                    ['id' => 'contrapino', 'name' => 'Contrapino', 'price' => 15.0, 'pricing' => 'fixed', 'active' => true, 'default' => false],
                ],
            ],
            [
                'id' => 'metal',
                'name' => 'Cor do metal',
                'type' => 'choice',
                'items' => [
                    ['id' => 'prata', 'name' => 'Prata', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => false],
                    ['id' => 'dourado', 'name' => 'Dourado', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => true],
                    ['id' => 'ouro-velho', 'name' => 'Ouro velho', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => false],
                ],
            ],
            [
                'id' => 'nameType',
                'name' => 'Personalização do nome',
                'type' => 'name',
                'items' => [
                    ['id' => 'nenhum', 'name' => 'Sem nome', 'price' => 0.0, 'pricing' => 'included', 'active' => true, 'default' => true],
                    ['id' => 'resina', 'name' => 'Em resina', 'price' => 5.0, 'pricing' => 'fixed', 'active' => true, 'default' => false],
                    ['id' => 'metal', 'name' => 'Em metal', 'price' => 3.0, 'pricing' => 'per_letter', 'minimum' => 10.0, 'active' => true, 'default' => false],
                ],
            ],
            [
                'id' => 'extras',
                'name' => 'Adicionais',
                'type' => 'toggle',
                'items' => [
                    ['id' => 'photo', 'name' => 'Medalha com foto pessoal em resina', 'price' => 20.0, 'pricing' => 'fixed', 'active' => true, 'default' => false],
                    ['id' => 'mysteries', 'name' => 'Placa para contemplação dos Mistérios', 'price' => 25.0, 'pricing' => 'fixed', 'active' => true, 'default' => false],
                ],
            ],
            [
                'id' => 'pendants',
                'name' => 'Pingentes',
                'type' => 'quantity',
                'items' => [
                    ['id' => 'pendant', 'name' => 'Pingente adicional', 'price' => 5.0, 'pricing' => 'quantity', 'max' => 20, 'active' => true, 'default' => false],
                ],
            ],
        ],
    ];
}

function catalog_normalize_personalization_item($raw, array $fallback = []): array
{
    $id = catalog_slug($raw['id'] ?? ($fallback['id'] ?? ''));
    $name = catalog_clean_text($raw['name'] ?? ($fallback['name'] ?? ''), 80);
    $price = catalog_parse_price($raw['price'] ?? ($fallback['price'] ?? 0));
    $pricing = catalog_clean_text($raw['pricing'] ?? ($fallback['pricing'] ?? 'fixed'), 20);
    if (!in_array($pricing, ['included', 'fixed', 'per_letter', 'quantity'], true)) {
        $pricing = 'fixed';
    }
    $item = [
        'id' => $id,
        'name' => $name !== '' ? $name : ($fallback['name'] ?? $id),
        'price' => $price === null ? 0.0 : $price,
        'pricing' => $pricing,
        'active' => !array_key_exists('active', (array) $raw) ? !empty($fallback['active'] ?? true) : !empty($raw['active']),
        'default' => !empty($raw['default'] ?? ($fallback['default'] ?? false)),
    ];
    if ($pricing === 'per_letter' || isset($raw['minimum']) || isset($fallback['minimum'])) {
        $minimum = catalog_parse_price($raw['minimum'] ?? ($fallback['minimum'] ?? 0));
        $item['minimum'] = $minimum === null ? 0.0 : $minimum;
    }
    if ($pricing === 'quantity' || isset($raw['max']) || isset($fallback['max'])) {
        $item['max'] = max(1, min(99, (int) ($raw['max'] ?? ($fallback['max'] ?? 20))));
    }
    return $item;
}

function catalog_normalize_personalizations($raw): array
{
    $defaults = catalog_default_personalizations();
    $defaultGroups = [];
    foreach ($defaults['groups'] as $group) {
        $defaultGroups[$group['id']] = $group;
    }
    $groups = [];
    $source = is_array($raw['groups'] ?? null) ? $raw['groups'] : $defaults['groups'];
    foreach ($source as $groupRaw) {
        if (!is_array($groupRaw)) {
            continue;
        }
        $groupId = catalog_slug($groupRaw['id'] ?? '');
        if ($groupId === '' || isset($groups[$groupId])) {
            continue;
        }
        $fallbackGroup = $defaultGroups[$groupId] ?? ['id' => $groupId, 'name' => $groupId, 'type' => 'choice', 'items' => []];
        $fallbackItems = [];
        foreach ($fallbackGroup['items'] as $item) {
            $fallbackItems[$item['id']] = $item;
        }
        $items = [];
        foreach ((array) ($groupRaw['items'] ?? []) as $itemRaw) {
            if (!is_array($itemRaw)) {
                continue;
            }
            $item = catalog_normalize_personalization_item($itemRaw, $fallbackItems[catalog_slug($itemRaw['id'] ?? '')] ?? []);
            if ($item['id'] === '' || isset($items[$item['id']])) {
                continue;
            }
            $items[$item['id']] = $item;
        }
        if (!$items) {
            continue;
        }
        $groups[$groupId] = [
            'id' => $groupId,
            'name' => catalog_clean_text($groupRaw['name'] ?? $fallbackGroup['name'], 60) ?: $fallbackGroup['name'],
            'type' => catalog_clean_text($groupRaw['type'] ?? $fallbackGroup['type'], 20) ?: 'choice',
            'items' => array_values($items),
        ];
    }
    foreach ($defaults['groups'] as $group) {
        if (!isset($groups[$group['id']])) {
            $groups[$group['id']] = $group;
        }
    }
    return [
        'version' => max(1, (int) ($raw['version'] ?? 1)),
        'updated_at' => catalog_clean_text($raw['updated_at'] ?? date(DATE_ATOM), 50),
        'groups' => array_values($groups),
    ];
}

function catalog_load_personalizations(): array
{
    $document = catalog_read_json(catalog_personalizations_file());
    if (!is_array($document)) {
        return catalog_default_personalizations();
    }
    return catalog_normalize_personalizations($document);
}

function catalog_save_personalizations(array $raw): array
{
    $directory = catalog_private_directory();
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível criar o armazenamento privado.');
    }
    $path = catalog_personalizations_file();
    if (is_file($path) && !@copy($path, $path . '.backup')) {
        throw new RuntimeException('Não foi possível criar o backup das personalizações.');
    }
    $document = catalog_normalize_personalizations($raw);
    $document['version'] = catalog_load_personalizations()['version'] + 1;
    $document['updated_at'] = date(DATE_ATOM);
    $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        throw new RuntimeException('Não foi possível preparar as personalizações.');
    }
    $temporary = $path . '.tmp-' . bin2hex(random_bytes(6));
    if (file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível gravar as personalizações.');
    }
    @chmod($temporary, 0640);
    if (!@rename($temporary, $path)) {
        @unlink($temporary);
        throw new RuntimeException('Não foi possível publicar as personalizações.');
    }
    return $document;
}

function catalog_personalization_group(array $document, string $groupId): ?array
{
    foreach ($document['groups'] as $group) {
        if (($group['id'] ?? '') === $groupId) {
            return $group;
        }
    }
    return null;
}

function catalog_personalization_item(?array $group, string $itemId, bool $activeOnly = true): ?array
{
    if (!$group) {
        return null;
    }
    foreach ($group['items'] as $item) {
        if (($item['id'] ?? '') === $itemId && (!$activeOnly || !empty($item['active']))) {
            return $item;
        }
    }
    return null;
}

function catalog_personalization_default_id(?array $group): string
{
    if (!$group) {
        return '';
    }
    foreach ($group['items'] as $item) {
        if (!empty($item['active']) && !empty($item['default'])) {
            return (string) $item['id'];
        }
    }
    foreach ($group['items'] as $item) {
        if (!empty($item['active'])) {
            return (string) $item['id'];
        }
    }
    return '';
}

function catalog_item_price(array $item, int $letters = 0, int $quantity = 1): float
{
    $pricing = $item['pricing'] ?? 'fixed';
    $price = (float) ($item['price'] ?? 0);
    if ($pricing === 'included') {
        return 0.0;
    }
    if ($pricing === 'per_letter') {
        if ($letters <= 0) {
            return 0.0;
        }
        return max((float) ($item['minimum'] ?? 0), $letters * $price);
    }
    if ($pricing === 'quantity') {
        return max(0, $quantity) * $price;
    }
    return $price;
}

function catalog_base_price(array $product, array $config): float
{
    $personalizations = catalog_load_personalizations();
    $upgrade = 0.0;
    foreach (['line', 'assembly'] as $groupId) {
        $group = catalog_personalization_group($personalizations, $groupId);
        $item = catalog_personalization_item($group, (string) ($config[$groupId] ?? ''), false);
        if ($item) {
            $upgrade += catalog_item_price($item);
        }
    }
    return (float) $product['base_price'] + $upgrade;
}
