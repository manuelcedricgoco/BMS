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
        ];

        if (!$data['purok_id'] || $data['first_name'] === '' || $data['last_name'] === '' || !in_array($data['gender'], ['Male','Female'], true) || $data['birth_date'] === '') {
            flash('error', 'Please fill in all required fields correctly.');
        } elseif ($id && !recordExists('residents', $id)) {
            flash('error', 'That resident no longer exists.');
        } else {
            if ($id) {
                $stmt = db()->prepare(
                    "UPDATE residents SET purok_id=?, household_id=?, first_name=?, middle_name=?, last_name=?, suffix=?,
                     gender=?, birth_date=?, civil_status=?, mobile_number=?, email=?, occupation=? WHERE id=?"
                );
                $stmt->execute([...array_values($data), $id]);
                auditLog('Residents', 'Update', $id, null, $data);
                flash('success', 'Resident updated successfully.');
            } else {
                $code = generateUniqueCode('residents', 'resident_code', 'RES', 4);
                try {
                    $stmt = db()->prepare(
                        "INSERT INTO residents (resident_code, purok_id, household_id, first_name, middle_name, last_name, suffix,
                         gender, birth_date, civil_status, mobile_number, email, occupation)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $stmt->execute([$code, ...array_values($data)]);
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
    redirect('index.php?' . http_build_query(['q' => inputStr('q'), 'purok' => inputStr('purok'), 'gender_filter' => inputStr('gender_filter')]));
}

$q = inputStr('q');
$purokFilter = inputInt('purok');
$genderFilter = inputStr('gender_filter');
$page = max(1, inputInt('page', 1));

$conds = ["resident_status != 'Archived'"];
$params = [];
if ($q !== '') { $conds[] = "(CONCAT(first_name,' ',last_name) LIKE ? OR resident_code LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($purokFilter) { $conds[] = "r.purok_id = ?"; $params[] = $purokFilter; }
if ($genderFilter) { $conds[] = "gender = ?"; $params[] = $genderFilter; }
$where = 'WHERE ' . implode(' AND ', $conds);

$countStmt = db()->prepare("SELECT COUNT(*) c FROM residents r $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetch()['c'];
$p = paginate($total, $page);

$stmt = db()->prepare(
    "SELECT r.*, p.purok_name FROM residents r
     LEFT JOIN puroks p ON p.id = r.purok_id
     $where ORDER BY r.last_name ASC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$residents = $stmt->fetchAll();

$puroks = db()->query("SELECT id, purok_name FROM puroks WHERE status='Active' ORDER BY purok_number")->fetchAll();
$households = db()->query("SELECT id, household_number FROM households WHERE status='Active' ORDER BY household_number")->fetchAll();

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
    <form method="GET" class="flex flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name or code..."
             class="border rounded-lg px-3 py-2 text-sm flex-1 min-w-[180px] focus:outline-none focus:ring-2 focus:ring-brand-500">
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
      <button class="btn btn-secondary"><i class="fa-solid fa-filter"></i> Filter</button>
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
                  <button onclick='openResidentModal(<?= json_encode($r, JSON_HEX_APOS) ?>)' class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
                <?php endif; ?>
                <?php if (userHasPermission('residents.delete')): ?>
                  <form method="POST" class="inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="archive">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" onclick="return confirmAction(event,{title:'Archive this resident?',text:'This record will be moved to the archive.',confirmText:'Archive'})" class="text-gray-500 hover:text-gray-700" title="Archive"><i class="fa-solid fa-box-archive"></i></button>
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

  <?php if ($p['totalPages'] > 1): ?>
    <div class="flex justify-center gap-1">
      <?php for ($i = 1; $i <= $p['totalPages']; $i++): ?>
        <a href="?page=<?= $i ?>&q=<?= urlencode($q) ?>&purok=<?= (int)$purokFilter ?>&gender_filter=<?= e($genderFilter) ?>"
           class="px-3 py-1.5 rounded-lg text-sm <?= $i === $p['page'] ? 'bg-brand-600 text-white' : 'bg-white border text-gray-600' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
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
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Birth Date *</label><input required type="date" name="birth_date" id="r_birth" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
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
          <?php foreach ($households as $h): ?><option value="<?= (int)$h['id'] ?>"><?= e($h['household_number']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Mobile Number</label><input type="tel" name="mobile_number" id="r_mobile" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" id="r_email" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Occupation</label><input name="occupation" id="r_occupation" class="w-full border rounded-lg px-3 py-2 text-sm"></div>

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
  const fields = ['id','first_name:first','middle_name:middle','last_name:last','suffix','gender','birth_date:birth','civil_status:civil','purok_id:purok','household_id:household','mobile_number:mobile','email','occupation'];
  fields.forEach(f => {
    const [key, alias] = f.split(':');
    const el = document.getElementById('r_' + (alias || key));
    if (el) el.value = data ? (data[key] || '') : '';
  });
  const m = document.getElementById('residentModal');
  m.classList.remove('hidden'); m.classList.add('flex');
}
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
