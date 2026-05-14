<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect_by_role();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (attempt_login($email, $password)) {
        set_flash('success', 'Welcome back.');
        redirect_by_role();
    }

    set_flash('error', 'Invalid email or password.');
    redirect('index.php');
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/styles.css')) ?>">
</head>
<body class="login-body">
    <div class="login-card">
        <div class="login-intro">
            <span class="eyebrow">Market MVP</span>
            <h1>Supermarket Management System</h1>
            <p>Simple PHP, MySQL, HTML, CSS, and JavaScript starter for products, stock, POS, reporting, and linked online ordering.</p>
        </div>

        <?php if ($flash): ?>
            <div class="flash flash-<?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="stack-form">
            <label>
                <span>Email</span>
                <input type="email" name="email" placeholder="admin@market.test" required>
            </label>
            <label>
                <span>Password</span>
                <input type="password" name="password" placeholder="Enter password" required>
            </label>
            <button class="button button-primary" type="submit">Login</button>
        </form>

        <div class="toolbar">
            <a class="button button-secondary" href="<?= e(base_url('shop/index.php')) ?>">Shop Online</a>
        </div>

        <div class="demo-box">
            <strong>Demo accounts</strong>
            <p>Admin: <code>admin@market.test</code> / <code>admin123</code></p>
            <p>Cashier: <code>cashier@market.test</code> / <code>cashier123</code></p>
            <p>Store Keeper: <code>store@market.test</code> / <code>store123</code></p>
            <p>Customer storefront: create an account from the online shop.</p>
        </div>
    </div>
</body>
</html>
