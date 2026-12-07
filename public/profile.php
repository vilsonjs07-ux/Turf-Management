<?php
/**
 * Customer Profile, Notification Preferences & DPDP Privacy Controls.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = requireAuth(appPath('public/login.php'));
$prefs = $user['notification_prefs'] ?? ['email' => true, 'sms' => true, 'whatsapp' => false];
$locales = supportedLocales();

renderPublicHeader('Profile & Preferences', 'account');
?>

<main class="container" style="padding-top: 1.5rem; padding-bottom: 4rem;">
    <h1 style="margin-top: 0;">Profile &amp; Privacy Settings</h1>

    <div id="prof-alert" class="alert hidden" role="alert"></div>

    <section class="section-card">
        <h2>Player Details &amp; Notifications</h2>
        <form id="profile-form">
            <div class="form-group">
                <label class="form-label" for="prof-phone">Verified Mobile Number</label>
                <input id="prof-phone" type="text" class="form-input" value="<?= e($user['phone'] ?? '') ?>" disabled>
            </div>

            <div class="form-group">
                <label class="form-label" for="prof-name">Full Name</label>
                <input id="prof-name" type="text" class="form-input" value="<?= e($user['full_name']) ?>" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="prof-email">Email (for GST invoices &amp; reminders)</label>
                <input id="prof-email" type="email" class="form-input" value="<?= e($user['email'] ?? '') ?>" placeholder="player@example.in">
            </div>

            <div class="form-group" style="max-width: 240px;">
                <label class="form-label" for="prof-lang">Preferred Language</label>
                <select id="prof-lang" class="form-select">
                    <?php foreach ($locales as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $user['preferred_language'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="subcard">
                <span class="form-label">Booking Alert Channels</span>
                <label class="checkbox-row">
                    <input type="checkbox" id="pref-sms" <?= !empty($prefs['sms']) ? 'checked' : '' ?>>
                    <span>SMS confirmations &amp; match reminders</span>
                </label>
                <label class="checkbox-row">
                    <input type="checkbox" id="pref-email" <?= !empty($prefs['email']) ? 'checked' : '' ?>>
                    <span>Email GST invoices &amp; receipts</span>
                </label>
                <label class="checkbox-row" style="margin-bottom: 0;">
                    <input type="checkbox" id="pref-wa" <?= !empty($prefs['whatsapp']) ? 'checked' : '' ?>>
                    <span>WhatsApp match updates</span>
                </label>
            </div>

            <button type="submit" id="save-prof-btn" class="btn btn-primary">Save Preferences</button>
        </form>
    </section>

    <section class="section-card">
        <h2>Your Data &amp; DPDP Act Rights</h2>
        <p class="turf-card-loc">
            Download a machine-readable JSON copy of your profile, bookings, payments, and reviews,
            or permanently anonymise your personal details.
        </p>

        <div style="margin-bottom: 1.25rem;">
            <a href="../api/auth/privacy-data.php?action=export" class="btn btn-ghost">
                Download My Data (JSON)
            </a>
        </div>

        <form id="delete-account-form" class="subcard" style="border-color: #fecaca; background: #fef2f2;">
            <strong style="color: var(--color-danger); display: block; margin-bottom: 0.35rem;">Delete / Anonymise Account</strong>
            <p class="turf-card-loc" style="margin-top: 0;">
                This removes your phone, email, and name permanently while retaining statutory GST ledger records.
                Type <strong>DELETE</strong> to proceed.
            </p>
            <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
                <input id="delete-confirm" type="text" class="form-input" style="max-width: 220px;" placeholder="Type DELETE">
                <button type="submit" class="btn" style="background: var(--color-danger); color: #fff;">Delete My Account</button>
            </div>
        </form>
    </section>
</main>

<?php renderPublicFooter('account'); ?>
<script>
(() => {
    const alertEl = document.getElementById('prof-alert');

    function showAlert(msg, type = 'error') {
        alertEl.textContent = msg;
        alertEl.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
    }

    document.getElementById('profile-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const res = await MahixApi.post('../api/auth/profile.php', {
                full_name: document.getElementById('prof-name').value.trim(),
                email: document.getElementById('prof-email').value.trim(),
                preferred_language: document.getElementById('prof-lang').value,
                notification_prefs: {
                    sms: document.getElementById('pref-sms').checked,
                    email: document.getElementById('pref-email').checked,
                    whatsapp: document.getElementById('pref-wa').checked,
                },
            });
            showAlert(res.message, 'success');
        } catch (err) {
            showAlert(err.message);
        }
    });

    document.getElementById('delete-account-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const res = await MahixApi.post('../api/auth/privacy-data.php', {
                confirm_delete: document.getElementById('delete-confirm').value.trim(),
            });
            window.location.href = res.redirect || './index.php';
        } catch (err) {
            showAlert(err.message);
        }
    });
})();
</script>
