<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('puroks.view');

$pageTitle = 'Puroks';

// ---- Handle POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');

    if ($action === 'save') {
        requirePermission(inputInt('id') ? 'puroks.edit' : 'puroks.create');
        $id = inputInt('id');
        $data = [
            'purok_number'   => inputStr('purok_number'),
            'purok_name'     => inputStr('purok_name'),
            'purok_leader'   => inputStr('purok_leader') ?: null,
            'contact_number' => inputStr('contact_number') ?: null,
            'description'    => inputStr('description') ?: null,
        ];
        if ($data['purok_number'] === '' || $data['purok_name'] === '') {
            flash('error', 'Purok number and name are required.');
        } elseif ($id && !recordExists('puroks', $id)) {
            flash('error', 'That purok no longer exists.');
        } else {
            try {
                if ($id) {
                    $stmt = db()->prepare(
                        "UPDATE puroks SET purok_number=?, purok_name=?, purok_leader=?, contact_number=?, description=? WHERE id=?"
                    );
                    $stmt->execute([...array_values($data), $id]);
                    auditLog('Puroks', 'Update', $id, null, $data);
                    flash('success', 'Purok updated successfully.');
                } else {
                    $stmt = db()->prepare(
                        "INSERT INTO puroks (purok_number, purok_name, purok_leader, contact_number, description) VALUES (?,?,?,?,?)"
                    );
                    $stmt->execute(array_values($data));
                    auditLog('Puroks', 'Create', (int)db()->lastInsertId(), null, $data);
                    flash('success', 'Purok added successfully.');
                }
            } catch (PDOException $e) {
                flash('error', 'That purok number is already in use.');
            }
        }
    } elseif ($action === 'archive' || $action === 'restore') {
        requirePermission('puroks.delete');
        $id = inputInt('id');
        if (!recordExists('puroks', $id)) {
            flash('error', 'That purok no longer exists.');
        } else {
            if ($action === 'archive') {
                // An archived purok disappears from every purok picker, so it
                // must not still hold active residents or households.
                $c = db()->prepare("SELECT (SELECT COUNT(*) FROM residents WHERE purok_id=? AND resident_status='Active')
                                         + (SELECT COUNT(*) FROM households WHERE purok_id=? AND status='Active')");
                $c->execute([$id, $id]);
                if ((int)$c->fetchColumn() > 0) {
                    flash('error', 'This purok still has active residents or households. Move or archive them first.');
                    redirect('index.php');
                }
            }
            $status = $action === 'archive' ? 'Archived' : 'Active';
            $archivedAt = $action === 'archive' ? 'NOW()' : 'NULL';
            db()->prepare("UPDATE puroks SET status=?, archived_at=" . $archivedAt . " WHERE id=?")->execute([$status, $id]);
            auditLog('Puroks', ucfirst($action), $id);
            flash('success', 'Purok ' . ($action === 'archive' ? 'archived' : 'restored') . '.');
        }
    } elseif ($action === 'delete') {
        requirePermission('puroks.delete');
        $id = inputInt('id');
        if (!recordExists('puroks', $id)) {
            flash('error', 'That purok no longer exists.');
        } else {
            // Explicit dependency check instead of relying on the FK error alone,
            // so the user gets a specific, actionable reason.
            $deps = [];
            foreach (['residents' => 'residents', 'households' => 'households', 'businesses' => 'businesses'] as $table => $label) {
                $c = db()->prepare("SELECT COUNT(*) c FROM `$table` WHERE purok_id=?");
                $c->execute([$id]);
                if ((int)$c->fetch()['c'] > 0) $deps[] = $label;
            }
            if ($deps) {
                flash('error', 'Cannot delete: this purok still has linked ' . implode(', ', $deps) . '. Archive it instead.');
            } else {
                try {
                    db()->prepare("DELETE FROM puroks WHERE id=?")->execute([$id]);
                    auditLog('Puroks', 'Delete', $id);
                    flash('success', 'Purok permanently deleted.');
                } catch (PDOException $e) {
                    flash('error', 'This purok cannot be deleted because it has linked records. Archive it instead.');
                }
            }
        }
    }
    redirect('index.php?' . http_build_query(array_filter(['q' => inputStr('q'), 'show' => inputStr('show')])));
}

