<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('certificates.view');
$pageTitle = 'Certificate Requests';

$flow = ['Pending','Under Review','Approved','Ready for Pickup','Released'];
$allStatuses = array_merge($flow, ['Rejected', 'Cancelled']);
// A certificate document may only be printed/issued once the request has been approved.
const CERT_PRINTABLE_STATUSES = ['Approved', 'Ready for Pickup', 'Released'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        requirePermission('certificates.create');
        $residentId = inputInt('resident_id');
        $typeId = inputInt('certificate_type_id');
        $purpose = inputStr('purpose');
        $residentOk = db()->prepare("SELECT 1 FROM residents WHERE id=? AND resident_status='Active'");
        $residentOk->execute([$residentId ?: 0]);
        if (!$residentId || !$typeId || $purpose === '') {
            flash('error', 'Resident, certificate type, and purpose are required.');
        } elseif (mb_strlen($purpose) > 255) {
            flash('error', 'Purpose must be 255 characters or fewer.');
        } elseif (!$residentOk->fetchColumn()) {
            flash('error', 'Certificates can only be requested for an active resident.');
        } else {
            $fee = db()->prepare("SELECT fee FROM certificate_types WHERE id=? AND status='Active'");
            $fee->execute([$typeId]);
            $feeRow = $fee->fetch();
            if (!$feeRow) {
                flash('error', 'Selected certificate type is not available.');
            } else {
                $amount = (float)$feeRow['fee'];
                $num = generateUniqueCode('certificate_requests', 'request_number', 'CR', 5);
                try {
                    db()->prepare("INSERT INTO certificate_requests (request_number, resident_id, certificate_type_id, purpose, amount) VALUES (?,?,?,?,?)")
                        ->execute([$num, $residentId, $typeId, $purpose, $amount]);
                    $newCertId = (int)db()->lastInsertId();
                    auditLog('Certificates', 'Create', $newCertId);
                    notifyRole(3, 'Certificates', 'New certificate request', $num . ' was submitted and needs processing.', 'modules/certificates/index.php', 'fa-file-lines');
                    flash('success', 'Certificate request created.');
                } catch (PDOException $e) {
                    flash('error', 'Could not submit the request due to a system error. Please try again.');
                }
            }
        }
    } elseif ($action === 'advance') {
        $id = inputInt('id');
        $next = inputStr('next_status');
        $record = db()->prepare("SELECT id, status FROM certificate_requests WHERE id=?");
        $record->execute([$id]);
        $record = $record->fetch();

        if (!$record) {
            flash('error', 'That certificate request no longer exists.');
            redirect('index.php');
        }

        // Approving/releasing is a higher-trust action than routine processing (review/pickup/reject).
        requirePermission(in_array($next, ['Approved', 'Released'], true) ? 'certificates.approve' : 'certificates.process');

        $current = $record['status'];
        $idx = array_search($current, $flow, true);
        // The only legal moves are: to the immediate next stage in the flow,
        // or to Rejected (only while still Pending), or to Cancelled (any
        // non-terminal stage). This blocks skipping stages, moving
        // backwards, or acting on an already-terminal request.
        $validNext = ($idx !== false && $idx < count($flow) - 1) ? $flow[$idx + 1] : null;
        $isTerminal = in_array($current, ['Released', 'Rejected', 'Cancelled'], true);
        $allowedTargets = [];
        if (!$isTerminal) {
            if ($validNext) $allowedTargets[] = $validNext;
            if ($current === 'Pending') $allowedTargets[] = 'Rejected';
            $allowedTargets[] = 'Cancelled';
        }

        if (!in_array($next, $allowedTargets, true)) {
            flash('error', 'That status change is not allowed from the current status.');
        } else {
            if ($next === 'Approved') db()->prepare("UPDATE certificate_requests SET status=?, approved_by=? WHERE id=?")->execute([$next, $_SESSION['user_id'], $id]);
            elseif ($next === 'Released') db()->prepare("UPDATE certificate_requests SET status=?, released_by=?, released_at=NOW() WHERE id=?")->execute([$next, $_SESSION['user_id'], $id]);
            else db()->prepare("UPDATE certificate_requests SET status=?, processed_by=? WHERE id=?")->execute([$next, $_SESSION['user_id'], $id]);
            auditLog('Certificates', 'StatusChange:' . $next, $id);

            // Notify the citizen account linked to this request's resident,
            // if one exists (Feature 6/7) — staff-created requests for a
            // resident with no portal account simply produce no notification.
            $linked = db()->prepare(
                "SELECT u.id, cr.request_number, ct.certificate_name FROM certificate_requests cr
                 JOIN certificate_types ct ON ct.id = cr.certificate_type_id
                 JOIN users u ON u.resident_id = cr.resident_id
                 WHERE cr.id = ? LIMIT 1"
            );
            $linked->execute([$id]);
            if ($citizenUser = $linked->fetch()) {
                $statusIcons = ['Under Review' => 'fa-magnifying-glass', 'Approved' => 'fa-circle-check', 'Ready for Pickup' => 'fa-box-open', 'Released' => 'fa-square-check', 'Rejected' => 'fa-circle-xmark', 'Cancelled' => 'fa-ban'];
                notifyUser(
                    (int)$citizenUser['id'],
                    'Certificates',
                    $citizenUser['certificate_name'] . ' — ' . $next,
                    'Your request ' . $citizenUser['request_number'] . ' is now "' . $next . '".',
                    'citizen/certificates.php',
                    $statusIcons[$next] ?? 'fa-file-lines'
                );
            }

            flash('success', 'Request status updated to ' . $next . '.');
        }
    }
    redirect('index.php?' . http_build_query(array_filter(['q' => inputStr('q'), 'status' => inputStr('status_filter'), 'page' => inputInt('page')])));
}

