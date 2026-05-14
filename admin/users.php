<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    try {
        if ($action === 'delete') {
            $userId = (int) ($_POST['id'] ?? 0);

            if ($userId === (int) current_user()['id']) {
                throw new RuntimeException('You cannot delete the account you are currently using.');
            }

            $userLookupStatement = db()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
            $userLookupStatement->execute(['id' => $userId]);
            $userToDelete = $userLookupStatement->fetch();

            if (!$userToDelete) {
                throw new RuntimeException('User not found.');
            }

            $saleCountStatement = db()->prepare('SELECT COUNT(*) FROM sales WHERE cashier_id = :id');
            $saleCountStatement->execute(['id' => $userId]);
            if ((int) $saleCountStatement->fetchColumn() > 0) {
                throw new RuntimeException('This user cannot be deleted because they are linked to recorded sales.');
            }

            if ($userToDelete['role'] === 'admin') {
                $adminCount = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    throw new RuntimeException('At least one admin account must remain in the system.');
                }
            }

            $statement = db()->prepare('DELETE FROM users WHERE id = :id');
            $statement->execute(['id' => $userId]);
            set_flash('success', 'User deleted.');
        } else {
            $userId = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $role = $_POST['role'] ?? 'cashier';
            $password = $_POST['password'] ?? '';

            if ($name === '' || $email === '') {
                throw new RuntimeException('Name and email are required.');
            }

            if (!in_array($role, ['admin', 'cashier', 'storekeeper'], true)) {
                throw new RuntimeException('Invalid role selected.');
            }

            if ($userId > 0) {
                $existingUserStatement = db()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
                $existingUserStatement->execute(['id' => $userId]);
                $existingUser = $existingUserStatement->fetch();

                if (!$existingUser) {
                    throw new RuntimeException('User not found.');
                }

                if ($existingUser['role'] === 'admin' && $role !== 'admin') {
                    $adminCount = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                    if ($adminCount <= 1) {
                        throw new RuntimeException('At least one admin account must remain in the system.');
                    }
                }

                if ($password !== '') {
                    $statement = db()->prepare(
                        'UPDATE users SET name = :name, email = :email, role = :role, password = :password WHERE id = :id'
                    );
                    $statement->execute([
                        'name' => $name,
                        'email' => $email,
                        'role' => $role,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => $userId,
                    ]);
                } else {
                    $statement = db()->prepare(
                        'UPDATE users SET name = :name, email = :email, role = :role WHERE id = :id'
                    );
                    $statement->execute([
                        'name' => $name,
                        'email' => $email,
                        'role' => $role,
                        'id' => $userId,
                    ]);
                }

                set_flash('success', 'User updated.');
            } else {
                if ($password === '') {
                    throw new RuntimeException('Password is required for new users.');
                }

                $statement = db()->prepare(
                    'INSERT INTO users (name, email, password, role) VALUES (:name, :email, :password, :role)'
                );
                $statement->execute([
                    'name' => $name,
                    'email' => $email,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ]);

                set_flash('success', 'User created.');
            }
        }
    } catch (Throwable $exception) {
        set_flash('error', user_facing_error($exception, 'That email address is already in use.'));
    }

    redirect('admin/users.php');
}

$editUser = null;
if (!empty($_GET['edit'])) {
    $statement = db()->prepare('SELECT id, name, email, role FROM users WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $editUser = $statement->fetch();
}

$users = db()->query(
    'SELECT u.*, COUNT(s.id) AS sale_count
     FROM users u
     LEFT JOIN sales s ON s.cashier_id = u.id
     GROUP BY u.id, u.name, u.email, u.password, u.role, u.created_at
     ORDER BY u.created_at DESC'
)->fetchAll();

$pageTitle = 'Users';
$activeMenu = 'users';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="grid-2">
    <div class="panel">
        <div class="section-header">
            <h2><?= $editUser ? 'Edit User' : 'Add Staff User' ?></h2>
        </div>
        <form method="post" class="stack-form">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">

            <label>
                <span>Name</span>
                <input type="text" name="name" value="<?= e($editUser['name'] ?? '') ?>" required>
            </label>
            <label>
                <span>Email</span>
                <input type="email" name="email" value="<?= e($editUser['email'] ?? '') ?>" required>
            </label>
            <label>
                <span>Role</span>
                <select name="role" required>
                    <?php $selectedRole = $editUser['role'] ?? 'cashier'; ?>
                    <option value="admin" <?= $selectedRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="cashier" <?= $selectedRole === 'cashier' ? 'selected' : '' ?>>Cashier</option>
                    <option value="storekeeper" <?= $selectedRole === 'storekeeper' ? 'selected' : '' ?>>Store Keeper</option>
                </select>
            </label>
            <label>
                <span><?= $editUser ? 'New password (optional)' : 'Password' ?></span>
                <input type="password" name="password" <?= $editUser ? '' : 'required' ?>>
            </label>
            <div class="toolbar">
                <button class="button button-primary" type="submit"><?= $editUser ? 'Update user' : 'Save user' ?></button>
                <?php if ($editUser): ?>
                    <a class="button button-secondary" href="<?= e(base_url('admin/users.php')) ?>">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="section-header">
            <h2>Role Guide</h2>
        </div>
        <div class="card">
            <p><strong>Admin</strong> manages the full system, reports, prices, staff, and sales.</p>
            <p><strong>Cashier</strong> uses the POS screen for customer checkout and receipts.</p>
            <p><strong>Store Keeper</strong> focuses on stock updates and low stock monitoring.</p>
        </div>
    </div>
</section>

<section class="table-card">
    <div class="section-header">
        <h2>Staff Accounts</h2>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Sales Handled</th>
                <th>Created</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= e($user['name']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td><span class="badge"><?= e(ucfirst($user['role'])) ?></span></td>
                    <td><?= (int) $user['sale_count'] ?></td>
                    <td><?= e(date('Y-m-d', strtotime($user['created_at']))) ?></td>
                    <td class="table-actions">
                        <a class="button button-secondary" href="<?= e(base_url('admin/users.php?edit=' . $user['id'])) ?>">Edit</a>
                        <?php if ((int) $user['id'] !== (int) current_user()['id']): ?>
                            <form method="post" class="inline-form" onsubmit="return confirm('Delete this user?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                <button class="button button-danger" type="submit">Delete</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
