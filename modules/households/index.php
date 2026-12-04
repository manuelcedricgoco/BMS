<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('households.view');
$pageTitle = 'Households';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'households.edit' : 'households.create');
        $data = [
            'purok_id' => inputInt('purok_id'),
            'house_number' => inputStr('house_number') ?: null,
            'street' => inputStr('street') ?: null,
            'household_head_id' => inputInt('household_head_id'),
            'ownership_status' => inputStr('ownership_status', 'Owned'),
            'house_type' => inputStr('house_type', 'Concrete'),
        ];
        $headOk = true;
        if ($data['household_head_id']) {
            // The head must be an active resident living in the same purok.
            $h = db()->prepare("SELECT purok_id FROM residents WHERE id=? AND resident_status='Active'");
            $h->execute([$data['household_head_id']]);
            $headPurok = $h->fetchColumn();
            $headOk = $headPurok !== false && (int)$headPurok === (int)$data['purok_id'];
        }
        if (!$data['purok_id'] || !recordExists('puroks', (int)$data['purok_id'])) {
            flash('error', 'Purok is required.');
        } elseif (!in_array($data['ownership_status'], ['Owned','Rented','Shared','Caretaker','Other'], true)
            || !in_array($data['house_type'], ['Concrete','Semi-Concrete','Wood','Mixed','Other'], true)) {
            flash('error', 'Please choose a valid ownership status and house type.');
        } elseif (!$headOk) {
            flash('error', 'The household head must be an active resident of the same purok.');
        } elseif ($id && !recordExists('households', $id)) {
            flash('error', 'That household no longer exists.');
        } elseif ($id) {
            db()->prepare("UPDATE households SET purok_id=?, house_number=?, street=?, household_head_id=?, ownership_status=?, house_type=? WHERE id=?")
                ->execute([...array_values($data), $id]);
            if ($data['household_head_id']) {
                // Keep the head's own household link consistent with the record.
                db()->prepare("UPDATE residents SET household_id=? WHERE id=? AND (household_id IS NULL OR household_id=?)")
                    ->execute([$id, $data['household_head_id'], $id]);
            }
            auditLog('Households', 'Update', $id, null, $data);
            flash('success', 'Household updated.');
        } else {
            $num = generateUniqueCode('households', 'household_number', 'HH', 4);
            try {
                db()->prepare("INSERT INTO households (household_number, purok_id, house_number, street, household_head_id, ownership_status, house_type) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$num, ...array_values($data)]);
                $newHhId = (int)db()->lastInsertId();
                if ($data['household_head_id']) {
                    db()->prepare("UPDATE residents SET household_id=? WHERE id=? AND household_id IS NULL")
                        ->execute([$newHhId, $data['household_head_id']]);
                }
                auditLog('Households', 'Create', $newHhId, null, $data);
                flash('success', 'Household added.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the household due to a system error. Please try again.');
            }
        }
    } elseif (in_array($action, ['archive','restore'], true)) {
        requirePermission('households.delete');
        $id = inputInt('id');
        if (!recordExists('households', $id)) {
            flash('error', 'That household no longer exists.');
        } else {
            $status = $action === 'archive' ? 'Archived' : 'Active';
            $activeEvac = db()->prepare("SELECT COUNT(*) FROM evacuation_records WHERE household_id=? AND status='Active'");
            $activeEvac->execute([$id]);
            if ($action === 'archive' && (int)$activeEvac->fetchColumn() > 0) {
                flash('error', 'This household is currently checked in to an evacuation center. Check it out before archiving.');
                redirect('index.php');
            }
            db()->prepare("UPDATE households SET status=?, archived_at=" . ($action==='archive'?'NOW()':'NULL') . " WHERE id=?")->execute([$status, $id]);
            auditLog('Households', ucfirst($action), $id);
            flash('success', 'Household ' . ($action==='archive'?'archived':'restored') . '.');
        }
    }
    redirect('index.php' . (inputStr('show') === 'archived' ? '?show=archived' : ''));
}

