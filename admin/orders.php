<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'pending';

        if (!in_array($newStatus, ['pending', 'processing', 'completed', 'cancelled'], true)) {
            throw new RuntimeException('Invalid order status.');
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $orderStatement = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1 FOR UPDATE');
            $orderStatement->execute(['id' => $orderId]);
            $order = $orderStatement->fetch();

            if (!$order) {
                throw new RuntimeException('Order not found.');
            }

            $currentStatus = $order['status'];
            if ($currentStatus !== $newStatus) {
                $itemsStatement = $pdo->prepare(
                    'SELECT oi.*, p.name AS product_name
                     FROM order_items oi
                     INNER JOIN products p ON p.id = oi.product_id
                     WHERE oi.order_id = :order_id'
                );
                $itemsStatement->execute(['order_id' => $orderId]);
                $items = $itemsStatement->fetchAll();

                $productLockStatement = $pdo->prepare(
                    'SELECT id, quantity, name
                     FROM products
                     WHERE id = :id
                     LIMIT 1
                     FOR UPDATE'
                );
                $stockInStatement = $pdo->prepare('UPDATE products SET quantity = quantity + :quantity WHERE id = :id');
                $stockOutStatement = $pdo->prepare(
                    'UPDATE products
                     SET quantity = quantity - :quantity
                     WHERE id = :id AND quantity >= :quantity'
                );

                if ($currentStatus !== 'cancelled' && $newStatus === 'cancelled') {
                    foreach ($items as $item) {
                        $stockInStatement->execute([
                            'quantity' => $item['quantity'],
                            'id' => $item['product_id'],
                        ]);
                        record_inventory_log(
                            (int) $item['product_id'],
                            'stock_in',
                            (int) $item['quantity'],
                            'Online order ' . $order['order_number'] . ' cancelled',
                            (int) current_user()['id']
                        );
                    }
                }

                if ($currentStatus === 'cancelled' && $newStatus !== 'cancelled') {
                    foreach ($items as $item) {
                        $productLockStatement->execute(['id' => $item['product_id']]);
                        $product = $productLockStatement->fetch();

                        if (!$product || (int) $product['quantity'] < (int) $item['quantity']) {
                            throw new RuntimeException('Not enough stock to reactivate ' . $item['product_name'] . '.');
                        }

                        $stockOutStatement->execute([
                            'quantity' => $item['quantity'],
                            'id' => $item['product_id'],
                        ]);

                        if ($stockOutStatement->rowCount() !== 1) {
                            throw new RuntimeException('Unable to reserve stock for ' . $item['product_name'] . '.');
                        }

                        record_inventory_log(
                            (int) $item['product_id'],
                            'stock_out',
                            (int) $item['quantity'],
                            'Online order ' . $order['order_number'] . ' reactivated',
                            (int) current_user()['id']
                        );
                    }
                }

                $updateStatement = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
                $updateStatement->execute([
                    'status' => $newStatus,
                    'id' => $orderId,
                ]);
            }

            $pdo->commit();
            set_flash('success', 'Order status updated.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    } catch (Throwable $exception) {
        set_flash('error', $exception->getMessage());
    }

    redirect('admin/orders.php');
}

$statusFilter = $_GET['status'] ?? '';
$viewId = (int) ($_GET['view'] ?? 0);

$sql = 'SELECT o.*, COUNT(oi.id) AS item_count
        FROM orders o
        LEFT JOIN order_items oi ON oi.order_id = o.id';
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, ['pending', 'processing', 'completed', 'cancelled'], true)) {
    $sql .= ' WHERE o.status = :status';
    $params['status'] = $statusFilter;
}

$sql .= ' GROUP BY o.id, o.order_number, o.customer_id, o.status, o.subtotal, o.delivery_fee, o.total_amount,
                 o.payment_method, o.customer_name, o.customer_phone, o.customer_email, o.delivery_address,
                 o.order_notes, o.created_at, o.updated_at
          ORDER BY o.created_at DESC';

$ordersStatement = db()->prepare($sql);
$ordersStatement->execute($params);
$orders = $ordersStatement->fetchAll();

$orderDetails = null;
$orderItems = [];
if ($viewId > 0) {
    $detailStatement = db()->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
    $detailStatement->execute(['id' => $viewId]);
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

$pageTitle = 'Online Orders';
$activeMenu = 'orders';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
    <div class="section-header">
        <h2>Filter Orders</h2>
    </div>
    <form method="get" class="grid-3">
        <label>
            <span>Status</span>
            <select name="status">
                <option value="">All statuses</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="processing" <?= $statusFilter === 'processing' ? 'selected' : '' ?>>Processing</option>
                <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
        </label>
        <label>
            <span>&nbsp;</span>
            <button class="button button-primary" type="submit">Apply filter</button>
        </label>
    </form>
</section>

<section class="grid-2">
    <div class="table-card">
        <div class="section-header">
            <h2>Online Order Queue</h2>
        </div>
        <?php if ($orders): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th>Total</th>
                        <th>Items</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td>
                                <?= e($order['order_number']) ?><br>
                                <span class="muted"><?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></span>
                            </td>
                            <td>
                                <?= e($order['customer_name']) ?><br>
                                <span class="muted"><?= e($order['customer_phone']) ?></span>
                            </td>
                            <td><span class="badge <?= e(order_status_badge_class($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                            <td><?= e(format_currency((float) $order['total_amount'])) ?></td>
                            <td><?= (int) $order['item_count'] ?></td>
                            <td class="table-actions">
                                <a class="button button-secondary" href="<?= e(base_url('admin/orders.php?view=' . $order['id'])) ?>">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">No online orders found yet.</div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <?php if ($orderDetails): ?>
            <div class="section-header">
                <h2><?= e($orderDetails['order_number']) ?></h2>
            </div>
            <form method="post" class="stack-form">
                <input type="hidden" name="order_id" value="<?= (int) $orderDetails['id'] ?>">
                <label>
                    <span>Status</span>
                    <select name="status" required>
                        <option value="pending" <?= $orderDetails['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="processing" <?= $orderDetails['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                        <option value="completed" <?= $orderDetails['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="cancelled" <?= $orderDetails['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </label>
                <button class="button button-primary" type="submit">Update Status</button>
            </form>

            <div class="card">
                <p><strong>Customer:</strong> <?= e($orderDetails['customer_name']) ?></p>
                <p><strong>Email:</strong> <?= e($orderDetails['customer_email']) ?></p>
                <p><strong>Phone:</strong> <?= e($orderDetails['customer_phone']) ?></p>
                <p><strong>Address:</strong> <?= e($orderDetails['delivery_address']) ?></p>
                <p><strong>Payment:</strong> <?= e(ucwords(str_replace('_', ' ', $orderDetails['payment_method']))) ?></p>
                <?php if ($orderDetails['order_notes']): ?>
                    <p><strong>Notes:</strong> <?= e($orderDetails['order_notes']) ?></p>
                <?php endif; ?>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Barcode</th>
                        <th>Qty</th>
                        <th>Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($orderItems as $item): ?>
                        <tr>
                            <td><?= e($item['product_name']) ?></td>
                            <td><?= e($item['barcode']) ?></td>
                            <td><?= (int) $item['quantity'] ?></td>
                            <td><?= e(format_currency((float) $item['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">Select an online order to manage it.</div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
