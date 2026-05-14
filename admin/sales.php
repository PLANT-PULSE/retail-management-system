<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
$viewId = (int) ($_GET['view'] ?? 0);

$salesStatement = db()->prepare(
    'SELECT s.*, u.name AS cashier_name, c.name AS customer_name, COUNT(si.id) AS item_count
     FROM sales s
     INNER JOIN users u ON u.id = s.cashier_id
     LEFT JOIN customers c ON c.id = s.customer_id
     LEFT JOIN sale_items si ON si.sale_id = s.id
     WHERE DATE(s.created_at) BETWEEN :date_from AND :date_to
     GROUP BY s.id, s.receipt_number, s.cashier_id, s.customer_id, s.subtotal, s.discount, s.total_amount,
              s.amount_paid, s.change_amount, s.payment_method, s.created_at, u.name, c.name
     ORDER BY s.created_at DESC'
);
$salesStatement->execute([
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
]);
$sales = $salesStatement->fetchAll();

$summaryStatement = db()->prepare(
    'SELECT COALESCE(SUM(total_amount), 0) AS total_sales, COUNT(*) AS transactions
     FROM sales
     WHERE DATE(created_at) BETWEEN :date_from AND :date_to'
);
$summaryStatement->execute([
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
]);
$summary = $summaryStatement->fetch() ?: ['total_sales' => 0, 'transactions' => 0];

$saleDetails = null;
$saleItems = [];
if ($viewId > 0) {
    $detailStatement = db()->prepare(
        'SELECT s.*, u.name AS cashier_name, c.name AS customer_name
         FROM sales s
         INNER JOIN users u ON u.id = s.cashier_id
         LEFT JOIN customers c ON c.id = s.customer_id
         WHERE s.id = :id'
    );
    $detailStatement->execute(['id' => $viewId]);
    $saleDetails = $detailStatement->fetch();

    if ($saleDetails) {
        $itemsStatement = db()->prepare(
            'SELECT si.*, p.name AS product_name, p.barcode
             FROM sale_items si
             INNER JOIN products p ON p.id = si.product_id
             WHERE si.sale_id = :sale_id'
        );
        $itemsStatement->execute(['sale_id' => $viewId]);
        $saleItems = $itemsStatement->fetchAll();
    }
}

$pageTitle = 'Sales';
$activeMenu = 'sales';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
    <div class="section-header">
        <h2>Filter Sales</h2>
    </div>
    <form method="get" class="grid-3">
        <label>
            <span>From</span>
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>">
        </label>
        <label>
            <span>To</span>
            <input type="date" name="date_to" value="<?= e($dateTo) ?>">
        </label>
        <label>
            <span>&nbsp;</span>
            <button class="button button-primary" type="submit">Apply filter</button>
        </label>
    </form>
</section>

<section class="stats-grid">
    <div class="stats-card">
        <span>Total Sales</span>
        <strong><?= e(format_currency((float) $summary['total_sales'])) ?></strong>
    </div>
    <div class="stats-card">
        <span>Transactions</span>
        <strong><?= (int) $summary['transactions'] ?></strong>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Sales History</h2>
    </div>

    <?php if ($sales): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Receipt</th>
                    <th>Cashier</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Payment</th>
                    <th>Total</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($sales as $sale): ?>
                    <tr>
                        <td><?= e(date('Y-m-d H:i', strtotime($sale['created_at']))) ?></td>
                        <td><?= e($sale['receipt_number']) ?></td>
                        <td><?= e($sale['cashier_name']) ?></td>
                        <td><?= e($sale['customer_name']) ?></td>
                        <td><?= (int) $sale['item_count'] ?></td>
                        <td><?= e(ucfirst($sale['payment_method'])) ?></td>
                        <td><?= e(format_currency((float) $sale['total_amount'])) ?></td>
                        <td class="table-actions">
                            <a class="button button-secondary" href="<?= e(base_url('admin/sales.php?date_from=' . urlencode($dateFrom) . '&date_to=' . urlencode($dateTo) . '&view=' . $sale['id'])) ?>">View</a>
                            <a class="button button-primary" href="<?= e(base_url('receipts/receipt.php?id=' . $sale['id'])) ?>" target="_blank">Receipt</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No sales found for the selected period.</div>
    <?php endif; ?>
</section>

<?php if ($saleDetails): ?>
    <section class="panel">
        <div class="section-header">
            <h2>Sale Details: <?= e($saleDetails['receipt_number']) ?></h2>
        </div>
        <div class="grid-2">
            <div class="card">
                <p><strong>Cashier:</strong> <?= e($saleDetails['cashier_name']) ?></p>
                <p><strong>Customer:</strong> <?= e($saleDetails['customer_name']) ?></p>
                <p><strong>Payment:</strong> <?= e(ucfirst($saleDetails['payment_method'])) ?></p>
            </div>
            <div class="card">
                <p><strong>Subtotal:</strong> <?= e(format_currency((float) $saleDetails['subtotal'])) ?></p>
                <p><strong>Discount:</strong> <?= e(format_currency((float) $saleDetails['discount'])) ?></p>
                <p><strong>Total:</strong> <?= e(format_currency((float) $saleDetails['total_amount'])) ?></p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Product</th>
                    <th>Barcode</th>
                    <th>Quantity</th>
                    <th>Price</th>
                    <th>Total</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($saleItems as $item): ?>
                    <tr>
                        <td><?= e($item['product_name']) ?></td>
                        <td><?= e($item['barcode']) ?></td>
                        <td><?= (int) $item['quantity'] ?></td>
                        <td><?= e(format_currency((float) $item['price'])) ?></td>
                        <td><?= e(format_currency((float) $item['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
