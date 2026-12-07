-- ============================================================================
-- Mahix Turf - Full Relational Database Schema
-- Target: MySQL 8.0+ / MariaDB 10.4+
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Timestamps: Stored in UTC, converted to turf timezone at display time.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `otp_codes`;
DROP TABLE IF EXISTS `payouts`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `staff`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `blocked_slots`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `refunds`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `booking_items`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `coupons`;
DROP TABLE IF EXISTS `pricing_rules`;
DROP TABLE IF EXISTS `turf_images`;
DROP TABLE IF EXISTS `turf_amenities`;
DROP TABLE IF EXISTS `amenities`;
DROP TABLE IF EXISTS `turf_sports`;
DROP TABLE IF EXISTS `sports`;
DROP TABLE IF EXISTS `pitches`;
DROP TABLE IF EXISTS `turfs`;
DROP TABLE IF EXISTS `owner_profiles`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users
-- Customers authenticate primarily via phone OTP; owners/staff/admins via
-- email + password (and optionally OTP). Includes DPDP/GDPR consent fields.
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `role` ENUM('customer', 'owner', 'staff', 'super_admin') NOT NULL DEFAULT 'customer',
    `full_name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(20) NULL,
    `email` VARCHAR(191) NULL,
    `password_hash` VARCHAR(255) NULL,
    `preferred_language` VARCHAR(10) NOT NULL DEFAULT 'en',
    `notification_prefs_json` JSON NULL,
    `is_phone_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `is_email_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `is_minor` TINYINT(1) NOT NULL DEFAULT 0,
    `guardian_name` VARCHAR(120) NULL,
    `guardian_phone` VARCHAR(20) NULL,
    `guardian_consent_at_utc` DATETIME NULL,
    `terms_accepted_at_utc` DATETIME NULL,
    `privacy_accepted_at_utc` DATETIME NULL,
    `waiver_accepted_at_utc` DATETIME NULL,
    `status` ENUM('active', 'suspended', 'pending', 'deleted') NOT NULL DEFAULT 'active',
    `last_login_at_utc` DATETIME NULL,
    `deleted_at_utc` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_phone` (`phone`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_status` (`role`, `status`),
    KEY `idx_users_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. owner_profiles
-- Business, GST, KYC, and settlement details for turf owners.
-- ----------------------------------------------------------------------------
CREATE TABLE `owner_profiles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `business_name` VARCHAR(160) NOT NULL,
    `gstin` VARCHAR(20) NULL,
    `pan_number` VARCHAR(20) NULL,
    `bank_account_name` VARCHAR(120) NULL,
    `bank_account_last4` CHAR(4) NULL,
    `bank_ifsc` VARCHAR(15) NULL,
    `upi_id` VARCHAR(100) NULL,
    `kyc_status` ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
    `kyc_notes` VARCHAR(255) NULL,
    `default_commission_pct` DECIMAL(5,2) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_owner_profiles_user` (`user_id`),
    KEY `idx_owner_kyc_status` (`kyc_status`),
    CONSTRAINT `fk_owner_profiles_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. turfs
-- Venue metadata, operating hours, GST/commission rates, and cancellation rules.
-- ----------------------------------------------------------------------------
CREATE TABLE `turfs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(160) NOT NULL,
    `slug` VARCHAR(180) NOT NULL,
    `tagline` VARCHAR(200) NULL,
    `description` TEXT NULL,
    `address_line1` VARCHAR(200) NOT NULL,
    `address_line2` VARCHAR(200) NULL,
    `area` VARCHAR(100) NOT NULL,
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `pincode` VARCHAR(12) NOT NULL,
    `latitude` DECIMAL(10,7) NULL,
    `longitude` DECIMAL(10,7) NULL,
    `google_maps_url` VARCHAR(500) NULL,
    `contact_phone` VARCHAR(20) NULL,
    `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
    `opening_time` TIME NOT NULL DEFAULT '06:00:00',
    `closing_time` TIME NOT NULL DEFAULT '23:00:00',
    `slot_duration_mins` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    `has_floodlights` TINYINT(1) NOT NULL DEFAULT 1,
    `floodlight_start_time` TIME NULL DEFAULT '18:00:00',
    `rules` TEXT NULL,
    `cancellation_policy_json` JSON NOT NULL,
    `cancellation_policy_text` TEXT NULL,
    `allow_advance_deposit` TINYINT(1) NOT NULL DEFAULT 1,
    `advance_deposit_pct` DECIMAL(5,2) NOT NULL DEFAULT 30.00,
    `platform_commission_pct` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    `gst_rate_pct` DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    `gstin` VARCHAR(20) NULL,
    `avg_rating` DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    `review_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `approval_status` ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_turfs_slug` (`slug`),
    KEY `idx_turfs_owner` (`owner_id`),
    KEY `idx_turfs_search` (`approval_status`, `is_active`, `city`, `area`),
    KEY `idx_turfs_rating` (`avg_rating`),
    CONSTRAINT `fk_turfs_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. pitches
-- Supports full-field and split sub-pitches via parent_pitch_id.
-- Booking a parent pitch blocks children and booking a child blocks its parent.
-- ----------------------------------------------------------------------------
CREATE TABLE `pitches` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `parent_pitch_id` BIGINT UNSIGNED NULL,
    `name` VARCHAR(120) NOT NULL,
    `pitch_type` ENUM('full', '9v9', '7v7', '5v5', 'cricket_full', 'cricket_net', 'custom') NOT NULL DEFAULT '5v5',
    `sport_note` VARCHAR(120) NULL,
    `surface_type` VARCHAR(80) NULL,
    `size_label` VARCHAR(60) NULL,
    `capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    `base_price` DECIMAL(10,2) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pitches_turf_active` (`turf_id`, `is_active`, `sort_order`),
    KEY `idx_pitches_parent` (`parent_pitch_id`),
    CONSTRAINT `fk_pitches_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pitches_parent`
        FOREIGN KEY (`parent_pitch_id`) REFERENCES `pitches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. sports & 6. turf_sports
-- ----------------------------------------------------------------------------
CREATE TABLE `sports` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(60) NOT NULL,
    `slug` VARCHAR(60) NOT NULL,
    `icon` VARCHAR(50) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sports_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `turf_sports` (
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `sport_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`turf_id`, `sport_id`),
    KEY `idx_turf_sports_sport` (`sport_id`),
    CONSTRAINT `fk_turf_sports_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_turf_sports_sport`
        FOREIGN KEY (`sport_id`) REFERENCES `sports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. amenities & 8. turf_amenities
-- ----------------------------------------------------------------------------
CREATE TABLE `amenities` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(80) NOT NULL,
    `icon` VARCHAR(50) NULL,
    `category` VARCHAR(40) NOT NULL DEFAULT 'general',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_amenities_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `turf_amenities` (
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `amenity_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`turf_id`, `amenity_id`),
    KEY `idx_turf_amenities_amenity` (`amenity_id`),
    CONSTRAINT `fk_turf_amenities_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_turf_amenities_amenity`
        FOREIGN KEY (`amenity_id`) REFERENCES `amenities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. turf_images
-- ----------------------------------------------------------------------------
CREATE TABLE `turf_images` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `alt_text` VARCHAR(160) NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_turf_images_turf` (`turf_id`, `is_primary`, `sort_order`),
    CONSTRAINT `fk_turf_images_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. pricing_rules
-- day_of_week_mask bitmask: Mon=1, Tue=2, Wed=4, Thu=8, Fri=16, Sat=32, Sun=64
-- Weekdays = 31, Weekends = 96, All days = 127.
-- ----------------------------------------------------------------------------
CREATE TABLE `pricing_rules` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `pitch_id` BIGINT UNSIGNED NULL,
    `name` VARCHAR(120) NOT NULL,
    `rule_type` ENUM('peak', 'off_peak', 'weekend', 'weekday', 'floodlight', 'date_override', 'holiday') NOT NULL,
    `day_of_week_mask` TINYINT UNSIGNED NULL,
    `specific_date` DATE NULL,
    `start_time` TIME NULL,
    `end_time` TIME NULL,
    `adjustment_type` ENUM('fixed_price', 'flat_add', 'flat_subtract', 'percent_add', 'percent_subtract') NOT NULL,
    `adjustment_value` DECIMAL(10,2) NOT NULL,
    `priority` INT NOT NULL DEFAULT 10,
    `is_stackable` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pricing_lookup` (`turf_id`, `pitch_id`, `is_active`, `priority`),
    KEY `idx_pricing_date` (`specific_date`),
    CONSTRAINT `fk_pricing_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pricing_pitch`
        FOREIGN KEY (`pitch_id`) REFERENCES `pitches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. coupons
-- ----------------------------------------------------------------------------
CREATE TABLE `coupons` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NULL,
    `code` VARCHAR(50) NOT NULL,
    `description` VARCHAR(200) NULL,
    `discount_type` ENUM('flat', 'percent') NOT NULL,
    `discount_value` DECIMAL(10,2) NOT NULL,
    `max_discount_amount` DECIMAL(10,2) NULL,
    `min_booking_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `usage_limit` INT UNSIGNED NULL,
    `per_user_limit` INT UNSIGNED NOT NULL DEFAULT 1,
    `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `valid_from_utc` DATETIME NOT NULL,
    `valid_until_utc` DATETIME NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_coupons_code` (`code`),
    KEY `idx_coupons_active_window` (`is_active`, `valid_from_utc`, `valid_until_utc`),
    KEY `idx_coupons_turf` (`turf_id`),
    CONSTRAINT `fk_coupons_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_coupons_creator`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. bookings
