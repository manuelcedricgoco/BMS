<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('residents.view');

$id = inputInt('id');
if (!$id) redirect('index.php');

$stmt = db()->prepare(
    "SELECT r.*, p.purok_name, h.household_number FROM residents r
     LEFT JOIN puroks p ON p.id = r.purok_id
     LEFT JOIN households h ON h.id = r.household_id
     WHERE r.id = ?"
);
$stmt->execute([$id]);
$resident = $stmt->fetch();
if (!$resident) { flash('error', 'Resident not found.'); redirect('index.php'); }

$certs = db()->prepare(
    "SELECT cr.request_number, ct.certificate_name, cr.status, cr.requested_at
     FROM certificate_requests cr JOIN certificate_types ct ON ct.id = cr.certificate_type_id
     WHERE cr.resident_id = ? ORDER BY cr.requested_at DESC LIMIT 10"
);
$certs->execute([$id]);
$certs = $certs->fetchAll();

$assist = db()->prepare(
    "SELECT ar.assistance_number, at.name, ar.status, ar.created_at
     FROM assistance_records ar JOIN assistance_types at ON at.id = ar.assistance_type_id
     WHERE ar.resident_id = ? ORDER BY ar.created_at DESC LIMIT 10"
);
$assist->execute([$id]);
$assist = $assist->fetchAll();

// Resident 360: blotter involvement (as complainant or respondent) — Feature 3
$blotter = [];
if (userHasPermission('blotter.view')) {
    $stmt = db()->prepare(
        "SELECT blotter_number, incident_type, case_status, reported_date,
                IF(complainant_id = ?, 'Complainant', 'Respondent') AS role_in_case
         FROM blotter_cases WHERE complainant_id = ? OR respondent_id = ?
         ORDER BY reported_date DESC LIMIT 10"
    );
    $stmt->execute([$id, $id, $id]);
    $blotter = $stmt->fetchAll();
}

// Resident 360: evacuation history via the resident's household — Feature 3
$evacuations = [];
if (userHasPermission('disasters.view') && $resident['household_id']) {
    $stmt = db()->prepare(
        "SELECT ec.center_name, ev.status, ev.date_entered, ev.date_left, ev.family_members_count
         FROM evacuation_records ev JOIN evacuation_centers ec ON ec.id = ev.evacuation_center_id
         WHERE ev.household_id = ? ORDER BY ev.date_entered DESC LIMIT 10"
    );
    $stmt->execute([$resident['household_id']]);
    $evacuations = $stmt->fetchAll();
}

// Resident 360: household members (Feature 3)
$householdMembers = [];
if ($resident['household_id']) {
    $stmt = db()->prepare(
        "SELECT id, first_name, middle_name, last_name, gender,
                TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) AS age,
                (id = ?) AS is_this_resident
         FROM residents WHERE household_id = ? AND resident_status != 'Archived'
         ORDER BY is_this_resident DESC, last_name"
    );
    $stmt->execute([$id, $resident['household_id']]);
    $householdMembers = $stmt->fetchAll();
}
$householdHeadName = null;
if ($resident['household_id']) {
    $stmt = db()->prepare(
        "SELECT CONCAT(r.first_name,' ',r.last_name) AS head_name FROM households h
         LEFT JOIN residents r ON r.id = h.household_head_id WHERE h.id = ?"
    );
    $stmt->execute([$resident['household_id']]);
    $householdHeadName = $stmt->fetchColumn() ?: null;
}

// Resident 360: unified timeline merging all service history chronologically (Feature 3, item G)
$timeline = [];
foreach ($certs as $c) {
    $timeline[] = ['date' => $c['requested_at'], 'icon' => 'fa-file-lines', 'text' => "Requested {$c['certificate_name']} ({$c['request_number']})", 'status' => $c['status']];
}
foreach ($assist as $a) {
    $timeline[] = ['date' => $a['created_at'], 'icon' => 'fa-hand-holding-heart', 'text' => "Applied for {$a['name']} assistance ({$a['assistance_number']})", 'status' => $a['status']];
}
foreach ($blotter as $b) {
    $timeline[] = ['date' => $b['reported_date'], 'icon' => 'fa-scale-balanced', 'text' => "Blotter case {$b['blotter_number']} ({$b['incident_type']}) — as {$b['role_in_case']}", 'status' => $b['case_status']];
}
foreach ($evacuations as $ev) {
    $timeline[] = ['date' => $ev['date_entered'], 'icon' => 'fa-house-flood-water', 'text' => "Evacuated to {$ev['center_name']}", 'status' => $ev['status']];
}
usort($timeline, fn($a, $b) => strtotime($b['date']) <=> strtotime($a['date']));
$timeline = array_slice($timeline, 0, 20);

