# Playspots — Turf Management & Slot Booking Platform

Production-ready multi-sport turf booking and venue operations web application built strictly with **HTML5, CSS3, Vanilla JavaScript (ES6+), PHP 8+ (PDO), and MySQL 8 / MariaDB** — zero frameworks, zero npm build step, shared-hosting & cPanel ready.

- **Market:** India (`INR` / `Rs`), GST-compliant (`CGST` + `SGST`, `SAC 999652`)
- **Timezone:** Stored in `UTC`, rendered in venue timezone (`Asia/Kolkata`)
- **Sports:** Football & Cricket (supports full-ground / split-pitch hierarchy via `parent_pitch_id`)
- **PWA:** Installable mobile-first web app ([`public/manifest.json`](public/manifest.json), [`public/sw.js`](public/sw.js))
- **Languages:** English + Tamil ([`lang/en.json`](lang/en.json), [`lang/ta.json`](lang/ta.json))

---

## Folder Structure

```text
/config         Environment loader (env.php), constants.php, PDO factory (db.php) [.htaccess blocked]
/includes       Auth/RBAC, CSRF, DB rate limiter, pricing, availability, payment gateway,
                cancellation/refunds, mailer, SMS, QR SVG generator, i18n, shared layouts
/api            Standardized JSON APIs ({success, data, error}):
                  auth/, turfs/, slots/, bookings/, payments/, webhooks/, admin/
/public         Customer storefront, PWA manifest/SW, checkout, QR confirmation, invoice,
                my-bookings, profile, policies, assets (CSS/JS + .min production assets)
/admin          Owner, Staff & Super Admin portals (dashboard, calendar, bookings, pricing,
                turf-setup, customers, reports, staff, super-admin)
/cron           cPanel CLI cron scripts (release_holds.php, send_reminders.php) [.htaccess blocked]
/lang           Translation dictionaries (en.json, ta.json)
/uploads        Turf media storage (PHP execution blocked via uploads/.htaccess)
/sql            schema.sql (23 InnoDB tables) and seed.sql [.htaccess blocked]
```

---

## 1. Local Setup (XAMPP)

1. Place the project in `C:\xampp\htdocs\turf` (or `e:\turf` with an Apache VirtualHost).
2. Create `.env` from `.env.example`:
   ```powershell
   Copy-Item .env.example .env
   ```
   Recommended local dev settings:
   ```ini
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://localhost/turf/public
   DB_HOST=127.0.0.1
   DB_NAME=mahix_turf
   DB_USER=root
   DB_PASS=
   SMS_PROVIDER=log
   PAYMENT_GATEWAY=razorpay
   RAZORPAY_KEY_ID=
   SESSION_SECURE=false
   ```
   *(With `APP_ENV=local` and empty `RAZORPAY_KEY_ID`, `SMS_PROVIDER=log` shows OTPs in the dev banner/log and checkout uses the signed local UPI simulator.)*
3. Create database & import SQL:
   ```sql
   CREATE DATABASE mahix_turf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   ```powershell
   mysql -u root -p mahix_turf < sql/schema.sql
   mysql -u root -p mahix_turf < sql/seed.sql
   ```
4. Verify PHP syntax & DB UTC session:
   ```powershell
   Get-ChildItem -Recurse -Filter *.php . | ForEach-Object { php -l $_.FullName }
   php -r "require 'config/db.php'; var_dump(getDB()->query('SELECT @@session.time_zone AS tz, COUNT(*) AS tbls FROM information_schema.tables WHERE table_schema = DATABASE()')->fetch());"
   ```
5. Open in browser:
   - Storefront: `http://localhost/turf/public/index.php`
   - Player OTP Login: `http://localhost/turf/public/login.php` (`9876543210` for seeded player)
   - Owner / Staff / Admin Login: `http://localhost/turf/admin/login.php`

### Seeded Dev Credentials (Change Before Production!)

| Role | Login Identifier | Password / Method |
| --- | --- | --- |
| Super Admin | `admin@mahixturf.in` | `MahixDev@2026` |
| Turf Owner | `owner@mahixturf.in` | `MahixDev@2026` |
| Ground Staff | `staff@mahixturf.in` | `MahixDev@2026` |
| Customer | `+919876543210` | SMS OTP |

---

## 2. Production Deployment Guide (cPanel Shared Hosting)

1. **Upload Application Code:**
   - Upload all folders into `/home/USERNAME/public_html/` (or your addon domain document root).
   - Ensure Apache `mod_rewrite`, `mod_headers`, `mod_expires`, and `mod_deflate` are enabled (standard on cPanel).
2. **Place `.env` Outside Web Root:**
   - Upload your production `.env` to `/home/USERNAME/.env` (one level **above** `public_html`). `config/env.php` checks the parent directory first.
   - Production `.env` checklist:
     - `APP_ENV=production`
     - `APP_DEBUG=false` (automatically disables `display_errors`, enables `.min.css`/`.min.js` via `assetUrl()`, and disables mock payment/OTP modes)
     - `APP_URL=https://yourdomain.com/public`
     - `APP_KEY=<64-char random hex>`
     - `SESSION_SECURE=true`
     - Configure live `MSG91_*` (or `TWILIO_*`), `RAZORPAY_*` (including `RAZORPAY_WEBHOOK_SECRET`), and `MAIL_*` SMTP credentials.
