<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add_to_cart';

    try {
        if ($action === 'add_to_cart') {
            $productId = (int) ($_POST['product_id'] ?? 0);
            $quantity = max(1, (int) ($_POST['quantity'] ?? 1));

            $statement = db()->prepare('SELECT id, quantity FROM products WHERE id = :id LIMIT 1');
            $statement->execute(['id' => $productId]);
            $product = $statement->fetch();

            if (!$product || (int) $product['quantity'] <= 0) {
                throw new RuntimeException('That product is currently unavailable.');
            }

            shop_add_to_cart($productId, min($quantity, (int) $product['quantity']));
            set_flash('success', 'Product added to cart.');
        }
    } catch (Throwable $exception) {
        set_flash('error', $exception->getMessage());
    }

    $redirectUrl = 'shop/index.php';
    if (!empty($_GET['q'])) {
        $redirectUrl .= '?q=' . urlencode((string) $_GET['q']);
    } elseif (!empty($_GET['category'])) {
        $redirectUrl .= '?category=' . urlencode((string) $_GET['category']);
    }

    redirect($redirectUrl);
}

$search = trim($_GET['q'] ?? '');
$categoryFilter = (int) ($_GET['category'] ?? 0);

$categoriesStatement = db()->query(
    'SELECT c.id, c.name, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.quantity > 0
     GROUP BY c.id, c.name, c.created_at
     ORDER BY c.name ASC'
);
$categories = $categoriesStatement->fetchAll();

$sql = 'SELECT p.*, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.quantity > 0';
$params = [];

if ($search !== '') {
    $sql .= ' AND (p.name LIKE :search OR p.barcode LIKE :search)';
    $params['search'] = '%' . $search . '%';
}

if ($categoryFilter > 0) {
    $sql .= ' AND p.category_id = :category_id';
    $params['category_id'] = $categoryFilter;
}

$sql .= ' ORDER BY p.created_at DESC';

$productsStatement = db()->prepare($sql);
$productsStatement->execute($params);
$products = $productsStatement->fetchAll();

$shopPageTitle = 'Online Store';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-hero">
    <div>
        <span class="eyebrow">Order Online</span>
        <h1>Shop supermarket products from the same stock your staff already manages.</h1>
        <p>Browse live inventory, place your order, and let the admin team track it from the same dashboard.</p>
        <div class="toolbar">
            <a class="button button-primary" href="#catalog">Start shopping</a>
            <a class="button button-secondary" href="<?= e(base_url('shop/cart.php')) ?>">Open cart</a>
        </div>
    </div>
    <div class="store-hero-card">
        <strong>Why this is linked</strong>
        <p>Online orders use the same product catalog and reduce the same stock quantity the store already uses for POS and inventory.</p>
    </div>
</section>

<section class="store-toolbar" id="catalog">
    <form method="get" class="store-filter-form">
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search product name or barcode">
        <select name="category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>" <?= $categoryFilter === (int) $category['id'] ? 'selected' : '' ?>>
                    <?= e($category['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary" type="submit">Filter</button>
    </form>
    <div class="store-chip-row">
        <a class="store-chip <?= $categoryFilter === 0 && $search === '' ? 'active' : '' ?>" href="<?= e(base_url('shop/index.php')) ?>">All</a>
        <?php foreach ($categories as $category): ?>
            <a class="store-chip <?= $categoryFilter === (int) $category['id'] ? 'active' : '' ?>" href="<?= e(base_url('shop/index.php?category=' . $category['id'])) ?>">
                <?= e($category['name']) ?> (<?= (int) $category['product_count'] ?>)
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($products): ?>
    <section class="store-product-grid">
        <?php foreach ($products as $product): ?>
            <article class="store-product-card">
                <div class="store-product-image">
                    <?php if (!empty($product['image'])): ?>
                        <img src="<?= e(base_url($product['image'])) ?>" alt="<?= e($product['name']) ?>">
                    <?php else: ?>
                        <div class="store-product-placeholder">In Stock</div>
                    <?php endif; ?>
                </div>
                <div class="store-product-content">
                    <span class="badge"><?= e($product['category_name'] ?: 'General') ?></span>
                    <h2><?= e($product['name']) ?></h2>
                    <p class="muted">Barcode: <?= e($product['barcode']) ?></p>
                    <div class="store-price-row">
                        <strong><?= e(format_currency((float) $product['selling_price'])) ?></strong>
                        <span>Available: <?= (int) $product['quantity'] ?></span>
                    </div>
                    <form method="post" class="store-add-form">
                        <input type="hidden" name="action" value="add_to_cart">
                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                        <input type="number" name="quantity" min="1" max="<?= (int) $product['quantity'] ?>" value="1">
                        <button class="button button-primary" type="submit">Add to cart</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php else: ?>
    <div class="empty-state">No products matched your filters.</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
