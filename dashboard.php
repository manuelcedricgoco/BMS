<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();

$pageTitle = 'Dashboard';

// Each card: [icon, SQL, permission needed to see it, module link]. Cards for
// modules the user cannot open are hidden (they previously showed e.g. blotter
// counts to roles without blotter access), and each card links to its module.
$cardDefs = [
    'Total Residents'      => ['fa-people-group', "SELECT COUNT(*) FROM residents WHERE resident_status='Active'", 'residents.view', 'modules/residents/index.php'],
    'Total Households'     => ['fa-house', "SELECT COUNT(*) FROM households WHERE status='Active'", 'households.view', 'modules/households/index.php'],
    'Total Puroks'         => ['fa-map-location-dot', "SELECT COUNT(*) FROM puroks WHERE status='Active'", 'puroks.view', 'modules/puroks/index.php'],
    'Active Officials'     => ['fa-user-tie', "SELECT COUNT(*) FROM barangay_officials WHERE status='Active'", 'officials.view', 'modules/officials/index.php'],
    'Pending Certificates' => ['fa-file-lines', "SELECT COUNT(*) FROM certificate_requests WHERE status='Pending'", 'certificates.view', 'modules/certificates/index.php?status=Pending'],
    'Pending Assistance'   => ['fa-hand-holding-heart', "SELECT COUNT(*) FROM assistance_records WHERE status='Pending'", 'assistance.view', 'modules/assistance/index.php?status=Pending'],
    'Open Blotter Cases'   => ['fa-scale-balanced', "SELECT COUNT(*) FROM blotter_cases WHERE case_status='Open'", 'blotter.view', 'modules/blotter/index.php?status=Open'],
    'Upcoming Events'      => ['fa-calendar-days', "SELECT COUNT(*) FROM events WHERE status='Upcoming' AND event_date >= CURDATE()", 'events.view', 'modules/events/index.php'],
];
$cards = [];
foreach ($cardDefs as $label => [$icon, $sql, $perm, $href]) {
    if (userHasPermission($perm)) {
        $cards[$label] = [$icon, (int)db()->query($sql)->fetchColumn(), url($href)];
    }
}

$residentsByPurok = db()->query(
    "SELECT p.purok_name, COUNT(r.id) total FROM puroks p
     LEFT JOIN residents r ON r.purok_id = p.id AND r.resident_status='Active'
     GROUP BY p.id ORDER BY p.purok_number"
)->fetchAll();

$residentsByGender = db()->query(
    "SELECT gender, COUNT(*) total FROM residents WHERE resident_status='Active' GROUP BY gender"
)->fetchAll();

/**
 * Population classifications & age brackets (Feature 2).
 * All computed from existing `residents` columns — no schema changes.
 */
$popStats = db()->query(
    "SELECT
        COUNT(*) AS total_active,
        SUM(resident_status='Archived') AS total_archived,
        SUM(TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) <= 12 AND resident_status='Active') AS children,
        SUM(TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 13 AND 17 AND resident_status='Active') AS youth,
        SUM(TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 18 AND 59 AND resident_status='Active') AS adults,
        SUM(TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) >= 60 AND resident_status='Active') AS seniors,
        SUM(senior_citizen_status=1 AND resident_status='Active') AS senior_flagged,
        SUM(pwd_status=1 AND resident_status='Active') AS pwd,
        SUM(solo_parent_status=1 AND resident_status='Active') AS solo_parent,
        SUM(four_ps_status=1 AND resident_status='Active') AS four_ps,
        SUM(voter_status='Registered' AND resident_status='Active') AS voters
     FROM residents"
)->fetch();

$householdStats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM households WHERE status='Active') AS total_households,
        (SELECT COUNT(*) FROM residents r WHERE r.resident_status='Active') /
          NULLIF((SELECT COUNT(*) FROM households WHERE status='Active'), 0) AS avg_size"
)->fetch();

$householdsByPurok = db()->query(
    "SELECT p.purok_name, COUNT(h.id) total FROM puroks p
     LEFT JOIN households h ON h.purok_id = p.id AND h.status='Active'
     GROUP BY p.id ORDER BY p.purok_number"
)->fetchAll();

