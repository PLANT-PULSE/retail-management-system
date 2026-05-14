<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function attempt_login(string $email, string $password): bool
{
    $statement = db()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        return false;
    }

    session_regenerate_id(true);
    unset($user['password']);
    $_SESSION['user'] = $user;

    return true;
}

function logout_user(): void
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function require_login(): void
{
    if (!current_user()) {
        set_flash('error', 'Please log in to continue.');
        redirect('index.php');
    }
}

function require_role(array|string $roles): void
{
    require_login();
    $allowedRoles = (array) $roles;

    if (!in_array(current_user()['role'], $allowedRoles, true)) {
        set_flash('error', 'You do not have access to that page.');
        redirect_by_role();
    }
}

function has_role(array|string $roles): bool
{
    $user = current_user();

    return $user && in_array($user['role'], (array) $roles, true);
}
