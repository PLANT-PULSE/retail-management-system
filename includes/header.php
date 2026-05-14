<?php
declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
$activeMenu = $activeMenu ?? '';
$user = current_user();
$flash = get_flash();

$menu = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'path' => 'admin/dashboard.php', 'roles' => ['admin']],
    ['key' => 'products', 'label' => 'Products', 'path' => 'admin/products.php', 'roles' => ['admin']],
    ['key' => 'categories', 'label' => 'Categories', 'path' => 'admin/categories.php', 'roles' => ['admin']],
    ['key' => 'inventory', 'label' => 'Inventory', 'path' => 'inventory/index.php', 'roles' => ['admin', 'storekeeper']],
    ['key' => 'pos', 'label' => 'POS', 'path' => 'cashier/pos.php', 'roles' => ['admin', 'cashier']],
    ['key' => 'sales', 'label' => 'Sales', 'path' => 'admin/sales.php', 'roles' => ['admin']],
    ['key' => 'orders', 'label' => 'Online Orders', 'path' => 'admin/orders.php', 'roles' => ['admin']],
    ['key' => 'customers', 'label' => 'Customers', 'path' => 'admin/customers.php', 'roles' => ['admin']],
    ['key' => 'users', 'label' => 'Users', 'path' => 'admin/users.php', 'roles' => ['admin']],
    ['key' => 'reports', 'label' => 'Reports', 'path' => 'admin/reports.php', 'roles' => ['admin']],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/styles.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-mark">M</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <p>Supermarket System</p>
            </div>
        </div>
        <nav class="nav-list">
            <?php foreach ($menu as $item): ?>
                <?php if ($user && in_array($user['role'], $item['roles'], true)): ?>
                    <a class="nav-link <?= $activeMenu === $item['key'] ? 'active' : '' ?>" href="<?= e(base_url($item['path'])) ?>">
                        <?= e($item['label']) ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
            <a class="nav-link" href="<?= e(base_url('logout.php')) ?>">Logout</a>
        </nav>
    </aside>
    <div class="content-shell">
        <header class="topbar">
            <button class="menu-toggle" type="button" data-toggle-sidebar>Menu</button>
            <div>
                <h1><?= e($pageTitle) ?></h1>
                <p><?= e($user['name'] ?? '') ?> (<?= e(ucfirst($user['role'] ?? 'guest')) ?>)</p>
            </div>
        </header>

        <?php if ($flash): ?>
            <div class="flash flash-<?= e($flash['type']) ?>" data-flash-message>
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <main class="page-content">
