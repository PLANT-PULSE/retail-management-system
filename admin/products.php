<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $productId = (int) ($_POST['id'] ?? 0);

            $saleCountStatement = db()->prepare('SELECT COUNT(*) FROM sale_items WHERE product_id = :id');
            $saleCountStatement->execute(['id' => $productId]);
            if ((int) $saleCountStatement->fetchColumn() > 0) {
                throw new RuntimeException('This product cannot be deleted because it already appears in recorded sales.');
            }

            $statement = db()->prepare('DELETE FROM products WHERE id = :id');
            $statement->execute(['id' => $productId]);
            set_flash('success', 'Product deleted.');
        } else {
            $productId = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $barcode = trim($_POST['barcode'] ?? '') ?: generate_barcode();
            $categoryId = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
            $costPrice = (float) ($_POST['cost_price'] ?? 0);
            $sellingPrice = (float) ($_POST['selling_price'] ?? 0);
            $quantity = max(0, (int) ($_POST['quantity'] ?? 0));
            $lowStockThreshold = max(1, (int) ($_POST['low_stock_threshold'] ?? LOW_STOCK_DEFAULT));
            $expiryDate = trim($_POST['expiry_date'] ?? '') ?: null;

            if ($name === '') {
                throw new RuntimeException('Product name is required.');
            }

            $pdo = db();
            $pdo->beginTransaction();

            try {
                $imagePath = save_uploaded_image('image');

                if ($productId > 0) {
                    $existingStatement = $pdo->prepare('SELECT quantity, image FROM products WHERE id = :id');
                    $existingStatement->execute(['id' => $productId]);
                    $existingProduct = $existingStatement->fetch();

                    if (!$existingProduct) {
                        throw new RuntimeException('Product not found.');
                    }

                    $finalImage = $imagePath ?: $existingProduct['image'];

                    $statement = $pdo->prepare(
                        'UPDATE products
                         SET name = :name, barcode = :barcode, category_id = :category_id, cost_price = :cost_price,
                             selling_price = :selling_price, quantity = :quantity, low_stock_threshold = :low_stock_threshold,
                             expiry_date = :expiry_date, image = :image
                         WHERE id = :id'
                    );
                    $statement->execute([
                        'name' => $name,
                        'barcode' => $barcode,
                        'category_id' => $categoryId,
                        'cost_price' => $costPrice,
                        'selling_price' => $sellingPrice,
                        'quantity' => $quantity,
                        'low_stock_threshold' => $lowStockThreshold,
                        'expiry_date' => $expiryDate,
                        'image' => $finalImage,
                        'id' => $productId,
                    ]);

                    $difference = $quantity - (int) $existingProduct['quantity'];
                    if ($difference !== 0) {
                        record_inventory_log(
                            $productId,
                            $difference > 0 ? 'stock_in' : 'stock_out',
                            abs($difference),
                            'Adjusted from product form',
                            (int) current_user()['id']
                        );
                    }

                    set_flash('success', 'Product updated.');
                } else {
                    $statement = $pdo->prepare(
                        'INSERT INTO products (name, barcode, category_id, cost_price, selling_price, quantity, low_stock_threshold, expiry_date, image)
                         VALUES (:name, :barcode, :category_id, :cost_price, :selling_price, :quantity, :low_stock_threshold, :expiry_date, :image)'
                    );
                    $statement->execute([
                        'name' => $name,
                        'barcode' => $barcode,
                        'category_id' => $categoryId,
                        'cost_price' => $costPrice,
                        'selling_price' => $sellingPrice,
                        'quantity' => $quantity,
                        'low_stock_threshold' => $lowStockThreshold,
                        'expiry_date' => $expiryDate,
                        'image' => $imagePath,
                    ]);

                    $newProductId = (int) $pdo->lastInsertId();
                    if ($quantity > 0) {
                        record_inventory_log($newProductId, 'stock_in', $quantity, 'Initial stock', (int) current_user()['id']);
                    }

                    set_flash('success', 'Product created.');
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $exception;
            }
        }
    } catch (Throwable $exception) {
        set_flash('error', user_facing_error($exception, 'That barcode already exists. Please use a unique barcode.'));
    }

    redirect('admin/products.php');
}

