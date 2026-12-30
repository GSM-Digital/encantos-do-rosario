<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/api/catalog-core.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, max-age=0');

function admin_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_asset_url(string $href, string $file): string
{
    $version = is_file($file) ? (string) filemtime($file) : (string) time();
    return $href . '?v=' . rawurlencode($version . '-20261230-alinhamento');
}

function admin_max_photos(): int
{
    return 5;
}

function admin_product_photos(array $product): array
{
    return catalog_product_photos($product);
}

function admin_editor_url(string $id = '', bool $isNew = false): string
{
    if ($isNew || $id === '') {
        return './?acao=novo';
    }
    return './?editar=' . rawurlencode($id);
}

function admin_load_config(): array
{
    $custom = getenv('ENCANTOS_ADMIN_CONFIG');
    $paths = array_filter([
        is_string($custom) ? $custom : '',
        catalog_private_directory() . DIRECTORY_SEPARATOR . 'admin-config.php',
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'admin-config.php',
    ]);
    foreach ($paths as $path) {
        if (is_file($path) && is_readable($path)) {
            $config = require $path;
            if (is_array($config)) {
                return $config;
            }
        }
    }
    return [];
}

function admin_configured(array $config): bool
{
    return !empty($config['username'])
        && !empty($config['password_hash'])
        && strpos((string) $config['password_hash'], 'COLE_') !== 0;
}

$adminConfig = admin_load_config();
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$sessionPath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/gestao/index.php'))), '/');
$sessionPath = $sessionPath !== '' ? $sessionPath : '/gestao';
session_name('encantos_gestao');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $sessionPath,
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

$sessionMinutes = max(15, min(240, (int) ($adminConfig['session_minutes'] ?? 60)));
if (!empty($_SESSION['admin_authenticated']) && (time() - (int) ($_SESSION['last_activity'] ?? 0)) > $sessionMinutes * 60) {
    $_SESSION = [];
    session_destroy();
    session_start();
}
if (!empty($_SESSION['admin_authenticated'])) {
    $_SESSION['last_activity'] = time();
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}

function admin_csrf_valid(): bool
{
    return isset($_POST['csrf']) && is_string($_POST['csrf'])
        && hash_equals((string) ($_SESSION['csrf'] ?? ''), $_POST['csrf']);
}

function admin_rate_path(): string
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'encantos-admin-' . hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';
}

function admin_rate_state(): array
{
    $path = admin_rate_path();
    $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : [];
    return is_array($data) ? $data : [];
}

function admin_rate_record(bool $success, array $config): void
{
    $path = admin_rate_path();
    if ($success) {
        @unlink($path);
        return;
    }
    $state = admin_rate_state();
    $now = time();
    if (($now - (int) ($state['started'] ?? 0)) > 900) {
        $state = ['started' => $now, 'attempts' => 0];
    }
    $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
    if ($state['attempts'] >= max(3, (int) ($config['max_attempts'] ?? 5))) {
        $state['locked_until'] = $now + max(5, (int) ($config['lock_minutes'] ?? 15)) * 60;
    }
    @file_put_contents($path, json_encode($state), LOCK_EX);
}

function admin_is_locked(): bool
{
    return (int) (admin_rate_state()['locked_until'] ?? 0) > time();
}

function admin_ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $number = (float) $value;
    if ($unit === 'g') {
        $number *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $number *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $number *= 1024;
    }
    return (int) round($number);
}

function admin_upload_limit_bytes(): int
{
    $limits = [];
    foreach (['upload_max_filesize', 'post_max_size'] as $directive) {
        $bytes = admin_ini_bytes((string) ini_get($directive));
        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }
    return $limits ? min($limits) : 2 * 1024 * 1024;
}

function admin_upload_limit_label(): string
{
    $bytes = admin_upload_limit_bytes();
    $megabytes = $bytes / (1024 * 1024);
    if ($megabytes >= 1) {
        $rounded = round($megabytes, 1);
        if (abs($rounded - round($rounded)) < 0.05) {
            return (string) (int) round($rounded) . ' MB';
        }
        return number_format($rounded, 1, ',', '.') . ' MB';
    }
    return (string) max(1, (int) round($bytes / 1024)) . ' KB';
}

function admin_request_exceeds_post_max(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    $max = admin_ini_bytes((string) ini_get('post_max_size'));
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    return $max > 0 && $length > $max;
}

function admin_price_input_value($value): string
{
    $parsed = catalog_parse_price($value);
    if ($parsed === null || $parsed <= 0) {
        return '';
    }
    return 'R$ ' . number_format($parsed, 2, ',', '.');
}

function admin_upload_image(array $file, string $fieldName): string
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $limit = admin_upload_limit_label();
    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('A ' . $fieldName . ' deve ter no máximo ' . $limit . '.');
    }
    if ($errorCode !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        throw new RuntimeException('Não foi possível receber a ' . $fieldName . '.');
    }
    if ((int) ($file['size'] ?? 0) > admin_upload_limit_bytes()) {
        throw new RuntimeException('A ' . $fieldName . ' deve ter no máximo ' . $limit . '.');
    }
    $info = @getimagesize((string) $file['tmp_name']);
    if (!is_array($info) || empty($info['mime'])) {
        throw new RuntimeException('A ' . $fieldName . ' não é uma imagem válida.');
    }
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$info['mime']])) {
        throw new RuntimeException('A ' . $fieldName . ' precisa ser JPG, PNG ou WebP.');
    }
    if ((int) $info[0] < 320 || (int) $info[1] < 320 || (int) $info[0] > 6000 || (int) $info[1] > 6000) {
        throw new RuntimeException('A ' . $fieldName . ' deve ter entre 320 e 6000 pixels.');
    }
    $directory = catalog_document_root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'produtos';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível preparar a pasta de imagens.');
    }
    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$info['mime']];
    if (!move_uploaded_file((string) $file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Não foi possível salvar a ' . $fieldName . '.');
    }
    return 'uploads/produtos/' . $filename;
}

function admin_product_image_paths(array $product): array
{
    $paths = [];
    foreach (['image', 'thumbnail'] as $key) {
        if (!empty($product[$key])) {
            $paths[] = (string) $product[$key];
        }
    }
    foreach ((array) ($product['gallery'] ?? []) as $path) {
        $paths[] = (string) $path;
    }
    return $paths;
}

function admin_delete_uploaded_files(array $paths, array $keep): void
{
    $keepMap = array_fill_keys($keep, true);
    $root = realpath(catalog_document_root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'produtos');
    if ($root === false) {
        return;
    }
    $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    foreach (array_unique($paths) as $path) {
        $safe = catalog_public_image($path);
        if ($safe === '' || strpos($safe, 'uploads/produtos/') !== 0 || isset($keepMap[$safe])) {
            continue;
        }
        $full = catalog_document_root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safe);
        $real = realpath($full);
        if ($real !== false && strpos($real, $rootPrefix) === 0 && is_file($real)) {
            @unlink($real);
        }
    }
}

