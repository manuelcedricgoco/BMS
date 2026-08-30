<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('auditlogs.view');
$pageTitle = 'Audit Logs';

$module = inputStr('module');
$where = '';
$params = [];
if ($module !== '') { $where = 'WHERE al.module = ?'; $params[] = $module; }

$rows = db()->prepare(
    "SELECT al.*, u.full_name FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
     $where ORDER BY al.created_at DESC LIMIT 150"
);
$rows->execute($params);
$rows = $rows->fetchAll();

$modules = db()->query("SELECT DISTINCT module FROM audit_logs ORDER BY module")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="stagger space-y-5">
  <div><h2 class="text-lg font-semibold text-gray-800">Audit Logs</h2><p class="text-sm text-gray-400">Traceable record of actions performed in the system.</p></div>
  <div class="card p-4">
    <form method="GET" class="flex gap-2">
      <select name="module" class="border rounded-lg px-3 py-2 text-sm" onchange="this.form.submit()">
        <option value="">All Modules</option>
        <?php foreach ($modules as $m): ?>
          <option value="<?= e($m['module']) ?>" <?= $module === $m['module'] ? 'selected' : '' ?>><?= e($m['module']) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
  <div class="card overflow-hidden">
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>User</th><th>Module</th><th>Action</th><th>Record ID</th><th>IP</th><th>Time</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="font-medium"><?= e($r['full_name'] ?? 'System') ?></td>
          <td><?= e($r['module']) ?></td>
          <td><?= e($r['action']) ?></td>
          <td class="text-gray-400"><?= $r['record_id'] ? '#' . (int)$r['record_id'] : '—' ?></td>
          <td class="text-gray-400"><?= e($r['ip_address'] ?? '—') ?></td>
          <td class="text-gray-400"><?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
