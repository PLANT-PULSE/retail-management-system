<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');

$user = current_user();
if (!$user || !in_array($user['role'], ['admin', 'cashier'], true)) {
    http_response_code(403);
    echo json_encode(['message' => 'Unauthorized']);
    exit;
}

$query = trim($_GET['q'] ?? '');
$params = [];

$sql = 'SELECT p.id, p.name, p.barcode, p.selling_price, p.quantity, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.quantity > 0';

if ($query !== '') {
    $sql .= ' AND (p.barcode = :exact_match OR p.name LIKE :name_query OR p.barcode LIKE :barcode_query)';
    $sql .= ' ORDER BY CASE WHEN p.barcode = :sort_exact THEN 0 ELSE 1 END, p.name ASC LIMIT 12';
    $params['exact_match'] = $query;
    $params['name_query'] = '%' . $query . '%';
    $params['barcode_query'] = '%' . $query . '%';
    $params['sort_exact'] = $query;
} else {
    $sql .= ' ORDER BY p.name ASC LIMIT 12';
}

$statement = db()->prepare($sql);
$statement->execute($params);
$products = $statement->fetchAll();

echo json_encode($products);
