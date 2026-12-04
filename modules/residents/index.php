<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('residents.view');

$pageTitle = 'Residents';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');

    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'residents.edit' : 'residents.create');

        $data = [
            'purok_id'    => inputInt('purok_id'),
            'household_id'=> inputInt('household_id'),
            'first_name'  => inputStr('first_name'),
            'middle_name' => inputStr('middle_name') ?: null,
            'last_name'   => inputStr('last_name'),
            'suffix'      => inputStr('suffix') ?: null,
            'gender'      => inputStr('gender'),
            'birth_date'  => inputStr('birth_date'),
            'civil_status'=> inputStr('civil_status', 'Single'),
            'mobile_number'=> inputStr('mobile_number') ?: null,
            'email'       => inputStr('email') ?: null,
            'occupation'  => inputStr('occupation') ?: null,
            // These columns drive the dashboard's Population Profile and the
            // population report (PWD, 4Ps, solo parents, voters, ...) but had no
            // input anywhere, so those statistics were permanently zero.
            'nationality' => inputStr('nationality') ?: 'Filipino',
            'religion'    => inputStr('religion') ?: null,
            'educational_attainment' => inputStr('educational_attainment') ?: null,
            'voter_status' => inputStr('voter_status', 'Not Registered'),
            'senior_citizen_status' => !empty($_POST['senior_citizen_status']) ? 1 : 0,
            'pwd_status' => !empty($_POST['pwd_status']) ? 1 : 0,
            'solo_parent_status' => !empty($_POST['solo_parent_status']) ? 1 : 0,
            'four_ps_status' => !empty($_POST['four_ps_status']) ? 1 : 0,
        ];
        $residentStatus = inputStr('resident_status', 'Active');

        $householdOk = true;
        if ($data['household_id']) {
            $hh = db()->prepare("SELECT purok_id FROM households WHERE id=? AND status='Active'");
            $hh->execute([$data['household_id']]);
            $hhPurok = $hh->fetchColumn();
            $householdOk = $hhPurok !== false && (int)$hhPurok === (int)$data['purok_id'];
        }
        $purokOk = $data['purok_id'] && recordExists('puroks', (int)$data['purok_id']);

        if (!$data['purok_id'] || $data['first_name'] === '' || $data['last_name'] === '' || !in_array($data['gender'], ['Male','Female'], true) || $data['birth_date'] === '') {
            flash('error', 'Please fill in all required fields correctly.');
        } elseif (!isValidDate($data['birth_date']) || $data['birth_date'] > date('Y-m-d') || $data['birth_date'] < '1900-01-01') {
            flash('error', 'Please enter a valid birth date (not in the future).');
        } elseif (!in_array($data['civil_status'], ['Single','Married','Widowed','Separated','Divorced'], true)
            || !in_array($data['voter_status'], ['Registered','Not Registered'], true)
            || !in_array($residentStatus, ['Active','Deceased','Moved Out'], true)) {
            flash('error', 'Please choose valid options for civil status, voter status and resident status.');
        } elseif ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid email address.');
        } elseif ($data['mobile_number'] !== null && !isValidPhone($data['mobile_number'])) {
            flash('error', 'Please enter a valid mobile number (digits, spaces, +, - only).');
        } elseif (!$purokOk) {
            flash('error', 'The selected purok no longer exists.');
        } elseif (!$householdOk) {
            flash('error', 'The selected household must be active and located in the same purok as the resident.');
        } elseif ($id && !recordExists('residents', $id)) {
            flash('error', 'That resident no longer exists.');
        } else {
            if ($id) {
                $oldStmt = db()->prepare("SELECT * FROM residents WHERE id=?");
                $oldStmt->execute([$id]);
                $oldRow = $oldStmt->fetch();
                // Archived residents are restored through the Restore action,
                // not by editing; keep their status unless explicitly changed.
                $newStatus = $oldRow['resident_status'] === 'Archived' ? 'Archived' : $residentStatus;
                $stmt = db()->prepare(
                    "UPDATE residents SET purok_id=?, household_id=?, first_name=?, middle_name=?, last_name=?, suffix=?,
                     gender=?, birth_date=?, civil_status=?, mobile_number=?, email=?, occupation=?,
                     nationality=?, religion=?, educational_attainment=?, voter_status=?,
                     senior_citizen_status=?, pwd_status=?, solo_parent_status=?, four_ps_status=?, resident_status=? WHERE id=?"
                );
                $stmt->execute([...array_values($data), $newStatus, $id]);
                auditLog('Residents', 'Update', $id, array_intersect_key($oldRow, $data + ['resident_status' => 1]), $data + ['resident_status' => $newStatus]);
                flash('success', 'Resident updated successfully.');

            } else {
                $code = generateUniqueCode('residents', 'resident_code', 'RES', 4);
                try {
                    $stmt = db()->prepare(
                        "INSERT INTO residents (resident_code, purok_id, household_id, first_name, middle_name, last_name, suffix,
                         gender, birth_date, civil_status, mobile_number, email, occupation,
                         nationality, religion, educational_attainment, voter_status,
                         senior_citizen_status, pwd_status, solo_parent_status, four_ps_status, resident_status)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $stmt->execute([$code, ...array_values($data), $residentStatus]);
                    auditLog('Residents', 'Create', (int)db()->lastInsertId(), null, $data);
                    flash('success', 'Resident added successfully.');
                } catch (PDOException $e) {
                    flash('error', 'Could not save the resident due to a system error. Please try again.');
                }
            }
        }
    } elseif (in_array($action, ['archive', 'restore'], true)) {
        requirePermission('residents.delete');
        $id = inputInt('id');
        if (!recordExists('residents', $id)) {
            flash('error', 'That resident no longer exists.');
        } else {
            $status = $action === 'archive' ? 'Archived' : 'Active';
            db()->prepare("UPDATE residents SET resident_status=?, archived_at=" . ($action === 'archive' ? 'NOW()' : 'NULL') . " WHERE id=?")
                ->execute([$status, $id]);
            auditLog('Residents', ucfirst($action), $id);
            flash('success', 'Resident ' . ($action === 'archive' ? 'archived' : 'restored') . '.');
        }
    }
    redirect('index.php?' . http_build_query(array_filter(['q' => inputStr('q'), 'purok' => inputStr('purok'), 'gender_filter' => inputStr('gender_filter'), 'status' => inputStr('status_filter')])));
}

