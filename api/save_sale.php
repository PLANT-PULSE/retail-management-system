<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');

$user = current_user();
if (!$user || !in_array($user['role'], ['admin', 'cashier'], true)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized',
    ]);
    exit;
}

$payload = json_decode((string) file_get_contents('php://input'), true);

if (!is_array($payload)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request payload.',
    ]);
    exit;
}

$items = $payload['items'] ?? [];
$customerId = !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null;
$discount = max(0, (float) ($payload['discount'] ?? 0));
$amountPaid = max(0, (float) ($payload['amount_paid'] ?? 0));
$paymentMethod = $payload['payment_method'] ?? 'cash';

if (!is_array($items) || $items === []) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Add at least one product to the cart.',
    ]);
    exit;
}

if (!in_array($paymentMethod, ['cash', 'mobile money', 'card'], true)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid payment method.',
    ]);
    exit;
}

$groupedItems = [];
foreach ($items as $item) {
    $productId = (int) ($item['id'] ?? 0);
    $quantity = (int) ($item['quantity'] ?? 0);

    if ($productId <= 0 || $quantity <= 0) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'One or more cart items are invalid.',
        ]);
        exit;
    }

    $groupedItems[$productId] = ($groupedItems[$productId] ?? 0) + $quantity;
}

$pdo = db();

try {
    $pdo->beginTransaction();
    $validatedItems = [];
    $subtotal = 0.0;

    if ($customerId !== null) {
        $customerStatement = $pdo->prepare('SELECT id FROM customers WHERE id = :id LIMIT 1');
        $customerStatement->execute(['id' => $customerId]);

        if (!$customerStatement->fetch()) {
            throw new RuntimeException('Selected customer could not be found.');
        }
    }

    $productStatement = $pdo->prepare(
        'SELECT id, name, barcode, selling_price, quantity
         FROM products
         WHERE id = :id
         LIMIT 1
         FOR UPDATE'
    );

    foreach ($groupedItems as $productId => $quantity) {
        $productStatement->execute(['id' => $productId]);
        $product = $productStatement->fetch();

        if (!$product) {
            throw new RuntimeException('One of the selected products could not be found.');
        }

        if ((int) $product['quantity'] < $quantity) {
            throw new RuntimeException('Not enough stock for ' . $product['name'] . '.');
        }

        $lineTotal = (float) $product['selling_price'] * $quantity;
        $subtotal += $lineTotal;

        $validatedItems[] = [
            'id' => (int) $product['id'],
            'name' => $product['name'],
            'price' => (float) $product['selling_price'],
            'quantity' => $quantity,
            'total' => $lineTotal,
        ];
    }

    $discount = min($discount, $subtotal);
    $totalAmount = $subtotal - $discount;

    if ($amountPaid < $totalAmount) {
        throw new RuntimeException('Amount paid is less than the total.');
    }

    $changeAmount = $amountPaid - $totalAmount;
    $receiptNumber = 'RCPT-' . date('YmdHis') . '-' . random_int(1000, 9999);

    $saleStatement = $pdo->prepare(
        'INSERT INTO sales (receipt_number, cashier_id, customer_id, subtotal, discount, total_amount, amount_paid, change_amount, payment_method)
         VALUES (:receipt_number, :cashier_id, :customer_id, :subtotal, :discount, :total_amount, :amount_paid, :change_amount, :payment_method)'
    );
    $saleStatement->execute([
        'receipt_number' => $receiptNumber,
        'cashier_id' => (int) $user['id'],
        'customer_id' => $customerId,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'total_amount' => $totalAmount,
        'amount_paid' => $amountPaid,
        'change_amount' => $changeAmount,
        'payment_method' => $paymentMethod,
    ]);

    $saleId = (int) $pdo->lastInsertId();

    $itemInsertStatement = $pdo->prepare(
        'INSERT INTO sale_items (sale_id, product_id, quantity, price, total)
         VALUES (:sale_id, :product_id, :quantity, :price, :total)'
    );
    $stockUpdateStatement = $pdo->prepare(
        'UPDATE products
         SET quantity = quantity - :quantity
         WHERE id = :id AND quantity >= :quantity'
    );

    foreach ($validatedItems as $validatedItem) {
        $itemInsertStatement->execute([
            'sale_id' => $saleId,
            'product_id' => $validatedItem['id'],
            'quantity' => $validatedItem['quantity'],
            'price' => $validatedItem['price'],
            'total' => $validatedItem['total'],
        ]);

        $stockUpdateStatement->execute([
            'quantity' => $validatedItem['quantity'],
            'id' => $validatedItem['id'],
        ]);

        if ($stockUpdateStatement->rowCount() !== 1) {
            throw new RuntimeException('Stock changed during checkout. Please try the sale again.');
        }

        record_inventory_log(
            $validatedItem['id'],
            'stock_out',
            $validatedItem['quantity'],
            'Sale ' . $receiptNumber,
            (int) $user['id']
        );
    }

    if ($customerId) {
        $points = (int) floor($totalAmount / 10);
        $customerPointsStatement = $pdo->prepare(
            'UPDATE customers SET loyalty_points = loyalty_points + :points WHERE id = :id'
        );
        $customerPointsStatement->execute([
            'points' => $points,
            'id' => $customerId,
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Sale completed successfully.',
        'sale_id' => $saleId,
        'receipt_url' => base_url('receipts/receipt.php?id=' . $saleId),
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $exception->getMessage(),
    ]);
}