$editProduct = null;
if (!empty($_GET['edit'])) {
    $statement = db()->prepare('SELECT * FROM products WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $editProduct = $statement->fetch();
}

$categories = db()->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$products = db()->query(
    'SELECT p.*, c.name AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     ORDER BY p.created_at DESC'
)->fetchAll();

$pageTitle = 'Products';
$activeMenu = 'products';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2><?= $editProduct ? 'Edit Product' : 'Add Product' ?></h2>
        </div>
        <form method="post" class="stack-form" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) ($editProduct['id'] ?? 0) ?>">

            <label>
                <span>Product Name</span>
                <input type="text" name="name" value="<?= e($editProduct['name'] ?? '') ?>" required>
            </label>

            <div class="grid-2">
                <label>
                    <span>Barcode</span>
                    <div class="pill-input">
                        <input id="product-barcode" type="text" name="barcode" value="<?= e($editProduct['barcode'] ?? '') ?>" placeholder="Auto-generate if left blank">
                        <button class="button button-secondary" type="button" data-generate-barcode data-target="#product-barcode">Generate</button>
                    </div>
                </label>
                <label>
                    <span>Category</span>
                    <select name="category_id">
                        <option value="">Select category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= ((int) ($editProduct['category_id'] ?? 0) === (int) $category['id']) ? 'selected' : '' ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="grid-3">
                <label>
                    <span>Cost Price</span>
                    <input type="number" name="cost_price" step="0.01" min="0" value="<?= e((string) ($editProduct['cost_price'] ?? '0')) ?>" required>
                </label>
                <label>
                    <span>Selling Price</span>
                    <input type="number" name="selling_price" step="0.01" min="0" value="<?= e((string) ($editProduct['selling_price'] ?? '0')) ?>" required>
                </label>
                <label>
                    <span>Quantity</span>
                    <input type="number" name="quantity" min="0" value="<?= e((string) ($editProduct['quantity'] ?? '0')) ?>" required>
                </label>
            </div>

            <div class="grid-2">
                <label>
                    <span>Low Stock Threshold</span>
                    <input type="number" name="low_stock_threshold" min="1" value="<?= e((string) ($editProduct['low_stock_threshold'] ?? LOW_STOCK_DEFAULT)) ?>" required>
                </label>
                <label>
                    <span>Expiry Date</span>
                    <input type="date" name="expiry_date" value="<?= e($editProduct['expiry_date'] ?? '') ?>">
                </label>
            </div>

            <label>
                <span>Product Image</span>
                <input type="file" name="image" accept="image/*">
            </label>

            <?php if (!empty($editProduct['image'])): ?>
                <div class="card">
                    <img class="product-thumb" src="<?= e(base_url($editProduct['image'])) ?>" alt="<?= e($editProduct['name']) ?>">
                </div>
            <?php endif; ?>

            <div class="toolbar">
                <button class="button button-primary" type="submit"><?= $editProduct ? 'Update product' : 'Save product' ?></button>
                <?php if ($editProduct): ?>
                    <a class="button button-secondary" href="<?= e(base_url('admin/products.php')) ?>">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Product Notes</h2>
        </div>
        <div class="card">
            <p>Set prices here, then use the inventory module for day-to-day stock movements. Hardware barcode scanners can type directly into the POS barcode field.</p>
        </div>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Product List</h2>
    </div>
    <?php if ($products): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Image</th>
                    <th>Name</th>
                    <th>Barcode</th>
                    <th>Category</th>
                    <th>Cost</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Expiry</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($products as $product): ?>
                    <?php
                    $isLowStock = (int) $product['quantity'] <= (int) $product['low_stock_threshold'];
                    ?>
                    <tr>
                        <td>
                            <?php if (!empty($product['image'])): ?>
                                <img class="product-thumb" src="<?= e(base_url($product['image'])) ?>" alt="<?= e($product['name']) ?>">
                            <?php else: ?>
                                <span class="badge">No image</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($product['name']) ?></td>
                        <td><code><?= e($product['barcode']) ?></code></td>
                        <td><?= e($product['category_name']) ?></td>
                        <td><?= e(format_currency((float) $product['cost_price'])) ?></td>
                        <td><?= e(format_currency((float) $product['selling_price'])) ?></td>
                        <td>
                            <span class="badge <?= $isLowStock ? 'warning' : 'success' ?>">
                                <?= (int) $product['quantity'] ?>
                            </span>
                        </td>
                        <td><?= e($product['expiry_date']) ?></td>
                        <td class="table-actions">
                            <a class="button button-secondary" href="<?= e(base_url('admin/products.php?edit=' . $product['id'])) ?>">Edit</a>
                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this product?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $product['id'] ?>">
                                <button class="button button-danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No products yet.</div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
