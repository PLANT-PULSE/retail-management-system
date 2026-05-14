<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$stats = [
    'products' => (int) db()->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'users' => (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'low_stock' => (int) db()->query('SELECT COUNT(*) FROM products WHERE quantity <= low_stock_threshold')->fetchColumn(),
    'today_sales' => (float) (db()->query('SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE DATE(created_at) = CURDATE()')->fetchColumn() ?: 0),
    'pending_orders' => (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn(),
    'online_revenue' => (float) (db()->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status <> 'cancelled'")->fetchColumn() ?: 0),
    'stock_value' => (float) (db()->query('SELECT COALESCE(SUM(quantity * cost_price), 0) FROM products')->fetchColumn() ?: 0),
];

$recentSales = db()->query(
    'SELECT s.id, s.receipt_number, s.total_amount, s.payment_method, s.created_at, u.name AS cashier_name
     FROM sales s
     INNER JOIN users u ON u.id = s.cashier_id
     ORDER BY s.created_at DESC
     LIMIT 8'
)->fetchAll();

$topProducts = db()->query(
    'SELECT p.name, SUM(si.quantity) AS units_sold, SUM(si.total) AS revenue
     FROM sale_items si
     INNER JOIN products p ON p.id = si.product_id
     GROUP BY p.id, p.name
     ORDER BY units_sold DESC
     LIMIT 5'
)->fetchAll();

$recentOrders = db()->query(
    'SELECT id, order_number, customer_name, status, total_amount, created_at
     FROM orders
     ORDER BY created_at DESC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Admin Dashboard';
$activeMenu = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="stats-grid">
    <div class="stats-card">
        <span>Products</span>
        <strong><?= $stats['products'] ?></strong>
    </div>
    <div class="stats-card">
        <span>Staff Accounts</span>
        <strong><?= $stats['users'] ?></strong>
    </div>
    <div class="stats-card">
        <span>Low Stock Alerts</span>
        <strong><?= $stats['low_stock'] ?></strong>
    </div>
    <div class="stats-card">
        <span>Today's Sales</span>
        <strong><?= e(format_currency($stats['today_sales'])) ?></strong>
    </div>
    <div class="stats-card">
        <span>Pending Online Orders</span>
        <strong><?= $stats['pending_orders'] ?></strong>
    </div>
    <div class="stats-card">
        <span>Online Order Revenue</span>
        <strong><?= e(format_currency($stats['online_revenue'])) ?></strong>
    </div>
</section>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2>Business Snapshot</h2>
        </div>
        <div class="grid-2">
            <div class="card">
                <span class="muted">Inventory Cost Value</span>
                <h3><?= e(format_currency($stats['stock_value'])) ?></h3>
            </div>
            <div class="card">
                <span class="muted">Ready Modules</span>
                <h3>Auth, Inventory, POS, Reports, Storefront</h3>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Best Sellers</h2>
        </div>
        <?php if ($topProducts): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Units Sold</th>
                        <th>Revenue</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topProducts as $product): ?>
                        <tr>
                            <td><?= e($product['name']) ?></td>
                            <td><?= (int) $product['units_sold'] ?></td>
                            <td><?= e(format_currency((float) $product['revenue'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">Sales data will appear here after the first transactions are recorded.</div>
        <?php endif; ?>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Recent Sales</h2>
        <a class="button button-secondary" href="<?= e(base_url('admin/sales.php')) ?>">View all sales</a>
    </div>

    <?php if ($recentSales): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Receipt</th>
                    <th>Cashier</th>
                    <th>Payment</th>
                    <th>Total</th>
                    <th>Date</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentSales as $sale): ?>
                    <tr>
                        <td>
                            <a href="<?= e(base_url('receipts/receipt.php?id=' . $sale['id'])) ?>" target="_blank">
                                <?= e($sale['receipt_number']) ?>
                            </a>
                        </td>
                        <td><?= e($sale['cashier_name']) ?></td>
                        <td><?= e(ucfirst($sale['payment_method'])) ?></td>
                        <td><?= e(format_currency((float) $sale['total_amount'])) ?></td>
                        <td><?= e(date('Y-m-d H:i', strtotime($sale['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No sales recorded yet.</div>
    <?php endif; ?>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Recent Online Orders</h2>
        <a class="button button-secondary" href="<?= e(base_url('admin/orders.php')) ?>">Manage online orders</a>
    </div>

    <?php if ($recentOrders): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Total</th>
                    <th>Date</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td>
                            <a href="<?= e(base_url('admin/orders.php?view=' . $order['id'])) ?>">
                                <?= e($order['order_number']) ?>
                            </a>
                        </td>
                        <td><?= e($order['customer_name']) ?></td>
                        <td><span class="badge <?= e(order_status_badge_class($order['status'])) ?>"><?= e(ucfirst($order['status'])) ?></span></td>
                        <td><?= e(format_currency((float) $order['total_amount'])) ?></td>
                        <td><?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No online orders recorded yet.</div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
