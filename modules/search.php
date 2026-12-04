<?php
declare(strict_types=1);
if (isset($_GET['ajax'])) {
    define('IS_AJAX_REQUEST', true);
}
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

/**
 * Global Search (Feature 1)
 * --------------------------
 * Searches across existing tables only — no new tables/index required.
 * Each category is gated by the SAME permission key already used by that
 * module's own index page, so a user never sees a result they couldn't
 * otherwise open. Every query is a prepared statement with a bound
 * LIKE parameter (wildcards escaped) and a hard LIMIT.
 */

const SEARCH_LIMIT_AJAX = 5;   // per category, for the header dropdown
const SEARCH_LIMIT_FULL = 25;  // per category, for the full results page

function searchLikeParam(string $q): string
{
    // Escape existing % and _ so user input can't inject extra wildcards,
    // then wrap with our own for a "contains" match.
    return likeParam($q);
}

/**
 * Run one category's search. $sql must already respect the LIMIT via
 * a bound :limit; $params holds the LIKE param(s) and 'limit'.
 */
function runSearchCategory(string $permission, string $sql, array $params): array
{
    if (!userHasPermission($permission)) {
        return [];
    }
    // PDO's native (non-emulated) MySQL prepares do not allow the same named
    // placeholder to appear more than once, which made every search fail with
    // SQLSTATE[HY093]. Give each occurrence of :q its own placeholder, and bind
    // LIMIT explicitly as an integer.
    $n = 0;
    $like = $params['q'];
    $bindings = [];
    $sql = preg_replace_callback('/:q\b/', function () use (&$n, &$bindings, $like) {
        $name = ':q' . (++$n);
        $bindings[$name] = $like;
        return $name;
    }, $sql);
    $stmt = db()->prepare($sql);
    foreach ($bindings as $name => $value) {
        $stmt->bindValue($name, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', (int)$params['limit'], PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function globalSearch(string $q, int $limitPerCategory): array
{
    $like = searchLikeParam($q);
    $results = [];

    $results['Residents'] = runSearchCategory('residents.view',
        "SELECT r.id, r.resident_code, r.first_name, r.middle_name, r.last_name, p.purok_name, r.resident_status
         FROM residents r LEFT JOIN puroks p ON p.id = r.purok_id
         WHERE r.resident_code LIKE :q
            OR CONCAT(r.first_name,' ',IFNULL(r.middle_name,''),' ',r.last_name) LIKE :q
            OR r.mobile_number LIKE :q
         ORDER BY r.last_name LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Households'] = runSearchCategory('households.view',
        "SELECT h.id, h.household_number, p.purok_name,
                CONCAT(r.first_name,' ',r.last_name) AS head_name
         FROM households h
         LEFT JOIN puroks p ON p.id = h.purok_id
         LEFT JOIN residents r ON r.id = h.household_head_id
         WHERE h.household_number LIKE :q OR CONCAT(r.first_name,' ',r.last_name) LIKE :q
         ORDER BY h.household_number LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Certificates'] = runSearchCategory('certificates.view',
        "SELECT cr.id, cr.request_number, ct.certificate_name, cr.status,
                CONCAT(r.first_name,' ',r.last_name) AS resident_name
         FROM certificate_requests cr
         JOIN certificate_types ct ON ct.id = cr.certificate_type_id
         JOIN residents r ON r.id = cr.resident_id
         WHERE cr.request_number LIKE :q OR CONCAT(r.first_name,' ',r.last_name) LIKE :q
         ORDER BY cr.requested_at DESC LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Businesses'] = runSearchCategory('businesses.view',
        "SELECT b.id, b.business_name, b.permit_number, b.status,
                CONCAT(r.first_name,' ',r.last_name) AS owner_name
         FROM businesses b LEFT JOIN residents r ON r.id = b.owner_resident_id
         WHERE b.business_name LIKE :q OR b.permit_number LIKE :q
         ORDER BY b.business_name LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Blotter Cases'] = runSearchCategory('blotter.view',
        "SELECT bc.id, bc.blotter_number, bc.incident_type, bc.case_status,
                CONCAT(r.first_name,' ',r.last_name) AS complainant_name
         FROM blotter_cases bc LEFT JOIN residents r ON r.id = bc.complainant_id
         WHERE bc.blotter_number LIKE :q OR bc.incident_type LIKE :q
            OR CONCAT(r.first_name,' ',r.last_name) LIKE :q
         ORDER BY bc.reported_date DESC LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Incident Reports'] = runSearchCategory('incidents.view',
        "SELECT ir.id, ir.incident_number, ir.incident_type, ir.status
         FROM incident_reports ir
         WHERE ir.incident_number LIKE :q OR ir.incident_type LIKE :q
         ORDER BY ir.created_at DESC LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Assistance Records'] = runSearchCategory('assistance.view',
        "SELECT ar.id, ar.assistance_number, at.name AS assistance_name, ar.status,
                CONCAT(r.first_name,' ',r.last_name) AS resident_name
         FROM assistance_records ar
         JOIN assistance_types at ON at.id = ar.assistance_type_id
         JOIN residents r ON r.id = ar.resident_id
         WHERE ar.assistance_number LIKE :q OR CONCAT(r.first_name,' ',r.last_name) LIKE :q
         ORDER BY ar.created_at DESC LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Evacuation Records'] = runSearchCategory('disasters.view',
        "SELECT ev.id, ec.center_name, h.household_number, ev.status
         FROM evacuation_records ev
         JOIN evacuation_centers ec ON ec.id = ev.evacuation_center_id
         JOIN households h ON h.id = ev.household_id
         WHERE h.household_number LIKE :q OR ec.center_name LIKE :q
         ORDER BY ev.date_entered DESC LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    $results['Facilities'] = runSearchCategory('facilities.view',
        "SELECT f.id, f.facility_name, f.status
         FROM facilities f WHERE f.facility_name LIKE :q
         ORDER BY f.facility_name LIMIT :limit",
        ['q' => $like, 'limit' => $limitPerCategory]
    );

    // Drop empty categories
    return array_filter($results, fn($rows) => !empty($rows));
}

$q = inputStr('q');

// AJAX mode: powers the header search dropdown (lightweight JSON, capped per category)
if (isset($_GET['ajax'])) {
    if (mb_strlen($q) < 2) {
        jsonResponse(['results' => []]);
    }
    $raw = globalSearch($q, SEARCH_LIMIT_AJAX);
    $out = [];
    foreach ($raw as $category => $rows) {
        $out[] = ['category' => $category, 'items' => array_map(function ($row) use ($category) {
            return searchRowToDisplay($category, $row);
        }, $rows)];
    }
    jsonResponse(['results' => $out]);
}

/** Map a raw DB row for a category into {title, subtitle, status, url} for display. */
function searchRowToDisplay(string $category, array $row): array
{
    switch ($category) {
        case 'Residents':
            return [
                'title' => trim($row['first_name'] . ' ' . $row['middle_name'] . ' ' . $row['last_name']),
                'subtitle' => $row['resident_code'] . ' · ' . ($row['purok_name'] ?? '—'),
                'status' => $row['resident_status'],
                'url' => url('modules/residents/view.php?id=' . (int)$row['id']),
            ];
        case 'Households':
            return [
                'title' => $row['household_number'],
                'subtitle' => 'Head: ' . ($row['head_name'] ?: '—') . ' · ' . ($row['purok_name'] ?? '—'),
                'status' => null,
                'url' => url('modules/households/index.php?q=' . urlencode((string)$row['household_number'])),
            ];
        case 'Certificates':
            return [
                'title' => $row['request_number'] . ' — ' . $row['certificate_name'],
                'subtitle' => $row['resident_name'],
                'status' => $row['status'],
                'url' => url('modules/certificates/index.php?q=' . urlencode((string)$row['request_number'])),
            ];
        case 'Businesses':
            return [
                'title' => $row['business_name'],
                'subtitle' => 'Owner: ' . ($row['owner_name'] ?: '—') . ($row['permit_number'] ? ' · ' . $row['permit_number'] : ''),
                'status' => $row['status'],
                'url' => url('modules/businesses/index.php?q=' . urlencode((string)$row['business_name'])),
            ];
        case 'Blotter Cases':
            return [
                'title' => $row['blotter_number'] . ' — ' . $row['incident_type'],
                'subtitle' => 'Complainant: ' . ($row['complainant_name'] ?: '—'),
                'status' => $row['case_status'],
                'url' => url('modules/blotter/view.php?id=' . (int)$row['id']),
            ];
        case 'Incident Reports':
            return [
                'title' => $row['incident_number'] . ' — ' . $row['incident_type'],
                'subtitle' => null,
                'status' => $row['status'],
                'url' => url('modules/incidents/index.php?q=' . urlencode((string)$row['incident_number'])),
            ];
        case 'Assistance Records':
            return [
                'title' => $row['assistance_number'] . ' — ' . $row['assistance_name'],
                'subtitle' => $row['resident_name'],
                'status' => $row['status'],
                'url' => url('modules/assistance/index.php?q=' . urlencode((string)$row['assistance_number'])),
            ];
        case 'Evacuation Records':
            return [
                'title' => $row['household_number'] . ' @ ' . $row['center_name'],
                'subtitle' => null,
                'status' => $row['status'],
                'url' => url('modules/disasters/index.php?tab=records'),
            ];
        case 'Facilities':
            return [
                'title' => $row['facility_name'],
                'subtitle' => null,
                'status' => $row['status'],
                'url' => url('modules/facilities/index.php?q=' . urlencode((string)$row['facility_name'])),
            ];
        default:
            return ['title' => '#' . $row['id'], 'subtitle' => null, 'status' => null, 'url' => '#'];
    }
}

// Full results page
$pageTitle = 'Search Results';
$categorized = mb_strlen($q) >= 2 ? globalSearch($q, SEARCH_LIMIT_FULL) : [];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="stagger space-y-6">
  <div class="card p-5">
    <form method="GET" class="flex gap-2">
      <div class="relative flex-1">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search residents, households, certificates, businesses, blotter cases..."
               class="w-full border border-gray-200 rounded-lg pl-9 pr-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" autofocus>
      </div>
      <button type="submit" class="px-5 py-2.5 bg-brand-600 hover:bg-brand-700 text-white text-sm font-medium rounded-lg">Search</button>
    </form>
  </div>

  <?php if ($q === ''): ?>
    <div class="card p-10 text-center text-gray-400">
      <i class="fa-solid fa-magnifying-glass text-3xl mb-3"></i>
      <p>Type at least 2 characters to search across the system.</p>
    </div>
  <?php elseif (empty($categorized)): ?>
    <div class="card p-10 text-center text-gray-400">
      <i class="fa-regular fa-face-frown text-3xl mb-3"></i>
      <p>No results found for "<?= e($q) ?>".</p>
    </div>
  <?php else: ?>
    <?php foreach ($categorized as $category => $rows): ?>
      <div class="card p-5">
        <h3 class="font-semibold text-gray-700 mb-3 flex items-center justify-between">
          <span><?= e($category) ?></span>
          <span class="text-xs font-normal text-gray-400"><?= count($rows) ?> result<?= count($rows) === 1 ? '' : 's' ?><?= count($rows) === SEARCH_LIMIT_FULL ? '+' : '' ?></span>
        </h3>
        <ul class="divide-y">
          <?php foreach ($rows as $row): $d = searchRowToDisplay($category, $row); ?>
            <li class="py-2.5 flex items-center justify-between gap-3 text-sm">
              <a href="<?= e($d['url']) ?>" class="min-w-0">
                <p class="font-medium text-gray-800 truncate hover:text-brand-700"><?= e($d['title']) ?></p>
                <?php if ($d['subtitle']): ?><p class="text-xs text-gray-400 truncate"><?= e($d['subtitle']) ?></p><?php endif; ?>
              </a>
              <?php if ($d['status']): ?><span class="badge <?= statusBadgeClass($d['status']) ?> shrink-0"><?= e($d['status']) ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
