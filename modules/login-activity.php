<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('auditlogs.view');
$pageTitle = 'Login Activity';

$rows = db()->query(
    "SELECT la.*, u.full_name FROM login_activity la LEFT JOIN users u ON u.id = la.user_id
     ORDER BY la.created_at DESC LIMIT 100"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="stagger space-y-5">
  <div><h2 class="text-lg font-semibold text-gray-800">Login Activity</h2><p class="text-sm text-gray-400">Recent authentication attempts.</p></div>
  <div class="card overflow-hidden">
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>User</th><th>Attempted As</th><th>Status</th><th>IP</th><th>Browser / Device</th><th>Time</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="font-medium"><?= e($r['full_name'] ?? '—') ?></td>
          <td class="text-gray-500"><?= e($r['attempted_username'] ?? '—') ?></td>
          <td><span class="badge <?= $r['login_status']==='Failed Login' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' ?>"><?= e($r['login_status']) ?></span></td>
          <td class="text-gray-400"><?= e($r['ip_address'] ?? '—') ?></td>
          <td class="text-gray-400"><?= e(($r['browser'] ?? '—') . ' / ' . ($r['device'] ?? '—')) ?></td>
          <td class="text-gray-400"><?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
