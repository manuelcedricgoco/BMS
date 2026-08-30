<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('assistance.view');
$pageTitle = 'Assistance Records';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        requirePermission('assistance.create');
        $residentId = inputInt('resident_id');
        $typeId = inputInt('assistance_type_id');
        $desc = inputStr('item_description') ?: null;
        $qty = inputInt('quantity');
        if (!$residentId || !$typeId) {
            flash('error', 'Resident and assistance type are required.');
        } else {
            $num = generateUniqueCode('assistance_records', 'assistance_number', 'AR', 5);
            try {
                db()->prepare("INSERT INTO assistance_records (assistance_number, resident_id, assistance_type_id, item_description, quantity) VALUES (?,?,?,?,?)")
                    ->execute([$num, $residentId, $typeId, $desc, $qty]);
                auditLog('Assistance', 'Create', (int)db()->lastInsertId());
                flash('success', 'Assistance record created.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the record due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'advance') {
        requirePermission('assistance.approve');
        $id = inputInt('id'); $next = inputStr('next_status');
        $record = db()->prepare("SELECT id, status FROM assistance_records WHERE id=?");
        $record->execute([$id]);
        $record = $record->fetch();

        if (!$record) {
            flash('error', 'That assistance record no longer exists.');
            redirect('index.php');
        }

        // Legal transitions: Pending -> Approved|Rejected, Approved -> Distributed.
        // Nothing is allowed once a record is Distributed or Rejected (terminal).
        $allowedFrom = [
            'Pending' => ['Approved', 'Rejected'],
            'Approved' => ['Distributed'],
        ];
        $allowedTargets = $allowedFrom[$record['status']] ?? [];

        if (!in_array($next, $allowedTargets, true)) {
            flash('error', 'That status change is not allowed from the current status.');
        } else {
            if ($next === 'Approved') db()->prepare("UPDATE assistance_records SET status=?, approved_by=? WHERE id=?")->execute([$next, $_SESSION['user_id'], $id]);
            elseif ($next === 'Distributed') db()->prepare("UPDATE assistance_records SET status=?, distributed_by=?, date_given=CURDATE() WHERE id=?")->execute([$next, $_SESSION['user_id'], $id]);
            else db()->prepare("UPDATE assistance_records SET status=? WHERE id=?")->execute([$next, $id]);
            auditLog('Assistance', 'StatusChange:' . $next, $id);
            flash('success', 'Status updated to ' . $next . '.');
        }
    }
    redirect('index.php');
}

$records = db()->query(
    "SELECT ar.*, CONCAT(r.first_name,' ',r.last_name) resident_name, at.name type_name
     FROM assistance_records ar
     JOIN residents r ON r.id = ar.resident_id
     JOIN assistance_types at ON at.id = ar.assistance_type_id
     ORDER BY ar.created_at DESC LIMIT 100"
)->fetchAll();
$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$types = db()->query("SELECT id, name FROM assistance_types WHERE status='Active'")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Assistance Records</h2><p class="text-sm text-gray-400">Track barangay assistance from request to distribution.</p></div>
    <?php if (userHasPermission('assistance.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Record</button>
    <?php endif; ?>
  </div>
  <div class="card overflow-hidden">
    <?php if (!$records): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No assistance records yet.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Number</th><th>Resident</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($records as $r): ?>
        <tr>
          <td class="font-medium"><?= e($r['assistance_number']) ?></td>
          <td><?= e($r['resident_name']) ?></td>
          <td><?= e($r['type_name']) ?></td>
          <td><span class="badge <?= statusBadgeClass($r['status']) ?>"><?= e($r['status']) ?></span></td>
          <td>
            <?php if (!userHasPermission('assistance.approve')): ?>
              <span class="text-gray-300 text-xs">—</span>
            <?php elseif ($r['status'] === 'Pending'): ?>
              <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="next_status" value="Approved">
                <button type="submit" onclick="return confirmAction(event,{title:'Approve this record?',icon:'question',confirmText:'Approve'})" class="btn btn-secondary !py-1 !px-2 text-xs">Approve</button>
              </form>
              <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="next_status" value="Rejected">
                <button type="submit" onclick="return confirmAction(event,{title:'Reject this record?',danger:true,confirmText:'Reject'})" class="text-red-500 text-xs ml-1"><i class="fa-solid fa-xmark"></i></button>
              </form>
            <?php elseif ($r['status'] === 'Approved'): ?>
              <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="next_status" value="Distributed">
                <button type="submit" onclick="return confirmAction(event,{title:'Mark as distributed?',icon:'question',confirmText:'Distribute'})" class="btn btn-secondary !py-1 !px-2 text-xs">Mark Distributed</button>
              </form>
            <?php else: ?><span class="text-gray-300 text-xs">—</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
<div id="asModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4">New Assistance Record</h3>
    <form method="POST" class="space-y-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Resident *</label>
        <select required name="resident_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select resident</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Assistance Type *</label>
        <select required name="assistance_type_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select type</option>
          <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Item Description</label><input name="item_description" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Quantity</label><input type="number" min="1" name="quantity" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Submit</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() { const m = document.getElementById('asModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
function closeModal() { const m = document.getElementById('asModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
