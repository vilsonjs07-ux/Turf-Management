<?php
/**
 * Shared Public Layout Renderer (Header, Mobile Bottom Tab Bar, Footer).
 */

declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

if (!function_exists('renderPublicHeader')) {
    function renderPublicHeader(string $pageTitle, string $activeNav = 'home'): void
    {
        $user = currentUser();
        $token = csrfToken();
        $locale = currentLocale();
        $locales = supportedLocales();
        $isStaffOrOwner = $user !== null && in_array($user['role'], [ROLE_OWNER, ROLE_STAFF, ROLE_SUPER_ADMIN], true);
        ?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#800000">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <link rel="manifest" href="./manifest.json">
    <link rel="icon" type="image/png" href="<?= e(assetUrl('assets/img/mahix-logo.png')) ?>">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/app.css')) ?>">
</head>
<body class="has-bottom-nav">
    <header class="site-header">
        <div class="container header-inner">
            <a href="./index.php" class="brand-badge" aria-label="Home">
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png')) ?>" alt="Mahix" class="brand-logo-img">
            </a>

            <nav class="desktop-nav" aria-label="Main navigation">
                <a href="./index.php" class="nav-link <?= $activeNav === 'home' ? 'is-active' : '' ?>"><?= e(t('nav.home')) ?></a>
                <a href="./turf.php?slug=playspots" class="nav-link <?= $activeNav === 'book' ? 'is-active' : '' ?>"><?= e(t('nav.book')) ?></a>
                <a href="./policies.php" class="nav-link <?= $activeNav === 'policies' ? 'is-active' : '' ?>"><?= e(t('nav.policies')) ?></a>
                <a href="./contact.php" class="nav-link <?= $activeNav === 'contact' ? 'is-active' : '' ?>"><?= e(t('nav.contact')) ?></a>
                <?php if ($user !== null): ?>
                    <a href="./my-bookings.php" class="nav-link <?= $activeNav === 'bookings' ? 'is-active' : '' ?>"><?= e(t('nav.bookings')) ?></a>
                    <a href="./profile.php" class="nav-link <?= $activeNav === 'account' ? 'is-active' : '' ?>">Profile</a>
                <?php endif; ?>
                <?php if ($isStaffOrOwner): ?>
                    <a href="../admin/index.php" class="nav-link"><?= e(t('nav.portal')) ?></a>
                <?php endif; ?>
            </nav>

            <div class="header-actions">
                <label class="sr-only" for="lang-switcher">Language</label>
                <select id="lang-switcher" class="lang-select" aria-label="Select language">
                    <?php foreach ($locales as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $locale === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>

                <?php if ($user !== null): ?>
                    <span class="user-chip hide-mobile"><?= e($user['full_name']) ?></span>
                    <button type="button" id="header-logout-btn" class="btn btn-ghost btn-sm"><?= e(t('nav.logout')) ?></button>
                <?php else: ?>
                    <a href="./login.php" class="btn btn-primary btn-sm"><?= e(t('nav.login')) ?></a>
                <?php endif; ?>

                <button
                    type="button"
                    id="mobile-menu-toggle"
                    class="mobile-menu-btn"
                    aria-label="Toggle navigation menu"
                    aria-expanded="false"
                    aria-controls="mobile-nav-drawer"
                >
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
            </div>
        </div>

        <nav id="mobile-nav-drawer" class="mobile-nav-drawer hidden" aria-label="Mobile menu">
            <div class="container mobile-nav-drawer-inner">
                <a href="./index.php" class="nav-link <?= $activeNav === 'home' ? 'is-active' : '' ?>"><?= e(t('nav.home')) ?></a>
                <a href="./turf.php?slug=playspots" class="nav-link <?= $activeNav === 'book' ? 'is-active' : '' ?>"><?= e(t('nav.book')) ?></a>
                <a href="./policies.php" class="nav-link <?= $activeNav === 'policies' ? 'is-active' : '' ?>"><?= e(t('nav.policies')) ?></a>
                <a href="./contact.php" class="nav-link <?= $activeNav === 'contact' ? 'is-active' : '' ?>"><?= e(t('nav.contact')) ?></a>
                <?php if ($user !== null): ?>
                    <a href="./my-bookings.php" class="nav-link <?= $activeNav === 'bookings' ? 'is-active' : '' ?>"><?= e(t('nav.bookings')) ?></a>
                    <a href="./profile.php" class="nav-link <?= $activeNav === 'account' ? 'is-active' : '' ?>">Profile</a>
                <?php endif; ?>
                <?php if ($isStaffOrOwner): ?>
                    <a href="../admin/index.php" class="nav-link"><?= e(t('nav.portal')) ?></a>
                <?php endif; ?>
            </div>
        </nav>
    </header>
        <?php
    }
}

if (!function_exists('renderPublicFooter')) {
    function renderPublicFooter(string $activeNav = 'home'): void
    {
        $user = currentUser();
        $isStaffOrOwner = $user !== null && in_array($user['role'], [ROLE_OWNER, ROLE_STAFF, ROLE_SUPER_ADMIN], true);
        ?>
    <footer class="site-footer">
        <div class="container footer-inner">
            <div>
                <strong><?= e(APP_NAME) ?></strong> &middot; India (INR / IST)
            </div>
            <div class="footer-links">
                <a href="./contact.php"><?= e(t('nav.contact')) ?></a>
                <a href="./policies.php"><?= e(t('footer.policies')) ?></a>
                <a href="../admin/login.php"><?= e(t('nav.portal')) ?></a>
            </div>
        </div>
    </footer>

    <!-- Mobile Bottom Tab Bar -->
    <nav class="mobile-bottom-nav" aria-label="Mobile navigation">
        <a href="./index.php" class="bottom-nav-item <?= $activeNav === 'home' ? 'is-active' : '' ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline>
            </svg>
            <span><?= e(t('nav.home')) ?></span>
        </a>
        <a href="./turf.php?slug=playspots" class="bottom-nav-item <?= $activeNav === 'book' ? 'is-active' : '' ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"></rect><path d="M16 2v4M8 2v4M3 10h18"></path>
            </svg>
            <span><?= e(t('nav.book')) ?></span>
        </a>
        <a href="./contact.php" class="bottom-nav-item <?= $activeNav === 'contact' ? 'is-active' : '' ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"></path>
            </svg>
            <span><?= e(t('nav.contact')) ?></span>
        </a>
        <?php if ($isStaffOrOwner): ?>
            <a href="../admin/index.php" class="bottom-nav-item">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z"></path>
                </svg>
                <span><?= e(t('nav.portal')) ?></span>
            </a>
        <?php else: ?>
            <a href="<?= $user ? './my-bookings.php' : './login.php' ?>" class="bottom-nav-item <?= ($activeNav === 'bookings' || $activeNav === 'account') ? 'is-active' : '' ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>
                </svg>
                <span><?= $user ? e(t('nav.bookings')) : e(t('nav.login')) ?></span>
            </a>
        <?php endif; ?>
    </nav>

    <script src="<?= e(assetUrl('assets/js/api.js')) ?>"></script>
    <script>
        (() => {
            const langSelect = document.getElementById('lang-switcher');
            if (langSelect) {
                langSelect.addEventListener('change', async () => {
                    try {
                        await MahixApi.post('../api/auth/language.php', { locale: langSelect.value });
                        window.location.reload();
                    } catch {
                        const url = new URL(window.location.href);
                        url.searchParams.set('lang', langSelect.value);
                        window.location.href = url.toString();
                    }
                });
            }

            const logoutBtn = document.getElementById('header-logout-btn');
            if (logoutBtn) {
                logoutBtn.addEventListener('click', async () => {
                    await MahixApi.post('../api/auth/logout.php', {});
                    window.location.href = './index.php';
                });
            }

            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('./sw.js').catch(() => {});
            }

            const menuBtn = document.getElementById('mobile-menu-toggle');
            const menuDrawer = document.getElementById('mobile-nav-drawer');
            if (menuBtn && menuDrawer) {
                menuBtn.addEventListener('click', () => {
                    const isOpen = !menuDrawer.classList.contains('hidden');
                    menuDrawer.classList.toggle('hidden', isOpen);
                    menuBtn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                });
            }
        })();
    </script>
</body>
</html>
        <?php
    }
}
