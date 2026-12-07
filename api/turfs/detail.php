<?php
/**
 * GET /api/turfs/detail.php?slug=playspots (or ?id=1)
 * Returns complete venue profile, gallery, pitches, amenities, rules,
 * cancellation policy, pricing highlights, and player reviews.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/helpers.php';

requireHttpMethod('GET');

$slug = trim((string) ($_GET['slug'] ?? ''));
$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

if ($slug === '' && $id <= 0) {
    jsonError('Turf identifier (slug or id) is required.', 422);
}

$pdo = getDB();

$sql = "SELECT id, name, slug, tagline, description, address_line1, address_line2,
               area, city, state, pincode, latitude, longitude, google_maps_url,
               contact_phone, timezone, opening_time, closing_time, slot_duration_mins,
               has_floodlights, floodlight_start_time, rules,
               cancellation_policy_json, cancellation_policy_text,
               allow_advance_deposit, advance_deposit_pct, gst_rate_pct,
               avg_rating, review_count
        FROM turfs
        WHERE approval_status = 'approved' AND is_active = 1 AND "
    . ($id > 0 ? 'id = :val' : 'slug = :val')
    . ' LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute([':val' => $id > 0 ? $id : $slug]);
$turf = $stmt->fetch();

if (!$turf) {
    jsonError('Turf not found.', 404);
}

$turfId = (int) $turf['id'];

$imgStmt = $pdo->prepare(
    'SELECT id, file_path, alt_text, is_primary
     FROM turf_images
     WHERE turf_id = :tid
     ORDER BY is_primary DESC, sort_order ASC, id ASC'
);
$imgStmt->execute([':tid' => $turfId]);
$images = array_map(static function (array $img): array {
    $img['file_path'] = versionedMediaPath((string) ($img['file_path'] ?? ''));
    return $img;
}, $imgStmt->fetchAll());

$pitchStmt = $pdo->prepare(
    'SELECT id, parent_pitch_id, name, pitch_type, sport_note, surface_type,
            size_label, capacity, base_price
     FROM pitches
     WHERE turf_id = :tid AND is_active = 1
     ORDER BY sort_order ASC, id ASC'
);
$pitchStmt->execute([':tid' => $turfId]);
$pitches = array_map(static function (array $p): array {
    return [
        'id'              => (int) $p['id'],
        'parent_pitch_id' => $p['parent_pitch_id'] !== null ? (int) $p['parent_pitch_id'] : null,
        'name'            => $p['name'],
        'pitch_type'      => $p['pitch_type'],
        'sport_note'      => $p['sport_note'],
        'surface_type'    => $p['surface_type'],
        'size_label'      => $p['size_label'],
        'capacity'        => (int) $p['capacity'],
        'base_price'      => (float) $p['base_price'],
    ];
}, $pitchStmt->fetchAll());

$sportStmt = $pdo->prepare(
    'SELECT s.id, s.name, s.slug, s.icon
     FROM turf_sports ts
     INNER JOIN sports s ON s.id = ts.sport_id
     WHERE ts.turf_id = :tid AND s.is_active = 1
     ORDER BY s.sort_order ASC'
);
$sportStmt->execute([':tid' => $turfId]);
$sports = $sportStmt->fetchAll();

$amenityStmt = $pdo->prepare(
    'SELECT a.id, a.name, a.slug, a.icon, a.category
     FROM turf_amenities ta
     INNER JOIN amenities a ON a.id = ta.amenity_id
     WHERE ta.turf_id = :tid AND a.is_active = 1
     ORDER BY a.id ASC'
);
$amenityStmt->execute([':tid' => $turfId]);
$amenities = $amenityStmt->fetchAll();

$pricingStmt = $pdo->prepare(
    'SELECT id, pitch_id, name, rule_type, start_time, end_time, adjustment_type, adjustment_value
     FROM pricing_rules
     WHERE turf_id = :tid AND is_active = 1
     ORDER BY priority ASC'
);
$pricingStmt->execute([':tid' => $turfId]);
$pricingRules = $pricingStmt->fetchAll();

$reviewStmt = $pdo->prepare(
    'SELECT r.id, r.rating, r.title, r.comment, r.owner_reply, r.owner_replied_at_utc, r.created_at,
            u.full_name AS author_name
     FROM reviews r
     INNER JOIN users u ON u.id = r.user_id
     WHERE r.turf_id = :tid AND r.is_visible = 1
     ORDER BY r.created_at DESC
     LIMIT 20'
);
$reviewStmt->execute([':tid' => $turfId]);
$reviews = array_map(static function (array $rev) use ($turf): array {
    return [
        'id'           => (int) $rev['id'],
        'rating'       => (int) $rev['rating'],
        'title'        => $rev['title'],
        'comment'      => $rev['comment'],
        'owner_reply'  => $rev['owner_reply'],
        'author_name'  => $rev['author_name'],
        'display_date' => utcToTurfLocal((string) $rev['created_at'], (string) $turf['timezone'], 'd M Y'),
    ];
}, $reviewStmt->fetchAll());

jsonSuccess([
    'turf' => [
        'id'                       => $turfId,
        'name'                     => $turf['name'],
        'slug'                     => $turf['slug'],
        'tagline'                  => $turf['tagline'],
        'description'              => $turf['description'],
        'address_line1'            => $turf['address_line1'],
        'address_line2'            => $turf['address_line2'],
        'area'                     => $turf['area'],
        'city'                     => $turf['city'],
        'state'                    => $turf['state'],
        'pincode'                  => $turf['pincode'],
        'latitude'                 => $turf['latitude'] !== null ? (float) $turf['latitude'] : null,
        'longitude'                => $turf['longitude'] !== null ? (float) $turf['longitude'] : null,
        'google_maps_url'          => $turf['google_maps_url'],
        'contact_phone'            => $turf['contact_phone'],
        'timezone'                 => $turf['timezone'],
        'opening_time'             => substr((string) $turf['opening_time'], 0, 5),
        'closing_time'             => substr((string) $turf['closing_time'], 0, 5),
        'slot_duration_mins'       => (int) $turf['slot_duration_mins'],
        'has_floodlights'          => (bool) $turf['has_floodlights'],
        'floodlight_start_time'    => $turf['floodlight_start_time'] ? substr((string) $turf['floodlight_start_time'], 0, 5) : null,
        'rules'                    => $turf['rules'],
        'cancellation_policy'      => json_decode((string) $turf['cancellation_policy_json'], true) ?: [],
        'cancellation_policy_text' => $turf['cancellation_policy_text'],
        'allow_advance_deposit'    => (bool) $turf['allow_advance_deposit'],
        'advance_deposit_pct'      => (float) $turf['advance_deposit_pct'],
        'gst_rate_pct'             => (float) $turf['gst_rate_pct'],
        'avg_rating'               => (float) $turf['avg_rating'],
        'review_count'             => (int) $turf['review_count'],
    ],
    'images'        => $images,
    'pitches'       => $pitches,
    'sports'        => $sports,
    'amenities'     => $amenities,
    'pricing_rules' => $pricingRules,
    'reviews'       => $reviews,
]);
