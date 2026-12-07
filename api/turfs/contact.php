<?php
/**
 * POST /api/turfs/contact.php
 * Handles contact form inquiries with CSRF validation, DB rate limiting,
 * owner email notification, and notifications table persistence.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rate_limit.php';
require_once __DIR__ . '/../../includes/mailer.php';

requireHttpMethod('POST');
requireCsrf();

$ip = getClientIp();
$limit = checkRateLimit('contact_ip:' . $ip, 5, 900, 900);
if (!$limit['allowed']) {
    jsonError(
        sprintf('Too many inquiries submitted. Please try again in %d minutes.', (int) ceil($limit['retry_after_seconds'] / 60)),
        429
    );
}

$input = getJsonInput();
$fullName = trim((string) ($input['full_name'] ?? ''));
$rawPhone = trim((string) ($input['phone'] ?? ''));
$emailRaw = strtolower(trim((string) ($input['email'] ?? '')));
$topic = trim((string) ($input['topic'] ?? 'General Inquiry'));
$message = trim((string) ($input['message'] ?? ''));

if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
    jsonError('Please enter your full name (2-120 characters).', 422);
}

$phone = normalizeIndianPhone($rawPhone);
if ($phone === null) {
    jsonError('Please enter a valid 10-digit Indian mobile number.', 422);
}

if ($emailRaw !== '' && !filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
    jsonError('Please enter a valid email address.', 422);
}

if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
    jsonError('Message must be between 10 and 2000 characters.', 422);
}

$allowedTopics = [
    'Slot Booking Inquiry',
    'Corporate / Group Tournament',
    'Cancellation & Refund Support',
    'Partnership / Feedback',
    'General Inquiry',
];
if (!in_array($topic, $allowedTopics, true)) {
    $topic = 'General Inquiry';
}

$pdo = getDB();
$turfStmt = $pdo->query(
    "SELECT t.id, t.name, u.email AS owner_email
     FROM turfs t
     INNER JOIN users u ON u.id = t.owner_id
     WHERE t.approval_status = 'approved' AND t.is_active = 1
     ORDER BY t.id ASC
     LIMIT 1"
);
$turf = $turfStmt->fetch();

$recipientEmail = ($turf && filter_var($turf['owner_email'] ?? '', FILTER_VALIDATE_EMAIL))
    ? (string) $turf['owner_email']
    : (string) env('MAIL_FROM_ADDRESS', 'bookings@mahixturf.in');

$venueName = $turf['name'] ?? APP_NAME;
$user = currentUser();

$subject = sprintf('[%s Contact] %s - %s', $venueName, $topic, $fullName);
$htmlBody = sprintf(
    '<h2>New Contact Inquiry (%s)</h2><p><strong>Name:</strong> %s<br><strong>Mobile:</strong> %s<br><strong>Email:</strong> %s<br><strong>Topic:</strong> %s</p><p><strong>Message:</strong><br>%s</p>',
    e($venueName),
    e($fullName),
    e($phone),
    e($emailRaw !== '' ? $emailRaw : 'Not provided'),
    e($topic),
    nl2br(e($message))
);
$textBody = sprintf(
    "New Contact Inquiry (%s)\nName: %s\nMobile: %s\nEmail: %s\nTopic: %s\n\n%s",
    $venueName,
    $fullName,
    $phone,
    $emailRaw !== '' ? $emailRaw : 'Not provided',
    $topic,
    $message
);

$mailResult = sendEmailNotification(
    $recipientEmail,
    $subject,
    $htmlBody,
    $textBody,
    $user ? $user['id'] : null,
    null,
    'contact_inquiry'
);

recordAuditLog(
    $user ? $user['id'] : null,
    $user ? $user['role'] : 'guest',
    'contact.inquiry_submitted',
    'notifications',
    null,
    null,
    ['topic' => $topic, 'phone' => $phone]
);

if (!$mailResult['sent'] && APP_ENV === 'production') {
    jsonError('Could not deliver your message right now. Please call us directly.', 502);
}

jsonSuccess([
    'message' => 'Thank you! Your message has been sent to the ' . $venueName . ' team. We will get back to you shortly.',
]);
