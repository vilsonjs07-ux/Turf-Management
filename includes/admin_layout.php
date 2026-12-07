<?php
/**
 * Shared Owner / Staff / Super Admin Layout & Turf Scope Helpers.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (!function_exists('getAccessibleTurfs')) {
    /**
     * Return active turfs accessible to the logged-in admin/owner/staff user.
     *
     * @return array<int, array<string, mixed>>
     */
    function getAccessibleTurfs(array $user): array
    {
        $pdo = getDB();

        if ($user['role'] === ROLE_SUPER_ADMIN) {
            return $pdo->query(
                'SELECT id, name, slug, area, city, timezone, opening_time, closing_time, slot_duration_mins, approval_status
                 FROM turfs ORDER BY id ASC'
            )->fetchAll();
        }

        if ($user['role'] === ROLE_OWNER) {
            $stmt = $pdo->prepare(
                'SELECT id, name, slug, area, city, timezone, opening_time, closing_time, slot_duration_mins, approval_status
                 FROM turfs WHERE owner_id = :uid ORDER BY id ASC'
            );
            $stmt->execute([':uid' => $user['id']]);
            return $stmt->fetchAll();
        }

        if ($user['role'] === ROLE_STAFF) {
            $stmt = $pdo->prepare(
                'SELECT t.id, t.name, t.slug, t.area, t.city, t.timezone, t.opening_time, t.closing_time,
                        t.slot_duration_mins, t.approval_status, s.permissions_json
                 FROM staff s
                 INNER JOIN turfs t ON t.id = s.turf_id
                 WHERE s.user_id = :uid AND s.is_active = 1
                 ORDER BY t.id ASC'
            );
            $stmt->execute([':uid' => $user['id']]);
            return $stmt->fetchAll();
        }

        return [];
    }
}

if (!function_exists('resolveSelectedTurf')) {
    function resolveSelectedTurf(array $user): ?array
    {
        $turfs = getAccessibleTurfs($user);
        if (count($turfs) === 0) {
            return null;
        }
        $reqId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 0;
        foreach ($turfs as $t) {
            if ((int) $t['id'] === $reqId) {
                return $t;
            }
        }
        return $turfs[0];
    }
}

