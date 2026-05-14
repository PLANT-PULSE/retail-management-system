<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role(['admin', 'cashier']);

$saleId = (int) ($_GET['id'] ?? 0);

$saleStatement = db()->prepare(
    'SELECT s.*, u.name AS cashier_name, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email
     FROM sales s
     INNER JOIN users u ON u.id = s.cashier_id
     LEFT JOIN customers c ON c.id = s.customer_id
     WHERE s.id = :id'
);
$saleStatement->execute(['id' => $saleId]);
$sale = $saleStatement->fetch();

if (!$sale) {
    http_response_code(404);
    echo 'Receipt not found.';
    exit;
}

if (
    current_user()['role'] === 'cashier' &&
    (int) $sale['cashier_id'] !== (int) current_user()['id']
) {
    http_response_code(403);
    echo 'You do not have access to this receipt.';
    exit;
}

$itemsStatement = db()->prepare(
    'SELECT si.*, p.name AS product_name, p.barcode
     FROM sale_items si
     INNER JOIN products p ON p.id = si.product_id
     WHERE si.sale_id = :sale_id'
);
$itemsStatement->execute(['sale_id' => $saleId]);
$items = $itemsStatement->fetchAll();

$backLink = current_user()['role'] === 'admin' ? base_url('admin/sales.php') : base_url('cashier/pos.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?= e($sale['receipt_number']) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/styles.css')) ?>">
</head>
<body>
    <div class="content-shell">
        <div class="toolbar no-print">
            <a class="button button-secondary" href="<?= e($backLink) ?>">Back</a>
            <button class="button button-primary" type="button" onclick="window.print()">Print Receipt</button>
        </div>

        <div class="receipt">
            <div class="receipt-header">
                <h2><?= e(APP_NAME) ?></h2>
                <p>Printable Sales Receipt</p>
                <p><strong><?= e($sale['receipt_number']) ?></strong></p>
            </div>

            <div class="grid-2">
                <div>
                    <p><strong>Date:</strong> <?= e(date('Y-m-d H:i', strtotime($sale['created_at']))) ?></p>
                    <p><strong>Cashier:</strong> <?= e($sale['cashier_name']) ?></p>
                    <p><strong>Payment:</strong> <?= e(ucfirst($sale['payment_method'])) ?></p>
                </div>
                <div>
                    <p><strong>Customer:</strong> <?= e($sale['customer_name'] ?: 'Walk-in customer') ?></p>
                    <p><strong>Phone:</strong> <?= e($sale['customer_phone']) ?></p>
                    <p><strong>Email:</strong> <?= e($sale['customer_email']) ?></p>
                </div>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Item</th>
                        <th>Qty</th>
                        <th>Price</th>
                        <th>Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <?= e($item['product_name']) ?><br>
                                <span class="muted"><?= e($item['barcode']) ?></span>
                            </td>
                            <td><?= (int) $item['quantity'] ?></td>
                            <td><?= e(format_currency((float) $item['price'])) ?></td>
                            <td><?= e(format_currency((float) $item['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="totals-box">
                <div class="totals-row">
                    <span>Subtotal</span>
                    <strong><?= e(format_currency((float) $sale['subtotal'])) ?></strong>
                </div>
                <div class="totals-row">
                    <span>Discount</span>
                    <strong><?= e(format_currency((float) $sale['discount'])) ?></strong>
                </div>
                <div class="totals-row total">
                    <span>Total</span>
                    <strong><?= e(format_currency((float) $sale['total_amount'])) ?></strong>
                </div>
                <div class="totals-row">
                    <span>Amount Paid</span>
                    <strong><?= e(format_currency((float) $sale['amount_paid'])) ?></strong>
                </div>
                <div class="totals-row">
                    <span>Change</span>
                    <strong><?= e(format_currency((float) $sale['change_amount'])) ?></strong>
                </div>
            </div>

            <div class="receipt-footer">
                <p>Thank you for shopping with us.</p>
            </div>
        </div>
    </div>
</body>
</html>