$q = inputStr('q');
$showArchived = inputStr('show') === 'archived';
$conds = [$showArchived ? "h.status = 'Archived'" : "h.status != 'Archived'"];
$params = [];
if ($q !== '') {
    $conds[] = "(h.household_number LIKE ? OR h.street LIKE ? OR CONCAT(r.first_name,' ',r.last_name) LIKE ?)";
    array_push($params, likeParam($q), likeParam($q), likeParam($q));
}
$where = 'WHERE ' . implode(' AND ', $conds);
$page = max(1, inputInt('page', 1));
$countStmt = db()->prepare("SELECT COUNT(*) c FROM households h LEFT JOIN residents r ON r.id = h.household_head_id $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetch()['c'], $page);

$stmt = db()->prepare(
    "SELECT h.*, p.purok_name, CONCAT(r.first_name,' ',r.last_name) head_name,
     (SELECT COUNT(*) FROM residents rr WHERE rr.household_id = h.id AND rr.resident_status = 'Active') member_count
     FROM households h
     LEFT JOIN puroks p ON p.id = h.purok_id
     LEFT JOIN residents r ON r.id = h.household_head_id
     $where ORDER BY h.household_number DESC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$households = $stmt->fetchAll();

$puroks = db()->query("SELECT id, purok_name FROM puroks WHERE status='Active' ORDER BY purok_number")->fetchAll();
$residentsList = db()->query("SELECT id, first_name, last_name, purok_id FROM residents WHERE resident_status='Active' ORDER BY last_name, first_name")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Households</h2><p class="text-sm text-gray-400">Manage registered households.</p></div>
    <?php if (userHasPermission('households.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Household</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search household #, street or head..." class="flex-1 min-w-0 sm:min-w-[200px] border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
      <select name="show" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">Active households</option>
        <option value="archived" <?= $showArchived ? 'selected' : '' ?>>Archived households</option>
      </select>
      <button class="btn btn-secondary justify-center"><i class="fa-solid fa-search"></i> Search</button>
      <?php if ($q !== '' || $showArchived): ?><a href="index.php" class="btn btn-ghost justify-center">Clear</a><?php endif; ?>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$households): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No households found.</p></div>
    <?php else: ?>
      <div class="overflow-x-auto">
      <table class="responsive-table">
        <thead><tr><th>Household #</th><th>Purok</th><th>Head</th><th>Members</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($households as $h): ?>
          <tr>
            <td class="font-medium"><?= e($h['household_number']) ?></td>
            <td><?= e($h['purok_name'] ?? '—') ?></td>
            <td><?= e($h['head_name'] ?? '—') ?></td>
            <td><?= (int)$h['member_count'] ?></td>
            <td><?= e($h['house_type']) ?></td>
            <td><span class="badge <?= statusBadgeClass($h['status']) ?>"><?= e($h['status']) ?></span></td>
            <td>
              <div class="flex items-center gap-2">
                <?php if (userHasPermission('households.edit') && !$showArchived): ?>
                  <button onclick="openModal(<?= e(jsonAttr($h)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit" aria-label="Edit household"><i class="fa-solid fa-pen"></i></button>
                <?php endif; ?>
                <?php if (userHasPermission('households.delete')): ?>
                  <form method="POST" class="inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="<?= $showArchived ? 'restore' : 'archive' ?>"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                    <?php if ($showArchived): ?><input type="hidden" name="show" value="archived">
                      <button type="submit" onclick="return confirmAction(event,{title:'Restore this household?',icon:'question',confirmText:'Restore'})" class="text-emerald-600 hover:text-emerald-800" title="Restore" aria-label="Restore household"><i class="fa-solid fa-rotate-left"></i></button>
                    <?php else: ?>
                      <button type="submit" onclick="return confirmAction(event,{title:'Archive this household?',text:'It will be hidden from lists but can be restored later.',confirmText:'Archive'})" class="text-gray-500 hover:text-gray-700" title="Archive" aria-label="Archive household"><i class="fa-solid fa-box-archive"></i></button>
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
  <?= paginationLinks($p, ['q' => $q, 'show' => $showArchived ? 'archived' : '']) ?>
</div>

<div id="hhModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="hhModalTitle">Add Household</h3>
    <form method="POST" class="grid sm:grid-cols-2 gap-3" id="hhForm">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save"><input type="hidden" name="id" id="h_id">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Purok *</label>
        <select required name="purok_id" id="h_purok" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach ($puroks as $pk): ?><option value="<?= (int)$pk['id'] ?>"><?= e($pk['purok_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Head of Household</label>
        <select name="household_head_id" id="h_head" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">— None —</option>
          <?php foreach ($residentsList as $r): ?><option value="<?= (int)$r['id'] ?>" data-purok="<?= (int)$r['purok_id'] ?>"><?= e($r['last_name'].', '.$r['first_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">House Number</label><input name="house_number" id="h_housenum" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Street</label><input name="street" id="h_street" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Ownership</label>
        <select name="ownership_status" id="h_owner" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach (['Owned','Rented','Shared','Caretaker','Other'] as $o): ?><option value="<?= $o ?>"><?= $o ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">House Type</label>
        <select name="house_type" id="h_type" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach (['Concrete','Semi-Concrete','Wood','Mixed','Other'] as $t): ?><option value="<?= $t ?>"><?= $t ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal(data) {
  document.getElementById('hhModalTitle').textContent = data ? 'Edit Household' : 'Add Household';
  document.getElementById('h_id').value = data ? data.id : '';
  const pk = document.getElementById('h_purok');
  if (data) pk.value = data.purok_id; else if (pk.options.length) pk.selectedIndex = 0;
  document.getElementById('h_head').value = data ? (data.household_head_id || '') : '';
  document.getElementById('h_housenum').value = data ? (data.house_number || '') : '';
  document.getElementById('h_street').value = data ? (data.street || '') : '';
  document.getElementById('h_owner').value = data ? data.ownership_status : 'Owned';
  document.getElementById('h_type').value = data ? data.house_type : 'Concrete';
  filterHeads();
  const m = document.getElementById('hhModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
// Only residents of the selected purok can be chosen as head.
function filterHeads() {
  const purok = document.getElementById('h_purok').value;
  const sel = document.getElementById('h_head');
  Array.from(sel.options).forEach(o => { if (!o.value) return; const ok = o.dataset.purok === purok; o.hidden = !ok; o.disabled = !ok; });
  if (sel.selectedOptions[0] && sel.selectedOptions[0].disabled) sel.value = '';
}
document.getElementById('h_purok').addEventListener('change', filterHeads);
function closeModal() { const m = document.getElementById('hhModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
