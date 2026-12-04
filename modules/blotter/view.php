<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('blotter.view');

$id = inputInt('id');
if (!$id) redirect('index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    // Every action below targets this case: make sure it exists first
    // (previously a stale/forged id produced a database error page).
    $caseStmt = db()->prepare("SELECT id, case_status FROM blotter_cases WHERE id=?");
    $caseStmt->execute([$id]);
    $caseRow = $caseStmt->fetch();
    if (!$caseRow) {
        flash('error', 'Blotter case not found.');
        redirect('index.php');
    }
    $caseClosed = in_array($caseRow['case_status'], ['Settled', 'Referred', 'Closed'], true);
    if ($action === 'add_hearing') {
        requirePermission('blotter.edit');
        $date = inputStr('hearing_date');
        $time = inputStr('hearing_time') ?: null;
        $location = inputStr('location') ?: null;
        $mediator = inputStr('mediator') ?: null;
        $notes = inputStr('notes') ?: null;
        if ($date === '' || !isValidDate($date)) {
            flash('error', 'A valid hearing date is required.');
        } elseif ($time !== null && !isValidTime($time)) {
            flash('error', 'Please enter a valid hearing time.');
        } elseif ($caseClosed) {
            flash('error', 'This case is already ' . $caseRow['case_status'] . '. Re-open it before scheduling a hearing.');
        } else {
            db()->prepare("INSERT INTO blotter_hearings (blotter_case_id, hearing_date, hearing_time, location, mediator, notes) VALUES (?,?,?,?,?,?)")
                ->execute([$id, $date, $time, $location, $mediator, $notes]);
            db()->prepare("UPDATE blotter_cases SET case_status='Scheduled for Hearing' WHERE id=? AND case_status IN ('Open','Under Investigation')")->execute([$id]);
            auditLog('Blotter', 'AddHearing', $id);
            flash('success', 'Hearing scheduled.');
        }
    } elseif ($action === 'hearing_status') {
        requirePermission('blotter.edit');
        $hid = inputInt('hearing_id');
        $status = inputStr('status');
        if (in_array($status, ['Scheduled','Completed','Postponed','Cancelled'], true)) {
            $upd = db()->prepare("UPDATE blotter_hearings SET status=? WHERE id=? AND blotter_case_id=?");
            $upd->execute([$status, $hid, $id]);
            if ($upd->rowCount() > 0 || recordExists('blotter_hearings', (int)$hid)) {
                auditLog('Blotter', 'HearingStatus:' . $status, $id);
                flash('success', 'Hearing status updated.');
            } else {
                flash('error', 'That hearing no longer exists.');
            }
        } else {
            flash('error', 'Invalid hearing status.');
        }
    } elseif ($action === 'remarks') {
        requirePermission('blotter.edit');
        db()->prepare("UPDATE blotter_cases SET remarks=? WHERE id=?")->execute([inputStr('remarks') ?: null, $id]);
        auditLog('Blotter', 'UpdateRemarks', $id);
        flash('success', 'Remarks saved.');
    }
    redirect('view.php?id=' . $id);
}

$stmt = db()->prepare(
    "SELECT bc.*, CONCAT(c.first_name,' ',c.last_name) complainant_name, c.mobile_number complainant_contact,
     CONCAT(r.first_name,' ',r.last_name) respondent_name,
     CONCAT(ro.first_name,' ',ro.last_name) official_name
     FROM blotter_cases bc
     JOIN residents c ON c.id = bc.complainant_id
     LEFT JOIN residents r ON r.id = bc.respondent_id
     LEFT JOIN barangay_officials o ON o.id = bc.assigned_official_id
     LEFT JOIN residents ro ON ro.id = o.resident_id
     WHERE bc.id = ?"
);
$stmt->execute([$id]);
$case = $stmt->fetch();
if (!$case) { flash('error', 'Blotter case not found.'); redirect('index.php'); }

$hearings = db()->prepare("SELECT * FROM blotter_hearings WHERE blotter_case_id=? ORDER BY hearing_date DESC, id DESC");
$hearings->execute([$id]);
$hearings = $hearings->fetchAll();

