<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$existingUser = currentUser();
$rawNext = trim((string) ($_GET['next'] ?? ''));
// Only allow safe local relative paths inside /public/ (prevent open redirects)
$safeNext = ($rawNext !== '' && preg_match('/^\.\/[a-zA-Z0-9_\-\.?=&%]+$/', $rawNext)) ? $rawNext : '';

if ($existingUser !== null) {
    header('Location: ' . ($safeNext !== '' && $existingUser['role'] === ROLE_CUSTOMER ? $safeNext : redirectPathForRole($existingUser['role'])));
    exit;
}

$token = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title>Player Login | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/app.css')) ?>">
</head>
<body>
    <main class="auth-shell">
        <section class="auth-card" aria-labelledby="login-heading">
            <div class="brand-badge">
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png')) ?>" alt="Mahix" class="brand-logo-img">
            </div>

            <h1 id="login-heading" class="auth-title">Play Today. Book in Seconds.</h1>
            <p class="auth-subtitle">Sign in or create your player account using a 6-digit SMS OTP.</p>

            <div id="alert-box" class="alert hidden" role="alert" aria-live="polite"></div>

            <!-- Step 1: Phone Input -->
            <form id="otp-request-form" novalidate>
                <div class="form-group">
                    <label for="phone" class="form-label">Mobile Number (India)</label>
                    <div class="input-prefix-wrap">
                        <span class="input-prefix">+91</span>
                        <input
                            id="phone"
                            name="phone"
                            type="tel"
                            inputmode="numeric"
                            autocomplete="tel-national"
                            maxlength="10"
                            class="form-input"
                            placeholder="9876543210"
                            required
                        >
                    </div>
                </div>
                <button type="submit" id="send-otp-btn" class="btn btn-accent btn-block">
                    Send OTP
                </button>
            </form>

            <!-- Step 2: OTP Verification + New Customer Registration -->
            <form id="otp-verify-form" class="hidden" novalidate>
                <p id="otp-sent-note" class="auth-subtitle" style="margin-bottom: 1rem;"></p>

                <div id="dev-otp-banner" class="alert alert-info hidden"></div>

                <div class="form-group">
                    <label for="otp" class="form-label">6-Digit OTP</label>
                    <input
                        id="otp"
                        name="otp"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        class="form-input"
                        placeholder="Enter 6-digit code"
                        required
                    >
                </div>

                <div id="new-user-fields" class="hidden">
                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name</label>
                        <input
                            id="full_name"
                            name="full_name"
                            type="text"
                            autocomplete="name"
                            maxlength="120"
                            class="form-input"
                            placeholder="e.g. Siddharth Sen"
                        >
                    </div>

                    <div class="subcard">
                        <label class="checkbox-row">
                            <input type="checkbox" id="is_minor" name="is_minor">
                            <span>Player is under 18 years old (guardian consent required)</span>
                        </label>

                        <div id="guardian-fields" class="hidden" style="margin-top: 0.75rem;">
                            <div class="form-group">
                                <label for="guardian_name" class="form-label">Parent / Guardian Name</label>
                                <input id="guardian_name" name="guardian_name" type="text" class="form-input" placeholder="Guardian full name">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="guardian_phone" class="form-label">Guardian Mobile Number</label>
                                <div class="input-prefix-wrap">
                                    <span class="input-prefix">+91</span>
                                    <input id="guardian_phone" name="guardian_phone" type="tel" inputmode="numeric" maxlength="10" class="form-input" placeholder="98XXXXXXXX">
                                </div>
                            </div>
                        </div>
                    </div>

                    <label class="checkbox-row">
                        <input type="checkbox" id="accept_terms" name="accept_terms">
                        <span>I agree to the Terms of Service, Refund Policy &amp; DPDP Privacy Policy.</span>
                    </label>

                    <label class="checkbox-row">
                        <input type="checkbox" id="accept_waiver" name="accept_waiver">
                        <span>I accept the Sports Injury &amp; Turf Safety Waiver.</span>
                    </label>
                </div>

                <button type="submit" id="verify-otp-btn" class="btn btn-primary btn-block" style="margin-top: 0.5rem;">
                    Verify &amp; Continue
                </button>

                <button type="button" id="change-phone-btn" class="btn btn-ghost btn-block" style="margin-top: 0.6rem;">
                    Change Number / Resend OTP
                </button>
            </form>

            <div class="auth-footer">
                <span>Turf Owner or Staff?</span>
                <a href="../admin/login.php">Sign in to Venue Portal &rarr;</a>
            </div>
        </section>
    </main>

    <script src="<?= e(assetUrl('assets/js/api.js')) ?>"></script>
    <script>
        (() => {
            const reqForm = document.getElementById('otp-request-form');
            const verifyForm = document.getElementById('otp-verify-form');
            const alertBox = document.getElementById('alert-box');
            const devBanner = document.getElementById('dev-otp-banner');
            const sentNote = document.getElementById('otp-sent-note');
            const newUserFields = document.getElementById('new-user-fields');
            const isMinorCheckbox = document.getElementById('is_minor');
            const guardianFields = document.getElementById('guardian-fields');
            const sendBtn = document.getElementById('send-otp-btn');
            const verifyBtn = document.getElementById('verify-otp-btn');
            const changeBtn = document.getElementById('change-phone-btn');

            let activePhone = '';
            let isExistingUser = true;

            function showAlert(message, type = 'error') {
                alertBox.textContent = message;
                alertBox.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
            }

            function clearAlert() {
                alertBox.className = 'alert hidden';
                alertBox.textContent = '';
            }

            isMinorCheckbox.addEventListener('change', () => {
                guardianFields.classList.toggle('hidden', !isMinorCheckbox.checked);
            });

            changeBtn.addEventListener('click', () => {
                clearAlert();
                devBanner.classList.add('hidden');
                verifyForm.classList.add('hidden');
                reqForm.classList.remove('hidden');
            });

            reqForm.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                clearAlert();
                sendBtn.disabled = true;
                sendBtn.textContent = 'Sending...';

                try {
                    const phone = document.getElementById('phone').value.trim();
                    const data = await MahixApi.post('../api/auth/request-otp.php', {
                        phone,
                        purpose: 'login',
                    });

                    activePhone = data.phone;
                    isExistingUser = Boolean(data.is_existing_user);

                    sentNote.textContent = `Enter the 6-digit OTP sent to ${activePhone}.`;
                    newUserFields.classList.toggle('hidden', isExistingUser);

                    if (data.dev_otp) {
                        devBanner.textContent = `Local Dev Mode OTP: ${data.dev_otp}`;
                        devBanner.classList.remove('hidden');
                    } else {
                        devBanner.classList.add('hidden');
                    }

                    reqForm.classList.add('hidden');
                    verifyForm.classList.remove('hidden');
                    document.getElementById('otp').focus();
                } catch (err) {
                    showAlert(err.message);
                } finally {
                    sendBtn.disabled = false;
                    sendBtn.textContent = 'Send OTP';
                }
            });

            verifyForm.addEventListener('submit', async (ev) => {
                ev.preventDefault();
                clearAlert();
                verifyBtn.disabled = true;
                verifyBtn.textContent = 'Verifying...';

                try {
                    const payload = {
                        phone: activePhone,
                        otp: document.getElementById('otp').value.trim(),
                        purpose: 'login',
                    };

                    if (!isExistingUser) {
                        payload.full_name = document.getElementById('full_name').value.trim();
                        payload.accept_terms = document.getElementById('accept_terms').checked;
                        payload.accept_waiver = document.getElementById('accept_waiver').checked;
                        payload.is_minor = isMinorCheckbox.checked;
                        if (isMinorCheckbox.checked) {
                            payload.guardian_name = document.getElementById('guardian_name').value.trim();
                            payload.guardian_phone = document.getElementById('guardian_phone').value.trim();
                        }
                    }

                    const data = await MahixApi.post('../api/auth/verify-otp.php', payload);
                    showAlert('Login successful! Redirecting...', 'success');
                    const safeNext = <?= json_encode($safeNext) ?>;
                    window.location.href = (safeNext && data.user?.role === 'customer') ? safeNext : (data.redirect || './index.php');
                } catch (err) {
                    showAlert(err.message);
                } finally {
                    verifyBtn.disabled = false;
                    verifyBtn.textContent = 'Verify & Continue';
                }
            });
        })();
    </script>
</body>
</html>
