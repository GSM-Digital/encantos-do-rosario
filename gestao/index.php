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

function admin_upload_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        throw new RuntimeException('Não foi possível receber a imagem.');
    }
    if ((int) ($file['size'] ?? 0) > 6 * 1024 * 1024) {
        throw new RuntimeException('Cada imagem deve ter no máximo 6 MB.');
    }
    $info = @getimagesize((string) $file['tmp_name']);
    if (!is_array($info) || empty($info['mime'])) {
        throw new RuntimeException('O arquivo enviado não é uma imagem válida.');
    }
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$info['mime']])) {
        throw new RuntimeException('Use imagens JPG, PNG ou WebP.');
    }
    if ((int) $info[0] < 320 || (int) $info[1] < 320 || (int) $info[0] > 6000 || (int) $info[1] > 6000) {
        throw new RuntimeException('A imagem deve ter entre 320 e 6000 pixels.');
    }
    $directory = catalog_document_root() . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'produtos';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível preparar a pasta de imagens.');
    }
    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$info['mime']];
    if (!move_uploaded_file((string) $file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Não foi possível salvar a imagem.');
    }
    return 'uploads/produtos/' . $filename;
}

function admin_gallery_files(): array
{
    if (!isset($_FILES['gallery']) || !is_array($_FILES['gallery']['name'] ?? null)) {
        return [];
    }
    $files = [];
    foreach ($_FILES['gallery']['name'] as $index => $name) {
        $files[] = [
            'name' => $name,
            'type' => $_FILES['gallery']['type'][$index] ?? '',
            'tmp_name' => $_FILES['gallery']['tmp_name'][$index] ?? '',
            'error' => $_FILES['gallery']['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $_FILES['gallery']['size'][$index] ?? 0,
        ];
    }
    return $files;
}

$error = '';
$notice = '';
$isAuthenticated = !empty($_SESSION['admin_authenticated']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'login') {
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

if ($isAuthenticated && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_valid()) {
        $error = 'A sessão expirou. Recarregue a página.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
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
            if ($action === 'toggle') {
                $id = catalog_slug($_POST['id'] ?? '');
                if (!isset($map[$id])) {
                    throw new RuntimeException('Produto não encontrado.');
                }
                $products[$map[$id]]['active'] = empty($products[$map[$id]]['active']);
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
                foreach ($products as &$product) {
                    if (!in_array($product['id'], $ids, true)) continue;
                    if ($mode === 'hide') $product['active'] = false;
                    if ($mode === 'publish') $product['active'] = true;
                    if ($mode === 'category') { $product['category'] = $target; $product['subcategory_id'] = ''; }
                }
                unset($product);
                if ($mode === 'delete') $products = array_values(array_filter($products, static function ($product) use ($ids) { return !in_array($product['id'], $ids, true); }));
                catalog_save_document($products, $categories);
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
                        if (!$active) foreach ($products as $product) if ($product['category'] === $id && $product['active']) throw new RuntimeException('Oculte os produtos publicados antes de desativar a categoria.');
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
                    throw new RuntimeException('Informe o nome do produto.');
                }
                if ($existingId === '' && isset($map[$id])) {
                    throw new RuntimeException('Já existe um produto com esse nome.');
                }
                if ($existingId !== '' && !isset($map[$existingId])) throw new RuntimeException('Produto não encontrado. Recarregue a página.');
                $existing = isset($map[$existingId]) ? $products[$map[$existingId]] : [];
                $createCategory = ($_POST['category'] ?? '') === '__new';
                $category = catalog_slug($_POST['category'] ?? '');
                $newCategory = catalog_clean_text($_POST['new_category'] ?? '', 60);
                if ($createCategory && $newCategory === '') throw new RuntimeException('Informe o nome da nova categoria.');
                if ($createCategory && $newCategory !== '') {
                    $category = catalog_slug($newCategory);
                    if (isset($categoryMap[$category])) throw new RuntimeException('Categoria já existe; selecione-a na lista.');
                    $categories[] = ['id' => $category, 'name' => $newCategory, 'active' => true, 'subcategories' => []];
                    $categoryMap = catalog_category_map($categories);
                }
                if (!isset($categoryMap[$category]) || !$categoryMap[$category]['active']) throw new RuntimeException('Selecione uma categoria ativa.');
                $createSubcategory = ($_POST['subcategory_id'] ?? '') === '__new';
                $subcategory = catalog_slug($_POST['subcategory_id'] ?? '');
                $newSubcategory = catalog_clean_text($_POST['new_subcategory'] ?? '', 60);
                if ($createSubcategory && $newSubcategory === '') throw new RuntimeException('Informe o nome da nova subcategoria.');
                if ($createSubcategory && $newSubcategory !== '') {
                    $subcategory = catalog_slug($newSubcategory);
                    if (isset(catalog_category_map($categoryMap[$category]['subcategories'])[$subcategory])) throw new RuntimeException('Subcategoria já existe; selecione-a na lista.');
                    foreach ($categories as &$item) if ($item['id'] === $category) $item['subcategories'][] = ['id' => $subcategory, 'name' => $newSubcategory, 'active' => true];
                    unset($item);
                    $categoryMap = catalog_category_map($categories);
                }
                if ($existingId === '' && $subcategory === '') throw new RuntimeException('Selecione ou crie uma subcategoria para a peça.');
                if ($subcategory !== '' && (!isset(catalog_category_map($categoryMap[$category]['subcategories'])[$subcategory]) || !catalog_category_map($categoryMap[$category]['subcategories'])[$subcategory]['active'])) throw new RuntimeException('Selecione uma subcategoria ativa.');
                $image = $existing['image'] ?? '';
                $uploadedCover = admin_upload_image($_FILES['cover'] ?? []);
                if ($uploadedCover !== '') {
                    $image = $uploadedCover;
                }
                if ($image === '') throw new RuntimeException('Adicione a imagem principal do produto.');
                $removed = array_map('strval', (array) ($_POST['remove_gallery'] ?? []));
                $gallery = array_values(array_filter((array) ($existing['gallery'] ?? []), static function ($path) use ($removed): bool {
                    return !in_array((string) $path, $removed, true);
                }));
                foreach (admin_gallery_files() as $file) {
                    $uploaded = admin_upload_image($file);
                    if ($uploaded !== '') {
                        $gallery[] = $uploaded;
                    }
                }
                $raw = [
                    'id' => $id,
                    'title' => $title,
                    'category' => $category,
                    'subcategory_id' => $subcategory,
                    'category_label' => $existing['category_label'] ?? '',
                    'description' => $_POST['description'] ?? '',
                    'base_price' => str_replace(',', '.', (string) ($_POST['base_price'] ?? '0')),
                    'image' => $image,
                    'thumbnail' => $uploadedCover !== '' ? $uploadedCover : ($existing['thumbnail'] ?? $image),
                    'alt' => $_POST['alt'] ?? $title,
                    'gallery' => $gallery,
                    'featured' => !empty($_POST['featured']),
                    'active' => $existingId !== '' ? !empty($_POST['active']) : false,
                    'position' => $_POST['position'] ?? count($products) + 1,
                ];
                $product = catalog_normalize_product($raw);
                if (isset($map[$existingId])) {
                    $products[$map[$existingId]] = $product;
                } else {
                    $products[] = $product;
                }
                catalog_save_document($products, $categories);
                header('Location: ./?edit=' . rawurlencode($id) . '&saved=product');
                exit;
            }
        } catch (Throwable $exception) {
            error_log('Encantos Gestão: ' . $exception->getMessage());
            $error = $exception->getMessage();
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
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&amp;family=DM+Sans:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet"><link rel="stylesheet" href="gestao.css">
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
  <script src="gestao.js" defer></script>
</body></html>
<?php exit; endif;

$document = catalog_load_document();
$products = $document['products'];
$categories = $document['categories'];
$categoryMap = catalog_category_map($categories);
$editId = catalog_slug($_GET['edit'] ?? '');
$editing = null;
foreach ($products as $product) {
    if ($product['id'] === $editId) {
        $editing = $product;
        break;
    }
}
if (isset($_GET['new'])) {
    $editing = catalog_normalize_product(['active' => false, 'featured' => false, 'position' => count($products) + 1]);
}
if (($_GET['saved'] ?? '') === 'product') {
    $notice = 'Peça salva. Você pode completar os detalhes e publicá-la quando estiver pronta.';
} elseif (($_GET['saved'] ?? '') === 'visibility') {
    $notice = 'Visibilidade do produto atualizada.';
} elseif (isset($_GET['saved'])) {
    $notice = 'Alterações salvas.';
}
$categoryLabels = ['todos' => 'Todos'];
foreach ($categories as $category) $categoryLabels[$category['id']] = $category['name'];
?>
<!doctype html>
<html lang="pt-BR"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow,noarchive"><meta name="theme-color" content="#383531">
  <title>Produtos — Gestão Encantos do Rosário</title><link rel="icon" href="../assets/favicon-encantos-do-rosario.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&amp;family=DM+Sans:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet"><link rel="stylesheet" href="gestao.css">
</head><body>
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<div class="admin-shell">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="./">Encantos do Rosário<small>Gestão</small></a>
    <nav class="admin-nav" aria-label="Gestão"><a href="./" aria-current="true">Produtos</a><a href="#taxonomia">Categorias</a><a href="../catalogo.html" target="_blank" rel="noopener">Visualizar catálogo ↗</a></nav>
    <form class="admin-sidebar-footer" method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="logout"><button class="admin-logout" type="submit">Sair</button></form>
  </aside>
  <main class="admin-main" id="conteudo">
    <header class="admin-topbar"><div><p class="eyebrow">Catálogo</p><h1 class="admin-title">Produtos</h1><p class="admin-intro">Cadastre uma peça pelo celular. Ela começa como rascunho e só aparece no site quando você publicar.</p></div><a class="btn btn-primary" href="?new=1#editor">+ Adicionar produto</a></header>
    <?php if ($notice !== ''): ?><p class="notice notice-success" role="status"><?= admin_escape($notice) ?> <?php if (($_GET['saved'] ?? '') === 'product'): ?><a href="?new=1#editor">Cadastrar a próxima peça →</a><?php endif; ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php endif; ?>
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
      <article class="catalog-row" role="row" data-admin-product data-category="<?= admin_escape($product['category']) ?>" data-subcategory="<?= admin_escape($product['subcategory_id']) ?>">
        <img class="catalog-thumb" src="../<?= admin_escape($product['thumbnail'] ?: $product['image']) ?>" alt="">
        <div class="catalog-name"><label class="product-select"><input form="bulk-form" type="checkbox" name="ids[]" value="<?= admin_escape($product['id']) ?>"> <strong><?= admin_escape($product['title']) ?></strong></label><small><?= admin_escape($product['subcategory_id'] !== '' ? (catalog_category_map($categoryMap[$product['category']]['subcategories'] ?? [])[$product['subcategory_id']]['name'] ?? '') : $product['category_label']) ?></small></div>
        <span class="catalog-meta"><?= admin_escape($categoryLabels[$product['category']] ?? $product['category']) ?></span>
        <strong><?= (float) $product['base_price'] > 0 ? 'R$ ' . number_format((float) $product['base_price'], 2, ',', '.') : 'A definir' ?></strong>
        <span class="status <?= $product['active'] ? 'is-active' : '' ?>"><?= $product['active'] ? 'Publicado' : 'Rascunho' ?></span>
        <div class="row-actions"><a class="icon-btn" href="?edit=<?= rawurlencode($product['id']) ?>#editor" aria-label="Editar <?= admin_escape($product['title']) ?>">✎</a><form method="post" data-confirm-archive><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= admin_escape($product['id']) ?>"><button class="text-action" type="submit" aria-label="<?= $product['active'] ? 'Ocultar' : 'Publicar' ?> <?= admin_escape($product['title']) ?>"><?= $product['active'] ? 'Ocultar' : 'Publicar' ?></button></form></div>
      </article>
      <?php endforeach; ?>
    </div>

    <?php if (is_array($editing)): ?>
    <section class="editor" id="editor" aria-labelledby="editor-title">
      <header class="editor-header"><div><p class="eyebrow"><?= $editing['id'] ? 'Editar produto' : 'Novo produto' ?></p><h2 class="editor-title" id="editor-title"><?= $editing['id'] ? admin_escape($editing['title']) : 'Adicionar uma nova peça' ?></h2></div><a class="btn btn-secondary" href="./">Fechar</a></header>
      <p class="editor-progress" role="status" data-progress>Etapa 1 de 2: identifique a peça</p>
      <form method="post" enctype="multipart/form-data" data-editor-form>
        <input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="existing_id" value="<?= admin_escape($editing['id']) ?>"><input type="hidden" name="current_image" value="<?= admin_escape($editing['image']) ?>"><input type="hidden" name="current_thumbnail" value="<?= admin_escape($editing['thumbnail']) ?>">
        <div class="editor-grid"><div class="form-grid">
          <div class="field field-full"><label for="title">Nome da peça</label><input class="input" id="title" name="title" value="<?= admin_escape($editing['title']) ?>" required maxlength="100" data-preview-title></div>
          <div class="field"><label for="category">Categoria</label><select class="input" id="category" name="category" required data-category-select><option value="">Escolha uma categoria</option><?php foreach ($categories as $category): if ($category['active'] || $editing['category'] === $category['id']): ?><option value="<?= admin_escape($category['id']) ?>" <?= $editing['category'] === $category['id'] ? 'selected' : '' ?>><?= admin_escape($category['name']) ?></option><?php endif; endforeach; ?><option value="__new">+ Criar categoria</option></select><input class="input" name="new_category" maxlength="60" placeholder="Nome da nova categoria" data-new-category hidden></div>
          <div class="field"><label for="subcategory">Subcategoria</label><select class="input" id="subcategory" name="subcategory_id" data-subcategory-select><option value="">Sem subcategoria</option><option value="__new">+ Criar subcategoria</option></select><input class="input" name="new_subcategory" maxlength="60" placeholder="Nome da nova subcategoria" data-new-subcategory hidden><?php if ($editing['category_label'] && !$editing['subcategory_id']): ?><p class="help">Rótulo antigo preservado: <?= admin_escape($editing['category_label']) ?>. Escolha uma subcategoria para substituí-lo conscientemente.</p><?php endif; ?></div>
          <details class="advanced field-full"><summary>Etapa 2: detalhes para publicar</summary><div class="form-grid">
          <div class="field field-full"><label for="description">Breve descrição</label><textarea class="input" id="description" name="description" maxlength="360"><?= admin_escape($editing['description']) ?></textarea><p class="help">Texto exibido no card da Home e do Catálogo.</p></div>
          <div class="field"><label for="base-price">Valor inicial</label><input class="input" id="base-price" name="base_price" type="number" min="0.01" max="99999" step="0.01" value="<?= $editing['base_price'] > 0 ? admin_escape(number_format((float) $editing['base_price'], 2, '.', '')) : '' ?>"><p class="help">Clássica com cordão. Informe o valor real antes de publicar.</p></div>
          <div class="field"><label for="position">Ordem</label><input class="input" id="position" name="position" type="number" min="0" max="9999" value="<?= (int) $editing['position'] ?>"></div>
          <div class="field field-full"><label for="alt">Descrição acessível da imagem</label><input class="input" id="alt" name="alt" value="<?= admin_escape($editing['alt']) ?>" maxlength="180"></div>
          <div class="field field-full"><span class="field-label">Publicação</span><div class="checks"><?php if ($editing['id']): ?><label class="check"><input type="checkbox" name="active" value="1" <?= $editing['active'] ? 'checked' : '' ?>> Publicado no site</label><?php endif; ?><label class="check"><input type="checkbox" name="featured" value="1" <?= $editing['featured'] ? 'checked' : '' ?>> Destaque na Home</label></div></div>
          <div class="field field-full"><label for="gallery">Galeria adicional</label><input id="gallery" type="file" name="gallery[]" accept="image/jpeg,image/png,image/webp" multiple></div>
          <?php if ($editing['gallery']): ?><div class="gallery-list field-full"><?php foreach ($editing['gallery'] as $galleryImage): ?><div class="gallery-item"><img src="../<?= admin_escape($galleryImage) ?>" alt=""><label><input type="checkbox" name="remove_gallery[]" value="<?= admin_escape($galleryImage) ?>"> Remover</label></div><?php endforeach; ?></div><?php endif; ?>
          </div></details>
        </div><aside class="media-panel"><p class="field-label">Imagem principal</p>
          <?php if ($editing['image']): ?><img class="media-preview" src="../<?= admin_escape($editing['image']) ?>" alt="" data-cover-preview><?php else: ?><div class="media-empty" data-media-empty>Adicione uma foto quadrada<br>JPG, PNG ou WebP</div><img class="media-preview" src="" alt="" data-cover-preview hidden><?php endif; ?>
          <div class="upload"><input type="file" name="cover" accept="image/jpeg,image/png,image/webp" data-cover-input <?= $editing['image'] ? '' : 'required' ?>><p class="help">Recomendado: 1200 × 1200 px, até 6 MB.</p></div>
          <p class="help">Prévia da foto. A peça ficará em rascunho até ter descrição e preço real.</p>
          <div class="piece-preview"><strong data-live-title><?= admin_escape($editing['title'] ?: 'Nome da peça') ?></strong><span data-live-category><?= admin_escape($categoryLabels[$editing['category']] ?? 'Categoria') ?></span></div>
        </aside></div>
        <div class="editor-actions"><a class="btn btn-secondary" href="./">Cancelar</a><button class="btn btn-primary" type="submit"><?= $editing['id'] ? 'Salvar alterações' : 'Salvar rascunho' ?></button><a class="btn btn-secondary" href="?new=1#editor">Cadastrar próxima peça</a></div>
      </form>
    </section>
    <?php endif; ?>
    <section class="taxonomy-section" id="taxonomia"><h2>Categorias e subcategorias</h2><p>Renomear mantém o identificador e atualiza os filtros. Para desativar uma categoria usada no site, oculte seus produtos antes.</p><form method="post" class="taxonomy-add"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_add"><label>Nova categoria <input class="input" name="name" required maxlength="60"></label><button class="btn btn-secondary" type="submit">Adicionar</button></form><?php foreach ($categories as $category): ?><div class="taxonomy-card"><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_edit"><input type="hidden" name="id" value="<?= admin_escape($category['id']) ?>"><label>Categoria <input class="input" name="name" value="<?= admin_escape($category['name']) ?>" required maxlength="60"></label><label><input type="checkbox" name="active" value="1" <?= $category['active'] ? 'checked' : '' ?>> Ativa</label><button class="btn btn-secondary" type="submit">Salvar</button></form><?php foreach ($category['subcategories'] as $sub): ?><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_edit"><input type="hidden" name="parent" value="<?= admin_escape($category['id']) ?>"><input type="hidden" name="id" value="<?= admin_escape($sub['id']) ?>"><label>Subcategoria <input class="input" name="name" value="<?= admin_escape($sub['name']) ?>" required maxlength="60"></label><label><input type="checkbox" name="active" value="1" <?= $sub['active'] ? 'checked' : '' ?>> Ativa</label><button class="btn btn-secondary" type="submit">Salvar</button></form><?php endforeach; ?><form method="post"><input type="hidden" name="csrf" value="<?= admin_escape($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="taxonomy_add"><input type="hidden" name="parent" value="<?= admin_escape($category['id']) ?>"><label>Nova subcategoria <input class="input" name="name" required maxlength="60"></label><button class="btn btn-secondary" type="submit">Adicionar</button></form></div><?php endforeach; ?></section>
  </main>
</div>
<script type="application/json" id="taxonomy-data"><?= json_encode($categories, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script><script type="application/json" id="editing-subcategory"><?= json_encode($editing['subcategory_id'] ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script><script src="gestao.js" defer></script>
</body></html>
