<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('officials.view');
$pageTitle = 'Barangay Officials';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'officials.edit' : 'officials.create');
        $residentId = inputInt('resident_id');
        $position = inputStr('position');
        $termStart = inputStr('term_start');
        $committee = inputStr('committee') ?: null;
        $contact = inputStr('contact_number') ?: null;
        $termEnd = inputStr('term_end') ?: null;
        if (!$residentId || $position === '' || $termStart === '') {
            flash('error', 'Resident, position, and term start are required.');
        } elseif ($id) {
            $exists = db()->prepare("SELECT id FROM barangay_officials WHERE id=?");
            $exists->execute([$id]);
            if (!$exists->fetch()) {
                flash('error', 'That official record no longer exists.');
            } else {
                db()->prepare("UPDATE barangay_officials SET resident_id=?, position=?, committee=?, contact_number=?, term_start=?, term_end=? WHERE id=?")
                    ->execute([$residentId, $position, $committee, $contact, $termStart, $termEnd, $id]);
                auditLog('Officials', 'Update', $id);
                flash('success', 'Official updated.');
            }
        } else {
            db()->prepare("INSERT INTO barangay_officials (resident_id, position, committee, contact_number, term_start, term_end) VALUES (?,?,?,?,?,?)")
                ->execute([$residentId, $position, $committee, $contact, $termStart, $termEnd]);
            auditLog('Officials', 'Create', (int)db()->lastInsertId());
            flash('success', 'Official added.');
        }
    } elseif ($action === 'deactivate') {
        requirePermission('officials.delete');
        $id = inputInt('id');
        $exists = db()->prepare("SELECT id FROM barangay_officials WHERE id=?");
        $exists->execute([$id]);
        if (!$exists->fetch()) {
            flash('error', 'That official record no longer exists.');
        } else {
            db()->prepare("UPDATE barangay_officials SET status='Inactive' WHERE id=?")->execute([$id]);
            auditLog('Officials', 'Deactivate', $id);
            flash('success', 'Official marked inactive.');
        }
    }
    redirect('index.php');
}

$officials = db()->query(
    "SELECT bo.*, CONCAT(r.first_name,' ',r.last_name) resident_name
     FROM barangay_officials bo JOIN residents r ON r.id = bo.resident_id
     ORDER BY bo.term_start DESC"
)->fetchAll();
$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Barangay Officials</h2><p class="text-sm text-gray-400">Current and past barangay council members.</p></div>
    <?php if (userHasPermission('officials.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Official</button>
    <?php endif; ?>
  </div>
  <div class="grid md:grid-cols-3 gap-4">
    <?php if (!$officials): ?>
      <div class="card p-10 text-center text-gray-400 md:col-span-3"><i class="fa-solid fa-user-tie text-3xl mb-3"></i><p>No officials recorded yet.</p></div>
    <?php endif; ?>
    <?php foreach ($officials as $o): ?>
      <div class="card p-5">
        <div class="w-12 h-12 rounded-full bg-brand-600 text-white flex items-center justify-center font-bold mb-3">
          <?= e(strtoupper(substr($o['resident_name'],0,1))) ?>
        </div>
        <h3 class="font-semibold text-gray-800"><?= e($o['resident_name']) ?></h3>
        <p class="text-sm text-brand-700"><?= e($o['position']) ?></p>
        <p class="text-xs text-gray-400 mt-1"><?= e($o['committee'] ?? '') ?></p>
        <div class="flex items-center justify-between mt-3">
          <span class="badge <?= statusBadgeClass($o['status']) ?>"><?= e($o['status']) ?></span>
          <div class="flex items-center gap-3">
            <?php if (userHasPermission('officials.edit')): ?>
              <button onclick='openEditModal(<?= json_encode($o, JSON_HEX_APOS) ?>)' class="text-xs text-brand-600 hover:text-brand-800"><i class="fa-solid fa-pen"></i></button>
            <?php endif; ?>
            <?php if ($o['status'] === 'Active' && userHasPermission('officials.delete')): ?>
              <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <button type="submit" onclick="return confirmAction(event,{title:'Mark this official inactive?',confirmText:'Deactivate'})" class="text-xs text-gray-400 hover:text-red-600">Deactivate</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<div id="ofModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="ofModalTitle">Add Official</h3>
    <form method="POST" class="space-y-3" id="ofForm">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="of_id">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Resident *</label>
        <select required name="resident_id" id="of_resident" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select resident</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Position *</label><input required name="position" id="of_position" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Kagawad"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Committee</label><input name="committee" id="of_committee" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Contact Number</label><input name="contact_number" id="of_contact" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Term Start *</label><input required type="date" name="term_start" id="of_termstart" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Term End</label><input type="date" name="term_end" id="of_termend" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() {
  document.getElementById('ofModalTitle').textContent = 'Add Official';
  document.getElementById('ofForm').reset();
  document.getElementById('of_id').value = '';
  const m = document.getElementById('ofModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function openEditModal(data) {
  document.getElementById('ofModalTitle').textContent = 'Edit Official';
  document.getElementById('of_id').value = data.id;
  document.getElementById('of_resident').value = data.resident_id;
  document.getElementById('of_position').value = data.position;
  document.getElementById('of_committee').value = data.committee || '';
  document.getElementById('of_contact').value = data.contact_number || '';
  document.getElementById('of_termstart').value = data.term_start;
  document.getElementById('of_termend').value = data.term_end || '';
  const m = document.getElementById('ofModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('ofModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