function admin_uploaded_files(string $field): array
{
    if (!isset($_FILES[$field])) {
        return [];
    }
    $bag = $_FILES[$field];
    if (!is_array($bag['name'] ?? null)) {
        return [[
            'name' => $bag['name'] ?? '',
            'type' => $bag['type'] ?? '',
            'tmp_name' => $bag['tmp_name'] ?? '',
            'error' => $bag['error'] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bag['size'] ?? 0,
        ]];
    }
    $files = [];
    foreach ($bag['name'] as $index => $name) {
        $files[] = [
            'name' => $name,
            'type' => $bag['type'][$index] ?? '',
            'tmp_name' => $bag['tmp_name'][$index] ?? '',
            'error' => $bag['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $bag['size'][$index] ?? 0,
        ];
    }
    return $files;
}

function admin_gallery_files(): array
{
    return admin_uploaded_files('gallery');
}

function admin_posted_extra_categories(): array
{
    $ids = [];
    foreach ((array) ($_POST['extra_categories'] ?? []) as $item) {
        $id = catalog_slug($item);
        if ($id !== '' && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    return $ids;
}

$error = '';
$notice = '';
$editorError = false;
$orphanUploads = [];
$postedAction = '';
$isAuthenticated = !empty($_SESSION['admin_authenticated']);
$postTooLarge = admin_request_exceeds_post_max();

if ($postTooLarge) {
    $error = 'O envio passou do limite do servidor. Cada foto deve ter no máximo ' . admin_upload_limit_label() . '. Escolha arquivos menores e envie de novo. Os dados já salvos da peça foram preservados.';
}

if (!$postTooLarge && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $started = (int) ($_POST['started_at'] ?? 0);
    $botField = trim((string) ($_POST['company'] ?? ''));
    $validHumanTiming = $started > 0 && (time() - $started) >= 1 && (time() - $started) < 3600;
    if (!admin_csrf_valid()) {
        $error = 'A sessão expirou. Atualize a página e tente novamente.';
    } elseif (!admin_configured($adminConfig)) {
        $error = 'A configuração privada do acesso ainda não foi instalada.';
    } elseif (admin_is_locked()) {
        $error = 'Muitas tentativas. Aguarde alguns minutos antes de tentar novamente.';
    } elseif ($botField !== '' || !$validHumanTiming) {
        admin_rate_record(false, $adminConfig);
        $error = 'Não foi possível validar o acesso.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $valid = hash_equals((string) $adminConfig['username'], $username)
            && password_verify($password, (string) $adminConfig['password_hash']);
        admin_rate_record($valid, $adminConfig);
        if ($valid) {
            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['admin_username'] = $username;
            $_SESSION['last_activity'] = time();
            header('Location: ./');
            exit;
        }
        usleep(350000);
        $error = 'Usuário ou senha inválidos.';
    }
}

if (!$postTooLarge && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'delete_personalization') {
    $deleteResponse = static function (int $status, array $body): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    if (!$isAuthenticated) {
        $deleteResponse(401, ['ok' => false, 'error' => 'Sua sessão expirou. Entre novamente para excluir esta opção.']);
    }
    if (!admin_csrf_valid()) {
        $deleteResponse(403, ['ok' => false, 'error' => 'A sessão expirou. Recarregue a página e tente novamente.']);
    }
    $deleteGroup = $_POST['group'] ?? null;
    $deleteItem = $_POST['item'] ?? null;
    if (!is_string($deleteGroup) || !is_string($deleteItem) || $deleteGroup === '' || $deleteItem === '' || ($_POST['confirm'] ?? '') !== '1') {
        $deleteResponse(400, ['ok' => false, 'error' => 'Não foi possível identificar a opção a excluir.']);
    }
    $deleteLock = @fopen(catalog_private_directory() . '/encantos-personalizacoes.lock', 'c');
    if ($deleteLock === false || !flock($deleteLock, LOCK_EX)) {
        $deleteResponse(500, ['ok' => false, 'error' => 'Não foi possível excluir esta opção. Tente novamente.']);
    }
    try {
        $current = catalog_load_personalizations();
        $found = false;
        foreach ($current['groups'] as $groupIndex => $group) {
            if ((string) $group['id'] !== $deleteGroup) continue;
            foreach ($group['items'] as $itemIndex => $item) {
                if ((string) $item['id'] !== $deleteItem) continue;
                if (count($group['items']) <= 1) {
                    throw new RuntimeException('Mantenha pelo menos um item em «' . $group['name'] . '». Desmarque «Mostrar esta opção» para ocultá-lo.');
                }
                array_splice($current['groups'][$groupIndex]['items'], $itemIndex, 1);
                $found = true;
                break 2;
            }
        }
        if (!$found) {
            flock($deleteLock, LOCK_UN);
            fclose($deleteLock);
            $deleteResponse(404, ['ok' => false, 'error' => 'Esta opção não foi encontrada.']);
        }
        catalog_save_personalizations(['groups' => $current['groups']]);
        flock($deleteLock, LOCK_UN);
        fclose($deleteLock);
        $deleteResponse(200, ['ok' => true]);
    } catch (Throwable $exception) {
        error_log('Encantos Gestão: ' . $exception->getMessage());
        flock($deleteLock, LOCK_UN);
        fclose($deleteLock);
        $deleteResponse(422, ['ok' => false, 'error' => $exception->getMessage()]);
    }
}

if (!$postTooLarge && $isAuthenticated && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $postedAction = $action;
    if (!admin_csrf_valid()) {
        $error = 'A sessão expirou. Recarregue a página.';
        if ($action === 'save') {
            $editorError = true;
        }
    } else {
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            header('Location: ./');
            exit;
        }
        try {
            $document = catalog_load_document();
            $products = $document['products'];
            $categories = $document['categories'];
            $categoryMap = catalog_category_map($categories);
            $map = [];
            foreach ($products as $index => $product) {
                $map[$product['id']] = $index;
            }
            if ($action === 'save_personalizations') {
                $personalizationLock = @fopen(catalog_private_directory() . '/encantos-personalizacoes.lock', 'c');
                if ($personalizationLock === false || !flock($personalizationLock, LOCK_EX)) {
                    throw new RuntimeException('Não foi possível salvar as personalizações. Tente novamente.');
                }
                $current = catalog_load_personalizations();
                $groups = [];
                foreach ($current['groups'] as $group) {
                    $items = [];
                    $postedNames = (array) ($_POST['item_name'][$group['id']] ?? []);
                    $postedPrices = (array) ($_POST['item_price'][$group['id']] ?? []);
                    $postedActive = (array) ($_POST['item_active'][$group['id']] ?? []);
                    $postedMinimum = (array) ($_POST['item_minimum'][$group['id']] ?? []);
                    $removed = array_map('catalog_slug', (array) ($_POST['remove_item'][$group['id']] ?? []));
                    foreach ($group['items'] as $item) {
                        if (in_array($item['id'], $removed, true)) {
                            continue;
                        }
                        $item['name'] = catalog_clean_text($postedNames[$item['id']] ?? $item['name'], 80);
                        $price = catalog_parse_price($postedPrices[$item['id']] ?? $item['price']);
                        if ($price === null) {
                            throw new RuntimeException('O preço de «' . $item['name'] . '» não está no formato esperado. Exemplo: 15,00.');
                        }
                        $item['price'] = $price;
                        $item['active'] = !empty($postedActive[$item['id']]);
                        if (($item['pricing'] ?? '') === 'per_letter') {
                            $minimum = catalog_parse_price($postedMinimum[$item['id']] ?? ($item['minimum'] ?? 0));
                            $item['minimum'] = $minimum === null ? 0.0 : $minimum;
                        }
                        if ($item['name'] === '') {
                            throw new RuntimeException('Informe o nome de todos os itens de personalização.');
                        }
                        $items[] = $item;
                    }
                    $newName = catalog_clean_text($_POST['new_item_name'][$group['id']] ?? '', 80);
                    if ($newName !== '') {
                        $newPrice = catalog_parse_price($_POST['new_item_price'][$group['id']] ?? 0);
                        if ($newPrice === null) {
                            throw new RuntimeException('O preço do novo item não está no formato esperado. Exemplo: 15,00.');
                        }
                        $newId = catalog_slug($newName);
                        if ($newId === '') {
                            throw new RuntimeException('Informe um nome válido para o novo item.');
                        }
                        foreach ($items as $item) {
                            if ($item['id'] === $newId) {
                                throw new RuntimeException('Já existe um item com esse nome neste grupo.');
                            }
                        }
                        $pricing = $group['type'] === 'quantity' ? 'quantity' : ($newPrice > 0 ? 'fixed' : 'included');
                        $items[] = [
                            'id' => $newId,
                            'name' => $newName,
                            'price' => $newPrice,
                            'pricing' => $pricing,
                            'active' => true,
                            'default' => false,
                        ];
                    }
                    if (!$items) {
                        throw new RuntimeException('Mantenha pelo menos um item em «' . $group['name'] . '».');
                    }
                    $group['items'] = $items;
                    $groups[] = $group;
                }
                catalog_save_personalizations(['groups' => $groups]);
                header('Location: ./?aba=personalizacoes&saved=personalizacoes');
                exit;
            }
            if ($action === 'toggle') {
                $id = catalog_slug($_POST['id'] ?? '');
                if (!isset($map[$id])) {
                    throw new RuntimeException('Produto não encontrado.');
                }
                $publish = !catalog_is_published($products[$map[$id]]);
                if ($publish) {
                    $blocker = catalog_publish_blocker($products[$map[$id]], $categories);
                    if ($blocker !== '') {
                        throw new RuntimeException($blocker);
                    }
                }
                $products[$map[$id]] = catalog_apply_status($products[$map[$id]], $publish ? 'published' : 'draft');
                catalog_save_products($products);
                header('Location: ./?saved=visibility');
                exit;
            }
            if ($action === 'bulk') {
                $ids = array_values(array_unique(array_map('catalog_slug', (array) ($_POST['ids'] ?? []))));
                $mode = (string) ($_POST['bulk_mode'] ?? '');
                if (!$ids || !in_array($mode, ['hide', 'publish', 'delete', 'category'], true)) throw new RuntimeException('Selecione produtos e uma ação válida.');
                foreach ($ids as $id) if (!isset($map[$id])) throw new RuntimeException('Seleção contém produto inexistente.');
                $target = catalog_slug($_POST['bulk_category'] ?? '');
                if ($mode === 'category' && (!isset($categoryMap[$target]) || !$categoryMap[$target]['active'])) throw new RuntimeException('Escolha uma categoria ativa.');
                $removed = [];
                foreach ($products as &$product) {
                    if (!in_array($product['id'], $ids, true)) continue;
                    if ($mode === 'hide') $product = catalog_apply_status($product, 'draft');
                    if ($mode === 'publish') {
                        $blocker = catalog_publish_blocker($product, $categories);
                        if ($blocker !== '') throw new RuntimeException('Não publiquei «' . $product['title'] . '». ' . $blocker);
                        $product = catalog_apply_status($product, 'published');
                    }
                    if ($mode === 'category') { $product['category'] = $target; $product['subcategory_id'] = ''; }
                    if ($mode === 'delete') $removed[] = $product;
                }
                unset($product);
                if ($mode === 'delete') $products = array_values(array_filter($products, static function ($product) use ($ids) { return !in_array($product['id'], $ids, true); }));
                catalog_save_document($products, $categories);
                if ($mode === 'delete') {
                    $keep = [];
                    foreach ($products as $kept) {
                        foreach (admin_product_image_paths($kept) as $path) $keep[] = $path;
                    }
                    $drop = [];
                    foreach ($removed as $removedProduct) {
                        foreach (admin_product_image_paths($removedProduct) as $path) $drop[] = $path;
                    }
                    admin_delete_uploaded_files($drop, $keep);
                }
                header('Location: ./?saved=bulk'); exit;
            }
            if ($action === 'taxonomy_add') {
                $parent = catalog_slug($_POST['parent'] ?? '');
                $name = catalog_clean_text($_POST['name'] ?? '', 60);
                $slug = catalog_slug($name);
                if ($name === '' || $slug === '') throw new RuntimeException('Informe um nome válido.');
                if ($parent === '') {
                    if (isset($categoryMap[$slug])) throw new RuntimeException('Esta categoria já existe.');
                    $categories[] = ['id' => $slug, 'name' => $name, 'active' => true, 'subcategories' => []];
                } else {
                    if (!isset($categoryMap[$parent])) throw new RuntimeException('Categoria não encontrada.');
                    foreach ($categories as &$category) if ($category['id'] === $parent) {
                        if (isset(catalog_category_map($category['subcategories'])[$slug])) throw new RuntimeException('Esta subcategoria já existe.');
                        $category['subcategories'][] = ['id' => $slug, 'name' => $name, 'active' => true];
                    }
                    unset($category);
                }
                catalog_save_document($products, $categories);
                header('Location: ./?saved=taxonomy#taxonomia'); exit;
            }
            if ($action === 'taxonomy_edit') {
                $id = catalog_slug($_POST['id'] ?? '');
                $parent = catalog_slug($_POST['parent'] ?? '');
                $name = catalog_clean_text($_POST['name'] ?? '', 60);
                $active = !empty($_POST['active']);
                if ($name === '' || !isset($categoryMap[$parent ?: $id])) throw new RuntimeException('Categoria não encontrada.');
                if ($parent !== '' && !isset(catalog_category_map($categoryMap[$parent]['subcategories'])[$id])) throw new RuntimeException('Subcategoria não encontrada.');
                foreach ($categories as &$category) {
                    if ($parent === '' && $category['id'] === $id) {
                        if (!$active) foreach ($products as $product) if (catalog_product_has_category($product, $id) && $product['active']) throw new RuntimeException('Oculte os produtos publicados antes de desativar a categoria.');
                        $category['name'] = $name; $category['active'] = $active;
                    }
                    if ($parent !== '' && $category['id'] === $parent) {
                        foreach ($category['subcategories'] as &$sub) if ($sub['id'] === $id) {
                            if (!$active) foreach ($products as $product) if ($product['category'] === $parent && $product['subcategory_id'] === $id && $product['active']) throw new RuntimeException('Oculte os produtos publicados antes de desativar a subcategoria.');
                            $sub['name'] = $name; $sub['active'] = $active;
                        }
                        unset($sub);
                    }
                }
                unset($category);
                catalog_save_document($products, $categories);
                header('Location: ./?saved=taxonomy#taxonomia'); exit;
            }
            if ($action === 'save') {
                $existingId = catalog_slug($_POST['existing_id'] ?? '');
                $title = catalog_clean_text($_POST['title'] ?? '', 100);
                $id = $existingId !== '' ? $existingId : catalog_slug($title);
                if ($title === '' || $id === '') {
                    throw new RuntimeException('Informe o nome da peça.');
                }
                if ($existingId === '' && isset($map[$id])) {
                    throw new RuntimeException('Já existe uma peça com esse nome. Escolha outro nome da peça.');
                }
                if ($existingId !== '' && !isset($map[$existingId])) throw new RuntimeException('Produto não encontrado. Recarregue a página.');
                $existing = isset($map[$existingId]) ? $products[$map[$existingId]] : [];
                $createCategory = ($_POST['category'] ?? '') === '__new';
                $category = catalog_slug($_POST['category'] ?? '');
                $newCategory = catalog_clean_text($_POST['new_category'] ?? '', 60);
                if (!$createCategory && $category === '') throw new RuntimeException('Selecione a categoria.');
                if ($createCategory && $newCategory === '') throw new RuntimeException('Informe o nome da nova categoria.');
                if ($createCategory && $newCategory !== '') {
                    $category = catalog_slug($newCategory);
                    if ($category === '') throw new RuntimeException('Informe o nome da nova categoria.');
                    if (isset($categoryMap[$category])) throw new RuntimeException('Essa categoria já existe. Selecione-a na lista.');
                    $categories[] = ['id' => $category, 'name' => $newCategory, 'active' => true, 'subcategories' => []];
                    $categoryMap = catalog_category_map($categories);
                }
                if (!isset($categoryMap[$category]) || !$categoryMap[$category]['active']) throw new RuntimeException('Selecione uma categoria ativa.');
                $createSubcategory = ($_POST['subcategory_id'] ?? '') === '__new';
                $subcategory = $createSubcategory ? '' : catalog_slug($_POST['subcategory_id'] ?? '');
                $newSubcategory = catalog_clean_text($_POST['new_subcategory'] ?? '', 60);
                if ($createSubcategory && $newSubcategory === '') throw new RuntimeException('Informe o nome da nova subcategoria.');
                if ($createSubcategory && $newSubcategory !== '') {
                    $subcategory = catalog_slug($newSubcategory);
                    if ($subcategory === '') throw new RuntimeException('Informe o nome da nova subcategoria.');
                    if (isset(catalog_category_map($categoryMap[$category]['subcategories'])[$subcategory])) throw new RuntimeException('Essa subcategoria já existe. Selecione-a na lista.');
                    foreach ($categories as &$item) if ($item['id'] === $category) $item['subcategories'][] = ['id' => $subcategory, 'name' => $newSubcategory, 'active' => true];
                    unset($item);
                    $categoryMap = catalog_category_map($categories);
                }
                if ($subcategory !== '') {
                    $subMap = catalog_category_map($categoryMap[$category]['subcategories']);
                    if (!isset($subMap[$subcategory]) || empty($subMap[$subcategory]['active'])) throw new RuntimeException('Selecione uma subcategoria ativa ou deixe em branco.');
                }
                $extraCategories = [];
                foreach (admin_posted_extra_categories() as $extraId) {
                    if ($extraId === $category) continue;
                    if (!isset($categoryMap[$extraId]) || empty($categoryMap[$extraId]['active'])) {
                        throw new RuntimeException('Selecione apenas categorias extras ativas.');
                    }
                    $extraCategories[] = $extraId;
                }
                $price = catalog_parse_price($_POST['base_price'] ?? '');
                if ($price === null) throw new RuntimeException('O valor inicial não está no formato esperado. Exemplo: 45,50.');
                $description = catalog_clean_text($_POST['description'] ?? '', 360);
                $publishMode = ((string) ($_POST['publish_mode'] ?? '')) === 'published' ? 'published' : 'draft';
                if ($publishMode === 'published' && $description === '') throw new RuntimeException('Para publicar, preencha a breve descrição.');
                if ($publishMode === 'published' && $price <= 0) throw new RuntimeException('Para publicar, informe o valor inicial. Exemplo: 45,50.');
                $keptPhotos = $existing ? admin_product_photos($existing) : [];
                $order = array_map('strval', (array) ($_POST['photo_order'] ?? []));
                $newFiles = admin_uploaded_files('photos_new');
                $photos = [];
                $newIndex = 0;
                if ($order) {
                    foreach ($order as $token) {
                        if (count($photos) >= admin_max_photos()) {
                            throw new RuntimeException('Cada peça pode ter no máximo 5 fotos.');
                        }
                        if ($token === '__new__') {
                            $file = $newFiles[$newIndex] ?? ['error' => UPLOAD_ERR_NO_FILE];
                            $newIndex++;
                            $uploaded = admin_upload_image($file, 'foto da peça');
                            if ($uploaded === '') {
                                throw new RuntimeException('Não foi possível receber uma das fotos novas. Escolha os arquivos outra vez.');
                            }
                            $orphanUploads[] = $uploaded;
                            $photos[] = $uploaded;
                            continue;
                        }
                        $safe = catalog_public_image($token);
                        if ($safe === '' || !in_array($safe, $keptPhotos, true) || in_array($safe, $photos, true)) {
                            throw new RuntimeException('Uma das fotos desta peça não pôde ser reconhecida. Recarregue a página e tente de novo.');
                        }
                        $photos[] = $safe;
                    }
                    while ($newIndex < count($newFiles)) {
                        $uploaded = admin_upload_image($newFiles[$newIndex], 'foto da peça');
                        $newIndex++;
                        if ($uploaded !== '') {
                            $orphanUploads[] = $uploaded;
                            if (count($photos) >= admin_max_photos()) {
                                throw new RuntimeException('Cada peça pode ter no máximo 5 fotos.');
                            }
                            $photos[] = $uploaded;
                        }
                    }
                } else {
                    $image = (string) ($existing['image'] ?? '');
                    $uploadedCover = admin_upload_image(is_array($_FILES['cover'] ?? null) ? $_FILES['cover'] : [], 'imagem principal');
                    if ($uploadedCover !== '') {
                        $orphanUploads[] = $uploadedCover;
                        $image = $uploadedCover;
                    }
                    if ($image !== '') {
                        $photos[] = $image;
                    }
                    $removed = array_map('strval', (array) ($_POST['remove_gallery'] ?? []));
                    foreach ((array) ($existing['gallery'] ?? []) as $galleryImage) {
                        if (!in_array((string) $galleryImage, $removed, true) && !in_array((string) $galleryImage, $photos, true)) {
                            $photos[] = (string) $galleryImage;
                        }
                    }
                    foreach (admin_gallery_files() as $file) {
                        $uploaded = admin_upload_image($file, 'foto da peça');
                        if ($uploaded !== '') {
                            $orphanUploads[] = $uploaded;
                            $photos[] = $uploaded;
                        }
                    }
                }
                $photos = array_values(array_unique($photos));
                if (!$photos) throw new RuntimeException('Adicione pelo menos uma foto da peça.');
                if (count($photos) > admin_max_photos()) throw new RuntimeException('Cada peça pode ter no máximo 5 fotos.');
                $image = $photos[0];
                $gallery = array_slice($photos, 1);
                $thumbnail = (($existing['image'] ?? '') === $image && !empty($existing['thumbnail']))
                    ? (string) $existing['thumbnail']
                    : $image;
                $raw = [
                    'id' => $id,
                    'title' => $title,
                    'category' => $category,
                    'categories' => array_values(array_unique(array_merge([$category], $extraCategories))),
                    'subcategory_id' => $subcategory,
                    'category_label' => $existing['category_label'] ?? '',
                    'description' => $description,
                    'base_price' => $price,
                    'image' => $image,
                    'thumbnail' => $thumbnail,
                    'alt' => $_POST['alt'] ?? '',
                    'gallery' => $gallery,
                    'featured' => !empty($_POST['featured']),
                    'status' => $publishMode,
                    'position' => $existingId !== '' ? (int) ($existing['position'] ?? 0) : (count($products) + 1),
                    'created_at' => (string) (($existing['created_at'] ?? '') !== '' ? $existing['created_at'] : date(DATE_ATOM)),
                    'updated_at' => date(DATE_ATOM),
                ];
                $product = catalog_normalize_product($raw);
                if ($publishMode === 'published') {
                    $blocker = catalog_publish_blocker($product, $categories);
                    if ($blocker !== '') throw new RuntimeException($blocker);
                }
                $previousPaths = $existing ? admin_product_image_paths($existing) : [];
                if (isset($map[$existingId])) {
                    $products[$map[$existingId]] = $product;
                } else {
                    $products[] = $product;
                }
                catalog_save_document($products, $categories);
                $keep = [];
                foreach ($products as $keptProduct) {
                    foreach (admin_product_image_paths($keptProduct) as $path) {
                        $keep[] = $path;
                    }
                }
                admin_delete_uploaded_files($previousPaths, $keep);
                $orphanUploads = [];
                $savedFlag = $publishMode === 'published' ? 'published' : 'draft';
                header('Location: ' . admin_editor_url($id) . '&saved=' . $savedFlag);
                exit;
            }
        } catch (Throwable $exception) {
            if ($orphanUploads) {
                admin_delete_uploaded_files($orphanUploads, []);
                $orphanUploads = [];
            }
            error_log('Encantos Gestão: ' . $exception->getMessage());
            $error = $exception->getMessage();
            if ($postedAction === 'save') {
                $editorError = true;
            }
        }
    }
}

$isAuthenticated = !empty($_SESSION['admin_authenticated']);
if (!$isAuthenticated):
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#383531">
  <title>Gestão — Encantos do Rosário</title>
  <link rel="icon" href="../assets/favicon-encantos-do-rosario.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&amp;family=DM+Sans:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet"><link rel="stylesheet" href="<?= admin_escape(admin_asset_url('gestao.css', __DIR__ . '/gestao.css')) ?>"><link rel="stylesheet" href="<?= admin_escape(admin_asset_url('../assets/corners.css', dirname(__DIR__) . '/assets/corners.css')) ?>">
</head>
<body class="login-page">
  <main class="login-card">
    <p class="login-mark">Encantos do Rosário</p>
    <p class="eyebrow">Acesso reservado</p>
    <h1 class="login-title">Gestão do ateliê.</h1>
    <p class="login-copy">Entre para administrar produtos, imagens, categorias e valores exibidos no site.</p>
    <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php endif; ?>
    <?php if (!admin_configured($adminConfig)): ?><p class="notice notice-error" role="alert">Instale <strong>admin-config.php</strong> na pasta privada da hospedagem antes do primeiro acesso.</p><?php endif; ?>
    <form method="post" autocomplete="on">
      <input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="started_at" value="<?= time() ?>">
      <div class="hp-field" aria-hidden="true"><label>Empresa <input name="company" tabindex="-1" autocomplete="off"></label></div>
      <div class="field"><label for="username">Usuário</label><input class="input" id="username" name="username" autocomplete="username" required maxlength="80"></div>
      <div class="field" style="margin-top:16px"><label for="password">Senha</label><div class="password-wrap"><input class="input" id="password" name="password" type="password" autocomplete="current-password" required data-password><button class="password-toggle" type="button" aria-label="Mostrar senha" aria-pressed="false" data-password-toggle><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.8"/></svg></button></div></div>
      <button class="btn btn-primary login-submit" type="submit" <?= admin_configured($adminConfig) ? '' : 'disabled' ?>>Acessar gestão</button>
    </form>
  </main>
  <script src="<?= admin_escape(admin_asset_url('gestao.js', __DIR__ . '/gestao.js')) ?>" defer></script>
</body></html>
<?php exit; endif;

if (!$editorError && isset($_GET['new'])) {
    header('Location: ./?acao=novo');
    exit;
}
if (!$editorError && isset($_GET['edit'])) {
    header('Location: ./?editar=' . rawurlencode(catalog_slug($_GET['edit'])));
    exit;
}

$document = catalog_load_document();
$products = $document['products'];
$categories = $document['categories'];
$categoryMap = catalog_category_map($categories);
$showPersonalizations = ((string) ($_GET['aba'] ?? '')) === 'personalizacoes';
$personalizations = catalog_load_personalizations();
$isNewEditor = ((string) ($_GET['acao'] ?? '')) === 'novo';
$editId = catalog_slug($_GET['editar'] ?? '');
$editing = null;
$showEditor = false;
if ($editorError) {
    $existingId = catalog_slug($_POST['existing_id'] ?? '');
    if ($existingId !== '') {
        foreach ($products as $product) {
            if ($product['id'] === $existingId) {
                $editing = $product;
                break;
            }
        }
    }
    if (!is_array($editing)) {
        $editing = catalog_normalize_product(['status' => 'draft', 'featured' => false, 'position' => count($products) + 1]);
    }
    $showEditor = true;
    $isNewEditor = ($editing['id'] ?? '') === '';
} elseif ($isNewEditor) {
    $editing = catalog_normalize_product(['status' => 'draft', 'featured' => false, 'position' => count($products) + 1]);
    $showEditor = true;
} elseif ($editId !== '') {
    foreach ($products as $product) {
        if ($product['id'] === $editId) {
            $editing = $product;
            $showEditor = true;
            break;
        }
    }
    if (!$showEditor) {
        $error = 'Produto não encontrado.';
    }
}
if ($error === '') {
    $saved = (string) ($_GET['saved'] ?? '');
    if ($saved === 'published') {
        $notice = 'Peça publicada. Ela já aparece no catálogo.';
    } elseif ($saved === 'draft' || $saved === 'product') {
        $notice = 'Rascunho salvo. Esta peça fica guardada aqui e não aparece no catálogo.';
    } elseif ($saved === 'visibility') {
        $notice = 'Visibilidade do produto atualizada.';
    } elseif ($saved === 'personalizacoes') {
        $notice = 'Personalizações salvas. A página da peça já usa estes nomes e preços.';
    } elseif ($saved !== '') {
        $notice = 'Alterações salvas.';
    }
}
$uploadLimitBytes = admin_upload_limit_bytes();
$uploadLimitLabel = admin_upload_limit_label();
$form = [
    'title' => (string) ($editing['title'] ?? ''),
    'category' => (string) ($editing['category'] ?? ''),
    'new_category' => '',
    'extra_categories' => array_values(array_filter((array) ($editing['categories'] ?? []), static function ($id) use ($editing) {
        return (string) $id !== (string) ($editing['category'] ?? '');
    })),
    'subcategory_id' => (string) ($editing['subcategory_id'] ?? ''),
    'new_subcategory' => '',
    'description' => (string) ($editing['description'] ?? ''),
    'price' => is_array($editing) ? admin_price_input_value($editing['base_price'] ?? 0) : '',
    'alt' => (string) ($editing['alt'] ?? ''),
    'position' => is_array($editing) ? (string) (int) $editing['position'] : '0',
    'featured' => !empty($editing['featured']),
    'remove_gallery' => [],
];
$editorPhotos = is_array($editing) ? admin_product_photos($editing) : [];
if ($editorError) {
    $form['title'] = (string) ($_POST['title'] ?? '');
    $form['category'] = (string) ($_POST['category'] ?? '');
    $form['new_category'] = (string) ($_POST['new_category'] ?? '');
    $form['extra_categories'] = admin_posted_extra_categories();
    $form['subcategory_id'] = (string) ($_POST['subcategory_id'] ?? '');
    $form['new_subcategory'] = (string) ($_POST['new_subcategory'] ?? '');
    $form['description'] = (string) ($_POST['description'] ?? '');
    $form['price'] = (string) ($_POST['base_price'] ?? '');
    $form['alt'] = (string) ($_POST['alt'] ?? '');
    $form['position'] = (string) ($_POST['position'] ?? $form['position']);
    $form['featured'] = !empty($_POST['featured']);
    $form['remove_gallery'] = array_map('strval', (array) ($_POST['remove_gallery'] ?? []));
    $restoredPhotos = [];
    foreach (array_map('strval', (array) ($_POST['photo_order'] ?? [])) as $token) {
        $safe = catalog_public_image($token);
        if ($safe !== '' && !in_array($safe, $restoredPhotos, true)) {
            $restoredPhotos[] = $safe;
        }
    }
    if ($restoredPhotos) {
        $editorPhotos = $restoredPhotos;
    }
}
$editorAction = is_array($editing) && ($editing['id'] ?? '') !== ''
    ? admin_editor_url((string) $editing['id'])
    : admin_editor_url('', true);
$editorHeading = 'Adicionar uma nova peça';
if ($form['title'] !== '') {
    $editorHeading = $form['title'];
} elseif (is_array($editing) && ($editing['id'] ?? '') !== '') {
    $editorHeading = (string) $editing['title'];
}
$categoryLabels = ['todos' => 'Todos'];
foreach ($categories as $category) $categoryLabels[$category['id']] = $category['name'];
$gestaoCss = admin_asset_url('gestao.css', __DIR__ . '/gestao.css');
$gestaoJs = admin_asset_url('gestao.js', __DIR__ . '/gestao.js');
$cornersCss = admin_asset_url('../assets/corners.css', dirname(__DIR__) . '/assets/corners.css');
$pageTitle = $showPersonalizations
    ? 'Personalizações — Gestão Encantos do Rosário'
    : ($showEditor
    ? (($editing['id'] ?? '') !== '' ? 'Editar peça — Gestão Encantos do Rosário' : 'Nova peça — Gestão Encantos do Rosário')
    : 'Produtos — Gestão Encantos do Rosário');
?>
<!doctype html>
<html lang="pt-BR"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#383531">
  <title><?= admin_escape($pageTitle) ?></title><link rel="icon" href="../assets/favicon-encantos-do-rosario.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&amp;family=DM+Sans:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet"><link rel="stylesheet" href="<?= admin_escape($gestaoCss) ?>"><link rel="stylesheet" href="<?= admin_escape($cornersCss) ?>">
</head><body class="<?= $showEditor ? 'is-editor-page' : 'is-list-page' ?>">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<div class="admin-shell">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="./">Encantos do Rosário<small>Gestão</small></a>
    <nav class="admin-nav" aria-label="Gestão"><a href="./" <?= !$showPersonalizations && !$showEditor ? 'aria-current="true"' : '' ?>>Produtos</a><a href="./?aba=personalizacoes" <?= $showPersonalizations ? 'aria-current="true"' : '' ?>>Personalizações</a><?php if (!$showEditor && !$showPersonalizations): ?><a href="#taxonomia">Categorias</a><?php endif; ?><a href="../catalogo.html" target="_blank" rel="noopener">Visualizar catálogo ↗</a></nav>
    <form class="admin-sidebar-footer" method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="logout"><button class="admin-logout" type="submit">Sair</button></form>
  </aside>
  <main class="admin-main" id="conteudo">
    <nav class="admin-tabs" aria-label="Áreas da gestão">
      <a href="./" <?= !$showPersonalizations ? 'aria-current="page"' : '' ?>>Produtos</a>
      <a href="./?aba=personalizacoes" <?= $showPersonalizations ? 'aria-current="page"' : '' ?>>Personalizações</a>
    </nav>
    <?php if ($showPersonalizations): ?>
    <header class="admin-topbar"><div><p class="eyebrow">Catálogo</p><h1 class="admin-title">Personalizações</h1><p class="admin-intro">Aqui você muda o nome e o preço extra de cada opção da calculadora. O que estiver desligado some da página da peça.</p></div></header>
    <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php elseif ($notice !== ''): ?><p class="notice notice-success" role="status"><?= admin_escape($notice) ?></p><?php endif; ?>
    <p class="notice" role="status" aria-live="polite" data-personalization-status hidden></p>
    <form method="post" class="personalization-form">
      <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="save_personalizations">
      <?php foreach ($personalizations['groups'] as $group): ?>
      <section class="personalization-card">
        <h2><?= admin_escape($group['name']) ?></h2>
        <p class="help">Edite o nome e o valor adicional. Deixe o preço em 0 quando a opção já estiver inclusa.</p>
        <?php foreach ($group['items'] as $item): ?>
        <div class="personalization-item<?= ($item['pricing'] ?? '') === 'per_letter' ? ' has-minimum' : '' ?>">
          <label><span>Nome</span><input class="input" name="item_name[<?= admin_escape($group['id']) ?>][<?= admin_escape($item['id']) ?>]" value="<?= admin_escape($item['name']) ?>" maxlength="80" required></label>
          <label><span>Preço adicional (R$)</span><input class="input" name="item_price[<?= admin_escape($group['id']) ?>][<?= admin_escape($item['id']) ?>]" value="<?= admin_escape(number_format((float) $item['price'], 2, ',', '.')) ?>" inputmode="decimal"></label>
          <?php if (($item['pricing'] ?? '') === 'per_letter'): ?>
          <label><span>Valor mínimo (R$)</span><input class="input" name="item_minimum[<?= admin_escape($group['id']) ?>][<?= admin_escape($item['id']) ?>]" value="<?= admin_escape(number_format((float) ($item['minimum'] ?? 0), 2, ',', '.')) ?>" inputmode="decimal"></label>
          <?php endif; ?>
          <label class="check"><input type="checkbox" name="item_active[<?= admin_escape($group['id']) ?>][<?= admin_escape($item['id']) ?>]" value="1" <?= !empty($item['active']) ? 'checked' : '' ?>> Mostrar esta opção</label>
          <button type="button" class="personalization-delete" data-delete-personalization data-group="<?= admin_escape($group['id']) ?>" data-item="<?= admin_escape($item['id']) ?>" data-item-name="<?= admin_escape($item['name']) ?>" aria-label="<?= admin_escape('Remover ' . $item['name']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 4v6m4-6v6"/></svg><span class="personalization-delete-text">Remover</span></button>
        </div>
        <?php endforeach; ?>
        <div class="personalization-item">
          <label><span>Novo item</span><input class="input" name="new_item_name[<?= admin_escape($group['id']) ?>]" maxlength="80" placeholder="Nome da nova opção"></label>
          <label><span>Preço do novo item (R$)</span><input class="input" name="new_item_price[<?= admin_escape($group['id']) ?>]" inputmode="decimal" placeholder="0,00"></label>
        </div>
      </section>
      <?php endforeach; ?>
      <div class="editor-actions"><button class="btn btn-primary" type="submit">Salvar personalizações</button></div>
    </form>
    <?php elseif ($showEditor && is_array($editing)): ?>
    <p class="editor-back"><a class="btn btn-secondary" href="./">← Voltar para produtos</a></p>
    <section class="editor editor-page" id="editor" aria-labelledby="editor-title">
      <header class="editor-header"><div><p class="eyebrow"><?= ($editing['id'] ?? '') !== '' ? 'Editar produto' : 'Novo produto' ?></p><h1 class="editor-title" id="editor-title"><?= admin_escape($editorHeading) ?></h1></div></header>
      <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php elseif ($notice !== ''): ?><p class="notice notice-success" role="status"><?= admin_escape($notice) ?><?php if ((string) ($_GET['saved'] ?? '') === 'published'): ?> <a href="../catalogo.html" target="_blank" rel="noopener">Ver no catálogo →</a><?php endif; ?> <a href="./?acao=novo">Cadastrar a próxima peça →</a></p><?php endif; ?>
      <p class="editor-progress" role="status" data-progress>Nome, categoria e foto. A subcategoria é opcional.</p>
      <form method="post" action="<?= admin_escape($editorAction) ?>" enctype="multipart/form-data" data-editor-form data-upload-limit="<?= (int) $uploadLimitBytes ?>" data-upload-limit-label="<?= admin_escape($uploadLimitLabel) ?>" data-max-photos="<?= (int) admin_max_photos() ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) $uploadLimitBytes ?>">
        <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="existing_id" value="<?= admin_escape($editing['id'] ?? '') ?>">
        <p data-form-error hidden></p>
        <div class="photo-editor" data-photo-editor>
          <div class="photo-editor-head">
            <p class="field-label">Fotos da peça</p>
            <p class="help">De 1 a 5 fotos. A primeira é a capa. Toque em “Capa” para escolher outra. Cada foto até <?= admin_escape($uploadLimitLabel) ?>.</p>
          </div>
          <div class="photo-grid" data-photo-grid></div>
          <input class="photo-picker" id="photo-picker" type="file" accept="image/jpeg,image/png,image/webp" multiple data-photo-picker>
          <div data-photo-fields></div>
          <p class="help">JPG, PNG ou WebP, de preferência quadradas com 1200 × 1200 px. Se o salvamento falhar, escolha as fotos novas outra vez.</p>
        </div>
        <div class="form-grid editor-fields">
          <div class="field field-full"><label for="title">Nome da peça</label><input class="input" id="title" name="title" value="<?= admin_escape($form['title']) ?>" required maxlength="100" data-preview-title></div>
          <div class="field field-full"><label for="description">Breve descrição</label><textarea class="input" id="description" name="description" maxlength="360"><?= admin_escape($form['description']) ?></textarea><p class="help">Texto exibido no card da Home e do Catálogo. Obrigatório para publicar.</p></div>
          <div class="field"><label for="base-price">Valor inicial</label><input class="input" id="base-price" name="base_price" type="text" inputmode="decimal" autocomplete="off" spellcheck="false" maxlength="20" placeholder="R$ 0,00" value="<?= admin_escape($form['price']) ?>" data-price-input><p class="help">Use vírgula nos centavos, como 45,50. Obrigatório para publicar.</p></div>
          <div class="field"><label for="category">Categoria principal</label><select class="input" id="category" name="category" required data-category-select><option value="">Escolha uma categoria</option><?php foreach ($categories as $category): if ($category['active'] || $form['category'] === $category['id'] || ($editing['category'] ?? '') === $category['id']): ?><option value="<?= admin_escape($category['id']) ?>" <?= $form['category'] === $category['id'] ? 'selected' : '' ?>><?= admin_escape($category['name']) ?></option><?php endif; endforeach; ?><option value="__new" <?= $form['category'] === '__new' ? 'selected' : '' ?>>+ Criar categoria</option></select><input class="input" name="new_category" maxlength="60" placeholder="Nome da nova categoria" value="<?= admin_escape($form['new_category']) ?>" data-new-category <?= $form['category'] === '__new' ? 'required' : 'hidden' ?>></div>
          <div class="field"><label for="subcategory">Subcategoria</label><select class="input" id="subcategory" name="subcategory_id" data-subcategory-select><option value="">Sem subcategoria</option><option value="__new">+ Criar subcategoria</option></select><input class="input" name="new_subcategory" maxlength="60" placeholder="Nome da nova subcategoria" value="<?= admin_escape($form['new_subcategory']) ?>" data-new-subcategory <?= $form['subcategory_id'] === '__new' ? 'required' : 'hidden' ?>><p class="help">Opcional. A subcategoria vale para a categoria principal.</p><?php if (!empty($editing['category_label']) && empty($editing['subcategory_id']) && $form['subcategory_id'] === ''): ?><p class="help">Rótulo antigo preservado: <?= admin_escape($editing['category_label']) ?>. Escolha uma subcategoria só se quiser substituí-lo.</p><?php endif; ?></div>
          <div class="field field-full"><span class="field-label">Também aparece em</span><div class="checks extra-categories" data-extra-categories><?php foreach ($categories as $category): if (!$category['active'] && !in_array($category['id'], $form['extra_categories'], true)) continue; ?><label class="check" data-extra-category="<?= admin_escape($category['id']) ?>" <?= $form['category'] === $category['id'] ? 'hidden' : '' ?>><input type="checkbox" name="extra_categories[]" value="<?= admin_escape($category['id']) ?>" <?= in_array($category['id'], $form['extra_categories'], true) ? 'checked' : '' ?> <?= $form['category'] === $category['id'] ? 'disabled' : '' ?>> <?= admin_escape($category['name']) ?></label><?php endforeach; ?></div><p class="help">Opcional. A peça continua com a categoria principal e também entra nesses filtros do catálogo.</p></div>
          <div class="field field-full"><label for="alt">Descrição acessível da imagem</label><input class="input" id="alt" name="alt" value="<?= admin_escape($form['alt']) ?>" maxlength="180"><p class="help">Opcional. Se ficar em branco, usamos o nome da peça.</p></div>
          <div class="field field-full"><span class="field-label">Destaque</span><div class="checks"><label class="check"><input type="checkbox" name="featured" value="1" <?= $form['featured'] ? 'checked' : '' ?>> Destaque na Home</label></div></div>
        </div>
        <div class="piece-preview"><strong data-live-title><?= admin_escape($form['title'] !== '' ? $form['title'] : 'Nome da peça') ?></strong><span data-live-category><?= admin_escape($categoryLabels[$form['category']] ?? ($form['category'] === '__new' ? ($form['new_category'] !== '' ? $form['new_category'] : 'Nova categoria') : 'Categoria')) ?></span></div>
        <p class="help editor-save-help">Rascunho fica guardado aqui e não aparece no catálogo. Publicar mostra a peça no site.</p>
        <p class="editor-cancel"><a href="./">Cancelar e voltar para produtos</a></p>
        <div class="editor-actions"><a class="btn btn-secondary editor-cancel-desktop" href="./">Cancelar</a><button class="btn btn-secondary" type="submit" name="publish_mode" value="draft">Salvar rascunho</button><button class="btn btn-primary" type="submit" name="publish_mode" value="published">Publicar</button></div>
      </form>
    </section>
    <?php else: ?>
    <header class="admin-topbar"><div><p class="eyebrow">Catálogo</p><h1 class="admin-title">Produtos</h1><p class="admin-intro">Cadastre a peça com nome, categoria e fotos. A subcategoria é opcional. Salve como rascunho para continuar depois, ou publique para ela aparecer no catálogo.</p></div><a class="btn btn-primary" href="./?acao=novo">+ Adicionar produto</a></header>
    <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php elseif ($notice !== ''): ?><p class="notice notice-success" role="status"><?= admin_escape($notice) ?></p><?php endif; ?>
    <nav class="category-tabs" aria-label="Filtrar produtos">
      <?php foreach ($categoryLabels as $key => $label): ?>
      <button class="category-tab" type="button" data-admin-filter="<?= admin_escape($key) ?>" aria-pressed="<?= $key === 'todos' ? 'true' : 'false' ?>"><?= admin_escape($label) ?></button>
      <?php if ($key !== 'todos'): foreach ($categoryMap[$key]['subcategories'] as $sub): if ($sub['active']): ?>
      <button class="category-tab" type="button" data-admin-filter="<?= admin_escape($key) ?>" data-admin-subcategory="<?= admin_escape($sub['id']) ?>" aria-pressed="false" hidden><?= admin_escape($sub['name']) ?></button>
      <?php endif; endforeach; endif; endforeach; ?>
    </nav>
    <form id="bulk-form" class="bulk-form" method="post" data-bulk-form><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="bulk"><label for="bulk-mode">Selecionados</label><select class="input" id="bulk-mode" name="bulk_mode" required><option value="">Escolha uma ação</option><option value="hide">Ocultar</option><option value="publish">Publicar</option><option value="category">Mudar categoria</option><option value="delete">Excluir produtos</option></select><select class="input" name="bulk_category" aria-label="Nova categoria"><option value="">Escolha a categoria</option><?php foreach ($categories as $category): if ($category['active']): ?><option value="<?= admin_escape($category['id']) ?>"><?= admin_escape($category['name']) ?></option><?php endif; endforeach; ?></select><button class="btn btn-secondary" type="submit">Aplicar</button></form>
    <div class="catalog-table" role="table" aria-label="Produtos cadastrados">
      <div class="catalog-row catalog-row-head" role="row"><span>Imagem</span><span>Produto</span><span>Categoria</span><span>Valor inicial</span><span>Status</span><span>Ações</span></div>
      <?php if (!$products): ?><div class="empty-admin">Nenhum produto cadastrado.</div><?php endif; ?>
      <?php foreach ($products as $product): ?>
      <article class="catalog-row" role="row" data-admin-product data-category="<?= admin_escape($product['category']) ?>" data-categories="<?= admin_escape(implode(',', $product['categories'] ?? [$product['category']])) ?>" data-subcategory="<?= admin_escape($product['subcategory_id']) ?>">
        <img class="catalog-thumb" src="../<?= admin_escape($product['thumbnail'] ?: $product['image']) ?>" alt="">
        <div class="catalog-name"><label class="product-select"><input form="bulk-form" type="checkbox" name="ids[]" value="<?= admin_escape($product['id']) ?>"> <strong><?= admin_escape($product['title']) ?></strong></label><small><?= admin_escape($product['subcategory_id'] !== '' ? (catalog_category_map($categoryMap[$product['category']]['subcategories'] ?? [])[$product['subcategory_id']]['name'] ?? '') : ($product['category_label'] !== '' ? $product['category_label'] : ($categoryLabels[$product['category']] ?? ''))) ?></small></div>
        <span class="catalog-meta"><?= admin_escape(implode(' · ', array_map(static function ($id) use ($categoryLabels) { return $categoryLabels[$id] ?? $id; }, $product['categories'] ?? [$product['category']]))) ?></span>
        <strong><?= (float) $product['base_price'] > 0 ? 'R$ ' . number_format((float) $product['base_price'], 2, ',', '.') : 'A definir' ?></strong>
        <span class="status <?= catalog_is_published($product) ? 'is-active' : '' ?>"><?= catalog_is_published($product) ? 'Publicado' : 'Rascunho' ?></span>
        <div class="row-actions"><a class="icon-btn" href="<?= admin_escape(admin_editor_url($product['id'])) ?>" aria-label="Editar <?= admin_escape($product['title']) ?>">✎</a><form method="post" data-confirm-archive><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= admin_escape($product['id']) ?>"><button class="text-action<?= catalog_is_published($product) ? ' text-action-hide' : '' ?>" type="submit" aria-label="<?= catalog_is_published($product) ? 'Ocultar' : 'Publicar' ?> <?= admin_escape($product['title']) ?>"><?= catalog_is_published($product) ? 'Ocultar' : 'Publicar' ?></button></form></div>
      </article>
      <?php endforeach; ?>
    </div>
    <section class="taxonomy-section" id="taxonomia"><h2>Categorias e subcategorias</h2><p>Renomear mantém o identificador e atualiza os filtros. Para desativar uma categoria usada no site, oculte seus produtos antes.</p><form method="post" class="taxonomy-add"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_add"><label>Nova categoria <input class="input" name="name" required maxlength="60"></label><button class="btn btn-secondary" type="submit">Adicionar</button></form><?php foreach ($categories as $category): ?><div class="taxonomy-card"><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_edit"><input type="hidden" name="id" value="<?= admin_escape($category['id']) ?>"><label>Categoria <input class="input" name="name" value="<?= admin_escape($category['name']) ?>" required maxlength="60"></label><label><input type="checkbox" name="active" value="1" <?= $category['active'] ? 'checked' : '' ?>> Ativa</label><button class="btn btn-secondary" type="submit">Salvar</button></form><?php foreach ($category['subcategories'] as $sub): ?><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_edit"><input type="hidden" name="parent" value="<?= admin_escape($category['id']) ?>"><input type="hidden" name="id" value="<?= admin_escape($sub['id']) ?>"><label>Subcategoria <input class="input" name="name" value="<?= admin_escape($sub['name']) ?>" required maxlength="60"></label><label><input type="checkbox" name="active" value="1" <?= $sub['active'] ? 'checked' : '' ?>> Ativa</label><button class="btn btn-secondary" type="submit">Salvar</button></form><?php endforeach; ?><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_add"><input type="hidden" name="parent" value="<?= admin_escape($category['id']) ?>"><label>Nova subcategoria <input class="input" name="name" required maxlength="60"></label><button class="btn btn-secondary" type="submit">Adicionar</button></form></div><?php endforeach; ?></section>
    <?php endif; ?>
  </main>
</div>
<script type="application/json" id="taxonomy-data"><?= json_encode($categories, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script><script type="application/json" id="editing-subcategory"><?= json_encode($showEditor ? $form['subcategory_id'] : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script><script type="application/json" id="editing-photos"><?= json_encode($showEditor ? $editorPhotos : [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script><script src="<?= admin_escape($gestaoJs) ?>" defer></script>
</body></html>
