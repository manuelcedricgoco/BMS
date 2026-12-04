<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('incidents.view');
$pageTitle = 'Incident Reports';

$statuses = ['Reported','Ongoing','Resolved','Closed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'incidents.edit' : 'incidents.create');
        $reporterId = inputInt('reporter_id');
        $incidentType = inputStr('incident_type');
        $location = inputStr('location') ?: null;
        $incidentDate = inputStr('incident_date');
        $incidentTime = inputStr('incident_time') ?: null;
        $description = inputStr('description') ?: null;
        $assignedUser = inputInt('assigned_user_id');
        if ($incidentType === '' || $incidentDate === '') {
            flash('error', 'Incident type and date are required.');
        } elseif (!isValidDate($incidentDate) || $incidentDate > date('Y-m-d')) {
            flash('error', 'Please enter a valid incident date (not in the future).');
        } elseif ($incidentTime !== null && !isValidTime($incidentTime)) {
            flash('error', 'Please enter a valid incident time.');
        } elseif ($reporterId && !recordExists('residents', $reporterId)) {
            flash('error', 'The selected reporter no longer exists.');
        } elseif ($assignedUser && !recordExists('users', $assignedUser)) {
            flash('error', 'The selected assignee no longer exists.');
        } elseif ($id) {
            $exists = db()->prepare("SELECT id FROM incident_reports WHERE id=?");
            $exists->execute([$id]);
            if (!$exists->fetch()) {
                flash('error', 'That incident report no longer exists.');
            } else {
                db()->prepare(
                    "UPDATE incident_reports SET reporter_id=?, incident_type=?, location=?, incident_date=?, incident_time=?, description=?, assigned_user_id=? WHERE id=?"
                )->execute([$reporterId, $incidentType, $location, $incidentDate, $incidentTime, $description, $assignedUser, $id]);
                auditLog('Incidents', 'Update', $id);
                flash('success', 'Incident report updated.');
            }
        } else {
            $num = generateUniqueCode('incident_reports', 'incident_number', 'INC', 5);
            try {
                db()->prepare(
                    "INSERT INTO incident_reports (incident_number, reporter_id, incident_type, location, incident_date, incident_time, description, assigned_user_id)
                     VALUES (?,?,?,?,?,?,?,?)"
                )->execute([$num, $reporterId, $incidentType, $location, $incidentDate, $incidentTime, $description, $assignedUser]);
                auditLog('Incidents', 'Create', (int)db()->lastInsertId());
                flash('success', 'Incident reported as ' . $num . '.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the report due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'status') {
        requirePermission('incidents.edit');
        $id = inputInt('id');
        $status = inputStr('status');
        $exists = db()->prepare("SELECT id FROM incident_reports WHERE id=?");
        $exists->execute([$id]);
        if (!$exists->fetch()) {
            flash('error', 'That incident report no longer exists.');
        } elseif (!in_array($status, $statuses, true)) {
            flash('error', 'Invalid incident status.');
        } else {
            db()->prepare("UPDATE incident_reports SET status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Incidents', 'StatusChange:' . $status, $id);
            flash('success', 'Incident status updated to ' . $status . '.');
        }
    } elseif ($action === 'delete') {
        requirePermission('incidents.delete');
        $id = inputInt('id');
        $exists = db()->prepare("SELECT id FROM incident_reports WHERE id=?");
        $exists->execute([$id]);
        if (!$exists->fetch()) {
            flash('error', 'That incident report no longer exists.');
        } else {
            db()->beginTransaction();
            try {
                db()->prepare("DELETE FROM incident_attachments WHERE incident_id=?")->execute([$id]);
                db()->prepare("DELETE FROM incident_reports WHERE id=?")->execute([$id]);
                db()->commit();
                auditLog('Incidents', 'Delete', $id);
                flash('success', 'Incident report removed.');
            } catch (PDOException $e) {
                db()->rollBack();
                flash('error', 'Could not delete the incident report due to a system error. Please try again.');
            }
        }
    }
    redirect('index.php');
}

$q = inputStr('q');
$statusFilter = inputStr('status');
$conds = ['1=1'];
$params = [];
if ($q !== '') { $conds[] = "(ir.incident_number LIKE ? OR ir.incident_type LIKE ? OR ir.location LIKE ?)"; $params[] = likeParam($q); $params[] = likeParam($q); $params[] = likeParam($q); }
if ($statusFilter !== '' && in_array($statusFilter, $statuses, true)) { $conds[] = "ir.status = ?"; $params[] = $statusFilter; }
$where = 'WHERE ' . implode(' AND ', $conds);
$page = max(1, inputInt('page', 1));
$countStmt = db()->prepare("SELECT COUNT(*) c FROM incident_reports ir $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetch()['c'], $page);

$stmt = db()->prepare(
    "SELECT ir.*, CONCAT(rp.first_name,' ',rp.last_name) reporter_name, u.full_name assigned_name
     FROM incident_reports ir
     LEFT JOIN residents rp ON rp.id = ir.reporter_id
     LEFT JOIN users u ON u.id = ir.assigned_user_id
     $where ORDER BY ir.incident_date DESC, ir.id DESC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$incidents = $stmt->fetchAll();

$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$users = db()->query("SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status='Active' AND r.role_name != 'Citizen' ORDER BY u.full_name")->fetchAll(); // staff only

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Incident Reports</h2><p class="text-sm text-gray-400">Log and track non-blotter incidents in the barangay.</p></div>
    <?php if (userHasPermission('incidents.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Report Incident</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search incident #, type, location..." class="w-full max-w-sm border rounded-lg px-3 py-2 text-sm">
      <select name="status" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-secondary"><i class="fa-solid fa-search"></i></button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$incidents): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No incident reports found.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Incident #</th><th>Type</th><th>Location</th><th>Date</th><th>Reporter</th><th>Assigned To</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($incidents as $i): ?>
        <tr>
          <td class="font-medium"><?= e($i['incident_number']) ?></td>
          <td><?= e($i['incident_type']) ?></td>
          <td><?= e($i['location'] ?? '—') ?></td>
          <td><?= e($i['incident_date']) ?><?= $i['incident_time'] ? ' ' . e(substr($i['incident_time'],0,5)) : '' ?></td>
          <td><?= e($i['reporter_name'] ?? '—') ?></td>
          <td><?= e($i['assigned_name'] ?? '—') ?></td>
          <td><span class="badge <?= statusBadgeClass($i['status']) ?>"><?= e($i['status']) ?></span></td>
          <td>
            <div class="flex items-center gap-2">
              <?php if (userHasPermission('incidents.edit')): ?>
                <button onclick="openEditModal(<?= e(jsonAttr($i)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
                <form method="POST" class="inline-flex items-center gap-1">
                  <?= csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $i['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
              <?php if (userHasPermission('incidents.delete')): ?>
                <form method="POST" class="inline">
                  <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                  <button type="submit" onclick="return confirmAction(event,{title:'Delete this incident report?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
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
  <?= paginationLinks($p, ['q' => $q, 'status' => $statusFilter]) ?>
</div>

<div id="irModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="irModalTitle">Report an Incident</h3>
    <form method="POST" class="grid sm:grid-cols-2 gap-3" id="irForm">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="ir_id">
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Incident Type *</label><input required name="incident_type" id="ir_type" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Fire, Flooding, Public disturbance"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Reporter</label>
        <select name="reporter_id" id="ir_reporter" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— Anonymous / Unknown —</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Assigned To</label>
        <select name="assigned_user_id" id="ir_assigned" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— Unassigned —</option>
          <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Date *</label><input required type="date" name="incident_date" id="ir_date" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Time</label><input type="time" name="incident_time" id="ir_time" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Location</label><input name="location" id="ir_location" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Description</label><textarea name="description" id="ir_description" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Submit Report</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() {
  document.getElementById('irModalTitle').textContent = 'Report an Incident';
  document.getElementById('irForm').reset();
  document.getElementById('ir_id').value = '';
  const m = document.getElementById('irModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function openEditModal(data) {
  document.getElementById('irModalTitle').textContent = 'Edit Incident Report';
  document.getElementById('ir_id').value = data.id;
  document.getElementById('ir_type').value = data.incident_type;
  document.getElementById('ir_reporter').value = data.reporter_id || '';
  document.getElementById('ir_assigned').value = data.assigned_user_id || '';
  document.getElementById('ir_date').value = data.incident_date;
  document.getElementById('ir_time').value = data.incident_time ? data.incident_time.substring(0,5) : '';
  document.getElementById('ir_location').value = data.location || '';
  document.getElementById('ir_description').value = data.description || '';
  const m = document.getElementById('irModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('irModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