// ---- List: search, status filter and pagination (previously a fixed, unfiltered LIMIT 100) ----
$q = inputStr('q');
$statusFilter = inputStr('status');
if (!in_array($statusFilter, $allStatuses, true)) $statusFilter = '';
$page = max(1, inputInt('page', 1));
$conds = ['1=1'];
$params = [];
if ($q !== '') {
    $conds[] = "(cr.request_number LIKE ? OR CONCAT(r.first_name,' ',r.last_name) LIKE ? OR ct.certificate_name LIKE ?)";
    array_push($params, likeParam($q), likeParam($q), likeParam($q));
}
if ($statusFilter !== '') { $conds[] = 'cr.status = ?'; $params[] = $statusFilter; }
$where = 'WHERE ' . implode(' AND ', $conds);
$from = "FROM certificate_requests cr
     JOIN residents r ON r.id = cr.resident_id
     JOIN certificate_types ct ON ct.id = cr.certificate_type_id";
$countStmt = db()->prepare("SELECT COUNT(*) $from $where");
$countStmt->execute($params);
$p = paginate((int)$countStmt->fetchColumn(), $page, 20);
$stmt = db()->prepare(
    "SELECT cr.*, CONCAT(r.first_name,' ',r.last_name) resident_name, ct.certificate_name
     $from $where
     ORDER BY FIELD(cr.status,'Pending','Under Review','Approved','Ready for Pickup') = 0, cr.requested_at DESC
     LIMIT {$p['perPage']} OFFSET {$p['offset']}"
);
$stmt->execute($params);
$requests = $stmt->fetchAll();
$statusCounts = db()->query("SELECT status, COUNT(*) c FROM certificate_requests GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$residents = db()->query("SELECT id, first_name, last_name FROM residents WHERE resident_status='Active' ORDER BY last_name")->fetchAll();
$types = db()->query("SELECT id, certificate_name, fee FROM certificate_types WHERE status='Active' ORDER BY certificate_name")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Certificate Requests</h2><p class="text-sm text-gray-400">Track certificate requests from submission to release.</p></div>
    <?php if (userHasPermission('certificates.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Request</button>
    <?php endif; ?>
  </div>

  <div class="flex flex-wrap gap-2 text-xs">
    <?php foreach (['Pending','Under Review','Approved','Ready for Pickup'] as $st): ?>
      <a href="?status=<?= urlencode($st) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border <?= $statusFilter === $st ? 'bg-brand-600 border-brand-600 text-white' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50' ?>">
        <?= e($st) ?> <span class="font-semibold"><?= (int)($statusCounts[$st] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-4">
    <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-2">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search request #, resident or type..."
             class="border rounded-lg px-3 py-2 text-sm flex-1 min-w-0 sm:min-w-[200px] focus:outline-none focus:ring-2 focus:ring-brand-500">
      <select name="status" class="border rounded-lg px-3 py-2 text-sm">
        <option value="">All Statuses</option>
        <?php foreach ($allStatuses as $st): ?>
          <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary justify-center"><i class="fa-solid fa-filter"></i> Filter</button>
      <?php if ($q !== '' || $statusFilter !== ''): ?><a href="index.php" class="btn btn-ghost justify-center">Clear</a><?php endif; ?>
    </form>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$requests): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p><?= ($q !== '' || $statusFilter !== '') ? 'No requests match your filters.' : 'No certificate requests yet.' ?></p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Request #</th><th>Resident</th><th>Type</th><th>Source</th><th>Fee</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($requests as $r):
        $idx = array_search($r['status'], $flow, true);
        $next = ($idx !== false && $idx < count($flow) - 1) ? $flow[$idx + 1] : null;
      ?>
        <tr>
          <td class="font-medium"><?= e($r['request_number']) ?></td>
          <td><?= e($r['resident_name']) ?></td>
          <td><?= e($r['certificate_name']) ?></td>
          <td>
            <?php if (($r['submitted_via'] ?? 'Staff') === 'Citizen Portal'): ?>
              <span class="badge bg-blue-100 text-blue-700" title="Submitted online by the resident"><i class="fa-solid fa-globe"></i> Portal</span>
            <?php else: ?>
              <span class="badge bg-gray-100 text-gray-500">Staff</span>
            <?php endif; ?>
            <?php if (!empty($r['attachment_path'])): ?>
              <a href="<?= e(url('modules/certificates/attachment.php?id=' . (int)$r['id'])) ?>" target="_blank" rel="noopener" class="text-brand-600 hover:underline text-xs ml-1" title="View attached document"><i class="fa-solid fa-paperclip"></i></a>
            <?php endif; ?>
          </td>
          <td>&#8369;<?= number_format((float)$r['amount'], 2) ?></td>
          <td><span class="badge <?= statusBadgeClass($r['status']) ?>"><?= e($r['status']) ?></span></td>
          <td>
            <?php
              $neededPerm = in_array($next, ['Approved', 'Released'], true) ? 'certificates.approve' : 'certificates.process';
            ?>
            <div class="flex items-center gap-2">
            <?php if (userHasPermission('certificates.process') && in_array($r['status'], CERT_PRINTABLE_STATUSES, true)): ?>
              <a href="<?= e(url('modules/certificates/print.php?id=' . (int)$r['id'])) ?>" target="_blank" rel="noopener" class="text-brand-600 hover:text-brand-800" title="View / Print Certificate" aria-label="Print certificate"><i class="fa-solid fa-print"></i></a>
            <?php endif; ?>
            <?php if ($next && userHasPermission($neededPerm)): ?>
              <form method="POST" class="inline-flex items-center gap-2">
                <?= csrfField() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="next_status" value="<?= e($next) ?>">
                <button type="submit" onclick="return confirmAction(event,{title:'Move to \'<?= e($next) ?>\'?',icon:'question',confirmText:'Confirm'})" class="btn btn-secondary !py-1 !px-2 text-xs">Mark as <?= e($next) ?></button>
              </form>
              <?php if ($r['status'] === 'Pending'): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="next_status" value="Rejected">
                  <button type="submit" onclick="return confirmAction(event,{title:'Reject this request?',danger:true,confirmText:'Reject'})" class="text-red-500 hover:text-red-700 text-xs ml-1"><i class="fa-solid fa-xmark"></i></button>
                </form>
              <?php endif; ?>
            <?php elseif (!userHasPermission('certificates.process')): ?>
              <span class="text-gray-300 text-xs">—</span>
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

<div id="crModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4">New Certificate Request</h3>
    <form method="POST" class="space-y-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Resident *</label>
        <select required name="resident_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select resident</option>
          <?php foreach ($residents as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['first_name'].' '.$r['last_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Certificate Type *</label>
        <select required name="certificate_type_id" class="w-full border rounded-lg px-3 py-2 text-sm">
          <option value="">Select type</option>
          <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['certificate_name']) ?> (&#8369;<?= number_format((float)$t['fee'],2) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Purpose *</label><textarea required name="purpose" rows="2" maxlength="255" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Submit Request</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal() { const m = document.getElementById('crModal'); m.classList.remove('hidden'); m.classList.add('flex'); }
function closeModal() { const m = document.getElementById('crModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
