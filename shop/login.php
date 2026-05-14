<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (shop_current_user()) {
    redirect('shop/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (shop_attempt_login($email, $password)) {
        set_flash('success', 'Welcome back. Your cart is ready.');
        redirect('shop/index.php');
    }

    set_flash('error', 'Invalid email or password.');
    redirect('shop/login.php');
}

$shopPageTitle = 'Customer Login';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-auth-layout">
    <div class="auth-panel">
        <span class="eyebrow">Customer Login</span>
        <h1>Sign in to complete your online order.</h1>
        <p class="muted">Use your shopper account to check out and view order history.</p>
    </div>
    <div class="auth-panel">
        <form method="post" class="stack-form">
            <label>
                <span>Email</span>
                <input type="email" name="email" required>
            </label>
            <label>
                <span>Password</span>
                <input type="password" name="password" required>
            </label>
            <button class="button button-primary" type="submit">Login</button>
            <a class="button button-secondary" href="<?= e(base_url('shop/register.php')) ?>">Create an account</a>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