$pageTitle = 'Resident Profile';
require_once __DIR__ . '/../../includes/header.php';
$age = (new DateTime($resident['birth_date']))->diff(new DateTime())->y;
?>
<div class="stagger space-y-5">
  <a href="index.php" class="text-sm text-gray-500 hover:text-brand-700"><i class="fa-solid fa-arrow-left"></i> Back to Residents</a>

  <div class="card p-6 flex flex-col sm:flex-row gap-5 items-start sm:items-center">
    <div class="w-20 h-20 rounded-full bg-brand-600 text-white flex items-center justify-center text-2xl font-bold shrink-0">
      <?= e(strtoupper(substr($resident['first_name'],0,1) . substr($resident['last_name'],0,1))) ?>
    </div>
    <div class="flex-1">
      <h2 class="text-xl font-bold text-gray-800"><?= e($resident['first_name'].' '.$resident['middle_name'].' '.$resident['last_name'].' '.$resident['suffix']) ?></h2>
      <p class="text-sm text-gray-400"><?= e($resident['resident_code']) ?> · <?= $age ?> years old · <?= e($resident['gender']) ?></p>
      <div class="flex flex-wrap gap-2 mt-2">
        <span class="badge <?= statusBadgeClass($resident['resident_status']) ?>"><?= e($resident['resident_status']) ?></span>
        <?php if ($resident['senior_citizen_status']): ?><span class="badge bg-amber-100 text-amber-700">Senior Citizen</span><?php endif; ?>
        <?php if ($resident['pwd_status']): ?><span class="badge bg-blue-100 text-blue-700">PWD</span><?php endif; ?>
        <?php if ($resident['solo_parent_status']): ?><span class="badge bg-purple-100 text-purple-700">Solo Parent</span><?php endif; ?>
        <?php if ($resident['four_ps_status']): ?><span class="badge bg-emerald-100 text-emerald-700">4Ps</span><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Personal Information</h3>
      <dl class="text-sm space-y-2">
        <div class="flex justify-between"><dt class="text-gray-400">Birth Date</dt><dd><?= date('M d, Y', strtotime($resident['birth_date'])) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Civil Status</dt><dd><?= e($resident['civil_status']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Nationality</dt><dd><?= e($resident['nationality']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Occupation</dt><dd><?= e($resident['occupation'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Voter Status</dt><dd><?= e($resident['voter_status']) ?></dd></div>
      </dl>
    </div>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Contact & Address</h3>
      <dl class="text-sm space-y-2">
        <div class="flex justify-between"><dt class="text-gray-400">Mobile</dt><dd><?= e($resident['mobile_number'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Email</dt><dd><?= e($resident['email'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Purok</dt><dd><?= e($resident['purok_name'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Household</dt><dd><?= e($resident['household_number'] ?: '—') ?></dd></div>
      </dl>
    </div>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Registration</h3>
      <dl class="text-sm space-y-2">
        <div class="flex justify-between"><dt class="text-gray-400">Date Registered</dt><dd><?= date('M d, Y', strtotime($resident['date_registered'])) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Last Updated</dt><dd><?= date('M d, Y', strtotime($resident['updated_at'])) ?></dd></div>
      </dl>
    </div>
  </div>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Certificate History</h3>
      <?php if (!$certs): ?><p class="text-sm text-gray-400">No certificate requests.</p><?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($certs as $c): ?>
            <li class="py-2 flex justify-between items-center">
              <div><p class="font-medium text-gray-700"><?= e($c['certificate_name']) ?></p><p class="text-xs text-gray-400"><?= e($c['request_number']) ?></p></div>
              <span class="badge <?= statusBadgeClass($c['status']) ?>"><?= e($c['status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Assistance History</h3>
      <?php if (!$assist): ?><p class="text-sm text-gray-400">No assistance records.</p><?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($assist as $a): ?>
            <li class="py-2 flex justify-between items-center">
              <div><p class="font-medium text-gray-700"><?= e($a['name']) ?></p><p class="text-xs text-gray-400"><?= e($a['assistance_number']) ?></p></div>
              <span class="badge <?= statusBadgeClass($a['status']) ?>"><?= e($a['status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($resident['household_id']): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-3">Household Members</h3>
    <p class="text-xs text-gray-400 mb-3"><?= e($resident['household_number']) ?><?= $householdHeadName ? ' · Head: ' . e($householdHeadName) : '' ?></p>
    <?php if (!$householdMembers): ?><p class="text-sm text-gray-400">No other members on record.</p><?php else: ?>
      <ul class="divide-y text-sm">
        <?php foreach ($householdMembers as $m): ?>
          <li class="py-2 flex items-center justify-between gap-2">
            <a href="view.php?id=<?= (int)$m['id'] ?>" class="min-w-0 <?= (int)$m['is_this_resident'] ? 'font-semibold text-brand-700' : 'text-gray-700 hover:text-brand-700' ?>">
              <?= e($m['first_name'] . ' ' . $m['middle_name'] . ' ' . $m['last_name']) ?><?= (int)$m['is_this_resident'] ? ' (this resident)' : '' ?>
            </a>
            <span class="text-xs text-gray-400 shrink-0"><?= (int)$m['age'] ?> yrs · <?= e($m['gender']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($timeline): ?>
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-3">Timeline</h3>
    <ul class="space-y-3 text-sm">
      <?php foreach ($timeline as $t): ?>
        <li class="flex items-start gap-3">
          <div class="w-7 h-7 rounded-full bg-brand-50 text-brand-600 flex items-center justify-center shrink-0 mt-0.5"><i class="fa-solid <?= e($t['icon']) ?> text-xs"></i></div>
          <div class="flex-1 min-w-0">
            <p class="text-gray-700"><?= e($t['text']) ?></p>
            <p class="text-xs text-gray-400"><?= date('M d, Y', strtotime($t['date'])) ?></p>
          </div>
          <span class="badge <?= statusBadgeClass($t['status']) ?> shrink-0"><?= e($t['status']) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <?php if (userHasPermission('blotter.view') || userHasPermission('disasters.view')): ?>
  <div class="grid lg:grid-cols-2 gap-6">
    <?php if (userHasPermission('blotter.view')): ?>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Blotter Involvement</h3>
      <?php if (!$blotter): ?><p class="text-sm text-gray-400">No blotter case involvement.</p><?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($blotter as $b): ?>
            <li class="py-2 flex justify-between items-center gap-2">
              <div class="min-w-0">
                <p class="font-medium text-gray-700 truncate"><?= e($b['incident_type']) ?></p>
                <p class="text-xs text-gray-400"><?= e($b['blotter_number']) ?> · as <?= e($b['role_in_case']) ?></p>
              </div>
              <span class="badge <?= statusBadgeClass($b['case_status']) ?> shrink-0"><?= e($b['case_status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (userHasPermission('disasters.view')): ?>
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Evacuation History</h3>
      <?php if (!$evacuations): ?><p class="text-sm text-gray-400">No evacuation history for this household.</p><?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($evacuations as $ev): ?>
            <li class="py-2 flex justify-between items-center gap-2">
              <div class="min-w-0">
                <p class="font-medium text-gray-700 truncate"><?= e($ev['center_name']) ?></p>
                <p class="text-xs text-gray-400"><?= date('M d, Y', strtotime($ev['date_entered'])) ?><?= $ev['date_left'] ? ' – ' . date('M d, Y', strtotime($ev['date_left'])) : '' ?> · <?= (int)$ev['family_members_count'] ?> household member(s)</p>
              </div>
              <span class="badge <?= statusBadgeClass($ev['status']) ?> shrink-0"><?= e($ev['status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