$q = inputStr('q');
$purokFilter = inputInt('purok');
$genderFilter = inputStr('gender_filter');
if (!in_array($genderFilter, ['Male', 'Female'], true)) $genderFilter = '';
// Status filter: the default list hides archived records; "Archived" shows
// only them so they can be found and restored (previously there was no way
// to see or restore an archived resident from the UI).
$statusFilter = inputStr('status');
if (!in_array($statusFilter, ['Active', 'Deceased', 'Moved Out', 'Archived'], true)) $statusFilter = '';
$page = max(1, inputInt('page', 1));

$conds = [$statusFilter === '' ? "r.resident_status != 'Archived'" : 'r.resident_status = ?'];
$params = $statusFilter === '' ? [] : [$statusFilter];
if ($q !== '') {
    $conds[] = "(CONCAT(r.first_name,' ',IFNULL(CONCAT(r.middle_name,' '),''),r.last_name) LIKE ? OR CONCAT(r.first_name,' ',r.last_name) LIKE ? OR r.resident_code LIKE ?)";
    array_push($params, likeParam($q), likeParam($q), likeParam($q));
}
if ($purokFilter) { $conds[] = "r.purok_id = ?"; $params[] = $purokFilter; }
if ($genderFilter) { $conds[] = "r.gender = ?"; $params[] = $genderFilter; }
$where = 'WHERE ' . implode(' AND ', $conds);

