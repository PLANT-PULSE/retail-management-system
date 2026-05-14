e<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['admin', 'storekeeper']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $action = $_POST['action'] ?? 'stock_in';
        $quantity = max(1, (int) ($_POST['quantity'] ?? 0));
        $reference = trim($_POST['reference_note'] ?? '');

        if (!in_array($action, ['stock_in', 'stock_out'], true)) {
            throw new RuntimeException('Invalid inventory action.');
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare('SELECT id, quantity FROM products WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $productId]);
            $product = $statement->fetch();

            if (!$product) {
                throw new RuntimeException('Selected product was not found.');
            }

            $currentQuantity = (int) $product['quantity'];
            if ($action === 'stock_out' && $currentQuantity < $quantity) {
                throw new RuntimeException('Not enough stock available for that stock out action.');
            }

            $newQuantity = $action === 'stock_in'
                ? $currentQuantity + $quantity
                : $currentQuantity - $quantity;

            $updateStatement = $pdo->prepare('UPDATE products SET quantity = :quantity WHERE id = :id');
            $updateStatement->execute([
                'quantity' => $newQuantity,
                'id' => $productId,
            ]);

            record_inventory_log($productId, $action, $quantity, $reference ?: 'Manual inventory update', (int) current_user()['id']);
            $pdo->commit();
            set_flash('success', 'Inventory updated successfully.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    } catch (Throwable $exception) {
        set_flash('error', $exception->getMessage());
    }

    redirect('inventory/index.php');
}

$products = db()->query(
    'SELECT p.id, p.name, p.barcode, p.quantity, p.low_stock_threshold, c.name AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     ORDER BY p.name ASC'
)->fetchAll();

$lowStockProducts = db()->query(
    'SELECT p.name, p.barcode, p.quantity, p.low_stock_threshold, c.name AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.quantity <= p.low_stock_threshold
     ORDER BY p.quantity ASC'
)->fetchAll();

$inventoryLogs = db()->query(
    'SELECT i.*, p.name AS product_name, p.barcode, u.name AS user_name
     FROM inventory_logs i
     INNER JOIN products p ON p.id = i.product_id
     LEFT JOIN users u ON u.id = i.user_id
     ORDER BY i.created_at DESC
     LIMIT 20'
)->fetchAll();

$pageTitle = 'Inventory';
$activeMenu = 'inventory';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2>Stock Movement</h2>
        </div>
        <form method="post" class="stack-form">
            <label>
                <span>Product</span>
                <select name="product_id" required>
                    <option value="">Select product</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?= (int) $product['id'] ?>">
                            <?= e($product['name']) ?> (<?= e($product['barcode']) ?>) - Stock: <?= (int) $product['quantity'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="grid-2">
                <label>
                    <span>Action</span>
                    <select name="action" required>
                        <option value="stock_in">Stock In</option>
                        <option value="stock_out">Stock Out</option>
                    </select>
                </label>
                <label>
                    <span>Quantity</span>
                    <input type="number" name="quantity" min="1" required>
                </label>
            </div>
            <label>
                <span>Reference Note</span>
                <textarea name="reference_note" placeholder="Supplier delivery, damaged goods, manual adjustment..."></textarea>
            </label>
            <button class="button button-primary" type="submit">Save Movement</button>
        </form>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Low Stock Alerts</h2>
        </div>
        <?php if ($lowStockProducts): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Barcode</th>
                        <th>Category</th>
                        <th>Stock</th>
                        <th>Threshold</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($lowStockProducts as $product): ?>
                        <tr>
                            <td><?= e($product['name']) ?></td>
                            <td><code><?= e($product['barcode']) ?></code></td>
                            <td><?= e($product['category_name']) ?></td>
                            <td><span class="badge warning"><?= (int) $product['quantity'] ?></span></td>
                            <td><?= (int) $product['low_stock_threshold'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">No low stock alerts right now.</div>
        <?php endif; ?>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Recent Inventory Activity</h2>
    </div>
    <?php if ($inventoryLogs): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th>Action</th>
                    <th>Quantity</th>
                    <th>User</th>
                    <th>Reference</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($inventoryLogs as $log): ?>
                    <tr>
                        <td><?= e(date('Y-m-d H:i', strtotime($log['created_at']))) ?></td>
                        <td><?= e($log['product_name']) ?> <br><span class="muted"><?= e($log['barcode']) ?></span></td>
                        <td><span class="badge <?= $log['action'] === 'stock_in' ? 'success' : 'warning' ?>"><?= e(str_replace('_', ' ', ucfirst($log['action']))) ?></span></td>
                        <td><?= (int) $log['quantity'] ?></td>
                        <td><?= e($log['user_name']) ?></td>
                        <td><?= e($log['reference_note']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No inventory actions yet.</div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
