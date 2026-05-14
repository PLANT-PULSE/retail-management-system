<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

function shop_current_user(): ?array
{
    return $_SESSION['shop_user'] ?? null;
}

function shop_store_session(array $account): void
{
    session_regenerate_id(true);
    unset($account['password']);
    $_SESSION['shop_user'] = $account;
}

function shop_attempt_login(string $email, string $password): bool
{
    $statement = db()->prepare(
        'SELECT ca.id AS account_id, ca.customer_id, ca.email, ca.password, ca.default_address,
                c.name, c.phone, c.loyalty_points
         FROM customer_accounts ca
         INNER JOIN customers c ON c.id = ca.customer_id
         WHERE ca.email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $account = $statement->fetch();

    if (!$account || !password_verify($password, $account['password'])) {
        return false;
    }

    shop_store_session($account);

    return true;
}

function shop_logout_user(): void
{
    unset($_SESSION['shop_user']);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function shop_require_login(): void
{
    if (!shop_current_user()) {
        set_flash('error', 'Please log in to continue shopping.');
        redirect('shop/login.php');
    }
}

function shop_load_account_by_customer_id(int $customerId): ?array
{
    $statement = db()->prepare(
        'SELECT ca.id AS account_id, ca.customer_id, ca.email, ca.default_address,
                c.name, c.phone, c.loyalty_points
         FROM customer_accounts ca
         INNER JOIN customers c ON c.id = ca.customer_id
         WHERE ca.customer_id = :customer_id
         LIMIT 1'
    );
    $statement->execute(['customer_id' => $customerId]);

    return $statement->fetch() ?: null;
}

function shop_register_customer(string $name, string $email, string $phone, string $password, ?string $defaultAddress = null): int
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $existingAccountStatement = $pdo->prepare('SELECT id FROM customer_accounts WHERE email = :email LIMIT 1');
        $existingAccountStatement->execute(['email' => $email]);
        if ($existingAccountStatement->fetch()) {
            throw new RuntimeException('That email address is already registered.');
        }

        $customerStatement = $pdo->prepare(
            'SELECT c.id
             FROM customers c
             LEFT JOIN customer_accounts ca ON ca.customer_id = c.id
             WHERE c.email = :email AND ca.id IS NULL
             ORDER BY c.id ASC
             LIMIT 1'
        );
        $customerStatement->execute(['email' => $email]);
        $customer = $customerStatement->fetch();

        if ($customer) {
            $customerId = (int) $customer['id'];
            $updateCustomer = $pdo->prepare(
                'UPDATE customers
                 SET name = :name, phone = :phone, email = :email
                 WHERE id = :id'
            );
            $updateCustomer->execute([
                'name' => $name,
                'phone' => $phone ?: null,
                'email' => $email,
                'id' => $customerId,
            ]);
        } else {
            $insertCustomer = $pdo->prepare(
                'INSERT INTO customers (name, phone, email)
                 VALUES (:name, :phone, :email)'
            );
            $insertCustomer->execute([
                'name' => $name,
                'phone' => $phone ?: null,
                'email' => $email,
            ]);
            $customerId = (int) $pdo->lastInsertId();
        }

        $insertAccount = $pdo->prepare(
            'INSERT INTO customer_accounts (customer_id, email, password, default_address)
             VALUES (:customer_id, :email, :password, :default_address)'
        );
        $insertAccount->execute([
            'customer_id' => $customerId,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'default_address' => $defaultAddress ?: null,
        ]);

        $pdo->commit();

        return $customerId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

function shop_raw_cart(): array
{
    $cart = $_SESSION['shop_cart'] ?? [];

    return is_array($cart) ? $cart : [];
}

function shop_save_cart(array $cart): void
{
    $normalized = [];

    foreach ($cart as $productId => $quantity) {
        $productId = (int) $productId;
        $quantity = (int) $quantity;

        if ($productId > 0 && $quantity > 0) {
            $normalized[$productId] = $quantity;
        }
    }

    if ($normalized === []) {
        unset($_SESSION['shop_cart']);
        return;
    }

    $_SESSION['shop_cart'] = $normalized;
}

function shop_add_to_cart(int $productId, int $quantity = 1): void
{
    $cart = shop_raw_cart();
    $cart[$productId] = ($cart[$productId] ?? 0) + max(1, $quantity);
    shop_save_cart($cart);
}

function shop_update_cart_item(int $productId, int $quantity): void
{
    $cart = shop_raw_cart();

    if ($quantity <= 0) {
        unset($cart[$productId]);
    } else {
        $cart[$productId] = $quantity;
    }

    shop_save_cart($cart);
}

function shop_remove_from_cart(int $productId): void
{
    $cart = shop_raw_cart();
    unset($cart[$productId]);
    shop_save_cart($cart);
}

function shop_clear_cart(): void
{
    unset($_SESSION['shop_cart']);
}

function shop_cart_summary(): array
{
    $cart = shop_raw_cart();

    if ($cart === []) {
        return [
            'items' => [],
            'count' => 0,
            'subtotal' => 0.0,
        ];
    }

    $productIds = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $statement = db()->prepare(
        "SELECT p.id, p.name, p.barcode, p.selling_price, p.quantity, p.image, c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.id IN ($placeholders)"
    );
    $statement->execute($productIds);

    $products = [];
    foreach ($statement->fetchAll() as $product) {
        $products[(int) $product['id']] = $product;
    }

    $items = [];
    $count = 0;
    $subtotal = 0.0;
    $normalizedCart = [];

    foreach ($productIds as $productId) {
        if (!isset($products[$productId])) {
            continue;
        }

        $product = $products[$productId];
        $available = max(0, (int) $product['quantity']);
        if ($available <= 0) {
            continue;
        }

        $requested = max(1, (int) ($cart[$productId] ?? 1));
        $quantity = min($requested, $available);
        $normalizedCart[$productId] = $quantity;

        $lineTotal = (float) $product['selling_price'] * $quantity;
        $items[] = [
            'id' => $productId,
            'name' => $product['name'],
            'barcode' => $product['barcode'],
            'category_name' => $product['category_name'],
            'image' => $product['image'],
            'price' => (float) $product['selling_price'],
            'available' => $available,
            'quantity' => $quantity,
            'total' => $lineTotal,
        ];

        $count += $quantity;
        $subtotal += $lineTotal;
    }

    shop_save_cart($normalizedCart);

    return [
        'items' => $items,
        'count' => $count,
        'subtotal' => $subtotal,
    ];
}

function shop_cart_count(): int
{
    return shop_cart_summary()['count'];
}

function generate_order_number(): string
{
    return 'ORD-' . date('YmdHis') . '-' . random_int(1000, 9999);
}

function order_status_badge_class(string $status): string
{
    return match ($status) {
        'completed' => 'success',
        'cancelled' => 'danger',
        'processing' => 'warning',
        default => '',
    };
}
