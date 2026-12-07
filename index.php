<?php
/**
 * Root entry redirect to the customer storefront (/public/index.php).
 */

declare(strict_types=1);

$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$target = ($dir === '' ? '' : $dir) . '/public/index.php';

header('Location: ' . $target, true, 302);
exit;
