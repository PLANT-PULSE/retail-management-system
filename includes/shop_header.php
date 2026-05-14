<?php
declare(strict_types=1);

$shopPageTitle = $shopPageTitle ?? 'Online Store';
$shopUser = shop_current_user();
$shopCart = shop_cart_summary();
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($shopPageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/styles.css')) ?>">
</head>
<body class="store-body">
<header class="store-header">
    <div class="store-nav">
        <a class="store-brand" href="<?= e(base_url('shop/index.php')) ?>">
            <span class="store-brand-mark">M</span>
            <span>
                <strong><?= e(APP_NAME) ?> Store</strong>
                <small>Order online and track your items</small>
            </span>
        </a>
        <nav class="store-links">
            <a href="<?= e(base_url('shop/index.php')) ?>">Shop</a>
            <a href="<?= e(base_url('shop/cart.php')) ?>">Cart <span class="badge"><?= $shopCart['count'] ?></span></a>
            <?php if ($shopUser): ?>
                <a href="<?= e(base_url('shop/orders.php')) ?>">My Orders</a>
                <span class="store-user-chip"><?= e($shopUser['name']) ?></span>
                <a href="<?= e(base_url('shop/logout.php')) ?>">Logout</a>
            <?php else: ?>
                <a href="<?= e(base_url('shop/login.php')) ?>">Login</a>
                <a class="store-link-cta" href="<?= e(base_url('shop/register.php')) ?>">Create Account</a>
            <?php endif; ?>
            <a href="<?= e(base_url('index.php')) ?>">Staff Portal</a>
        </nav>
    </div>
</header>

<main class="store-shell">
    <?php if ($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