$pageTitle = 'Blotter Case ' . $case['blotter_number'];
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <a href="index.php" class="text-sm text-gray-500 hover:text-brand-700"><i class="fa-solid fa-arrow-left"></i> Back to Blotter Cases</a>

  <div class="card p-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-gray-800"><?= e($case['blotter_number']) ?> · <?= e($case['incident_type']) ?></h2>
        <p class="text-sm text-gray-400">Reported <?= e($case['reported_date']) ?> · Incident on <?= e($case['incident_date']) ?><?= $case['incident_location'] ? ' at ' . e($case['incident_location']) : '' ?></p>
      </div>
      <span class="badge <?= statusBadgeClass($case['case_status']) ?>"><?= e($case['case_status']) ?></span>
    </div>
    <div class="grid sm:grid-cols-3 gap-4 mt-4 text-sm">
      <div><p class="text-gray-400 text-xs">Complainant</p><p class="font-medium"><?= e($case['complainant_name']) ?></p></div>
      <div><p class="text-gray-400 text-xs">Respondent</p><p class="font-medium"><?= e($case['respondent_name'] ?? '—') ?></p></div>
      <div><p class="text-gray-400 text-xs">Assigned Official</p><p class="font-medium"><?= e($case['official_name'] ?? '— Unassigned —') ?></p></div>
    </div>
    <?php if ($case['description']): ?>
      <div class="mt-4"><p class="text-gray-400 text-xs mb-1">Description</p><p class="text-sm text-gray-700"><?= nl2br(e($case['description'])) ?></p></div>
    <?php endif; ?>
  </div>

  <div class="card p-6">
    <h3 class="font-semibold text-gray-800 mb-3">Remarks</h3>
    <?php if (userHasPermission('blotter.edit')): ?>
    <form method="POST" class="space-y-2">
      <?= csrfField() ?><input type="hidden" name="action" value="remarks">
      <textarea name="remarks" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm"><?= e($case['remarks'] ?? '') ?></textarea>
      <div class="flex justify-end"><button class="btn btn-primary">Save Remarks</button></div>
    </form>
    <?php else: ?>
      <p class="text-sm text-gray-600"><?= e($case['remarks'] ?? 'No remarks yet.') ?></p>
    <?php endif; ?>
  </div>

  <div class="card p-6">
    <div class="flex items-center justify-between mb-4">
      <h3 class="font-semibold text-gray-800">Hearings</h3>
      <?php if (userHasPermission('blotter.edit')): ?>
        <button onclick="openModal()" class="btn btn-primary !py-1.5 !px-3 text-sm"><i class="fa-solid fa-plus"></i> Schedule Hearing</button>
      <?php endif; ?>
    </div>
    <?php if (!$hearings): ?>
      <div class="p-6 text-center text-gray-400"><i class="fa-regular fa-calendar text-2xl mb-2"></i><p>No hearings scheduled yet.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Date</th><th>Time</th><th>Location</th><th>Mediator</th><th>Notes</th><th>Status</th><?php if (userHasPermission('blotter.edit')): ?><th>Update</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($hearings as $h): ?>
        <tr>
          <td><?= e($h['hearing_date']) ?></td>
          <td><?= e($h['hearing_time'] ?? '—') ?></td>
          <td><?= e($h['location'] ?? '—') ?></td>
          <td><?= e($h['mediator'] ?? '—') ?></td>
          <td class="max-w-xs truncate"><?= e($h['notes'] ?? '—') ?></td>
          <td><span class="badge <?= statusBadgeClass($h['status']) ?>"><?= e($h['status']) ?></span></td>
          <?php if (userHasPermission('blotter.edit')): ?>
          <td>
            <form method="POST" class="inline">
              <?= csrfField() ?><input type="hidden" name="action" value="hearing_status"><input type="hidden" name="hearing_id" value="<?= (int)$h['id'] ?>">
              <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                <?php foreach (['Scheduled','Completed','Postponed','Cancelled'] as $s): ?><option value="<?= $s ?>" <?= $h['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
              </select>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<div id="hModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4">Schedule a Hearing</h3>
    <form method="POST" class="space-y-3">
      <?= csrfField() ?><input type="hidden" name="action" value="add_hearing">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Hearing Date *</label><input required type="date" name="hearing_date" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Time</label><input type="time" name="hearing_time" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Location</label><input name="location" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Mediator</label><input name="mediator" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Notes</label><textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Schedule</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() { const m = document.getElementById('hModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
function closeModal() { const m = document.getElementById('hModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