3. **Force HTTPS:**
   - Enable AutoSSL / Let's Encrypt in cPanel, then uncomment the HTTPS redirect block at the bottom of `.htaccess`.
4. **Optional PHPMailer Library:**
   - Out of the box, `includes/mailer.php` includes a native PHP 8+ STARTTLS/SSL SMTP client. To use PHPMailer directly, drop PHPMailer's `src/` folder into `/includes/lib/PHPMailer/src/` (or install via Composer `vendor/`).
5. **Configure Razorpay Webhook:**
   - In Razorpay Dashboard -> Webhooks, add `https://yourdomain.com/api/webhooks/payment.php`
   - Subscribe to `payment.captured` and `order.paid`
   - Set the exact secret in `.env` as `RAZORPAY_WEBHOOK_SECRET`.
6. **Configure cPanel Cron Jobs:**
   - Every minute (`* * * * *`):
     ```bash
     /usr/local/bin/php /home/USERNAME/public_html/cron/release_holds.php >/dev/null 2>&1
     ```
   - Every 15 minutes (`*/15 * * * *`):
     ```bash
     /usr/local/bin/php /home/USERNAME/public_html/cron/send_reminders.php >/dev/null 2>&1
     ```
7. **Reset Passwords:**
   - Immediately change all seeded user passwords (`admin@mahixturf.in`, `owner@mahixturf.in`, `staff@mahixturf.in`) or remove `seed.sql` test customer/booking rows before launch.

---

## 3. Mandatory Verification Test Checklist

### A. Double-Booking & Pitch-Split Overlap Prevention
- [ ] **Concurrent Hold Race:** Open `public/turf.php` in two browsers/tabs for the same date/pitch/slot. Click **Proceed to Checkout** simultaneously -> exactly one succeeds (`201 Created`) and the other receives `409 Conflict` without creating a second booking.
- [ ] **Parent <-> Child Blocking (`parent_pitch_id`):** Hold or book **Pitch A (5v5)** for 19:00 IST -> verify **Full Arena (9v9)** shows `Booked` for 19:00 IST while **Pitch B (5v5)** remains `Available`.
- [ ] **Full Arena Blocking Splits:** Hold or book **Full Arena (9v9)** for 20:00 IST -> verify both **Pitch A** and **Pitch B** show `Booked` for 20:00 IST.
- [ ] **Manual Block vs Confirmed Booking:** In `admin/calendar.php`, try blocking a slot that already has a confirmed booking -> verify `409 Conflict` prevents overwriting it.

### B. 8-Minute Hold Expiry & Cron Release
- [ ] Create a pending hold and verify `checkout.php` counts down from `08:00`.
- [ ] Let hold expire (or set `hold_expires_at_utc` in the past in MySQL) -> verify `turf.php` availability immediately ignores the expired hold **even before cron runs**.
- [ ] Run `php cron/release_holds.php` -> verify `bookings.status` transitions from `pending` to `expired` and abandoned `payments` transition to `failed`.
- [ ] On `checkout.php` after expiry, verify **Pay** is disabled and `create-order.php` returns `409`.

### C. Payment Failure, Tampered Signature & Webhook Idempotency
- [ ] **Invalid Signature:** `POST /api/payments/verify.php` with a modified `gateway_signature` -> returns `400`, logs `payment.signature_invalid` in `audit_logs`, marks payment `failed`, and leaves booking `pending` (never confirmed).
- [ ] **Webhook Replay / Idempotency:** Send the same signed `payment.captured` webhook payload twice with the same `X-Razorpay-Event-Id` -> both return HTTP `200`, second response returns `already_confirmed: true`, `bookings.amount_paid` is not doubled, `coupons.used_count` increments only once, and duplicate confirmation emails are not sent.

### D. Security, RBAC & Upload Hardening
- [ ] **HTTP Access Blocks:** Requesting `/.env`, `/config/db.php`, `/sql/schema.sql`, `/cron/release_holds.php`, or `/uploads/test.php` returns `403 Forbidden`.
- [ ] **CSRF Enforcement:** Any `POST` to `/api/bookings/hold.php`, `/api/admin/*`, or `/api/auth/*` without `X-CSRF-Token` returns `403`.
- [ ] **RBAC Isolation:** Customer accessing `/admin/*` -> `403`; Staff accessing `/admin/pricing.php` or `/admin/staff.php` -> `403`; Owner accessing `/admin/super-admin.php` -> `403`.
- [ ] **Rate Limiting:** 4 consecutive OTP requests for the same mobile or 6 wrong admin passwords -> `429 Too Many Requests` backed by `rate_limits`.
- [ ] **Malicious Upload:** Uploading a `.php` file renamed to `.jpg` via `admin/turf-setup.php` -> rejected (`422`) by `finfo_file()` + `getimagesize()`.
