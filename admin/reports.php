<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-6 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

$summaryStatement = db()->prepare(
    'SELECT COALESCE(SUM(total_amount), 0) AS sales_total, COUNT(*) AS transactions
     FROM sales
     WHERE DATE(created_at) BETWEEN :start_date AND :end_date'
);
$summaryStatement->execute([
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$summary = $summaryStatement->fetch() ?: ['sales_total' => 0, 'transactions' => 0];

$profitStatement = db()->prepare(
    'SELECT COALESCE(SUM((si.price - p.cost_price) * si.quantity), 0) AS profit_estimate
     FROM sale_items si
     INNER JOIN sales s ON s.id = si.sale_id
     INNER JOIN products p ON p.id = si.product_id
     WHERE DATE(s.created_at) BETWEEN :start_date AND :end_date'
);
$profitStatement->execute([
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$profitEstimate = (float) ($profitStatement->fetchColumn() ?: 0);

$dailySalesStatement = db()->prepare(
    'SELECT DATE(created_at) AS sale_date, SUM(total_amount) AS total, COUNT(*) AS transactions
     FROM sales
     WHERE DATE(created_at) BETWEEN :start_date AND :end_date
     GROUP BY DATE(created_at)
     ORDER BY sale_date DESC'
);
$dailySalesStatement->execute([
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$dailySales = $dailySalesStatement->fetchAll();

$bestSellingStatement = db()->prepare(
    'SELECT p.name, SUM(si.quantity) AS units_sold, SUM(si.total) AS revenue
     FROM sale_items si
     INNER JOIN sales s ON s.id = si.sale_id
     INNER JOIN products p ON p.id = si.product_id
     WHERE DATE(s.created_at) BETWEEN :start_date AND :end_date
     GROUP BY p.id, p.name
     ORDER BY units_sold DESC
     LIMIT 10'
);
$bestSellingStatement->execute([
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$bestSelling = $bestSellingStatement->fetchAll();

$lowStockProducts = db()->query(
    'SELECT name, barcode, quantity, low_stock_threshold
     FROM products
     WHERE quantity <= low_stock_threshold
     ORDER BY quantity ASC'
)->fetchAll();

$pageTitle = 'Reports';
$activeMenu = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
    <div class="section-header">
        <h2>Report Filters</h2>
    </div>
    <form method="get" class="grid-3">
        <label>
            <span>Start Date</span>
            <input type="date" name="start_date" value="<?= e($startDate) ?>">
        </label>
        <label>
            <span>End Date</span>
            <input type="date" name="end_date" value="<?= e($endDate) ?>">
        </label>
        <label>
            <span>&nbsp;</span>
            <button class="button button-primary" type="submit">Run Report</button>
        </label>
    </form>
</section>

<section class="stats-grid">
    <div class="stats-card">
        <span>Total Sales</span>
        <strong><?= e(format_currency((float) $summary['sales_total'])) ?></strong>
    </div>
    <div class="stats-card">
        <span>Transactions</span>
        <strong><?= (int) $summary['transactions'] ?></strong>
    </div>
    <div class="stats-card">
        <span>Profit Estimate</span>
        <strong><?= e(format_currency($profitEstimate)) ?></strong>
    </div>
    <div class="stats-card">
        <span>Low Stock Products</span>
        <strong><?= count($lowStockProducts) ?></strong>
    </div>
</section>

<section class="grid-2">
    <div class="table-card">
        <div class="section-header">
            <h2>Daily Sales</h2>
        </div>
        <?php if ($dailySales): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Date</th>
                        <th>Transactions</th>
                        <th>Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($dailySales as $day): ?>
                        <tr>
                            <td><?= e($day['sale_date']) ?></td>
                            <td><?= (int) $day['transactions'] ?></td>
                            <td><?= e(format_currency((float) $day['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">No daily sales data for the selected range.</div>
        <?php endif; ?>
    </div>

    <div class="table-card">
        <div class="section-header">
            <h2>Best-Selling Products</h2>
        </div>
        <?php if ($bestSelling): ?>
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
                    <?php foreach ($bestSelling as $product): ?>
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
            <div class="empty-state">No product sales data for the selected range.</div>
        <?php endif; ?>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Low Stock Report</h2>
    </div>
    <?php if ($lowStockProducts): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Product</th>
                    <th>Barcode</th>
                    <th>Current Stock</th>
                    <th>Threshold</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($lowStockProducts as $product): ?>
                    <tr>
                        <td><?= e($product['name']) ?></td>
                        <td><code><?= e($product['barcode']) ?></code></td>
                        <td><?= (int) $product['quantity'] ?></td>
                        <td><?= (int) $product['low_stock_threshold'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No low stock products at the moment.</div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
