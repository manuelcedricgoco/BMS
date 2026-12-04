<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('facilities.view');
$pageTitle = 'Facilities';

$statuses = ['Active','Under Maintenance','Inactive'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'facilities.edit' : 'facilities.create');
        $data = [
            'facility_name' => inputStr('facility_name'),
            'facility_type' => inputStr('facility_type') ?: null,
            'location' => inputStr('location') ?: null,
            'capacity' => inputInt('capacity'),
            'description' => inputStr('description') ?: null,
        ];
        if ($data['facility_name'] === '') {
            flash('error', 'Facility name is required.');
        } elseif ($data['capacity'] !== null && $data['capacity'] < 0) {
            flash('error', 'Capacity cannot be negative.');
        } elseif ($id && !recordExists('facilities', $id)) {
            flash('error', 'That facility no longer exists.');
        } elseif ($id) {
            db()->prepare("UPDATE facilities SET facility_name=?, facility_type=?, location=?, capacity=?, description=? WHERE id=?")
                ->execute([...array_values($data), $id]);
            auditLog('Facilities', 'Update', $id, null, $data);
            flash('success', 'Facility updated.');
        } else {
            try {
                db()->prepare("INSERT INTO facilities (facility_name, facility_type, location, capacity, description) VALUES (?,?,?,?,?)")
                    ->execute(array_values($data));
                auditLog('Facilities', 'Create', (int)db()->lastInsertId(), null, $data);
                flash('success', 'Facility added.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the facility due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'status') {
        requirePermission('facilities.edit');
        $id = inputInt('id'); $status = inputStr('status');
        if (!recordExists('facilities', $id)) {
            flash('error', 'That facility no longer exists.');
        } elseif (in_array($status, $statuses, true)) {
            db()->prepare("UPDATE facilities SET status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Facilities', 'StatusChange:' . $status, $id);
            flash('success', 'Facility status updated.');
        }
    } elseif ($action === 'delete') {
        requirePermission('facilities.delete');
        $id = inputInt('id');
        if (!recordExists('facilities', $id)) {
            flash('error', 'That facility no longer exists.');
        } else {
            $inUse = db()->prepare("SELECT COUNT(*) c FROM evacuation_centers WHERE facility_id=?");
            $inUse->execute([$id]);
            if ((int)$inUse->fetch()['c'] > 0) {
                flash('error', 'Cannot delete: this facility is linked to an evacuation center.');
            } else {
                db()->prepare("DELETE FROM facilities WHERE id=?")->execute([$id]);
                auditLog('Facilities', 'Delete', $id);
                flash('success', 'Facility removed.');
            }
        }
    }
    redirect('index.php');
}

$q = inputStr('q');
$conds = ['1=1']; $params = [];
if ($q !== '') { $conds[] = "(facility_name LIKE ? OR facility_type LIKE ?)"; $params[] = likeParam($q); $params[] = likeParam($q); }
$where = 'WHERE ' . implode(' AND ', $conds);
$page = max(1, inputInt('page', 1));
$countStmt = db()->prepare("SELECT COUNT(*) c FROM facilities $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetch()['c'], $page);

$stmt = db()->prepare("SELECT * FROM facilities $where ORDER BY facility_name LIMIT {$p['perPage']} OFFSET {$p['offset']}");
$stmt->execute($params);
$facilities = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Facilities</h2><p class="text-sm text-gray-400">Manage barangay facilities and their availability.</p></div>
    <?php if (userHasPermission('facilities.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Facility</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search facility name or type..." class="w-full max-w-sm border rounded-lg px-3 py-2 text-sm">
      <button class="btn btn-secondary"><i class="fa-solid fa-search"></i></button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$facilities): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No facilities found.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Facility</th><th>Type</th><th>Location</th><th>Capacity</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($facilities as $f): ?>
        <tr>
          <td class="font-medium"><?= e($f['facility_name']) ?></td>
          <td><?= e($f['facility_type'] ?? '—') ?></td>
          <td><?= e($f['location'] ?? '—') ?></td>
          <td><?= $f['capacity'] !== null ? (int)$f['capacity'] : '—' ?></td>
          <td><span class="badge <?= statusBadgeClass($f['status']) ?>"><?= e($f['status']) ?></span></td>
          <td>
            <div class="flex items-center gap-2">
              <?php if (userHasPermission('facilities.edit')): ?>
                <button onclick="openModal(<?= e(jsonAttr($f)) ?>)" class="text-brand-600 hover:text-brand-800"><i class="fa-solid fa-pen"></i></button>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach ($statuses as $s): ?><option value="<?= $s ?>" <?= $f['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
              <?php if (userHasPermission('facilities.delete')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                  <button onclick="return confirmAction(event,{title:'Delete this facility?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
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

<div id="fModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="fModalTitle">Add Facility</h3>
    <form method="POST" class="grid sm:grid-cols-2 gap-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="f_id">
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Facility Name *</label><input required name="facility_name" id="f_name" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Type</label><input name="facility_type" id="f_type" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Covered Court, Health Center"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Capacity</label><input type="number" min="0" name="capacity" id="f_capacity" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Location</label><input name="location" id="f_location" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Description</label><textarea name="description" id="f_description" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal(data) {
  document.getElementById('fModalTitle').textContent = data ? 'Edit Facility' : 'Add Facility';
  document.getElementById('f_id').value = data ? data.id : '';
  document.getElementById('f_name').value = data ? data.facility_name : '';
  document.getElementById('f_type').value = data ? (data.facility_type || '') : '';
  document.getElementById('f_capacity').value = data ? (data.capacity || '') : '';
  document.getElementById('f_location').value = data ? (data.location || '') : '';
  document.getElementById('f_description').value = data ? (data.description || '') : '';
  const m = document.getElementById('fModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('fModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
