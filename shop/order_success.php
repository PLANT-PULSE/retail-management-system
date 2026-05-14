<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
shop_require_login();

$orderId = (int) ($_GET['id'] ?? 0);
$statement = db()->prepare(
    'SELECT *
     FROM orders
     WHERE id = :id AND customer_id = :customer_id
     LIMIT 1'
);
$statement->execute([
    'id' => $orderId,
    'customer_id' => (int) shop_current_user()['customer_id'],
]);
$order = $statement->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect('shop/orders.php');
}

$shopPageTitle = 'Order Placed';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-success-card">
    <span class="eyebrow">Order Confirmed</span>
    <h1>Your online order has been placed.</h1>
    <p>Order number: <strong><?= e($order['order_number']) ?></strong></p>
    <p>Status: <span class="badge <?= e(order_status_badge_class($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></p>
    <p>Total: <strong><?= e(format_currency((float) $order['total_amount'])) ?></strong></p>
    <div class="toolbar">
        <a class="button button-primary" href="<?= e(base_url('shop/orders.php?view=' . $order['id'])) ?>">View order</a>
        <a class="button button-secondary" href="<?= e(base_url('shop/index.php')) ?>">Continue shopping</a>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
