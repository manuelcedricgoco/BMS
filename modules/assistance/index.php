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
        $amountRaw = inputStr('amount');
        $amount = $amountRaw === '' ? null : (is_numeric($amountRaw) ? round((float)$amountRaw, 2) : false);
        $remarks = inputStr('remarks') ?: null;
        $residentOk = db()->prepare("SELECT 1 FROM residents WHERE id=? AND resident_status='Active'");
        $residentOk->execute([$residentId ?: 0]);
        $typeOk = db()->prepare("SELECT 1 FROM assistance_types WHERE id=? AND status='Active'");
        $typeOk->execute([$typeId ?: 0]);
        if (!$residentId || !$typeId) {
            flash('error', 'Resident and assistance type are required.');
        } elseif (!$residentOk->fetchColumn() || !$typeOk->fetchColumn()) {
            flash('error', 'The selected resident or assistance type is not available.');
        } elseif ($qty !== null && $qty < 1) {
            flash('error', 'Quantity must be at least 1.');
        } elseif ($amount === false || ($amount !== null && ($amount < 0 || $amount > 99999999.99))) {
            flash('error', 'Amount must be a valid, non-negative number.');
        } elseif ($desc !== null && mb_strlen($desc) > 255) {
            flash('error', 'Item description must be 255 characters or fewer.');
        } else {
            $num = generateUniqueCode('assistance_records', 'assistance_number', 'AR', 5);
            try {
                db()->prepare("INSERT INTO assistance_records (assistance_number, resident_id, assistance_type_id, amount, item_description, quantity, remarks) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$num, $residentId, $typeId, $amount, $desc, $qty, $remarks]);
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

$statuses = ['Pending', 'Approved', 'Distributed', 'Rejected'];
$q = inputStr('q');
$statusFilter = inputStr('status');
if (!in_array($statusFilter, $statuses, true)) $statusFilter = '';
$page = max(1, inputInt('page', 1));
$conds = ['1=1'];
$params = [];
if ($q !== '') {
    $conds[] = "(ar.assistance_number LIKE ? OR CONCAT(r.first_name,' ',r.last_name) LIKE ? OR at.name LIKE ?)";
    array_push($params, likeParam($q), likeParam($q), likeParam($q));
}
if ($statusFilter !== '') { $conds[] = 'ar.status = ?'; $params[] = $statusFilter; }
$where = 'WHERE ' . implode(' AND ', $conds);
$from = "FROM assistance_records ar
     JOIN residents r ON r.id = ar.resident_id
     JOIN assistance_types at ON at.id = ar.assistance_type_id";
$countStmt = db()->prepare("SELECT COUNT(*) $from $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetchColumn(), $page, 20);
$stmt = db()->prepare(
    "SELECT ar.*, CONCAT(r.first_name,' ',r.last_name) resident_name, at.name type_name
     $from $where ORDER BY ar.created_at DESC LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();
$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$types = db()->query("SELECT id, name FROM assistance_types WHERE status='Active' ORDER BY name")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Assistance Records</h2><p class="text-sm text-gray-400">Track barangay assistance from request to distribution.</p></div>
    <?php if (userHasPermission('assistance.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Record</button>
    <?php endif; ?>
  </div>
  <div class="card p-4">
    <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search number, resident or type..."
             class="border rounded-lg px-3 py-2 text-sm flex-1 min-w-0 sm:min-w-[200px] focus:outline-none focus:ring-2 focus:ring-brand-500">
      <select name="status" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All Statuses</option>
        <?php foreach ($statuses as $st): ?><option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-secondary justify-center"><i class="fa-solid fa-filter"></i> Filter</button>
      <?php if ($q !== '' || $statusFilter !== ''): ?><a href="index.php" class="btn btn-ghost justify-center">Clear</a><?php endif; ?>
    </form>
  </div>
  <div class="card overflow-hidden">
    <?php if (!$records): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p><?= ($q !== '' || $statusFilter !== '') ? 'No records match your filters.' : 'No assistance records yet.' ?></p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Number</th><th>Resident</th><th>Type</th><th>Details</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($records as $r): ?>
        <tr>
          <td class="font-medium"><?= e($r['assistance_number']) ?></td>
          <td><?= e($r['resident_name']) ?></td>
          <td><?= e($r['type_name']) ?></td>
          <td class="text-gray-500 text-xs">
            <?php $details = array_filter([
                $r['amount'] !== null ? '&#8369;' . number_format((float)$r['amount'], 2) : null,
                $r['quantity'] ? (int)$r['quantity'] . ' pc(s)' : null,
                $r['item_description'] ? e($r['item_description']) : null,
            ]); ?>
            <?= $details ? implode(' · ', $details) : '—' ?>
            <?php if ($r['date_given']): ?><span class="block text-gray-400">Given <?= date('M d, Y', strtotime($r['date_given'])) ?></span><?php endif; ?>
          </td>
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
  <?= paginationLinks($p, ['q' => $q, 'status' => $statusFilter]) ?>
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
      <div class="grid grid-cols-2 gap-3">
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Amount (&#8369;)</label><input type="number" min="0" step="0.01" name="amount" placeholder="Cash aid only" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Quantity</label><input type="number" min="1" name="quantity" placeholder="Goods only" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Item Description</label><input name="item_description" maxlength="255" placeholder="e.g. 5kg rice, canned goods" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Remarks</label><textarea name="remarks" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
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
