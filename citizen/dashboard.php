<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requireCitizen();

$residentId = currentCitizenResidentId();
$resident = null;
if ($residentId) {
    $stmt = db()->prepare(
        "SELECT r.*, p.purok_name, h.household_number FROM residents r
         LEFT JOIN puroks p ON p.id = r.purok_id
         LEFT JOIN households h ON h.id = r.household_id
         WHERE r.id = ?"
    );
    $stmt->execute([$residentId]);
    $resident = $stmt->fetch();
}

$certSummary = ['Pending' => 0, 'Under Review' => 0, 'Approved' => 0, 'Ready for Pickup' => 0, 'Released' => 0];
$recentCerts = [];
if ($residentId) {
    $stmt = db()->prepare("SELECT status, COUNT(*) c FROM certificate_requests WHERE resident_id = ? GROUP BY status");
    $stmt->execute([$residentId]);
    foreach ($stmt->fetchAll() as $row) {
        $certSummary[$row['status']] = (int)$row['c'];
    }
    $stmt = db()->prepare(
        "SELECT cr.request_number, ct.certificate_name, cr.status, cr.requested_at
         FROM certificate_requests cr JOIN certificate_types ct ON ct.id = cr.certificate_type_id
         WHERE cr.resident_id = ? ORDER BY cr.requested_at DESC LIMIT 5"
    );
    $stmt->execute([$residentId]);
    $recentCerts = $stmt->fetchAll();
}

$notifications = getNotificationsForUser((int)currentUser()['id'], (int)currentUser()['level'], 6);

$pageTitle = 'My Dashboard';
require_once __DIR__ . '/includes/layout-header.php';
?>
<div class="space-y-6">
  <div class="card p-5 bg-gradient-to-r from-brand-700 to-brand-600 text-white">
    <p class="text-brand-100 text-sm">Welcome,</p>
    <h2 class="text-xl font-bold"><?= e($resident ? trim($resident['first_name'] . ' ' . $resident['last_name']) : currentUser()['full_name']) ?></h2>
    <?php if ($resident): ?>
      <p class="text-brand-200 text-sm mt-1"><?= e($resident['resident_code']) ?> · <?= e($resident['purok_name'] ?: '—') ?></p>
    <?php endif; ?>
  </div>

  <?php if (!$resident): ?>
    <div class="card p-6 bg-amber-50 border border-amber-200 text-amber-700 text-sm">
      <i class="fa-solid fa-triangle-exclamation mr-1"></i> Your account isn't linked to a resident record yet. Please contact the barangay office.
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
    <?php foreach ($certSummary as $label => $count): ?>
      <div class="card p-4">
        <p class="text-xl font-bold text-gray-800"><?= (int)$count ?></p>
        <p class="text-xs text-gray-500"><?= e($label) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="card p-5">
      <div class="flex items-center justify-between mb-4">
        <h3 class="font-semibold text-gray-700">Recent Certificate Requests</h3>
        <a href="<?= e(url('citizen/certificates.php')) ?>" class="text-xs font-medium text-brand-600 hover:text-brand-800">View all &rarr;</a>
      </div>
      <?php if (!$recentCerts): ?>
        <p class="text-sm text-gray-400">No requests yet. <a href="<?= e(url('citizen/certificates.php')) ?>" class="text-brand-600 hover:underline">Request one now.</a></p>
      <?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($recentCerts as $c): ?>
            <li class="py-2.5 flex justify-between items-center gap-2">
              <div class="min-w-0"><p class="font-medium text-gray-700 truncate"><?= e($c['certificate_name']) ?></p><p class="text-xs text-gray-400"><?= e($c['request_number']) ?> · <?= date('M d, Y', strtotime($c['requested_at'])) ?></p></div>
              <span class="badge <?= statusBadgeClass($c['status']) ?> shrink-0"><?= e($c['status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-4">Notifications</h3>
      <?php if (!$notifications): ?>
        <p class="text-sm text-gray-400">No notifications yet.</p>
      <?php else: ?>
        <ul class="divide-y text-sm">
          <?php foreach ($notifications as $n): ?>
            <li class="py-2.5 flex items-start gap-2.5 <?= $n['is_read'] ? 'opacity-60' : '' ?>">
              <i class="fa-solid <?= e($n['icon']) ?> text-brand-500 mt-0.5"></i>
              <div class="min-w-0">
                <p class="font-medium text-gray-700"><?= e($n['title']) ?></p>
                <?php if ($n['message']): ?><p class="text-xs text-gray-400"><?= e($n['message']) ?></p><?php endif; ?>
                <p class="text-[11px] text-gray-300"><?= timeAgo($n['created_at']) ?></p>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/layout-footer.php'; ?>
