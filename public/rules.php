<?php
/**
 * Alias route for Rules & Policies page (/public/rules.php -> /public/policies.php).
 */

declare(strict_types=1);

header('Location: ./policies.php', true, 302);
exit;