-- 8-minute hold starts in status='pending' with hold_expires_at_utc.
-- Confirmed ONLY after verified payment (or staff walk-in confirmation).
-- ----------------------------------------------------------------------------
CREATE TABLE `bookings` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `booking_code` VARCHAR(24) NOT NULL,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `booked_by_user_id` BIGINT UNSIGNED NULL,
    `booking_source` ENUM('online', 'walk_in', 'phone') NOT NULL DEFAULT 'online',
    `customer_name` VARCHAR(120) NOT NULL,
    `customer_phone` VARCHAR(20) NOT NULL,
    `customer_email` VARCHAR(191) NULL,
    `sport_id` INT UNSIGNED NULL,
    `start_utc` DATETIME NOT NULL,
    `end_utc` DATETIME NOT NULL,
    `status` ENUM('pending', 'confirmed', 'checked_in', 'completed', 'cancelled', 'expired', 'no_show') NOT NULL DEFAULT 'pending',
    `hold_expires_at_utc` DATETIME NULL,
    `payment_mode` ENUM('full_online', 'advance_deposit', 'pay_at_venue') NOT NULL DEFAULT 'full_online',
    `subtotal_amount` DECIMAL(10,2) NOT NULL,
    `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `coupon_id` BIGINT UNSIGNED NULL,
    `taxable_amount` DECIMAL(10,2) NOT NULL,
    `cgst_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(10,2) NOT NULL,
    `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `balance_due` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `platform_commission_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `owner_net_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `invoice_number` VARCHAR(40) NULL,
    `qr_token` VARCHAR(64) NULL,
    `notes` TEXT NULL,
    `cancelled_at_utc` DATETIME NULL,
    `cancelled_by_user_id` BIGINT UNSIGNED NULL,
    `cancellation_reason` VARCHAR(255) NULL,
    `rescheduled_from_booking_id` BIGINT UNSIGNED NULL,
    `checked_in_at_utc` DATETIME NULL,
    `reminder_sent_at_utc` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bookings_code` (`booking_code`),
    UNIQUE KEY `uq_bookings_invoice` (`invoice_number`),
    UNIQUE KEY `uq_bookings_qr_token` (`qr_token`),
    KEY `idx_bookings_availability` (`turf_id`, `status`, `start_utc`, `end_utc`),
    KEY `idx_bookings_holds_cron` (`status`, `hold_expires_at_utc`),
    KEY `idx_bookings_user` (`user_id`, `status`, `start_utc`),
    KEY `idx_bookings_coupon` (`coupon_id`),
    KEY `idx_bookings_reminder` (`status`, `reminder_sent_at_utc`, `start_utc`),
    CONSTRAINT `fk_bookings_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_booked_by`
        FOREIGN KEY (`booked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_sport`
        FOREIGN KEY (`sport_id`) REFERENCES `sports` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_coupon`
        FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_cancelled_by`
        FOREIGN KEY (`cancelled_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_bookings_rescheduled_from`
        FOREIGN KEY (`rescheduled_from_booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. booking_items
-- Individual pitch + slot items for accurate overlap locking and GST breakdown.
-- ----------------------------------------------------------------------------
CREATE TABLE `booking_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `booking_id` BIGINT UNSIGNED NOT NULL,
    `pitch_id` BIGINT UNSIGNED NOT NULL,
    `start_utc` DATETIME NOT NULL,
    `end_utc` DATETIME NOT NULL,
    `base_amount` DECIMAL(10,2) NOT NULL,
    `surcharge_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `item_total` DECIMAL(10,2) NOT NULL,
    `pricing_snapshot_json` JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_booking_items_booking` (`booking_id`),
    KEY `idx_booking_items_pitch_window` (`pitch_id`, `start_utc`, `end_utc`),
    CONSTRAINT `fk_booking_items_booking`
        FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_booking_items_pitch`
        FOREIGN KEY (`pitch_id`) REFERENCES `pitches` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. payments
-- Stores gateway orders, signatures, and idempotent webhook event IDs.
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `booking_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NULL,
    `gateway` ENUM('razorpay', 'stripe', 'cash', 'upi_venue', 'card_venue') NOT NULL,
    `payment_type` ENUM('full', 'advance', 'balance') NOT NULL DEFAULT 'full',
    `gateway_order_id` VARCHAR(120) NULL,
    `gateway_payment_id` VARCHAR(120) NULL,
    `gateway_signature` VARCHAR(255) NULL,
    `webhook_event_id` VARCHAR(120) NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `currency` CHAR(3) NOT NULL DEFAULT 'INR',
    `status` ENUM('created', 'authorized', 'captured', 'failed', 'refunded', 'partially_refunded') NOT NULL DEFAULT 'created',
    `method` VARCHAR(50) NULL,
    `raw_payload_json` JSON NULL,
    `verified_at_utc` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_payments_gateway_pid` (`gateway`, `gateway_payment_id`),
    UNIQUE KEY `uq_payments_webhook_event` (`webhook_event_id`),
    KEY `idx_payments_booking_status` (`booking_id`, `status`),
    KEY `idx_payments_order` (`gateway_order_id`),
    CONSTRAINT `fk_payments_booking`
        FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_payments_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. refunds
-- ----------------------------------------------------------------------------
CREATE TABLE `refunds` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id` BIGINT UNSIGNED NOT NULL,
    `booking_id` BIGINT UNSIGNED NOT NULL,
    `gateway_refund_id` VARCHAR(120) NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `refund_pct_applied` DECIMAL(5,2) NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `status` ENUM('initiated', 'processed', 'failed') NOT NULL DEFAULT 'initiated',
    `initiated_by_user_id` BIGINT UNSIGNED NULL,
    `raw_response_json` JSON NULL,
    `processed_at_utc` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_refunds_gateway_id` (`gateway_refund_id`),
    KEY `idx_refunds_booking` (`booking_id`),
    KEY `idx_refunds_payment` (`payment_id`),
    CONSTRAINT `fk_refunds_payment`
        FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_refunds_booking`
        FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_refunds_user`
        FOREIGN KEY (`initiated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. reviews
-- One review per completed booking.
-- ----------------------------------------------------------------------------
CREATE TABLE `reviews` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `booking_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `title` VARCHAR(120) NULL,
    `comment` TEXT NULL,
    `owner_reply` TEXT NULL,
    `owner_replied_at_utc` DATETIME NULL,
    `is_visible` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_reviews_booking` (`booking_id`),
    KEY `idx_reviews_turf_visible` (`turf_id`, `is_visible`, `created_at`),
    KEY `idx_reviews_user` (`user_id`),
    CONSTRAINT `fk_reviews_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reviews_booking`
        FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reviews_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. blocked_slots
-- Owner/staff slot blocks for maintenance, rain, holidays, private events.
-- NULL pitch_id means all pitches of the turf are blocked.
-- ----------------------------------------------------------------------------
CREATE TABLE `blocked_slots` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `pitch_id` BIGINT UNSIGNED NULL,
    `start_utc` DATETIME NOT NULL,
    `end_utc` DATETIME NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `block_type` ENUM('maintenance', 'holiday', 'private_event', 'weather', 'other') NOT NULL DEFAULT 'maintenance',
    `created_by_user_id` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_blocked_lookup` (`turf_id`, `pitch_id`, `start_utc`, `end_utc`),
    CONSTRAINT `fk_blocked_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_blocked_pitch`
        FOREIGN KEY (`pitch_id`) REFERENCES `pitches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_blocked_user`
        FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. notifications
-- Log of email, SMS, WhatsApp, and in-app notifications.
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NULL,
    `booking_id` BIGINT UNSIGNED NULL,
    `channel` ENUM('email', 'sms', 'whatsapp', 'in_app') NOT NULL,
    `recipient` VARCHAR(191) NOT NULL,
    `template_key` VARCHAR(80) NOT NULL,
    `subject` VARCHAR(191) NULL,
    `body` TEXT NOT NULL,
    `status` ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
    `provider_message_id` VARCHAR(120) NULL,
    `error_message` TEXT NULL,
    `sent_at_utc` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user` (`user_id`, `created_at`),
    KEY `idx_notifications_booking` (`booking_id`),
    KEY `idx_notifications_status` (`status`, `channel`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_notifications_booking`
        FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. staff
-- Staff assigned to a turf with fine-grained JSON permissions.
-- ----------------------------------------------------------------------------
CREATE TABLE `staff` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `role_title` VARCHAR(80) NOT NULL DEFAULT 'Ground Staff',
    `permissions_json` JSON NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `added_by_user_id` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_staff_turf_user` (`turf_id`, `user_id`),
    KEY `idx_staff_user` (`user_id`, `is_active`),
    CONSTRAINT `fk_staff_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_staff_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_staff_added_by`
        FOREIGN KEY (`added_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. audit_logs
-- Immutable audit trail for pricing changes, refunds, overrides, and admin ops.
-- ----------------------------------------------------------------------------
CREATE TABLE `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_user_id` BIGINT UNSIGNED NULL,
    `actor_role` VARCHAR(30) NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(60) NOT NULL,
    `entity_id` BIGINT UNSIGNED NULL,
    `old_values_json` JSON NULL,
    `new_values_json` JSON NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_entity` (`entity_type`, `entity_id`),
    KEY `idx_audit_actor` (`actor_user_id`, `created_at`),
    KEY `idx_audit_action` (`action`, `created_at`),
    CONSTRAINT `fk_audit_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. payouts
-- Owner settlement batches after deducting platform commission & TDS.
-- ----------------------------------------------------------------------------
CREATE TABLE `payouts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `turf_id` BIGINT UNSIGNED NOT NULL,
    `owner_id` BIGINT UNSIGNED NOT NULL,
    `period_start_utc` DATETIME NOT NULL,
    `period_end_utc` DATETIME NOT NULL,
    `gross_amount` DECIMAL(10,2) NOT NULL,
    `commission_amount` DECIMAL(10,2) NOT NULL,
    `tds_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `net_payout_amount` DECIMAL(10,2) NOT NULL,
    `status` ENUM('pending', 'processing', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    `utr_reference` VARCHAR(100) NULL,
    `notes` TEXT NULL,
    `paid_at_utc` DATETIME NULL,
    `processed_by_user_id` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_payouts_owner_status` (`owner_id`, `status`),
    KEY `idx_payouts_turf` (`turf_id`, `period_start_utc`, `period_end_utc`),
    CONSTRAINT `fk_payouts_turf`
        FOREIGN KEY (`turf_id`) REFERENCES `turfs` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payouts_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payouts_processor`
        FOREIGN KEY (`processed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. otp_codes
-- Hashed OTP storage with expiry and attempt tracking.
-- ----------------------------------------------------------------------------
CREATE TABLE `otp_codes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `phone` VARCHAR(20) NOT NULL,
    `purpose` ENUM('login', 'register', 'verify_phone', 'booking_action') NOT NULL DEFAULT 'login',
    `otp_hash` VARCHAR(255) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `expires_at_utc` DATETIME NOT NULL,
    `consumed_at_utc` DATETIME NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_otp_lookup` (`phone`, `purpose`, `consumed_at_utc`, `expires_at_utc`),
    KEY `idx_otp_cleanup` (`expires_at_utc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 23. rate_limits
-- DB-backed rate limiter for OTP requests, logins, and sensitive endpoints.
-- ----------------------------------------------------------------------------
CREATE TABLE `rate_limits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `rate_key` VARCHAR(191) NOT NULL,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `window_start_utc` DATETIME NOT NULL,
    `blocked_until_utc` DATETIME NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rate_limits_key` (`rate_key`),
    KEY `idx_rate_limits_blocked` (`blocked_until_utc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
