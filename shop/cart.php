<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update';
    $productId = (int) ($_POST['product_id'] ?? 0);

    if ($action === 'remove') {
        shop_remove_from_cart($productId);
        set_flash('success', 'Product removed from cart.');
        redirect('shop/cart.php');
    }

    if ($action === 'clear') {
        shop_clear_cart();
        set_flash('success', 'Cart cleared.');
        redirect('shop/cart.php');
    }

    $quantity = max(0, (int) ($_POST['quantity'] ?? 0));
    shop_update_cart_item($productId, $quantity);
    set_flash('success', 'Cart updated.');
    redirect('shop/cart.php');
}

$cart = shop_cart_summary();

$shopPageTitle = 'Shopping Cart';
require_once __DIR__ . '/../includes/shop_header.php';
?>

<section class="store-section-header">
    <div>
        <span class="eyebrow">Your Cart</span>
        <h1>Review your selected products.</h1>
    </div>
    <div class="toolbar">
        <a class="button button-secondary" href="<?= e(base_url('shop/index.php')) ?>">Continue shopping</a>
        <?php if ($cart['items']): ?>
            <form method="post" class="inline-form">
                <input type="hidden" name="action" value="clear">
                <button class="button button-ghost" type="submit">Clear cart</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($cart['items']): ?>
    <section class="store-layout">
        <div class="store-main-panel">
            <?php foreach ($cart['items'] as $item): ?>
                <article class="cart-line">
                    <div class="cart-line-media">
                        <?php if (!empty($item['image'])): ?>
                            <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($item['name']) ?>">
                        <?php else: ?>
                            <div class="store-product-placeholder">Item</div>
                        <?php endif; ?>
                    </div>
                    <div class="cart-line-content">
                        <div>
                            <h2><?= e($item['name']) ?></h2>
                            <p class="muted"><?= e($item['category_name'] ?: 'General') ?> | Barcode: <?= e($item['barcode']) ?></p>
                            <p>Available stock: <?= (int) $item['available'] ?></p>
                        </div>
                        <div class="cart-line-actions">
                            <form method="post" class="cart-line-form">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                <input type="number" name="quantity" min="0" max="<?= (int) $item['available'] ?>" value="<?= (int) $item['quantity'] ?>">
                                <button class="button button-secondary" type="submit">Update</button>
                            </form>
                            <form method="post" class="inline-form">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                <button class="button button-danger" type="submit">Remove</button>
                            </form>
                        </div>
                    </div>
                    <div class="cart-line-total">
                        <strong><?= e(format_currency($item['total'])) ?></strong>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <aside class="store-side-panel">
            <div class="totals-box">
                <div class="totals-row">
                    <span>Items</span>
                    <strong><?= (int) $cart['count'] ?></strong>
                </div>
                <div class="totals-row total">
                    <span>Subtotal</span>
                    <strong><?= e(format_currency($cart['subtotal'])) ?></strong>
                </div>
                <?php if (shop_current_user()): ?>
                    <a class="button button-primary" href="<?= e(base_url('shop/checkout.php')) ?>">Proceed to checkout</a>
                <?php else: ?>
                    <a class="button button-primary" href="<?= e(base_url('shop/login.php')) ?>">Login to checkout</a>
                <?php endif; ?>
            </div>
        </aside>
    </section>
<?php else: ?>
    <div class="empty-state">Your cart is empty. Add products from the online store to begin your order.</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/shop_footer.php'; ?>
