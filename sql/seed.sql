-- ============================================================================
-- Playspots - Initial Seed Data (Development / Staging Bootstrap)
-- Market: India | Currency: INR (Rs) | Timezone: Asia/Kolkata
-- Note: Demo account password for admin/owner/staff is: MahixDev@2026
--       Change all seeded credentials immediately before going live!
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. Sports
-- ----------------------------------------------------------------------------
INSERT INTO `sports` (`id`, `name`, `slug`, `icon`, `is_active`, `sort_order`) VALUES
(1, 'Football', 'football', 'football', 1, 1),
(2, 'Cricket', 'cricket', 'cricket', 1, 2);

-- ----------------------------------------------------------------------------
-- 2. Amenities
-- ----------------------------------------------------------------------------
INSERT INTO `amenities` (`id`, `name`, `slug`, `icon`, `category`, `is_active`) VALUES
(1, 'LED Floodlights', 'floodlights', 'lightbulb', 'lighting', 1),
(2, 'Drinking Water', 'drinking-water', 'droplet', 'comfort', 1),
(3, 'Clean Washrooms', 'washrooms', 'restroom', 'comfort', 1),
(4, 'Free Parking', 'parking', 'car', 'access', 1),
(5, 'Changing Room', 'changing-room', 'shirt', 'comfort', 1),
(6, 'First Aid Kit', 'first-aid', 'medical', 'safety', 1),
(7, 'Bibs & Match Balls', 'bibs-balls', 'ball', 'gear', 1),
(8, 'Spectator Seating', 'seating-area', 'bench', 'comfort', 1);

-- ----------------------------------------------------------------------------
-- 3. Users (Super Admin, Turf Owner, Ground Staff, Sample Customer)
-- Password hash corresponds to: MahixDev@2026
-- ----------------------------------------------------------------------------
INSERT INTO `users` (
    `id`, `role`, `full_name`, `phone`, `email`, `password_hash`,
    `preferred_language`, `notification_prefs_json`,
    `is_phone_verified`, `is_email_verified`,
    `terms_accepted_at_utc`, `privacy_accepted_at_utc`, `waiver_accepted_at_utc`, `status`
) VALUES
(
    1, 'super_admin', 'Mahix Platform Admin', '+919800000001', 'admin@mahixturf.in',
    '$2y$10$ERZRsTIh1HOWlp7T8Ec0aeB2nH/iUVP2Hc7Yui2uBPoQxWJzhBs.G',
    'en', '{"email": true, "sms": true, "whatsapp": false}',
    1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'active'
),
(
    2, 'owner', 'Arjun Chatterjee', '+919800000002', 'owner@mahixturf.in',
    '$2y$10$ERZRsTIh1HOWlp7T8Ec0aeB2nH/iUVP2Hc7Yui2uBPoQxWJzhBs.G',
    'en', '{"email": true, "sms": true, "whatsapp": true}',
    1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'active'
),
(
    3, 'staff', 'Rohan Das', '+919800000003', 'staff@mahixturf.in',
    '$2y$10$ERZRsTIh1HOWlp7T8Ec0aeB2nH/iUVP2Hc7Yui2uBPoQxWJzhBs.G',
    'en', '{"email": true, "sms": true, "whatsapp": false}',
    1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'active'
),
(
    4, 'customer', 'Siddharth Sen', '+919876543210', 'siddharth.player@example.in',
    NULL,
    'en', '{"email": true, "sms": true, "whatsapp": true}',
    1, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'active'
);

-- ----------------------------------------------------------------------------
-- 4. Owner Profile
-- ----------------------------------------------------------------------------
INSERT INTO `owner_profiles` (
    `id`, `user_id`, `business_name`, `gstin`, `pan_number`,
    `bank_account_name`, `bank_account_last4`, `bank_ifsc`, `upi_id`,
    `kyc_status`, `default_commission_pct`
) VALUES (
    1, 2, 'Mahix Sports Arena LLP', '19AABCM1234F1Z5', 'AABCM1234F',
    'Mahix Sports Arena LLP', '4821', 'HDFC0001234', 'mahixsports@hdfcbank',
    'verified', 10.00
);

