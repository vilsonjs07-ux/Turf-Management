<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$existingUser = currentUser();
$playerNotice = null;
if ($existingUser !== null) {
    if (in_array($existingUser['role'], [ROLE_OWNER, ROLE_STAFF, ROLE_SUPER_ADMIN], true)) {
        header('Location: ./index.php');
        exit;
    }
    $playerNotice = sprintf(
        'Currently signed in as %s (Player). Sign in below with an Owner, Staff, or Admin account to switch.',
        $existingUser['full_name'] ?: ($existingUser['phone'] ?? 'Customer')
    );
}

$token = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title>Owner &amp; Staff Portal | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/app.css', '../public/')) ?>">
</head>
<body>
    <main class="auth-shell">
        <section class="auth-card" aria-labelledby="admin-login-heading">
            <div class="brand-badge">
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png', '../public/')) ?>" alt="Mahix" class="brand-logo-img">
                <span class="pill">Venue Portal</span>
            </div>

            <h1 id="admin-login-heading" class="auth-title">Owner, Staff &amp; Admin Sign In</h1>
            <p class="auth-subtitle">Sign in with your registered email and password to manage turfs, bookings, and staff.</p>

            <?php if ($playerNotice !== null): ?>
                <div class="alert alert-info" role="status"><?= e($playerNotice) ?></div>
            <?php endif; ?>

            <div id="alert-box" class="alert hidden" role="alert" aria-live="polite"></div>

            <form id="admin-login-form" novalidate>
                <div class="form-group">
                    <label for="email" class="form-label">Work Email</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autocomplete="email"
                        class="form-input"
                        placeholder="owner@mahixturf.in"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        class="form-input"
                        placeholder="Enter password"
                        required
                    >
                </div>

                <button type="submit" id="login-btn" class="btn btn-primary btn-block">
                    Sign In
                </button>
            </form>

            <div class="auth-footer">
                <span>Looking to book a slot?</span>
                <a href="../public/login.php">Player OTP Login &rarr;</a>
            </div>
        </section>
    </main>

    <script src="<?= e(assetUrl('assets/js/api.js', '../public/')) ?>"></script>
    <script>
        (() => {
            const form = document.getElementById('admin-login-form');
            const alertBox = document.getElementById('alert-box');
            const loginBtn = document.getElementById('login-btn');

            function showAlert(message, type = 'error') {
                alertBox.textContent = message;
                alertBox.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
            }

            form.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                alertBox.className = 'alert hidden';
                loginBtn.disabled = true;
                loginBtn.textContent = 'Signing in...';

                try {
                    const data = await MahixApi.post('../api/auth/login.php', {
                        email: document.getElementById('email').value.trim(),
                        password: document.getElementById('password').value,
                    });

                    showAlert('Signed in! Opening portal...', 'success');
                    window.location.href = data.redirect || './index.php';
                } catch (err) {
                    showAlert(err.message);
                } finally {
                    loginBtn.disabled = false;
                    loginBtn.textContent = 'Sign In';
                }
            });
        })();
    </script>
</body>
</html>
