<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
shop_require_login();

$shopUser = shop_current_user();
$cart = shop_cart_summary();

if ($cart['items'] === []) {
    set_flash('error', 'Your cart is empty.');
    redirect('shop/cart.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['delivery_address'] ?? '');
    $notes = trim($_POST['order_notes'] ?? '');
    $paymentMethod = $_POST['payment_method'] ?? 'cash_on_delivery';

    try {
        if ($name === '' || $phone === '' || $address === '') {
            throw new RuntimeException('Name, phone, and delivery address are required.');
        }

        if (!in_array($paymentMethod, ['cash_on_delivery', 'mobile_money', 'card'], true)) {
            throw new RuntimeException('Invalid payment method.');
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $currentCart = shop_cart_summary();
            if ($currentCart['items'] === []) {
                throw new RuntimeException('Your cart became empty before checkout. Please review it again.');
            }

            $customerUpdateStatement = $pdo->prepare(
                'UPDATE customers
                 SET name = :name, phone = :phone
                 WHERE id = :id'
            );
            $customerUpdateStatement->execute([
                'name' => $name,
                'phone' => $phone,
                'id' => (int) $shopUser['customer_id'],
            ]);

            $accountUpdateStatement = $pdo->prepare(
                'UPDATE customer_accounts
                 SET default_address = :default_address
                 WHERE customer_id = :customer_id'
            );
            $accountUpdateStatement->execute([
                'default_address' => $address,
                'customer_id' => (int) $shopUser['customer_id'],
            ]);

            $orderNumber = generate_order_number();
            $subtotal = $currentCart['subtotal'];
            $deliveryFee = 0.0;
            $totalAmount = $subtotal + $deliveryFee;

            $orderStatement = $pdo->prepare(
                'INSERT INTO orders
                 (order_number, customer_id, status, subtotal, delivery_fee, total_amount, payment_method,
                  customer_name, customer_phone, customer_email, delivery_address, order_notes)
                 VALUES
                 (:order_number, :customer_id, :status, :subtotal, :delivery_fee, :total_amount, :payment_method,
                  :customer_name, :customer_phone, :customer_email, :delivery_address, :order_notes)'
            );
            $orderStatement->execute([
                'order_number' => $orderNumber,
                'customer_id' => (int) $shopUser['customer_id'],
                'status' => 'pending',
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'customer_email' => $shopUser['email'],
                'delivery_address' => $address,
                'order_notes' => $notes ?: null,
            ]);

            $orderId = (int) $pdo->lastInsertId();

            $productStatement = $pdo->prepare(
                'SELECT id, name, quantity
                 FROM products
                 WHERE id = :id
                 LIMIT 1
                 FOR UPDATE'
            );
            $itemStatement = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, quantity, price, total)
                 VALUES (:order_id, :product_id, :quantity, :price, :total)'
            );
            $stockUpdateStatement = $pdo->prepare(
                'UPDATE products
                 SET quantity = quantity - :quantity
                 WHERE id = :id AND quantity >= :quantity'
            );

            foreach ($currentCart['items'] as $item) {
                $productStatement->execute(['id' => $item['id']]);
                $product = $productStatement->fetch();

                if (!$product || (int) $product['quantity'] < (int) $item['quantity']) {
                    throw new RuntimeException('Stock changed for ' . $item['name'] . '. Please review your cart again.');
                }

                $itemStatement->execute([
                    'order_id' => $orderId,
                    'product_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'total' => $item['total'],
                ]);

                $stockUpdateStatement->execute([
                    'quantity' => $item['quantity'],
                    'id' => $item['id'],
                ]);

                if ($stockUpdateStatement->rowCount() !== 1) {
                    throw new RuntimeException('Unable to reserve stock for ' . $item['name'] . '.');
                }

                record_inventory_log(
                    (int) $item['id'],
                    'stock_out',
                    (int) $item['quantity'],
                    'Online order ' . $orderNumber,
                    null
                );
            }

            $loyaltyStatement = $pdo->prepare(
                'UPDATE customers SET loyalty_points = loyalty_points + :points WHERE id = :id'
            );
            $loyaltyStatement->execute([
                'points' => (int) floor($totalAmount / 10),
                'id' => (int) $shopUser['customer_id'],
            ]);

            $pdo->commit();
            shop_clear_cart();

            $updatedAccount = shop_load_account_by_customer_id((int) $shopUser['customer_id']);
            if ($updatedAccount) {
                $_SESSION['shop_user'] = $updatedAccount;
            }

            set_flash('success', 'Order placed successfully.');
            redirect('shop/order_success.php?id=' . $orderId);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    } catch (Throwable $exception) {
        set_flash('error', $exception->getMessage());
        redirect('shop/checkout.php');
    }
}

$account = shop_load_account_by_customer_id((int) $shopUser['customer_id']) ?: $shopUser;
$shopPageTitle = 'Checkout';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-section-header">
    <div>
        <span class="eyebrow">Checkout</span>
        <h1>Confirm delivery details and place your order.</h1>
    </div>
</section>

<section class="store-layout">
    <div class="store-main-panel">
        <form method="post" class="panel stack-form">
            <div class="grid-2">
                <label>
                    <span>Full Name</span>
                    <input type="text" name="name" value="<?= e($account['name'] ?? '') ?>" required>
                </label>
                <label>
                    <span>Phone</span>
                    <input type="text" name="phone" value="<?= e($account['phone'] ?? '') ?>" required>
                </label>
            </div>
            <label>
                <span>Email</span>
                <input type="email" value="<?= e($account['email'] ?? '') ?>" readonly>
            </label>
            <label>
                <span>Delivery Address</span>
                <textarea name="delivery_address" required><?= e($account['default_address'] ?? '') ?></textarea>
            </label>
            <label>
                <span>Payment Method</span>
                <select name="payment_method" required>
                    <option value="cash_on_delivery">Cash on Delivery</option>
                    <option value="mobile_money">Mobile Money</option>
                    <option value="card">Card</option>
                </select>
            </label>
            <label>
                <span>Order Notes</span>
                <textarea name="order_notes" placeholder="Optional instructions for delivery or pickup."></textarea>
            </label>
            <button class="button button-primary" type="submit">Place Order</button>
        </form>
    </div>
    <aside class="store-side-panel">
        <div class="totals-box">
            <div class="totals-row">
                <span>Items</span>
                <strong><?= (int) $cart['count'] ?></strong>
            </div>
            <div class="totals-row">
                <span>Subtotal</span>
                <strong><?= e(format_currency($cart['subtotal'])) ?></strong>
            </div>
            <div class="totals-row">
                <span>Delivery</span>
                <strong><?= e(format_currency(0.0)) ?></strong>
            </div>
            <div class="totals-row total">
                <span>Total</span>
                <strong><?= e(format_currency($cart['subtotal'])) ?></strong>
            </div>
        </div>
    </aside>
</section>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
