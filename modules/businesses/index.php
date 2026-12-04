<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('businesses.view');
$pageTitle = 'Businesses';

$statuses = ['Active','Expired','Revoked','Pending'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'businesses.edit' : 'businesses.create');
        $data = [
            'business_name' => inputStr('business_name'),
            'owner_resident_id' => inputInt('owner_resident_id'),
            'business_type' => inputStr('business_type') ?: null,
            'address' => inputStr('address') ?: null,
            'purok_id' => inputInt('purok_id'),
            'contact_number' => inputStr('contact_number') ?: null,
            'permit_number' => inputStr('permit_number') ?: null,
            'registration_date' => inputStr('registration_date') ?: null,
            'expiration_date' => inputStr('expiration_date') ?: null,
        ];
        $ownerOk = db()->prepare("SELECT 1 FROM residents WHERE id=? AND resident_status='Active'");
        $ownerOk->execute([$data['owner_resident_id'] ?: 0]);
        $dupPermit = false;
        if ($data['permit_number'] !== null) {
            $d = db()->prepare("SELECT 1 FROM businesses WHERE permit_number=? AND id != ?");
            $d->execute([$data['permit_number'], $id ?: 0]);
            $dupPermit = (bool)$d->fetchColumn();
        }
        if ($data['business_name'] === '' || !$data['owner_resident_id']) {
            flash('error', 'Business name and owner are required.');
        } elseif (!$ownerOk->fetchColumn()) {
            flash('error', 'The owner must be an active resident.');
        } elseif ($data['purok_id'] && !recordExists('puroks', (int)$data['purok_id'])) {
            flash('error', 'The selected purok no longer exists.');
        } elseif (($data['registration_date'] !== null && !isValidDate($data['registration_date']))
            || ($data['expiration_date'] !== null && !isValidDate($data['expiration_date']))) {
            flash('error', 'Please enter valid registration and expiration dates.');
        } elseif ($data['registration_date'] !== null && $data['expiration_date'] !== null && $data['expiration_date'] < $data['registration_date']) {
            flash('error', 'The permit expiration date cannot be earlier than its registration date.');
        } elseif ($data['contact_number'] !== null && !isValidPhone($data['contact_number'])) {
            flash('error', 'Please enter a valid contact number.');
        } elseif ($dupPermit) {
            flash('error', 'That permit number is already recorded for another business.');
        } elseif ($id && !recordExists('businesses', $id)) {
            flash('error', 'That business no longer exists.');
        } elseif ($id) {
            db()->prepare(
                "UPDATE businesses SET business_name=?, owner_resident_id=?, business_type=?, address=?, purok_id=?, contact_number=?, permit_number=?, registration_date=?, expiration_date=? WHERE id=?"
            )->execute([...array_values($data), $id]);
            auditLog('Businesses', 'Update', $id, null, $data);
            flash('success', 'Business updated.');
        } else {
            try {
                db()->prepare(
                    "INSERT INTO businesses (business_name, owner_resident_id, business_type, address, purok_id, contact_number, permit_number, registration_date, expiration_date) VALUES (?,?,?,?,?,?,?,?,?)"
                )->execute(array_values($data));
                auditLog('Businesses', 'Create', (int)db()->lastInsertId(), null, $data);
                flash('success', 'Business registered.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the business due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'status') {
        requirePermission('businesses.edit');
        $id = inputInt('id'); $status = inputStr('status');
        if (!recordExists('businesses', $id)) {
            flash('error', 'That business no longer exists.');
        } elseif (in_array($status, $statuses, true)) {
            db()->prepare("UPDATE businesses SET status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Businesses', 'StatusChange:' . $status, $id);
            flash('success', 'Business status updated.');
        }
    } elseif ($action === 'delete') {
        requirePermission('businesses.delete');
        $id = inputInt('id');
        if (!recordExists('businesses', $id)) {
            flash('error', 'That business no longer exists.');
        } else {
            db()->prepare("DELETE FROM businesses WHERE id=?")->execute([$id]);
            auditLog('Businesses', 'Delete', $id);
            flash('success', 'Business removed.');
        }
    }
    redirect('index.php');
}

$q = inputStr('q');
$conds = ['1=1']; $params = [];
if ($q !== '') { $conds[] = "(b.business_name LIKE ? OR b.permit_number LIKE ?)"; $params[] = likeParam($q); $params[] = likeParam($q); }
$where = 'WHERE ' . implode(' AND ', $conds);
$page = max(1, inputInt('page', 1));
$countStmt = db()->prepare("SELECT COUNT(*) c FROM businesses b $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetch()['c'], $page);

$stmt = db()->prepare(
    "SELECT b.*, CONCAT(r.first_name,' ',r.last_name) owner_name, p.purok_name
     FROM businesses b
     JOIN residents r ON r.id = b.owner_resident_id
     LEFT JOIN puroks p ON p.id = b.purok_id
     $where ORDER BY b.business_name LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$businesses = $stmt->fetchAll();

$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$puroks = db()->query("SELECT id, purok_name FROM puroks WHERE status='Active' ORDER BY purok_number")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Businesses</h2><p class="text-sm text-gray-400">Track registered businesses and permits.</p></div>
    <?php if (userHasPermission('businesses.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Register Business</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search business name or permit #..." class="w-full max-w-sm border rounded-lg px-3 py-2 text-sm">
      <button class="btn btn-secondary"><i class="fa-solid fa-search"></i></button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$businesses): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No businesses found.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Business Name</th><th>Owner</th><th>Type</th><th>Purok</th><th>Permit #</th><th>Expiration</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($businesses as $b): ?>
        <tr>
          <td class="font-medium"><?= e($b['business_name']) ?></td>
          <td><?= e($b['owner_name']) ?></td>
          <td><?= e($b['business_type'] ?? '—') ?></td>
          <td><?= e($b['purok_name'] ?? '—') ?></td>
          <td><?= e($b['permit_number'] ?? '—') ?></td>
          <td><?= e($b['expiration_date'] ?? '—') ?></td>
          <td><span class="badge <?= statusBadgeClass($b['status']) ?>"><?= e($b['status']) ?></span></td>
          <td>
            <div class="flex items-center gap-2">
              <?php if (userHasPermission('businesses.edit')): ?>
                <button onclick="openModal(<?= e(jsonAttr($b)) ?>)" class="text-brand-600 hover:text-brand-800"><i class="fa-solid fa-pen"></i></button>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $b['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
              <?php if (userHasPermission('businesses.delete')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                  <button onclick="return confirmAction(event,{title:'Delete this business?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <?= paginationLinks($p, ['q' => $q]) ?>
</div>

<div id="bModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="bModalTitle">Register Business</h3>
    <form method="POST" class="grid sm:grid-cols-2 gap-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="b_id">
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Business Name *</label><input required name="business_name" id="b_name" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Owner *</label>
        <select required name="owner_resident_id" id="b_owner" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select resident</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Business Type</label><input name="business_type" id="b_type" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Purok</label>
        <select name="purok_id" id="b_purok" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— None —</option>
          <?php foreach ($puroks as $pk): ?><option value="<?= (int)$pk['id'] ?>"><?= e($pk['purok_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Contact Number</label><input name="contact_number" id="b_contact" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Address</label><input name="address" id="b_address" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Permit Number</label><input name="permit_number" id="b_permit" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Registration Date</label><input type="date" name="registration_date" id="b_regdate" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Expiration Date</label><input type="date" name="expiration_date" id="b_expdate" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal(data) {
  document.getElementById('bModalTitle').textContent = data ? 'Edit Business' : 'Register Business';
  document.getElementById('b_id').value = data ? data.id : '';
  document.getElementById('b_name').value = data ? data.business_name : '';
  document.getElementById('b_owner').value = data ? data.owner_resident_id : '';
  document.getElementById('b_type').value = data ? (data.business_type || '') : '';
  document.getElementById('b_purok').value = data ? (data.purok_id || '') : '';
  document.getElementById('b_contact').value = data ? (data.contact_number || '') : '';
  document.getElementById('b_address').value = data ? (data.address || '') : '';
  document.getElementById('b_permit').value = data ? (data.permit_number || '') : '';
  document.getElementById('b_regdate').value = data ? (data.registration_date || '') : '';
  document.getElementById('b_expdate').value = data ? (data.expiration_date || '') : '';
  const m = document.getElementById('bModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('bModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