$assistanceByType = db()->query(
    "SELECT at.name, COUNT(ar.id) total FROM assistance_types at
     LEFT JOIN assistance_records ar ON ar.assistance_type_id = at.id
     GROUP BY at.id HAVING total > 0 ORDER BY total DESC"
)->fetchAll();

$assistanceStatus = db()->query(
    "SELECT status, COUNT(*) total FROM assistance_records GROUP BY status"
)->fetchAll();

$blotterStatus = db()->query(
    "SELECT case_status, COUNT(*) total FROM blotter_cases GROUP BY case_status"
)->fetchAll();

$certStatus = db()->query(
    "SELECT status, COUNT(*) total FROM certificate_requests GROUP BY status"
)->fetchAll();

$recentCerts = db()->query(
    "SELECT cr.request_number, r.first_name, r.last_name, ct.certificate_name, cr.status, cr.requested_at
     FROM certificate_requests cr
     JOIN residents r ON r.id = cr.resident_id
     JOIN certificate_types ct ON ct.id = cr.certificate_type_id
     ORDER BY cr.requested_at DESC LIMIT 5"
)->fetchAll();

$recentAnnouncements = db()->query(
    "SELECT title, status, created_at FROM announcements ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

/**
 * Dashboard Alerts (Feature 2)
 * Built from existing tables only — no new schema. Each alert links to the
 * module that owns the underlying records, gated by that module's own
 * view permission so a user never gets an alert about data they can't open.
 */
$alerts = [];

if (userHasPermission('businesses.view')) {
    $expiringSoon = (int)db()->query(
        "SELECT COUNT(*) c FROM businesses WHERE status='Active' AND expiration_date IS NOT NULL
         AND expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"
    )->fetch()['c'];
    if ($expiringSoon > 0) {
        $alerts[] = ['level' => 'warning', 'icon' => 'fa-store', 'text' => "$expiringSoon business permit(s) expire within 30 days.", 'url' => url('modules/businesses/index.php')];
    }
    $expiredActive = (int)db()->query(
        "SELECT COUNT(*) c FROM businesses WHERE status='Active' AND expiration_date IS NOT NULL AND expiration_date < CURDATE()"
    )->fetch()['c'];
    if ($expiredActive > 0) {
        $alerts[] = ['level' => 'danger', 'icon' => 'fa-store-slash', 'text' => "$expiredActive business permit(s) have expired but are still marked Active.", 'url' => url('modules/businesses/index.php')];
    }
}

if (userHasPermission('certificates.view')) {
    $stalePending = (int)db()->query(
        "SELECT COUNT(*) c FROM certificate_requests WHERE status IN ('Pending','Under Review')
         AND requested_at < DATE_SUB(NOW(), INTERVAL 3 DAY)"
    )->fetch()['c'];
    if ($stalePending > 0) {
        $alerts[] = ['level' => 'warning', 'icon' => 'fa-file-lines', 'text' => "$stalePending certificate request(s) have been pending for more than 3 days.", 'url' => url('modules/certificates/index.php')];
    }
}

if (userHasPermission('blotter.view')) {
    $openLong = (int)db()->query(
        "SELECT COUNT(*) c FROM blotter_cases WHERE case_status IN ('Open','Under Investigation')
         AND reported_date < DATE_SUB(CURDATE(), INTERVAL 7 DAY)"
    )->fetch()['c'];
    if ($openLong > 0) {
        $alerts[] = ['level' => 'warning', 'icon' => 'fa-gavel', 'text' => "$openLong blotter case(s) have been open for more than a week.", 'url' => url('modules/blotter/index.php')];
    }
}

$evacCenters = [];
if (userHasPermission('disasters.view')) {
    $evacCenters = db()->query(
        "SELECT center_name, maximum_capacity, current_occupants FROM evacuation_centers
         WHERE status IN ('Open','Full') AND maximum_capacity > 0 ORDER BY (current_occupants / maximum_capacity) DESC"
    )->fetchAll();
    foreach ($evacCenters as $c) {
        $pct = $c['maximum_capacity'] > 0 ? (int)round(($c['current_occupants'] / $c['maximum_capacity']) * 100) : 0;
        if ($pct >= 90) {
            $alerts[] = ['level' => 'danger', 'icon' => 'fa-house-flood-water', 'text' => "{$c['center_name']} has reached {$pct}% capacity.", 'url' => url('modules/disasters/index.php')];
        } elseif ($pct >= 80) {
            $alerts[] = ['level' => 'warning', 'icon' => 'fa-house-flood-water', 'text' => "{$c['center_name']} is nearing capacity ({$pct}%).", 'url' => url('modules/disasters/index.php')];
        }
    }

    $activeDisasters = (int)db()->query("SELECT COUNT(*) c FROM disaster_records WHERE status='Ongoing'")->fetch()['c'];
    $activeEvacuees = (int)db()->query("SELECT COALESCE(SUM(family_members_count),0) c FROM evacuation_records WHERE status='Active'")->fetch()['c'];
    $activeFamilies = (int)db()->query("SELECT COUNT(*) c FROM evacuation_records WHERE status='Active'")->fetch()['c'];
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="stagger space-y-6">
  <div class="card p-5 bg-gradient-to-r from-brand-700 to-brand-600 text-white">
    <p class="text-brand-100 text-sm">Welcome back,</p>
    <h2 class="text-xl font-bold"><?= e(currentUser()['full_name'] ?? '') ?></h2>
    <p class="text-brand-200 text-sm mt-1"><?= e(currentUser()['role_name'] ?? '') ?> · <?= date('l, F j, Y') ?></p>
  </div>

  <?php if ($alerts): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-3 flex items-center gap-2"><i class="fa-solid fa-triangle-exclamation text-amber-500"></i> Alerts</h3>
    <ul class="space-y-2">
      <?php foreach ($alerts as $a): ?>
        <li>
          <a href="<?= e($a['url']) ?>" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm hover:opacity-80 transition-opacity <?= $a['level'] === 'danger' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' ?>">
            <i class="fa-solid <?= e($a['icon']) ?>"></i>
            <span class="flex-1"><?= e($a['text']) ?></span>
            <i class="fa-solid fa-chevron-right text-xs opacity-50"></i>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <?php if ($evacCenters): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-3">Evacuation Center Capacity</h3>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
      <?php foreach ($evacCenters as $c):
        $pct = $c['maximum_capacity'] > 0 ? (int)round(($c['current_occupants'] / $c['maximum_capacity']) * 100) : 0;
        $barColor = $pct >= 90 ? 'bg-red-500' : ($pct >= 80 ? 'bg-amber-500' : 'bg-emerald-500');
      ?>
        <div class="bg-gray-50 rounded-lg p-3">
          <div class="flex justify-between text-sm mb-1">
            <span class="font-medium text-gray-700 truncate"><?= e($c['center_name']) ?></span>
            <span class="text-gray-400"><?= (int)$c['current_occupants'] ?> / <?= (int)$c['maximum_capacity'] ?></span>
          </div>
          <div class="w-full h-2 bg-gray-200 rounded-full overflow-hidden">
            <div class="h-full <?= $barColor ?>" style="width:<?= min(100,$pct) ?>%"></div>
          </div>
          <p class="text-xs text-gray-400 mt-1"><?= $pct ?>% capacity</p>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="text-xs text-gray-400 mt-3">
      <?= number_format($activeDisasters) ?> active disaster event(s) · <?= number_format($activeFamilies) ?> families evacuated · <?= number_format($activeEvacuees) ?> evacuees
    </p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <?php foreach ($cards as $label => [$icon, $val, $href]): ?>
      <a href="<?= e($href) ?>" class="card p-4 sm:p-5 block hover:shadow-card-hover transition-shadow focus:outline-none focus:ring-2 focus:ring-brand-500">
        <div class="w-10 h-10 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center mb-3">
          <i class="fa-solid <?= e($icon) ?>"></i>
        </div>
        <p class="text-2xl font-bold text-gray-800"><?= number_format($val) ?></p>
        <p class="text-xs text-gray-500 mt-1"><?= e($label) ?></p>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (userHasPermission('residents.view')): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-4">Population Profile</h3>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 text-sm">
      <div class="bg-gray-50 rounded-lg p-3"><p class="text-lg font-bold text-gray-800"><?= number_format((int)$popStats['children']) ?></p><p class="text-xs text-gray-400">Children (0–12)</p></div>
      <div class="bg-gray-50 rounded-lg p-3"><p class="text-lg font-bold text-gray-800"><?= number_format((int)$popStats['youth']) ?></p><p class="text-xs text-gray-400">Youth (13–17)</p></div>
      <div class="bg-gray-50 rounded-lg p-3"><p class="text-lg font-bold text-gray-800"><?= number_format((int)$popStats['adults']) ?></p><p class="text-xs text-gray-400">Adults (18–59)</p></div>
      <div class="bg-gray-50 rounded-lg p-3"><p class="text-lg font-bold text-gray-800"><?= number_format((int)$popStats['seniors']) ?></p><p class="text-xs text-gray-400">Seniors (60+)</p></div>
      <div class="bg-gray-50 rounded-lg p-3"><p class="text-lg font-bold text-gray-800"><?= number_format((int)$popStats['total_archived']) ?></p><p class="text-xs text-gray-400">Archived</p></div>
      <div class="bg-amber-50 rounded-lg p-3"><p class="text-lg font-bold text-amber-700"><?= number_format((int)$popStats['senior_flagged']) ?></p><p class="text-xs text-amber-600">Senior Citizens</p></div>
      <div class="bg-blue-50 rounded-lg p-3"><p class="text-lg font-bold text-blue-700"><?= number_format((int)$popStats['pwd']) ?></p><p class="text-xs text-blue-600">PWD</p></div>
      <div class="bg-purple-50 rounded-lg p-3"><p class="text-lg font-bold text-purple-700"><?= number_format((int)$popStats['solo_parent']) ?></p><p class="text-xs text-purple-600">Solo Parents</p></div>
      <div class="bg-emerald-50 rounded-lg p-3"><p class="text-lg font-bold text-emerald-700"><?= number_format((int)$popStats['four_ps']) ?></p><p class="text-xs text-emerald-600">4Ps Beneficiaries</p></div>
      <div class="bg-brand-50 rounded-lg p-3"><p class="text-lg font-bold text-brand-700"><?= number_format((int)$popStats['voters']) ?></p><p class="text-xs text-brand-600">Registered Voters</p></div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (userHasPermission('households.view')): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-4 flex items-center justify-between">
      <span>Households</span>
      <span class="text-xs font-normal text-gray-400">
        <?= number_format((int)$householdStats['total_households']) ?> total ·
        avg <?= $householdStats['avg_size'] !== null ? number_format((float)$householdStats['avg_size'], 1) : '—' ?> members/household
      </span>
    </h3>
    <canvas id="chartHouseholdPurok" height="90"></canvas>
  </div>
  <?php endif; ?>

  <div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-5 lg:col-span-2">
      <h3 class="font-semibold text-gray-700 mb-4">Residents by Purok</h3>
      <canvas id="chartPurok" height="110"></canvas>
    </div>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-4">Residents by Gender</h3>
      <canvas id="chartGender" height="110"></canvas>
    </div>
  </div>

  <div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-5 lg:col-span-1">
      <h3 class="font-semibold text-gray-700 mb-4">Certificate Status</h3>
      <canvas id="chartCert" height="140"></canvas>
    </div>

    <div class="card p-5 lg:col-span-2">
      <h3 class="font-semibold text-gray-700 mb-4">Recent Certificate Requests</h3>
      <?php if (!$recentCerts): ?>
        <p class="text-sm text-gray-400">No requests yet.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
        <table class="responsive-table">
          <thead><tr><th>Request #</th><th>Resident</th><th>Type</th><th>Status</th><th>Date</th></tr></thead>
          <tbody>
          <?php foreach ($recentCerts as $c): ?>
            <tr>
              <td class="font-medium"><?= e($c['request_number']) ?></td>
              <td><?= e($c['first_name'] . ' ' . $c['last_name']) ?></td>
              <td><?= e($c['certificate_name']) ?></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?>"><?= e($c['status']) ?></span></td>
              <td class="text-gray-400"><?= date('M d, Y', strtotime($c['requested_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (userHasPermission('assistance.view') || userHasPermission('blotter.view')): ?>
  <div class="grid lg:grid-cols-2 gap-6">
    <?php if (userHasPermission('assistance.view')): ?>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-4">Assistance by Category</h3>
      <?php if (!$assistanceByType): ?>
        <p class="text-sm text-gray-400">No assistance records yet.</p>
      <?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($assistanceByType as $a): ?>
            <li class="py-2 flex justify-between"><span class="text-gray-600"><?= e($a['name']) ?></span><span class="font-medium text-gray-800"><?= number_format((int)$a['total']) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <p class="text-xs text-gray-400 mt-3 pt-3 border-t">
          <?php foreach ($assistanceStatus as $s): ?><?= e($s['status']) ?>: <?= (int)$s['total'] ?>&nbsp;&nbsp;<?php endforeach; ?>
        </p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (userHasPermission('blotter.view')): ?>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-4">Blotter Cases by Status</h3>
      <?php if (!$blotterStatus): ?>
        <p class="text-sm text-gray-400">No blotter cases yet.</p>
      <?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($blotterStatus as $b): ?>
            <li class="py-2 flex justify-between items-center">
              <span class="text-gray-600"><?= e($b['case_status']) ?></span>
              <span class="badge <?= statusBadgeClass($b['case_status']) ?>"><?= number_format((int)$b['total']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-4">Recent Announcements</h3>
    <?php if (!$recentAnnouncements): ?>
      <p class="text-sm text-gray-400">No announcements yet.</p>
    <?php else: ?>
      <ul class="divide-y">
        <?php foreach ($recentAnnouncements as $a): ?>
          <li class="py-2.5 flex items-center justify-between text-sm">
            <span class="text-gray-700"><?= e($a['title']) ?></span>
            <span class="badge <?= statusBadgeClass($a['status']) ?>"><?= e($a['status']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
// Chart.js loads from a CDN; on an offline LAN it may be missing. Show a
// short notice instead of throwing and leaving empty boxes.
if (typeof Chart === 'undefined') {
  document.querySelectorAll('canvas[id^="chart"]').forEach(function (c) {
    var p = document.createElement('p');
    p.className = 'text-sm text-gray-400';
    p.textContent = 'Chart unavailable (charting library could not be loaded).';
    c.replaceWith(p);
  });
  return;
}
const brand = '#16a34a', brandLight='#86efac', brandDark='#166534', gray='#94a3b8';

new Chart(document.getElementById('chartPurok'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($residentsByPurok, 'purok_name')) ?>,
    datasets: [{ label: 'Residents', data: <?= json_encode(array_map('intval', array_column($residentsByPurok, 'total'))) ?>, backgroundColor: brand, borderRadius: 6 }]
  },
  options: { responsive:true, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true}} }
});

<?php if (userHasPermission('households.view')): ?>
new Chart(document.getElementById('chartHouseholdPurok'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($householdsByPurok, 'purok_name')) ?>,
    datasets: [{ label: 'Households', data: <?= json_encode(array_map('intval', array_column($householdsByPurok, 'total'))) ?>, backgroundColor: brandLight, borderRadius: 6 }]
  },
  options: { responsive:true, indexAxis:'y', plugins:{legend:{display:false}}, scales:{x:{beginAtZero:true}} }
});
<?php endif; ?>

new Chart(document.getElementById('chartGender'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($residentsByGender, 'gender')) ?>,
    datasets: [{ data: <?= json_encode(array_map('intval', array_column($residentsByGender, 'total'))) ?>, backgroundColor:[brand, brandLight] }]
  },
  options: { responsive:true, plugins:{legend:{position:'bottom'}} }
});

new Chart(document.getElementById('chartCert'), {
  type: 'pie',
  data: {
    labels: <?= json_encode(array_column($certStatus, 'status')) ?>,
    datasets: [{ data: <?= json_encode(array_map('intval', array_column($certStatus, 'total'))) ?>, backgroundColor:[brand,brandLight,brandDark,gray,'#f59e0b','#dc2626','#64748b'] }]
  },
  options: { responsive:true, plugins:{legend:{position:'bottom'}} }
});
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
