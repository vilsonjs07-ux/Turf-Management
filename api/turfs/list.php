<?php
/**
 * GET /api/turfs/list.php
 * Searches and filters approved active turfs with starting pitch pricing,
 * sports, amenities, primary photo, and filter facets.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/helpers.php';

requireHttpMethod('GET');

$pdo = getDB();

$areaQuery = trim((string) ($_GET['area'] ?? ($_GET['q'] ?? '')));
$sportSlug = trim((string) ($_GET['sport'] ?? ''));
$playDate = trim((string) ($_GET['date'] ?? ''));
$maxPriceRaw = $_GET['max_price'] ?? '';
$minRatingRaw = $_GET['min_rating'] ?? '';
$floodlights = filter_var($_GET['floodlights'] ?? false, FILTER_VALIDATE_BOOLEAN);
$amenitiesRaw = trim((string) ($_GET['amenities'] ?? ''));

$where = [
    "t.approval_status = 'approved'",
    't.is_active = 1',
];
$params = [];

if ($areaQuery !== '') {
    $where[] = '(t.name LIKE :q1 OR t.area LIKE :q2 OR t.city LIKE :q3 OR t.pincode LIKE :q4)';
    $like = '%' . $areaQuery . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}

if ($sportSlug !== '') {
    $where[] = 'EXISTS (
        SELECT 1 FROM turf_sports ts
        INNER JOIN sports s ON s.id = ts.sport_id
        WHERE ts.turf_id = t.id AND s.slug = :sport_slug AND s.is_active = 1
    )';
    $params[':sport_slug'] = $sportSlug;
}

if ($maxPriceRaw !== '' && is_numeric($maxPriceRaw) && (float) $maxPriceRaw > 0) {
    $where[] = 'EXISTS (
        SELECT 1 FROM pitches p
        WHERE p.turf_id = t.id AND p.is_active = 1 AND p.base_price <= :max_price
    )';
    $params[':max_price'] = (float) $maxPriceRaw;
}

if ($minRatingRaw !== '' && is_numeric($minRatingRaw) && (float) $minRatingRaw > 0) {
    $where[] = 't.avg_rating >= :min_rating';
    $params[':min_rating'] = (float) $minRatingRaw;
}

if ($floodlights) {
    $where[] = 't.has_floodlights = 1';
}

if ($amenitiesRaw !== '') {
    $amenitySlugs = array_values(array_unique(array_filter(array_map('trim', explode(',', $amenitiesRaw)))));
    if (count($amenitySlugs) > 0) {
        $placeholders = [];
        foreach ($amenitySlugs as $idx => $slug) {
            $ph = ':am_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $slug;
        }
        $inList = implode(', ', $placeholders);
        $where[] = "(SELECT COUNT(DISTINCT a.slug)
                     FROM turf_amenities ta
                     INNER JOIN amenities a ON a.id = ta.amenity_id
                     WHERE ta.turf_id = t.id AND a.slug IN ($inList)) = :am_count";
        $params[':am_count'] = count($amenitySlugs);
    }
}

$validatedDate = null;
if ($playDate !== '') {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $playDate);
    if ($dt !== false && $dt->format('Y-m-d') === $playDate) {
        $validatedDate = $playDate;
    }
}

$sql = 'SELECT
            t.id, t.name, t.slug, t.tagline, t.area, t.city, t.state, t.pincode,
            t.timezone, t.opening_time, t.closing_time, t.slot_duration_mins,
            t.has_floodlights, t.avg_rating, t.review_count, t.allow_advance_deposit,
            t.advance_deposit_pct,
            (SELECT MIN(p.base_price) FROM pitches p WHERE p.turf_id = t.id AND p.is_active = 1) AS min_price_per_hr,
            (SELECT MAX(p.base_price) FROM pitches p WHERE p.turf_id = t.id AND p.is_active = 1) AS max_price_per_hr,
            (SELECT ti.file_path FROM turf_images ti WHERE ti.turf_id = t.id ORDER BY ti.is_primary DESC, ti.sort_order ASC LIMIT 1) AS primary_image,
            (SELECT ti.alt_text FROM turf_images ti WHERE ti.turf_id = t.id ORDER BY ti.is_primary DESC, ti.sort_order ASC LIMIT 1) AS primary_image_alt
        FROM turfs t
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.avg_rating DESC, t.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Hydrate sports & amenities for matched turfs in two compact queries
$turfIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
$sportsByTurf = [];
$amenitiesByTurf = [];

if (count($turfIds) > 0) {
    $idPlaceholders = implode(',', array_fill(0, count($turfIds), '?'));

    $sStmt = $pdo->prepare(
        "SELECT ts.turf_id, s.id, s.name, s.slug, s.icon
         FROM turf_sports ts
         INNER JOIN sports s ON s.id = ts.sport_id
         WHERE ts.turf_id IN ($idPlaceholders) AND s.is_active = 1
         ORDER BY s.sort_order ASC"
    );
    $sStmt->execute($turfIds);
    foreach ($sStmt->fetchAll() as $sRow) {
        $sportsByTurf[(int) $sRow['turf_id']][] = [
            'id'   => (int) $sRow['id'],
            'name' => $sRow['name'],
            'slug' => $sRow['slug'],
            'icon' => $sRow['icon'],
        ];
    }

    $aStmt = $pdo->prepare(
        "SELECT ta.turf_id, a.id, a.name, a.slug, a.icon
         FROM turf_amenities ta
         INNER JOIN amenities a ON a.id = ta.amenity_id
         WHERE ta.turf_id IN ($idPlaceholders) AND a.is_active = 1
         ORDER BY a.id ASC"
    );
    $aStmt->execute($turfIds);
    foreach ($aStmt->fetchAll() as $aRow) {
        $amenitiesByTurf[(int) $aRow['turf_id']][] = [
            'id'   => (int) $aRow['id'],
            'name' => $aRow['name'],
            'slug' => $aRow['slug'],
            'icon' => $aRow['icon'],
        ];
    }
}

$turfs = [];
foreach ($rows as $row) {
    $tid = (int) $row['id'];
    $turfs[] = [
        'id'                    => $tid,
        'name'                  => $row['name'],
        'slug'                  => $row['slug'],
        'tagline'               => $row['tagline'],
        'area'                  => $row['area'],
        'city'                  => $row['city'],
        'state'                 => $row['state'],
        'pincode'               => $row['pincode'],
        'timezone'              => $row['timezone'],
        'opening_time'          => substr((string) $row['opening_time'], 0, 5),
        'closing_time'          => substr((string) $row['closing_time'], 0, 5),
        'slot_duration_mins'    => (int) $row['slot_duration_mins'],
        'has_floodlights'       => (bool) $row['has_floodlights'],
        'avg_rating'            => (float) $row['avg_rating'],
        'review_count'          => (int) $row['review_count'],
        'allow_advance_deposit' => (bool) $row['allow_advance_deposit'],
        'advance_deposit_pct'   => (float) $row['advance_deposit_pct'],
        'min_price_per_hr'      => $row['min_price_per_hr'] !== null ? (float) $row['min_price_per_hr'] : 0.0,
        'max_price_per_hr'      => $row['max_price_per_hr'] !== null ? (float) $row['max_price_per_hr'] : 0.0,
        'primary_image'         => versionedMediaPath((string) ($row['primary_image'] ?: 'assets/img/playspots-arena-night.webp')),
        'primary_image_alt'     => $row['primary_image_alt'] ?: $row['name'],
        'sports'                => $sportsByTurf[$tid] ?? [],
        'amenities'             => $amenitiesByTurf[$tid] ?? [],
    ];
}

// Filter facets
$allSports = $pdo->query('SELECT id, name, slug, icon FROM sports WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
$allAmenities = $pdo->query('SELECT id, name, slug, icon, category FROM amenities WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$allAreas = $pdo->query("SELECT DISTINCT area, city FROM turfs WHERE approval_status = 'approved' AND is_active = 1 ORDER BY area ASC")->fetchAll();

jsonSuccess([
    'turfs'  => $turfs,
    'date'   => $validatedDate,
    'facets' => [
        'sports'    => $allSports,
        'amenities' => $allAmenities,
        'areas'     => $allAreas,
    ],
]);
