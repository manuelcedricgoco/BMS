<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('blotter.view');
$pageTitle = 'Blotter Cases';

$statuses = ['Open','Under Investigation','Scheduled for Hearing','Settled','Referred','Closed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        requirePermission('blotter.create');
        $complainantId = inputInt('complainant_id');
        $respondentId = inputInt('respondent_id');
        $incidentType = inputStr('incident_type');
        $incidentDate = inputStr('incident_date');
        $location = inputStr('incident_location') ?: null;
        $description = inputStr('description') ?: null;
        $assignedOfficial = inputInt('assigned_official_id');
        if (!$complainantId || $incidentType === '' || $incidentDate === '') {
            flash('error', 'Complainant, incident type, and incident date are required.');
        } elseif ($respondentId && $respondentId === $complainantId) {
            flash('error', 'The complainant and respondent cannot be the same person.');
        } elseif (!isValidDate($incidentDate) || $incidentDate > date('Y-m-d')) {
            flash('error', 'Please enter a valid incident date (not in the future).');
        } elseif (mb_strlen($incidentType) > 150) {
            flash('error', 'Incident type must be 150 characters or fewer.');
        } else {
            $num = generateUniqueCode('blotter_cases', 'blotter_number', 'BLT', 5);
            try {
                db()->prepare(
                    "INSERT INTO blotter_cases (blotter_number, complainant_id, respondent_id, incident_type, incident_location, incident_date, description, assigned_official_id)
                     VALUES (?,?,?,?,?,?,?,?)"
                )->execute([$num, $complainantId, $respondentId, $incidentType, $location, $incidentDate, $description, $assignedOfficial]);
                $newId = (int)db()->lastInsertId();
                auditLog('Blotter', 'Create', $newId);
                notifyRole(4, 'Blotter', 'New blotter case filed', $num . ' — ' . $incidentType, 'modules/blotter/index.php', 'fa-gavel');
                flash('success', 'Blotter case filed as ' . $num . '.');
            } catch (PDOException $e) {
                flash('error', 'Could not file the case due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'status') {
        requirePermission('blotter.edit');
        $id = inputInt('id');
        $status = inputStr('status');
        if (!recordExists('blotter_cases', $id)) {
            flash('error', 'That blotter case no longer exists.');
        } elseif (!in_array($status, $statuses, true)) {
            flash('error', 'Invalid case status.');
        } else {
            db()->prepare("UPDATE blotter_cases SET case_status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Blotter', 'StatusChange:' . $status, $id);
            flash('success', 'Case status updated to ' . $status . '.');
        }
    } elseif ($action === 'delete') {
        requirePermission('blotter.delete');
        $id = inputInt('id');
        if (!recordExists('blotter_cases', $id)) {
            flash('error', 'That blotter case no longer exists.');
        } else {
            db()->beginTransaction();
            try {
                db()->prepare("DELETE FROM blotter_hearings WHERE blotter_case_id=?")->execute([$id]);
                db()->prepare("DELETE FROM blotter_cases WHERE id=?")->execute([$id]);
                db()->commit();
                auditLog('Blotter', 'Delete', $id);
                flash('success', 'Blotter case removed.');
            } catch (PDOException $e) {
                db()->rollBack();
                flash('error', 'Could not delete the case due to a system error. Please try again.');
            }
        }
    }
    redirect('index.php');
}

$q = inputStr('q');
$statusFilter = inputStr('status');
$conds = ['1=1'];
$params = [];
if ($q !== '') {
    $conds[] = "(bc.blotter_number LIKE ? OR bc.incident_type LIKE ? OR CONCAT(c.first_name,' ',c.last_name) LIKE ?)";
    $params[] = likeParam($q); $params[] = likeParam($q); $params[] = likeParam($q);
}
if ($statusFilter !== '' && in_array($statusFilter, $statuses, true)) {
    $conds[] = "bc.case_status = ?"; $params[] = $statusFilter;
}
$where = 'WHERE ' . implode(' AND ', $conds);
$page = max(1, inputInt('page', 1));
$countStmt = db()->prepare("SELECT COUNT(*) c FROM blotter_cases bc JOIN residents c ON c.id = bc.complainant_id $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetch()['c'], $page);

$stmt = db()->prepare(
    "SELECT bc.*, CONCAT(c.first_name,' ',c.last_name) complainant_name,
     CONCAT(r.first_name,' ',r.last_name) respondent_name,
     CONCAT(ro.first_name,' ',ro.last_name) official_name
     FROM blotter_cases bc
     JOIN residents c ON c.id = bc.complainant_id
     LEFT JOIN residents r ON r.id = bc.respondent_id
     LEFT JOIN barangay_officials o ON o.id = bc.assigned_official_id
     LEFT JOIN residents ro ON ro.id = o.resident_id
     $where ORDER BY bc.reported_date DESC, bc.id DESC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$cases = $stmt->fetchAll();

$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$officials = db()->query(
    "SELECT bo.id, r.first_name, r.last_name
     FROM barangay_officials bo JOIN residents r ON r.id = bo.resident_id
     WHERE bo.status='Active' ORDER BY r.last_name"
)->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Blotter Cases</h2><p class="text-sm text-gray-400">File and track barangay blotter complaints.</p></div>
    <?php if (userHasPermission('blotter.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> File a Case</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search case #, type, complainant..." class="w-full max-w-sm border rounded-lg px-3 py-2 text-sm">
      <select name="status" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-secondary"><i class="fa-solid fa-search"></i></button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$cases): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No blotter cases found.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Case #</th><th>Complainant</th><th>Respondent</th><th>Incident Type</th><th>Incident Date</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($cases as $c): ?>
        <tr>
          <td class="font-medium"><a href="view.php?id=<?= (int)$c['id'] ?>" class="text-brand-700 hover:underline"><?= e($c['blotter_number']) ?></a></td>
          <td><?= e($c['complainant_name']) ?></td>
          <td><?= e($c['respondent_name'] ?? '—') ?></td>
          <td><?= e($c['incident_type']) ?></td>
          <td><?= e($c['incident_date']) ?></td>
          <td><span class="badge <?= statusBadgeClass($c['case_status']) ?>"><?= e($c['case_status']) ?></span></td>
          <td>
            <div class="flex items-center gap-2">
              <a href="view.php?id=<?= (int)$c['id'] ?>" class="text-brand-600 hover:text-brand-800" title="View / Hearings"><i class="fa-solid fa-eye"></i></a>
              <?php if (userHasPermission('blotter.edit')): ?>
                <form method="POST" class="inline-flex items-center gap-1">
                  <?= csrfField() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $c['case_status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                  </select>
                </form>
              <?php endif; ?>
              <?php if (userHasPermission('blotter.delete')): ?>
                <form method="POST" class="inline">
                  <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button type="submit" onclick="return confirmAction(event,{title:'Delete this blotter case?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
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

<div id="bcModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4">File a Blotter Case</h3>
    <form method="POST" class="grid sm:grid-cols-2 gap-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Complainant *</label>
        <select required name="complainant_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select resident</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Respondent</label>
        <select name="respondent_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— None —</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Incident Type *</label><input required name="incident_type" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Noise complaint, Property dispute"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Incident Date *</label><input required type="date" name="incident_date" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Assigned Official</label>
        <select name="assigned_official_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— Unassigned —</option>
          <?php foreach ($officials as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['first_name'].' '.$o['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Incident Location</label><input name="incident_location" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Description</label><textarea name="description" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">File Case</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() { const m = document.getElementById('bcModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
function closeModal() { const m = document.getElementById('bcModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
