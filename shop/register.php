<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (shop_current_user()) {
    redirect('shop/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $defaultAddress = trim($_POST['default_address'] ?? '');

    try {
        if ($name === '' || $email === '' || $phone === '') {
            throw new RuntimeException('Name, email, and phone are required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please enter a valid email address.');
        }

        if (strlen($password) < 6) {
            throw new RuntimeException('Password must be at least 6 characters long.');
        }

        if ($password !== $confirmPassword) {
            throw new RuntimeException('Password confirmation does not match.');
        }

        $customerId = shop_register_customer($name, $email, $phone, $password, $defaultAddress ?: null);
        $account = shop_load_account_by_customer_id($customerId);

        if (!$account) {
            throw new RuntimeException('Account creation finished but login data could not be loaded.');
        }

        shop_store_session($account);
        set_flash('success', 'Account created successfully. You can now place orders online.');
        redirect('shop/index.php');
    } catch (Throwable $exception) {
        set_flash('error', user_facing_error($exception, 'That email address is already registered.'));
        redirect('shop/register.php');
    }
}

$shopPageTitle = 'Create Account';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-auth-layout">
    <div class="auth-panel">
        <span class="eyebrow">New Customer</span>
        <h1>Create your shopper account.</h1>
        <p class="muted">Once your account is ready, you can order online and track your order history from one place.</p>
    </div>
    <div class="auth-panel">
        <form method="post" class="stack-form">
            <label>
                <span>Full Name</span>
                <input type="text" name="name" required>
            </label>
            <label>
                <span>Email</span>
                <input type="email" name="email" required>
            </label>
            <label>
                <span>Phone</span>
                <input type="text" name="phone" required>
            </label>
            <label>
                <span>Default Address</span>
                <textarea name="default_address" placeholder="Optional for now, but you can save it for faster checkout."></textarea>
            </label>
            <div class="grid-2">
                <label>
                    <span>Password</span>
                    <input type="password" name="password" required>
                </label>
                <label>
                    <span>Confirm Password</span>
                    <input type="password" name="confirm_password" required>
                </label>
            </div>
            <button class="button button-primary" type="submit">Create Account</button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
