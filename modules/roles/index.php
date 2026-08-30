<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('roles.view');
$pageTitle = 'Roles';

$roles = db()->query(
    "SELECT r.*, (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) user_count
     FROM roles r ORDER BY r.level"
)->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div>
    <h2 class="text-lg font-semibold text-gray-800">Roles</h2>
    <p class="text-sm text-gray-400">Access levels defined for this system (lower level = higher privilege).</p>
  </div>

  <div class="grid md:grid-cols-2 gap-4">
    <?php foreach ($roles as $r): ?>
      <div class="card p-5">
        <div class="flex items-center justify-between mb-2">
          <h3 class="font-semibold text-gray-800"><?= e($r['role_name']) ?></h3>
          <span class="badge bg-brand-100 text-brand-700">Level <?= (int)$r['level'] ?></span>
        </div>
        <p class="text-sm text-gray-500 mb-3"><?= e($r['description'] ?? '') ?></p>
        <p class="text-xs text-gray-400"><i class="fa-solid fa-users mr-1"></i><?= (int)$r['user_count'] ?> user(s) assigned</p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card p-5 bg-amber-50 border-amber-200 text-amber-800 text-sm">
    <i class="fa-solid fa-circle-info mr-1"></i>
    Fine-grained per-module permissions aren't in the current database schema — access here is enforced by role level
    (see <code>includes/permissions.php</code>). Add a <code>role_permissions</code> table to support per-checkbox
    permissions like "Residents → View/Create/Edit/Delete" shown in the spec.
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