-- ----------------------------------------------------------------------------
-- 5. Turf (Playspots - Single flagship turf with split pitches)
-- ----------------------------------------------------------------------------
INSERT INTO `turfs` (
    `id`, `owner_id`, `name`, `slug`, `tagline`, `description`,
    `address_line1`, `address_line2`, `area`, `city`, `state`, `pincode`,
    `latitude`, `longitude`, `google_maps_url`, `contact_phone`,
    `timezone`, `opening_time`, `closing_time`, `slot_duration_mins`,
    `has_floodlights`, `floodlight_start_time`, `rules`,
    `cancellation_policy_json`, `cancellation_policy_text`,
    `allow_advance_deposit`, `advance_deposit_pct`, `platform_commission_pct`,
    `gst_rate_pct`, `gstin`, `avg_rating`, `review_count`, `approval_status`, `is_active`
) VALUES (
    1, 2, 'Playspots', 'playspots',
    'FIFA-grade 50mm turf for Football & Box Cricket under stadium floodlights',
    'Playspots offers a premium multi-sport artificial grass arena with flexible 5-a-side splits, full 9-a-side ground bookings, and a dedicated box cricket setup. Equipped with glare-free LED floodlights, chilled drinking water, and clean changing rooms.',
    'Plot 42, Sector V Sports Complex', 'Near Technopolis Crossing, Salt Lake',
    'Salt Lake Sector V', 'Kolkata', 'West Bengal', '700091',
    22.5735310, 88.4331180, 'https://maps.google.com/?q=22.5735310,88.4331180', '+919800000002',
    'Asia/Kolkata', '06:00:00', '23:00:00', 60,
    1, '18:00:00',
    '1. Metal studs are strictly prohibited; wear turf shoes (TF) or flat trainers.\n2. Arrive 10 minutes before your slot; grace time does not extend end time.\n3. No smoking, alcohol, or glass bottles inside the playing arena.\n4. Players under 18 require guardian consent on file.',
    '[{"hours_before": 24, "refund_pct": 100}, {"hours_before": 4, "refund_pct": 50}, {"hours_before": 0, "refund_pct": 0}]',
    'Full refund (100%) if cancelled at least 24 hours before kickoff. 50% refund between 24 hours and 4 hours before slot start. No refund within 4 hours of kickoff.',
    1, 30.00, 10.00,
    18.00, '19AABCM1234F1Z5', 4.80, 1, 'approved', 1
);

-- ----------------------------------------------------------------------------
-- 6. Turf Sports & Amenities
-- ----------------------------------------------------------------------------
INSERT INTO `turf_sports` (`turf_id`, `sport_id`) VALUES
(1, 1),
(1, 2);

INSERT INTO `turf_amenities` (`turf_id`, `amenity_id`) VALUES
(1, 1), (1, 2), (1, 3), (1, 4), (1, 5), (1, 6), (1, 7), (1, 8);

-- ----------------------------------------------------------------------------
-- 7. Pitches (Full Ground + 2 Split 5-a-side Pitches + Box Cricket Pitch)
-- Booking Pitch 1 blocks Pitch 2 & 3; booking Pitch 2 or 3 blocks Pitch 1.
-- ----------------------------------------------------------------------------
INSERT INTO `pitches` (
    `id`, `turf_id`, `parent_pitch_id`, `name`, `pitch_type`, `sport_note`,
    `surface_type`, `size_label`, `capacity`, `base_price`, `is_active`, `sort_order`
) VALUES
(1, 1, NULL, 'Full Arena (9v9 / Box Cricket)', 'full', 'Football 9v9 or Box Cricket', 'FIFA Pro 50mm Turf', '110 x 65 ft', 18, 2200.00, 1, 1),
(2, 1, 1, 'Pitch A (5-a-side North)', '5v5', 'Football 5v5 / 6v6', 'FIFA Pro 50mm Turf', '55 x 65 ft', 12, 1200.00, 1, 2),
(3, 1, 1, 'Pitch B (5-a-side South)', '5v5', 'Football 5v5 / 6v6', 'FIFA Pro 50mm Turf', '55 x 65 ft', 12, 1200.00, 1, 3),
(4, 1, NULL, 'Cricket Practice Net', 'cricket_net', 'Bowling Machine & Net Practice', 'High-density Astro Mat', '70 x 14 ft', 6, 700.00, 1, 4);

-- ----------------------------------------------------------------------------
-- 8. Turf Images (Placeholder paths; asset SVGs/WebPs added in Phase 3)
-- ----------------------------------------------------------------------------
INSERT INTO `turf_images` (`id`, `turf_id`, `file_path`, `alt_text`, `is_primary`, `sort_order`) VALUES
(1, 1, 'assets/img/playspots-arena-night.webp', 'Playspots night floodlit enclosed multi-sport turf arena', 1, 1),
(2, 1, 'assets/img/playspots-pitch-dusk.webp', 'Playspots 5-a-side Pitch A and Pitch B striped turf at dusk', 0, 2),
(3, 1, 'assets/img/playspots-cricket-net.webp', 'Playspots dedicated enclosed cricket practice net', 0, 3);

