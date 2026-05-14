<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $customerId = (int) ($_POST['id'] ?? 0);
            $statement = db()->prepare('DELETE FROM customers WHERE id = :id');
            $statement->execute(['id' => $customerId]);
            set_flash('success', 'Customer deleted.');
        } else {
            $customerId = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($name === '') {
                throw new RuntimeException('Customer name is required.');
            }

            if ($customerId > 0) {
                $statement = db()->prepare(
                    'UPDATE customers SET name = :name, phone = :phone, email = :email WHERE id = :id'
                );
                $statement->execute([
                    'name' => $name,
                    'phone' => $phone ?: null,
                    'email' => $email ?: null,
                    'id' => $customerId,
                ]);
                set_flash('success', 'Customer updated.');
            } else {
                $statement = db()->prepare(
                    'INSERT INTO customers (name, phone, email) VALUES (:name, :phone, :email)'
                );
                $statement->execute([
                    'name' => $name,
                    'phone' => $phone ?: null,
                    'email' => $email ?: null,
                ]);
                set_flash('success', 'Customer added.');
            }
        }
    } catch (Throwable $exception) {
        set_flash('error', $exception->getMessage());
    }

    redirect('admin/customers.php');
}

$editCustomer = null;
if (!empty($_GET['edit'])) {
    $statement = db()->prepare('SELECT * FROM customers WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $editCustomer = $statement->fetch();
}

$customers = db()->query(
    'SELECT c.*, COUNT(s.id) AS purchases
     FROM customers c
     LEFT JOIN sales s ON s.customer_id = c.id
     GROUP BY c.id, c.name, c.phone, c.email, c.loyalty_points, c.created_at
     ORDER BY c.created_at DESC'
)->fetchAll();

$pageTitle = 'Customers';
$activeMenu = 'customers';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2><?= $editCustomer ? 'Edit Customer' : 'Add Customer' ?></h2>
        </div>
        <form method="post" class="stack-form">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) ($editCustomer['id'] ?? 0) ?>">
            <label>
                <span>Name</span>
                <input type="text" name="name" value="<?= e($editCustomer['name'] ?? '') ?>" required>
            </label>
            <label>
                <span>Phone</span>
                <input type="text" name="phone" value="<?= e($editCustomer['phone'] ?? '') ?>" placeholder="Optional">
            </label>
            <label>
                <span>Email</span>
                <input type="email" name="email" value="<?= e($editCustomer['email'] ?? '') ?>" placeholder="Optional">
            </label>
            <div class="toolbar">
                <button class="button button-primary" type="submit"><?= $editCustomer ? 'Update customer' : 'Save customer' ?></button>
                <?php if ($editCustomer): ?>
                    <a class="button button-secondary" href="<?= e(base_url('admin/customers.php')) ?>">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Customer Notes</h2>
        </div>
        <div class="card">
            <p class="muted">Customers are optional for checkout, but storing them helps with repeat purchase history and future loyalty features.</p>
        </div>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Customer List</h2>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Phone</th>
                <th>Email</th>
                <th>Purchases</th>
                <th>Loyalty Points</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($customers as $customer): ?>
                <tr>
                    <td><?= e($customer['name']) ?></td>
                    <td><?= e($customer['phone']) ?></td>
                    <td><?= e($customer['email']) ?></td>
                    <td><?= (int) $customer['purchases'] ?></td>
                    <td><?= (int) $customer['loyalty_points'] ?></td>
                    <td class="table-actions">
                        <a class="button button-secondary" href="<?= e(base_url('admin/customers.php?edit=' . $customer['id'])) ?>">Edit</a>
                        <form method="post" class="inline-form" onsubmit="return confirm('Delete this customer?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $customer['id'] ?>">
                            <button class="button button-danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
