<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requireCitizen();

$residentId = currentCitizenResidentId();
if (!$residentId) {
    flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
    redirect(url('citizen/dashboard.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $typeId = inputInt('certificate_type_id');
    $purpose = inputStr('purpose');

    if (!$typeId || $purpose === '') {
        flash('error', 'Please select a certificate type and state your purpose.');
        redirect(url('citizen/certificates.php'));
    }
    if (mb_strlen($purpose) > 255) {
        flash('error', 'Please keep the purpose under 255 characters.');
        redirect(url('citizen/certificates.php'));
    }

    // Guard against accidental double submissions / request flooding: the
    // same resident may not file the same certificate type again while an
    // earlier request for it is still being processed.
    $dup = db()->prepare(
        "SELECT request_number FROM certificate_requests
         WHERE resident_id = ? AND certificate_type_id = ? AND status IN ('Pending','Under Review') LIMIT 1"
    );
    $dup->execute([$residentId, $typeId]);
    if ($existingNum = $dup->fetchColumn()) {
        flash('error', 'You already have a request for this certificate in progress (' . $existingNum . '). Please wait for it to be processed.');
        redirect(url('citizen/certificates.php'));
    }

    $feeStmt = db()->prepare("SELECT fee FROM certificate_types WHERE id = ? AND status = 'Active'");
    $feeStmt->execute([$typeId]);
    $feeRow = $feeStmt->fetch();
    if (!$feeRow) {
        flash('error', 'Selected certificate type is not available.');
        redirect(url('citizen/certificates.php'));
    }

    $attachmentPath = null;
    if (!empty($_FILES['attachment']['name'])) {
        try {
            $attachmentPath = secureUpload($_FILES['attachment'], UPLOAD_ATTACHMENT_TYPES, 'certificates', 5 * 1024 * 1024, true);
        } catch (UploadRejected $e) {
            flash('error', $e->getMessage());
            redirect(url('citizen/certificates.php'));
        }
    }

    $num = generateUniqueCode('certificate_requests', 'request_number', 'CR', 5);
    try {
        db()->prepare(
            "INSERT INTO certificate_requests (request_number, resident_id, certificate_type_id, submitted_via, purpose, attachment_path, amount)
             VALUES (?,?,?, 'Citizen Portal', ?, ?, ?)"
        )->execute([$num, $residentId, $typeId, $purpose, $attachmentPath, (float)$feeRow['fee']]);
        $newCertId = (int)db()->lastInsertId();
        auditLog('Citizen Portal', 'Certificate Request', $newCertId);
        // Reuses the exact same staff notification the admin-side create
        // action already sends — staff see portal and walk-in requests
        // through one identical queue and one identical alert.
        notifyRole(3, 'Certificates', 'New certificate request (Citizen Portal)', $num . ' was submitted online and needs processing.', 'modules/certificates/index.php', 'fa-file-lines');
        flash('success', 'Your request ' . $num . ' was submitted. You can track its status below.');
    } catch (PDOException $e) {
        if ($attachmentPath) deleteUpload($attachmentPath);
        flash('error', 'Could not submit your request due to a system error. Please try again.');
    }
    redirect(url('citizen/certificates.php'));
}

$certTypes = db()->query("SELECT id, certificate_name, description, fee FROM certificate_types WHERE status = 'Active' ORDER BY certificate_name")->fetchAll();

$stmt = db()->prepare(
    "SELECT cr.id, cr.request_number, ct.certificate_name, cr.purpose, cr.amount, cr.status, cr.remarks,
            cr.attachment_path, cr.requested_at, cr.released_at
     FROM certificate_requests cr JOIN certificate_types ct ON ct.id = cr.certificate_type_id
     WHERE cr.resident_id = ? ORDER BY cr.requested_at DESC"
);
$stmt->execute([$residentId]);
$requests = $stmt->fetchAll();

$pageTitle = 'Certificate Requests';
require_once __DIR__ . '/includes/layout-header.php';
?>
<div class="space-y-6">
  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-4">Request a Certificate</h3>
    <form method="POST" enctype="multipart/form-data" class="grid sm:grid-cols-2 gap-4">
      <?= csrfField() ?>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Certificate Type</label>
        <select name="certificate_type_id" required class="w-full border border-gray-200 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
          <option value="">Select type...</option>
          <?php foreach ($certTypes as $t): ?>
            <option value="<?= (int)$t['id'] ?>"><?= e($t['certificate_name']) ?><?= $t['fee'] > 0 ? ' — ₱' . number_format((float)$t['fee'], 2) : ' — Free' ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Supporting Document (optional)</label>
        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
      </div>
      <div class="sm:col-span-2">
        <label class="block text-sm font-medium text-gray-600 mb-1">Purpose</label>
        <textarea name="purpose" rows="2" required maxlength="255" placeholder="e.g. Employment requirement"
                  class="w-full border border-gray-200 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"></textarea>
      </div>
      <div class="sm:col-span-2">
        <button type="submit" class="btn btn-primary py-2.5 px-5"><i class="fa-solid fa-paper-plane"></i> Submit Request</button>
      </div>
    </form>
  </div>

  <div class="card p-5">
    <h3 class="font-semibold text-gray-700 mb-4">My Requests</h3>
    <?php if (!$requests): ?>
      <p class="text-sm text-gray-400 text-center py-6">No certificate requests yet.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="responsive-table w-full text-sm">
          <thead><tr><th>Request #</th><th>Type</th><th>Purpose</th><th>Fee</th><th>Status</th><th>Requested</th><th>Document</th></tr></thead>
          <tbody>
          <?php foreach ($requests as $r): ?>
            <tr>
              <td class="font-medium"><?= e($r['request_number']) ?></td>
              <td><?= e($r['certificate_name']) ?></td>
              <td class="max-w-[200px] truncate"><?= e($r['purpose']) ?></td>
              <td><?= $r['amount'] > 0 ? '₱' . number_format((float)$r['amount'], 2) : 'Free' ?></td>
              <td>
                <span class="badge <?= statusBadgeClass($r['status']) ?>"><?= e($r['status']) ?></span>
                <?php if ($r['status'] === 'Rejected' && $r['remarks']): ?>
                  <p class="text-xs text-red-500 mt-1"><?= e($r['remarks']) ?></p>
                <?php endif; ?>
              </td>
              <td class="text-gray-400"><?= date('M d, Y', strtotime($r['requested_at'])) ?></td>
              <td><?php if ($r['attachment_path']): ?><a href="<?= e(url('modules/certificates/attachment.php?id=' . (int)$r['id'])) ?>" target="_blank" rel="noopener" class="text-brand-600 hover:underline"><i class="fa-solid fa-paperclip"></i> View</a><?php else: ?>—<?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/includes/layout-footer.php'; ?>