$countStmt = db()->prepare("SELECT COUNT(*) c FROM residents r $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetch()['c'];
$p = paginate($total, $page);

$stmt = db()->prepare(
    "SELECT r.*, p.purok_name FROM residents r
     LEFT JOIN puroks p ON p.id = r.purok_id
     $where ORDER BY r.last_name ASC, r.first_name ASC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$puroks = db()->query("SELECT id, purok_name FROM puroks WHERE status='Active' ORDER BY purok_number")->fetchAll();
$households = db()->query("SELECT id, household_number, purok_id FROM households WHERE status='Active' ORDER BY household_number")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-lg font-semibold text-gray-800">Residents</h2>
      <p class="text-sm text-gray-400">Manage all registered barangay residents.</p>
    </div>
    <?php if (userHasPermission('residents.create')): ?>
      <button onclick="openResidentModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Resident</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name or code..."
             class="border rounded-lg px-3 py-2 text-sm flex-1 min-w-0 sm:min-w-[180px] focus:outline-none focus:ring-2 focus:ring-brand-500">
      <select name="purok" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All Puroks</option>
        <?php foreach ($puroks as $pk): ?>
          <option value="<?= (int)$pk['id'] ?>" <?= $purokFilter === (int)$pk['id'] ? 'selected' : '' ?>><?= e($pk['purok_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="gender_filter" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All Genders</option>
        <option value="Male" <?= $genderFilter==='Male'?'selected':'' ?>>Male</option>
        <option value="Female" <?= $genderFilter==='Female'?'selected':'' ?>>Female</option>
      </select>
      <select name="status" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">Current (not archived)</option>
        <?php foreach (['Active','Deceased','Moved Out','Archived'] as $st): ?>
          <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary justify-center"><i class="fa-solid fa-filter"></i> Filter</button>
      <?php if ($q !== '' || $purokFilter || $genderFilter !== '' || $statusFilter !== ''): ?><a href="index.php" class="btn btn-ghost justify-center">Clear</a><?php endif; ?>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$residents): ?>
      <div class="p-10 text-center text-gray-400">
        <i class="fa-regular fa-folder-open text-3xl mb-3"></i>
        <p>No residents found.</p>
        <?php if (userHasPermission('residents.create')): ?>
          <button onclick="openResidentModal()" class="btn btn-primary mt-4"><i class="fa-solid fa-plus"></i> Add Resident</button>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
      <table class="responsive-table">
        <thead><tr><th>Code</th><th>Name</th><th>Purok</th><th>Contact</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($residents as $r): ?>
          <tr>
            <td class="text-gray-400"><?= e($r['resident_code']) ?></td>
            <td class="font-medium"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></td>
            <td><?= e($r['purok_name'] ?? '—') ?></td>
            <td><?= e($r['mobile_number'] ?? '—') ?></td>
            <td><span class="badge <?= statusBadgeClass($r['resident_status']) ?>"><?= e($r['resident_status']) ?></span></td>
            <td>
              <div class="flex items-center gap-2">
                <a href="view.php?id=<?= (int)$r['id'] ?>" class="text-gray-500 hover:text-brand-700" title="View"><i class="fa-solid fa-eye"></i></a>
                <?php if (userHasPermission('residents.edit')): ?>
                  <button onclick="openResidentModal(<?= e(jsonAttr($r)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
                <?php endif; ?>
                <?php if (userHasPermission('residents.delete')): ?>
                  <?php $isArchived = $r['resident_status'] === 'Archived'; ?>
                  <form method="POST" class="inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="<?= $isArchived ? 'restore' : 'archive' ?>">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="status_filter" value="<?= e($statusFilter) ?>">
                    <?php if ($isArchived): ?>
                      <button type="submit" onclick="return confirmAction(event,{title:'Restore this resident?',text:'The record will be active again.',icon:'question',confirmText:'Restore'})" class="text-emerald-600 hover:text-emerald-800" title="Restore" aria-label="Restore resident"><i class="fa-solid fa-rotate-left"></i></button>
                    <?php else: ?>
                      <button type="submit" onclick="return confirmAction(event,{title:'Archive this resident?',text:'The record is hidden from lists but kept. You can restore it later from the Archived filter.',confirmText:'Archive'})" class="text-gray-500 hover:text-gray-700" title="Archive" aria-label="Archive resident"><i class="fa-solid fa-box-archive"></i></button>
                    <?php endif; ?>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <?= paginationLinks($p, ['q' => $q, 'purok' => $purokFilter, 'gender_filter' => $genderFilter, 'status' => $statusFilter]) ?>
</div>

<div id="residentModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4 overflow-y-auto">
  <div class="card w-full max-w-2xl p-6 anim-fade-up my-8">
    <h3 class="font-semibold text-gray-800 mb-4" id="residentModalTitle">Add Resident</h3>
    <form method="POST" id="residentForm" class="grid sm:grid-cols-2 gap-3">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="r_id">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">First Name *</label><input required name="first_name" id="r_first" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Middle Name</label><input name="middle_name" id="r_middle" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Last Name *</label><input required name="last_name" id="r_last" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Suffix</label><input name="suffix" id="r_suffix" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Gender *</label>
        <select required name="gender" id="r_gender" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="Male">Male</option><option value="Female">Female</option>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Birth Date *</label><input required type="date" name="birth_date" id="r_birth" max="<?= date('Y-m-d') ?>" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Civil Status</label>
        <select name="civil_status" id="r_civil" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach (['Single','Married','Widowed','Separated','Divorced'] as $cs): ?>
            <option value="<?= $cs ?>"><?= $cs ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Purok *</label>
        <select required name="purok_id" id="r_purok" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach ($puroks as $pk): ?><option value="<?= (int)$pk['id'] ?>"><?= e($pk['purok_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Household</label>
        <select name="household_id" id="r_household" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— None —</option>
          <?php foreach ($households as $h): ?><option value="<?= (int)$h['id'] ?>" data-purok="<?= (int)$h['purok_id'] ?>"><?= e($h['household_number']) ?></option><?php endforeach; ?>
        </select>
        <p class="text-[11px] text-gray-400 mt-1">Only households in the selected purok are listed.</p>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Mobile Number</label><input type="tel" name="mobile_number" id="r_mobile" maxlength="20" placeholder="09XX XXX XXXX" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" id="r_email" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Occupation</label><input name="occupation" id="r_occupation" maxlength="100" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Educational Attainment</label><input name="educational_attainment" id="r_education" maxlength="100" list="educationOptions" class="w-full border rounded-lg px-3 py-2 text-sm">
        <datalist id="educationOptions"><option value="Elementary"><option value="High School"><option value="Senior High School"><option value="Vocational"><option value="College"><option value="Post-Graduate"><option value="None"></datalist>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Nationality</label><input name="nationality" id="r_nationality" maxlength="60" placeholder="Filipino" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Religion</label><input name="religion" id="r_religion" maxlength="60" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Voter Status</label>
        <select name="voter_status" id="r_voter" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="Not Registered">Not Registered</option><option value="Registered">Registered</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Resident Status</label>
        <select name="resident_status" id="r_status" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="Active">Active</option><option value="Moved Out">Moved Out</option><option value="Deceased">Deceased</option>
        </select>
      </div>
      <fieldset class="sm:col-span-2 border rounded-lg px-3 py-2.5">
        <legend class="text-xs font-medium text-gray-500 px-1">Sectoral classification</legend>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm text-gray-700">
          <label class="inline-flex items-center gap-2"><input type="checkbox" name="senior_citizen_status" id="r_senior" value="1" class="rounded"> Senior Citizen</label>
          <label class="inline-flex items-center gap-2"><input type="checkbox" name="pwd_status" id="r_pwd" value="1" class="rounded"> PWD</label>
          <label class="inline-flex items-center gap-2"><input type="checkbox" name="solo_parent_status" id="r_solo" value="1" class="rounded"> Solo Parent</label>
          <label class="inline-flex items-center gap-2"><input type="checkbox" name="four_ps_status" id="r_4ps" value="1" class="rounded"> 4Ps</label>
        </div>
      </fieldset>

      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeResidentModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" id="residentSaveBtn" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
function openResidentModal(data) {
  document.getElementById('residentModalTitle').textContent = data ? 'Edit Resident' : 'Add Resident';
  const fields = ['id','first_name:first','middle_name:middle','last_name:last','suffix','gender','birth_date:birth','civil_status:civil','purok_id:purok','household_id:household','mobile_number:mobile','email','occupation','educational_attainment:education','nationality','religion','voter_status:voter','resident_status:status'];
  const defaults = { gender: 'Male', civil_status: 'Single', voter_status: 'Not Registered', resident_status: 'Active', nationality: 'Filipino' };
  fields.forEach(f => {
    const [key, alias] = f.split(':');
    const el = document.getElementById('r_' + (alias || key));
    if (el) el.value = data ? (data[key] ?? defaults[key] ?? '') : (defaults[key] ?? '');
  });
  if (data && data.resident_status === 'Archived') document.getElementById('r_status').value = 'Active';
  [['senior_citizen_status','senior'],['pwd_status','pwd'],['solo_parent_status','solo'],['four_ps_status','4ps']].forEach(([key, id]) => {
    document.getElementById('r_' + id).checked = !!(data && Number(data[key]) === 1);
  });
  if (!data) { const pk = document.getElementById('r_purok'); if (pk.options.length) pk.selectedIndex = 0; }
  filterHouseholds();
  const m = document.getElementById('residentModal');
  m.classList.remove('hidden'); m.classList.add('flex');
}
// Keep the household list consistent with the chosen purok.
function filterHouseholds() {
  const purok = document.getElementById('r_purok').value;
  const sel = document.getElementById('r_household');
  Array.from(sel.options).forEach(o => {
    if (!o.value) return;
    const ok = o.dataset.purok === purok;
    o.hidden = !ok; o.disabled = !ok;
  });
  if (sel.selectedOptions[0] && sel.selectedOptions[0].disabled) sel.value = '';
}
document.getElementById('r_purok').addEventListener('change', filterHouseholds);
function closeResidentModal() {
  const m = document.getElementById('residentModal');
  m.classList.add('hidden'); m.classList.remove('flex');
}
document.getElementById('residentForm').addEventListener('submit', () => {
  const btn = document.getElementById('residentSaveBtn');
  btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
