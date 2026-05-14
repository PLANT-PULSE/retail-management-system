<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
shop_require_login();

$customerId = (int) shop_current_user()['customer_id'];
$viewId = (int) ($_GET['view'] ?? 0);

$ordersStatement = db()->prepare(
    'SELECT *
     FROM orders
     WHERE customer_id = :customer_id
     ORDER BY created_at DESC'
);
$ordersStatement->execute(['customer_id' => $customerId]);
$orders = $ordersStatement->fetchAll();

$orderDetails = null;
$orderItems = [];
if ($viewId > 0) {
    $detailStatement = db()->prepare(
        'SELECT *
         FROM orders
         WHERE id = :id AND customer_id = :customer_id
         LIMIT 1'
    );
    $detailStatement->execute([
        'id' => $viewId,
        'customer_id' => $customerId,
    ]);
    $orderDetails = $detailStatement->fetch();

    if ($orderDetails) {
        $itemsStatement = db()->prepare(
            'SELECT oi.*, p.name AS product_name, p.barcode
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = :order_id'
        );
        $itemsStatement->execute(['order_id' => $viewId]);
        $orderItems = $itemsStatement->fetchAll();
    }
}

$shopPageTitle = 'My Orders';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-section-header">
    <div>
        <span class="eyebrow">Order History</span>
        <h1>Track your online supermarket orders.</h1>
    </div>
</section>

<section class="store-layout">
    <div class="store-main-panel">
        <div class="table-card">
            <div class="section-header">
                <h2>Your Orders</h2>
            </div>
            <?php if ($orders): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Order</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><?= e($order['order_number']) ?></td>
                                <td><?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></td>
                                <td><span class="badge <?= e(order_status_badge_class($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                                <td><?= e(format_currency((float) $order['total_amount'])) ?></td>
                                <td>
                                    <a class="button button-secondary" href="<?= e(base_url('shop/orders.php?view=' . $order['id'])) ?>">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">You have not placed any online orders yet.</div>
            <?php endif; ?>
        </div>
    </div>
    <aside class="store-side-panel">
        <?php if ($orderDetails): ?>
            <div class="panel">
                <div class="section-header">
                    <h2><?= e($orderDetails['order_number']) ?></h2>
                </div>
                <p><strong>Status:</strong> <span class="badge <?= e(order_status_badge_class($orderDetails['status'])) ?>"><?= e(ucfirst($orderDetails['status'])) ?></span></p>
                <p><strong>Payment:</strong> <?= e(ucwords(str_replace('_', ' ', $orderDetails['payment_method']))) ?></p>
                <p><strong>Delivery Address:</strong> <?= e($orderDetails['delivery_address']) ?></p>
                <?php if ($orderDetails['order_notes']): ?>
                    <p><strong>Notes:</strong> <?= e($orderDetails['order_notes']) ?></p>
                <?php endif; ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Item</th>
                            <th>Qty</th>
                            <th>Total</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orderItems as $item): ?>
                            <tr>
                                <td><?= e($item['product_name']) ?></td>
                                <td><?= (int) $item['quantity'] ?></td>
                                <td><?= e(format_currency((float) $item['total'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="panel">
                <p class="muted">Select an order to view its details.</p>
            </div>
        <?php endif; ?>
    </aside>
</section>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