if (!function_exists('renderAdminHeader')) {
    function renderAdminHeader(string $pageTitle, string $activeNav, array $user, ?array $activeTurf = null): void
    {
        $token = csrfToken();
        $isOwnerOrAdmin = in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true);
        $isSuperAdmin = $user['role'] === ROLE_SUPER_ADMIN;
        $perms = [];
        if ($user['role'] === ROLE_STAFF && $activeTurf !== null) {
            $perms = getStaffPermissions($user['id'], (int) $activeTurf['id']) ?? [];
        }

        $navItems = [];
        if ($isOwnerOrAdmin) {
            $navItems[] = ['key' => 'dashboard', 'href' => './index.php', 'label' => 'Dashboard'];
        }
        if ($isOwnerOrAdmin || !empty($perms['calendar_view'])) {
            $navItems[] = ['key' => 'calendar', 'href' => './calendar.php', 'label' => 'Calendar & Walk-in'];
        }
        if ($isOwnerOrAdmin) {
            $navItems[] = ['key' => 'bookings', 'href' => './bookings.php', 'label' => 'Bookings & CSV'];
            $navItems[] = ['key' => 'pricing', 'href' => './pricing.php', 'label' => 'Pricing & Coupons'];
            $navItems[] = ['key' => 'setup', 'href' => './turf-setup.php', 'label' => 'Turf Setup'];
            $navItems[] = ['key' => 'customers', 'href' => './customers.php', 'label' => 'Customers'];
            $navItems[] = ['key' => 'reports', 'href' => './reports.php', 'label' => 'Reports'];
            $navItems[] = ['key' => 'staff', 'href' => './staff.php', 'label' => 'Staff'];
        } elseif (!empty($perms['view_reports'])) {
            $navItems[] = ['key' => 'reports', 'href' => './reports.php', 'label' => 'Reports'];
        }
        if ($isSuperAdmin) {
            $navItems[] = ['key' => 'superadmin', 'href' => './super-admin.php', 'label' => 'Platform Admin'];
        }
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?> Portal</title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/app.css', '../public/')) ?>">
    <style>
        .admin-shell { display: grid; grid-template-columns: 1fr; min-height: 100dvh; }
        .admin-mobile-bar { position: sticky; top: 0; z-index: 45; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; background: #042464; color: #f8fafc; padding: 0.65rem 1rem; border-bottom: 1px solid rgba(255, 255, 255, 0.14); }
        .admin-menu-btn { display: inline-flex; align-items: center; gap: 0.4rem; background: rgba(255, 255, 255, 0.12); color: #ffffff; border: 1px solid rgba(255, 255, 255, 0.25); border-radius: 8px; padding: 0.45rem 0.75rem; font: inherit; font-size: 0.88rem; font-weight: 700; cursor: pointer; min-height: 38px; }
        .admin-sidebar { background: #042464; color: #e2e8f0; padding: 1rem; display: none; flex-direction: column; gap: 0.4rem; border-bottom: 1px solid #334155; }
        .admin-sidebar.is-open { display: flex; }
        .admin-sidebar a { color: #dbeafe; padding: 0.65rem 0.85rem; border-radius: 8px; font-weight: 600; font-size: 0.95rem; display: block; }
        .admin-sidebar a:hover, .admin-sidebar a.is-active { background: #800000; color: #ffffff; text-decoration: none; }
        .admin-main { padding: 1rem; min-width: 0; }
        .admin-main .form-input[type="file"] { max-width: 100%; overflow: hidden; }
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(160px, 100%), 1fr)); gap: 0.85rem; margin-bottom: 1.25rem; }
        .kpi-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.9rem 1rem; box-shadow: var(--shadow-sm); min-width: 0; }
        .kpi-label { font-size: 0.82rem; color: var(--color-text-muted); font-weight: 600; }
        .kpi-val { font-size: clamp(1.25rem, 3vw, 1.65rem); font-weight: 800; color: var(--color-text); margin-top: 0.25rem; word-break: break-word; }
        .table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; max-width: 100%; }
        .data-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        .data-table th, .data-table td { text-align: left; padding: 0.65rem 0.75rem; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .data-table th { background: #f8fafc; font-weight: 700; color: var(--color-text-muted); font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap; }
        .cal-grid { display: grid; gap: 0.6rem; }
        .cal-slot { border-radius: 8px; padding: 0.6rem 0.8rem; border: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; }
        .cal-slot.st-available { background: #ffffff; border-color: #93c5fd; }
        .cal-slot.st-confirmed { background: #fde8e8; border-color: #800000; }
        .cal-slot.st-checked_in { background: #dbeafe; border-color: #042464; }
        .cal-slot.st-pending { background: #fef3c7; border-color: #d97706; }
        .cal-slot.st-blocked { background: #fee2e2; border-color: #ef4444; }
        .cal-slot.st-past { background: #f1f5f9; color: #64748b; }
        .bar-track { height: 12px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .bar-fill { height: 100%; background: #800000; border-radius: 999px; }
        @media (max-width: 599px) {
            .admin-main h1 { font-size: 1.4rem; }
            .admin-main .section-card { padding: 1rem; }
        }
        @media (min-width: 900px) {
            .admin-shell { grid-template-columns: 245px 1fr; }
            .admin-mobile-bar { display: none; }
            .admin-sidebar { display: flex; position: sticky; top: 0; height: 100dvh; padding: 1.25rem 1rem; overflow-y: auto; border-bottom: 0; }
            .admin-main { padding: 1.75rem 2rem; }
        }
    </style>
</head>
<body>
<div class="admin-shell">
    <div class="admin-mobile-bar">
        <div style="display:flex; align-items:center; gap:0.55rem; min-width:0;">
            <span class="brand-logo-badge">
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png', '../public/')) ?>" alt="Mahix" style="height:24px; width:auto; display:block;">
            </span>
            <span class="pill" style="font-size:0.7rem;"><?= e(strtoupper($user['role'])) ?></span>
        </div>
        <button type="button" id="admin-menu-toggle" class="admin-menu-btn" aria-expanded="false" aria-controls="admin-sidebar-nav">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
            <span>Menu</span>
        </button>
    </div>
    <aside id="admin-sidebar-nav" class="admin-sidebar" aria-label="Venue portal navigation">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:0.5rem; margin-bottom: 0.85rem;">
            <span class="brand-logo-badge">
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png', '../public/')) ?>" alt="Mahix" style="height:28px; width:auto; display:block;">
            </span>
            <span class="pill" style="font-size:0.72rem;"><?= e(strtoupper($user['role'])) ?></span>
        </div>
        <?php if ($activeTurf): ?>
            <div style="font-size:0.82rem; color:#94a3b8; margin-bottom:0.75rem;">
                Venue: <strong style="color:#f8fafc;"><?= e($activeTurf['name']) ?></strong>
            </div>
        <?php endif; ?>

        <nav style="display:flex; flex-direction:column; gap:0.25rem; flex:1;">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['href']) ?>" class="<?= $activeNav === $item['key'] ? 'is-active' : '' ?>">
                    <?= e($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div style="border-top: 1px solid #334155; padding-top: 0.75rem; margin-top: 1rem;">
            <div style="font-size:0.85rem; margin-bottom:0.5rem;"><?= e($user['full_name']) ?></div>
            <a href="../public/index.php" style="padding:0.4rem 0; font-size:0.85rem;">View Public Site &rarr;</a>
            <button type="button" id="admin-logout-btn" class="btn btn-ghost btn-sm btn-block" style="margin-top:0.4rem; color:#f8fafc; border-color:#475569;">Sign Out</button>
        </div>
    </aside>
    <main class="admin-main">
        <?php
    }
}

if (!function_exists('renderAdminFooter')) {
    function renderAdminFooter(): void
    {
        ?>
    </main>
</div>
<script src="<?= e(assetUrl('assets/js/api.js', '../public/')) ?>"></script>
<script>
    document.getElementById('admin-logout-btn')?.addEventListener('click', async () => {
        await MahixApi.post('../api/auth/logout.php', {});
        window.location.href = './login.php';
    });
    (() => {
        const btn = document.getElementById('admin-menu-toggle');
        const nav = document.getElementById('admin-sidebar-nav');
        if (btn && nav) {
            btn.addEventListener('click', () => {
                const open = nav.classList.toggle('is-open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }
    })();
</script>
</body>
</html>
        <?php
    }
}
