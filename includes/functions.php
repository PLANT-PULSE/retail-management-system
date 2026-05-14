<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function base_url(string $path = ''): string
{
    $base = rtrim(BASE_URL, '/');

    return $path === '' ? $base : $base . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . base_url($path));
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $flash;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function user_facing_error(Throwable $exception, ?string $duplicateMessage = null): string
{
    if (
        $duplicateMessage !== null &&
        $exception instanceof PDOException &&
        (string) $exception->getCode() === '23000'
    ) {
        return $duplicateMessage;
    }

    return $exception->getMessage();
}

function format_currency(float $amount): string
{
    return CURRENCY_SYMBOL . number_format($amount, 2);
}

function generate_barcode(): string
{
    $time = substr((string) time(), -8);
    $random = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

    return $time . $random;
}

function save_uploaded_image(string $fieldName): ?string
{
    if (empty($_FILES[$fieldName]['name'])) {
        return null;
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mimeType = mime_content_type($_FILES[$fieldName]['tmp_name']);

    if (!in_array($mimeType, $allowed, true)) {
        throw new RuntimeException('Unsupported image type.');
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0777, true);
    }

    $extension = pathinfo($_FILES[$fieldName]['name'], PATHINFO_EXTENSION);
    $filename = uniqid('product_', true) . '.' . strtolower($extension);
    $destination = UPLOAD_DIR . '/' . $filename;

    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $destination)) {
        throw new RuntimeException('Image upload failed.');
    }

    return 'uploads/' . $filename;
}

function record_inventory_log(int $productId, string $action, int $quantity, ?string $reference, ?int $userId): void
{
    $statement = db()->prepare(
        'INSERT INTO inventory_logs (product_id, user_id, action, quantity, reference_note) 
         VALUES (:product_id, :user_id, :action, :quantity, :reference_note)'
    );

    $statement->execute([
        'product_id' => $productId,
        'user_id' => $userId,
        'action' => $action,
        'quantity' => $quantity,
        'reference_note' => $reference,
    ]);
}

function redirect_by_role(): void
{
    $user = $_SESSION['user'] ?? null;

    if (!$user) {
        redirect('index.php');
    }

    if ($user['role'] === 'cashier') {
        redirect('cashier/pos.php');
    }

    if ($user['role'] === 'storekeeper') {
        redirect('inventory/index.php');
    }

    redirect('admin/dashboard.php');
}