// ---- List ----
$q = inputStr('q');
$showArchived = inputStr('show') === 'archived';
$page = max(1, inputInt('page', 1));
$where = $showArchived ? "WHERE status = 'Archived'" : "WHERE status != 'Archived'";
$params = [];
if ($q !== '') {
    $where .= " AND (purok_name LIKE ? OR purok_number LIKE ? OR purok_leader LIKE ?)";
    $params = [likeParam($q), likeParam($q), likeParam($q)];
}
$countStmt = db()->prepare("SELECT COUNT(*) c FROM puroks $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetch()['c'];
$p = paginate($total, $page);

$stmt = db()->prepare("SELECT * FROM puroks $where ORDER BY purok_number ASC LIMIT {$p['perPage']} OFFSET {$p['offset']}");
$stmt->execute($params);
$puroks = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-lg font-semibold text-gray-800">Puroks</h2>
      <p class="text-sm text-gray-400">Manage barangay puroks / zones.</p>
    </div>
    <?php if (userHasPermission('puroks.create')): ?>
      <button onclick="openPurokModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Purok</button>
    <?php endif; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search puroks..."
             class="flex-1 min-w-0 sm:min-w-[200px] border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
      <select name="show" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">Active puroks</option>
        <option value="archived" <?= $showArchived ? 'selected' : '' ?>>Archived puroks</option>
      </select>
      <button class="btn btn-secondary justify-center"><i class="fa-solid fa-search"></i> Search</button>
      <?php if ($q !== '' || $showArchived): ?><a href="index.php" class="btn btn-ghost justify-center">Clear</a><?php endif; ?>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$puroks): ?>
      <div class="p-10 text-center text-gray-400">
        <i class="fa-regular fa-folder-open text-3xl mb-3"></i>
        <p>No puroks found.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
      <table class="responsive-table">
        <thead><tr><th>#</th><th>Name</th><th>Leader</th><th>Contact</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($puroks as $pk): ?>
          <tr>
            <td class="font-medium">Purok <?= e($pk['purok_number']) ?></td>
            <td><?= e($pk['purok_name']) ?></td>
            <td><?= e($pk['purok_leader'] ?? '—') ?></td>
            <td><?= e($pk['contact_number'] ?? '—') ?></td>
            <td><span class="badge <?= statusBadgeClass($pk['status']) ?>"><?= e($pk['status']) ?></span></td>
            <td>
              <div class="flex items-center gap-2">
                <?php if (userHasPermission('puroks.edit') && !$showArchived): ?>
                  <button onclick="openPurokModal(<?= e(jsonAttr($pk)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit" aria-label="Edit purok"><i class="fa-solid fa-pen"></i></button>
                <?php endif; ?>
                <?php if (userHasPermission('puroks.delete')): ?>
                  <form method="POST" class="inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="<?= $showArchived ? 'restore' : 'archive' ?>">
                    <input type="hidden" name="id" value="<?= (int)$pk['id'] ?>">
                    <?php if ($showArchived): ?>
                      <input type="hidden" name="show" value="archived">
                      <button type="submit" onclick="return confirmAction(event,{title:'Restore this purok?',icon:'question',confirmText:'Restore'})" class="text-emerald-600 hover:text-emerald-800" title="Restore" aria-label="Restore purok"><i class="fa-solid fa-rotate-left"></i></button>
                    <?php else: ?>
                      <button type="submit" onclick="return confirmAction(event,{title:'Archive this purok?',text:'It will be moved to the archive. You can restore it later.',confirmText:'Archive'})" class="text-gray-500 hover:text-gray-700" title="Archive" aria-label="Archive purok"><i class="fa-solid fa-box-archive"></i></button>
                    <?php endif; ?>
                  </form>
                  <?php if ($showArchived): ?>
                    <form method="POST" class="inline">
                      <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$pk['id'] ?>"><input type="hidden" name="show" value="archived">
                      <button type="submit" onclick="return confirmAction(event,{title:'Permanently delete this purok?',text:'Only possible when no residents, households or businesses reference it. This cannot be undone.',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700" title="Delete permanently" aria-label="Delete purok"><i class="fa-solid fa-trash"></i></button>
                    </form>
                  <?php endif; ?>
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

<!-- Modal -->
<div id="purokModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="purokModalTitle">Add Purok</h3>
    <form method="POST" id="purokForm" class="space-y-3">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="f_id">
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Purok Number *</label>
        <input required name="purok_number" id="f_number" class="w-full border rounded-lg px-3 py-2 text-sm">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Purok Name *</label>
        <input required name="purok_name" id="f_name" class="w-full border rounded-lg px-3 py-2 text-sm">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Purok Leader</label>
        <input name="purok_leader" id="f_leader" class="w-full border rounded-lg px-3 py-2 text-sm">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Contact Number</label>
        <input name="contact_number" id="f_contact" class="w-full border rounded-lg px-3 py-2 text-sm">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Description</label>
        <textarea name="description" id="f_desc" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closePurokModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" id="purokSaveBtn" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
function openPurokModal(data) {
  const m = document.getElementById('purokModal');
  document.getElementById('purokModalTitle').textContent = data ? 'Edit Purok' : 'Add Purok';
  document.getElementById('f_id').value = data ? data.id : '';
  document.getElementById('f_number').value = data ? data.purok_number : '';
  document.getElementById('f_name').value = data ? data.purok_name : '';
  document.getElementById('f_leader').value = data ? (data.purok_leader || '') : '';
  document.getElementById('f_contact').value = data ? (data.contact_number || '') : '';
  document.getElementById('f_desc').value = data ? (data.description || '') : '';
  m.classList.remove('hidden'); m.classList.add('flex');
}
function closePurokModal() {
  const m = document.getElementById('purokModal');
  m.classList.add('hidden'); m.classList.remove('flex');
}
document.getElementById('purokForm').addEventListener('submit', () => {
  const btn = document.getElementById('purokSaveBtn');
  btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
