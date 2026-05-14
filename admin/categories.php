<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $categoryId = (int) ($_POST['id'] ?? 0);

            $countStatement = db()->prepare('SELECT COUNT(*) FROM products WHERE category_id = :id');
            $countStatement->execute(['id' => $categoryId]);

            if ((int) $countStatement->fetchColumn() > 0) {
                throw new RuntimeException('Cannot delete a category that still has products.');
            }

            $deleteStatement = db()->prepare('DELETE FROM categories WHERE id = :id');
            $deleteStatement->execute(['id' => $categoryId]);
            set_flash('success', 'Category deleted.');
        } else {
            $categoryId = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');

            if ($name === '') {
                throw new RuntimeException('Category name is required.');
            }

            if ($categoryId > 0) {
                $statement = db()->prepare('UPDATE categories SET name = :name WHERE id = :id');
                $statement->execute([
                    'name' => $name,
                    'id' => $categoryId,
                ]);
                set_flash('success', 'Category updated.');
            } else {
                $statement = db()->prepare('INSERT INTO categories (name) VALUES (:name)');
                $statement->execute(['name' => $name]);
                set_flash('success', 'Category created.');
            }
        }
    } catch (Throwable $exception) {
        set_flash('error', user_facing_error($exception, 'That category already exists.'));
    }

    redirect('admin/categories.php');
}

$editCategory = null;
if (!empty($_GET['edit'])) {
    $editStatement = db()->prepare('SELECT * FROM categories WHERE id = :id');
    $editStatement->execute(['id' => (int) $_GET['edit']]);
    $editCategory = $editStatement->fetch();
}

$categories = db()->query(
    'SELECT c.*, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.created_at
     ORDER BY c.name ASC'
)->fetchAll();

$pageTitle = 'Categories';
$activeMenu = 'categories';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2><?= $editCategory ? 'Edit Category' : 'Add Category' ?></h2>
        </div>
        <form method="post" class="stack-form">
            <input type="hidden" name="id" value="<?= (int) ($editCategory['id'] ?? 0) ?>">
            <input type="hidden" name="action" value="save">
            <label>
                <span>Category name</span>
                <input type="text" name="name" value="<?= e($editCategory['name'] ?? '') ?>" placeholder="e.g. Drinks" required>
            </label>
            <div class="toolbar">
                <button class="button button-primary" type="submit"><?= $editCategory ? 'Update category' : 'Save category' ?></button>
                <?php if ($editCategory): ?>
                    <a class="button button-secondary" href="<?= e(base_url('admin/categories.php')) ?>">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Category Notes</h2>
        </div>
        <div class="card">
            <p class="muted">Categories help keep product lists tidy and improve report filtering. Delete only categories that are not linked to products.</p>
        </div>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>All Categories</h2>
    </div>

    <?php if ($categories): ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Products</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($categories as $category): ?>
                    <tr>
                        <td><?= e($category['name']) ?></td>
                        <td><?= (int) $category['product_count'] ?></td>
                        <td><?= e(date('Y-m-d', strtotime($category['created_at']))) ?></td>
                        <td class="table-actions">
                            <a class="button button-secondary" href="<?= e(base_url('admin/categories.php?edit=' . $category['id'])) ?>">Edit</a>
                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this category?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                <button class="button button-danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">No categories yet.</div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
