<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

shop_logout_user();
set_flash('success', 'You have been logged out of the online store.');
redirect('shop/index.php');