-- ----------------------------------------------------------------------------
-- 9. Pricing Rules (Kolkata local hours)
-- Bitmask: Mon=1, Tue=2, Wed=4, Thu=8, Fri=16, Sat=32, Sun=64 (All=127, Weekend=96)
-- ----------------------------------------------------------------------------
INSERT INTO `pricing_rules` (
    `id`, `turf_id`, `pitch_id`, `name`, `rule_type`, `day_of_week_mask`,
    `specific_date`, `start_time`, `end_time`, `adjustment_type`,
    `adjustment_value`, `priority`, `is_stackable`, `is_active`
) VALUES
(1, 1, NULL, 'Morning Off-Peak Discount (06:00 - 10:00)', 'off_peak', 31, NULL, '06:00:00', '10:00:00', 'percent_subtract', 15.00, 10, 0, 1),
(2, 1, NULL, 'Evening Peak Hour Surge (18:00 - 22:00)', 'peak', 127, NULL, '18:00:00', '22:00:00', 'percent_add', 20.00, 20, 1, 1),
(3, 1, NULL, 'Weekend Prime Surcharge', 'weekend', 96, NULL, '07:00:00', '23:00:00', 'flat_add', 200.00, 15, 1, 1),
(4, 1, NULL, 'Floodlight Surcharge (18:00 - 23:00)', 'floodlight', 127, NULL, '18:00:00', '23:00:00', 'flat_add', 150.00, 30, 1, 1);

-- ----------------------------------------------------------------------------
-- 10. Staff Assignment
-- ----------------------------------------------------------------------------
INSERT INTO `staff` (`id`, `turf_id`, `user_id`, `role_title`, `permissions_json`, `is_active`, `added_by_user_id`) VALUES
(
    1, 1, 3, 'Ground Manager',
    '{"calendar_view": true, "walkin_booking": true, "checkin": true, "block_slots": false, "view_reports": false}',
    1, 2
);

-- ----------------------------------------------------------------------------
-- 11. Sample Coupon
-- ----------------------------------------------------------------------------
INSERT INTO `coupons` (
    `id`, `turf_id`, `code`, `description`, `discount_type`, `discount_value`,
    `max_discount_amount`, `min_booking_amount`, `usage_limit`, `per_user_limit`,
    `used_count`, `valid_from_utc`, `valid_until_utc`, `is_active`, `created_by`
) VALUES (
    1, 1, 'MAHIX10', '10% off up to Rs 250 on Playspots bookings', 'percent', 10.00,
    250.00, 800.00, 500, 2,
    0, '2026-01-01 00:00:00', '2027-12-31 23:59:59', 1, 2
);

-- ----------------------------------------------------------------------------
-- 12. Sample Completed Booking, Payment & Review (for UI preview & testing)
-- ----------------------------------------------------------------------------
INSERT INTO `bookings` (
    `id`, `booking_code`, `turf_id`, `user_id`, `booked_by_user_id`, `booking_source`,
    `customer_name`, `customer_phone`, `customer_email`, `sport_id`,
    `start_utc`, `end_utc`, `status`, `hold_expires_at_utc`, `payment_mode`,
    `subtotal_amount`, `discount_amount`, `coupon_id`, `taxable_amount`,
    `cgst_amount`, `sgst_amount`, `tax_amount`, `total_amount`,
    `amount_paid`, `balance_due`, `platform_commission_amount`, `owner_net_amount`,
    `invoice_number`, `qr_token`, `checked_in_at_utc`
) VALUES (
    1, 'MHX-20261125-0001', 1, 4, 4, 'online',
    'Siddharth Sen', '+919876543210', 'siddharth.player@example.in', 1,
    '2026-11-25 13:30:00', '2026-11-25 14:30:00', 'completed', NULL, 'full_online',
    1590.00, 0.00, NULL, 1590.00,
    143.10, 143.10, 286.20, 1876.20,
    1876.20, 0.00, 159.00, 1431.00,
    'INV-MHX-2026-00001', 'seed_qr_token_8a9f4b2c1d7e6f5a4b3c2d1e0f9a8b7c', '2026-11-25 13:25:00'
);

INSERT INTO `booking_items` (
    `id`, `booking_id`, `pitch_id`, `start_utc`, `end_utc`,
    `base_amount`, `surcharge_amount`, `item_total`, `pricing_snapshot_json`
) VALUES (
    1, 1, 2, '2026-11-25 13:30:00', '2026-11-25 14:30:00',
    1200.00, 390.00, 1590.00,
    '{"base": 1200, "rules": [{"name": "Evening Peak Hour Surge", "amount": 240}, {"name": "Floodlight Surcharge", "amount": 150}]}'
);

INSERT INTO `payments` (
    `id`, `booking_id`, `user_id`, `gateway`, `payment_type`,
    `gateway_order_id`, `gateway_payment_id`, `gateway_signature`,
    `amount`, `currency`, `status`, `method`, `verified_at_utc`
) VALUES (
    1, 1, 4, 'razorpay', 'full',
    'order_seed_0001', 'pay_seed_0001', 'sig_seed_0001',
    1876.20, 'INR', 'captured', 'upi', '2026-11-25 10:15:00'
);

INSERT INTO `reviews` (
    `id`, `turf_id`, `booking_id`, `user_id`, `rating`, `title`, `comment`, `is_visible`
) VALUES (
    1, 1, 1, 4, 5, 'Crisp turf and bright floodlights',
    'Played a 5v5 game at 7 PM IST. Zero waterlogging, well-maintained artificial grass, and quick QR check-in at the gate.',
    1
);
