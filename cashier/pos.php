<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['admin', 'cashier']);

$customers = db()->query('SELECT id, name, phone FROM customers ORDER BY name ASC')->fetchAll();

if (current_user()['role'] === 'admin') {
    $recentSales = db()->query(
        'SELECT id, receipt_number, total_amount, created_at
         FROM sales
         ORDER BY created_at DESC
         LIMIT 8'
    )->fetchAll();
} else {
    $recentStatement = db()->prepare(
        'SELECT id, receipt_number, total_amount, created_at
         FROM sales
         WHERE cashier_id = :cashier_id
         ORDER BY created_at DESC
         LIMIT 8'
    );
    $recentStatement->execute(['cashier_id' => (int) current_user()['id']]);
    $recentSales = $recentStatement->fetchAll();
}

$pageTitle = 'POS Terminal';
$activeMenu = 'pos';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="pos-layout">
    <div class="panel">
        <div class="section-header">
            <h2>Scan or Search Product</h2>
        </div>

        <div class="grid-2">
            <label>
                <span>🔍 Scan Barcode</span>
                <input id="barcode-input" type="text" placeholder="Ready to scan..." autocomplete="off" autofocus>
            </label>
            <label>
                <span>Search Product</span>
                <input id="product-search" type="text" placeholder="Search by product name or barcode" autocomplete="off">
            </label>
        </div>

        <div id="search-results" class="pos-search-results">
            <div class="empty-state">Search results will appear here.</div>
        </div>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Cart</h2>
        </div>

        <div class="table-wrap">
            <table class="cart-table">
                <thead>
                <tr>
                    <th>Product</th>
                    <th>Price</th>
                    <th>Qty</th>
                    <th>Total</th>
                    <th></th>
                </tr>
                </thead>
                <tbody id="cart-items"></tbody>
            </table>
        </div>

        <div id="cart-empty" class="empty-state">Cart is empty.</div>

        <div class="totals-box">
            <label>
                <span>Customer</span>
                <select id="customer-select">
                    <option value="">Walk-in customer</option>
                    <?php foreach ($customers as $customer): ?>
                        <option value="<?= (int) $customer['id'] ?>">
                            <?= e($customer['name']) ?><?= $customer['phone'] ? ' - ' . e($customer['phone']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span>Discount</span>
                <input id="discount-input" type="number" min="0" step="0.01" value="0">
            </label>
            <label>
                <span>Payment Method</span>
                <select id="payment-method">
                    <option value="cash">Cash</option>
                    <option value="mobile money">Mobile Money</option>
                    <option value="card">Card</option>
                </select>
            </label>
            <label>
                <span>Amount Paid</span>
                <input id="amount-paid" type="number" min="0" step="0.01" value="0">
            </label>
            <div class="totals-row">
                <span>Subtotal</span>
                <strong id="subtotal-value"><?= e(format_currency(0.0)) ?></strong>
            </div>
            <div class="totals-row">
                <span>Discount</span>
                <strong id="discount-value"><?= e(format_currency(0.0)) ?></strong>
            </div>
            <div class="totals-row total">
                <span>Total</span>
                <strong id="total-value"><?= e(format_currency(0.0)) ?></strong>
            </div>
            <div class="totals-row">
                <span>Change</span>
                <strong id="change-value"><?= e(format_currency(0.0)) ?></strong>
            </div>
            <button id="checkout-button" class="button button-primary" type="button">Complete Sale</button>
            <div id="checkout-message" class="muted"></div>
        </div>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Recent Sales</h2>
    </div>

    <?php if ($recentSales): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Receipt</th>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Receipt</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentSales as $sale): ?>
                    <tr>
                        <td><?= e($sale['receipt_number']) ?></td>
                        <td><?= e(date('Y-m-d H:i', strtotime($sale['created_at']))) ?></td>
                        <td><?= e(format_currency((float) $sale['total_amount'])) ?></td>
                        <td>
                            <a class="button button-secondary" href="<?= e(base_url('receipts/receipt.php?id=' . $sale['id'])) ?>" target="_blank">Open</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No recent sales yet.</div>
    <?php endif; ?>
</section>

<script>
    window.POS_CONFIG = {
        productsApi: <?= json_encode(base_url('api/products.php')) ?>,
        checkoutApi: <?= json_encode(base_url('api/save_sale.php')) ?>,
        currencySymbol: <?= json_encode(CURRENCY_SYMBOL) ?>
    };
</script>
<script src="<?= e(base_url('assets/js/pos.js')) ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
