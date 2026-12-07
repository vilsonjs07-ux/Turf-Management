<?php
/**
 * Dedicated GST-Compliant Tax Invoice View (Printable / PDF via Browser Print).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireAuth(appPath('public/login.php'));
$code = trim((string) ($_GET['code'] ?? ''));

if ($code === '') {
    http_response_code(422);
    exit('Booking code is required.');
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT b.*, t.name AS turf_name, t.address_line1, t.area, t.city, t.state, t.pincode,
            t.gstin AS turf_gstin, t.gst_rate_pct, t.timezone,
            op.business_name
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     LEFT JOIN owner_profiles op ON op.user_id = t.owner_id
     WHERE b.booking_code = :code
     LIMIT 1'
);
$stmt->execute([':code' => $code]);
$b = $stmt->fetch();

if (!$b) {
    http_response_code(404);
    exit('Invoice not found.');
}

if ((int) $b['user_id'] !== $user['id'] && $user['role'] !== ROLE_SUPER_ADMIN) {
    requireTurfAccess((int) $b['turf_id']);
}

$itStmt = $pdo->prepare(
    'SELECT bi.*, p.name AS pitch_name
     FROM booking_items bi
     INNER JOIN pitches p ON p.id = bi.pitch_id
     WHERE bi.booking_id = :bid
     ORDER BY bi.start_utc ASC'
);
$itStmt->execute([':bid' => (int) $b['id']]);
$items = $itStmt->fetchAll();

$tz = (string) $b['timezone'];
$halfGst = number_format((float) $b['gst_rate_pct'] / 2, 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Invoice <?= e($b['invoice_number'] ?: $b['booking_code']) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/app.css')) ?>">
    <style>
        .inv-sheet { max-width: 780px; margin: 1.5rem auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 2rem; }
        .inv-head { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 1rem; border-bottom: 2px solid #0f172a; padding-bottom: 1rem; margin-bottom: 1.25rem; }
        .inv-table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        .inv-table th, .inv-table td { padding: 0.6rem; border: 1px solid #cbd5e1; text-align: left; }
        .inv-table th { background: #f8fafc; }
        @media (max-width: 600px) {
            .inv-sheet { margin: 0.75rem; padding: 1rem; }
            .inv-meta { text-align: left !important; }
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .inv-sheet { border: 0; margin: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="inv-sheet">
        <div class="no-print" style="display:flex; justify-content:space-between; margin-bottom:1rem;">
            <a href="javascript:history.back()" class="btn btn-ghost btn-sm">&larr; Back</a>
            <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">Print / Save PDF</button>
        </div>

        <div class="inv-head">
            <div>
                <img src="<?= e(assetUrl('assets/img/mahix-logo.png')) ?>" alt="Mahix" style="height:38px; width:auto; margin-bottom:0.4rem;">
                <h1 style="margin:0; font-size:1.35rem; color:#800000;">TAX INVOICE</h1>
                <div><strong><?= e($b['business_name'] ?: $b['turf_name']) ?></strong></div>
                <div class="turf-card-loc">
                    <?= e($b['address_line1']) ?>, <?= e($b['area']) ?>, <?= e($b['city']) ?>, <?= e($b['state']) ?> - <?= e($b['pincode']) ?>
                </div>
                <?php if (!empty($b['turf_gstin'])): ?>
                    <div><strong>GSTIN:</strong> <?= e($b['turf_gstin']) ?> &middot; <strong>SAC:</strong> 999652</div>
                <?php endif; ?>
            </div>
            <div class="inv-meta" style="text-align:right;">
                <div><strong>Invoice No:</strong> <?= e($b['invoice_number'] ?: 'PENDING-' . $b['booking_code']) ?></div>
                <div><strong>Booking ID:</strong> <?= e($b['booking_code']) ?></div>
                <div><strong>Date:</strong> <?= e(utcToTurfLocal((string) $b['created_at'], $tz, 'd M Y')) ?></div>
                <div><strong>Place of Supply:</strong> <?= e($b['state']) ?></div>
            </div>
        </div>

        <div style="margin-bottom:1rem;">
            <strong>Billed To:</strong> <?= e($b['customer_name']) ?> (<?= e($b['customer_phone']) ?>)
            <?php if (!empty($b['customer_email'])): ?> &middot; <?= e($b['customer_email']) ?><?php endif; ?>
        </div>

        <div class="table-wrap">
        <table class="inv-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Description (Turf Slot)</th>
                    <th>SAC</th>
                    <th>Amount (INR)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $it): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td>
                            <?= e($b['turf_name']) ?> - <?= e($it['pitch_name']) ?><br>
                            <small><?= e(utcToTurfLocal((string) $it['start_utc'], $tz, 'd M Y, h:i A')) ?> - <?= e(utcToTurfLocal((string) $it['end_utc'], $tz, 'h:i A')) ?></small>
                        </td>
                        <td>999652</td>
                        <td>Rs <?= number_format((float) $it['item_total'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <div style="max-width:340px; margin-left:auto; display:grid; gap:0.35rem;">
            <div style="display:flex; justify-content:space-between;"><span>Slot Subtotal</span><span>Rs <?= number_format((float) $b['subtotal_amount'], 2) ?></span></div>
            <?php if ((float) $b['discount_amount'] > 0): ?>
                <div style="display:flex; justify-content:space-between;"><span>Discount</span><span>- Rs <?= number_format((float) $b['discount_amount'], 2) ?></span></div>
            <?php endif; ?>
            <div style="display:flex; justify-content:space-between;"><span>Taxable Value</span><span>Rs <?= number_format((float) $b['taxable_amount'], 2) ?></span></div>
            <div style="display:flex; justify-content:space-between;"><span>CGST (<?= e($halfGst) ?>%)</span><span>Rs <?= number_format((float) $b['cgst_amount'], 2) ?></span></div>
            <div style="display:flex; justify-content:space-between;"><span>SGST (<?= e($halfGst) ?>%)</span><span>Rs <?= number_format((float) $b['sgst_amount'], 2) ?></span></div>
            <hr style="border:0; border-top:1px solid #0f172a; margin:0.25rem 0;">
            <div style="display:flex; justify-content:space-between; font-size:1.08rem;"><strong>Grand Total</strong><strong>Rs <?= number_format((float) $b['total_amount'], 2) ?></strong></div>
            <div style="display:flex; justify-content:space-between;"><span>Amount Paid</span><span>Rs <?= number_format((float) $b['amount_paid'], 2) ?></span></div>
            <div style="display:flex; justify-content:space-between;"><span>Balance Due</span><span>Rs <?= number_format((float) $b['balance_due'], 2) ?></span></div>
        </div>

        <p class="turf-card-loc" style="margin-top:2rem; border-top:1px solid #e2e8f0; padding-top:0.75rem;">
            This is a computer-generated GST tax invoice for <?= e(APP_NAME) ?>.
        </p>
    </div>
</body>
</html>
