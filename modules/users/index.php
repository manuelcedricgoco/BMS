<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('users.view');
$pageTitle = 'Users';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');

    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'users.edit' : 'users.create');
        $fullName = inputStr('full_name');
        $username = inputStr('username');
        $email = inputStr('email') ?: null;
        $roleId = inputInt('role_id');
        $password = (string)($_POST['password'] ?? '');

        if ($fullName === '' || !preg_match('/^[a-zA-Z0-9_.]{4,60}$/', $username) || !$roleId) {
            flash('error', 'Please fill in all required fields correctly.');
        } else {
            $dupStmt = db()->prepare("SELECT id FROM users WHERE (username=? OR (email IS NOT NULL AND email=?)) AND id != ?");
            $dupStmt->execute([$username, $email, $id ?: 0]);
            if ($dupStmt->fetch()) {
                flash('error', 'Username or email already in use.');
            } elseif ($id && !recordExists('users', $id)) {
                flash('error', 'That user no longer exists.');
            } elseif ($id) {
                if ($password !== '') {
                    if (strlen($password) < 8) { flash('error', 'Password must be at least 8 characters.'); redirect('index.php'); }
                    db()->prepare("UPDATE users SET full_name=?, username=?, email=?, role_id=?, password=? WHERE id=?")
                        ->execute([$fullName, $username, $email, $roleId, password_hash($password, PASSWORD_DEFAULT), $id]);
                } else {
                    db()->prepare("UPDATE users SET full_name=?, username=?, email=?, role_id=? WHERE id=?")
                        ->execute([$fullName, $username, $email, $roleId, $id]);
                }
                auditLog('Users', 'Update', $id);
                flash('success', 'User updated.');
            } else {
                if (strlen($password) < 8) {
                    flash('error', 'Password must be at least 8 characters.');
                } else {
                    db()->prepare("INSERT INTO users (full_name, username, email, password, role_id, status) VALUES (?,?,?,?,?, 'Active')")
                        ->execute([$fullName, $username, $email, password_hash($password, PASSWORD_DEFAULT), $roleId]);
                    auditLog('Users', 'Create', (int)db()->lastInsertId());
                    flash('success', 'User created.');
                }
            }
        }
    } elseif (in_array($action, ['activate', 'deactivate', 'approve', 'reject'], true)) {
        requirePermission('users.edit');
        $id = inputInt('id');
        $target = db()->prepare("SELECT id, status FROM users WHERE id=?");
        $target->execute([$id]);
        $target = $target->fetch();

        if (!$target) {
            flash('error', 'That user no longer exists.');
        } elseif ($id === (int)$_SESSION['user_id']) {
            flash('error', 'You cannot change the status of your own account.');
        } elseif ($action === 'approve' && $target['status'] !== 'Pending') {
            flash('error', 'Only pending accounts can be approved.');
        } elseif ($action === 'reject' && $target['status'] !== 'Pending') {
            flash('error', 'Only pending accounts can be rejected.');
        } elseif (in_array($action, ['activate', 'deactivate'], true) && $target['status'] === 'Pending') {
            flash('error', 'This account is still pending approval. Approve or reject it first.');
        } else {
            $map = ['activate' => 'Active', 'deactivate' => 'Inactive', 'approve' => 'Active', 'reject' => 'Rejected'];
            db()->prepare("UPDATE users SET status=? WHERE id=?")->execute([$map[$action], $id]);
            auditLog('Users', ucfirst($action), $id);
            $messages = [
                'activate' => 'User activated.', 'deactivate' => 'User deactivated.',
                'approve' => 'User approved. They can now log in.', 'reject' => 'Registration rejected.',
            ];
            flash('success', $messages[$action]);
        }
    } elseif ($action === 'delete') {
        requirePermission('users.delete');
        $id = inputInt('id');
        $target = db()->prepare("SELECT id, status FROM users WHERE id=?");
        $target->execute([$id]);
        $target = $target->fetch();

        if (!$target) {
            flash('error', 'That user no longer exists.');
        } elseif ($id === (int)$_SESSION['user_id']) {
            flash('error', 'You cannot delete your own account.');
        } elseif (!in_array($target['status'], ['Inactive', 'Rejected'], true)) {
            flash('error', 'Only inactive or rejected accounts can be permanently deleted. Deactivate the account first.');
        } else {
            db()->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
            auditLog('Users', 'Delete', $id);
            flash('success', 'User permanently deleted.');
        }
    }
    redirect('index.php');
}

$users = db()->query(
    "SELECT u.id, u.full_name, u.username, u.email, u.status, u.last_login, r.role_name, r.id role_id
     FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.full_name"
)->fetchAll();
$roles = db()->query("SELECT id, role_name FROM roles ORDER BY level")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Users</h2><p class="text-sm text-gray-400">Manage system accounts and role assignments.</p></div>
    <?php if (userHasPermission('users.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add User</button>
    <?php endif; ?>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
    <table class="responsive-table">
      <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last Login</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td class="font-medium"><?= e($u['full_name']) ?></td>
          <td class="text-gray-500"><?= e($u['username']) ?></td>
          <td><?= e($u['role_name']) ?></td>
          <td><span class="badge <?= statusBadgeClass($u['status']) ?>"><?= e($u['status']) ?></span></td>
          <td class="text-gray-400"><?= $u['last_login'] ? date('M d, Y g:i A', strtotime($u['last_login'])) : 'Never' ?></td>
          <td>
            <div class="flex items-center gap-2">
              <?php if (userHasPermission('users.edit')): ?>
                <button onclick='openModal(<?= json_encode($u, JSON_HEX_APOS) ?>)' class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                  <?php if ($u['status'] === 'Pending'): ?>
                    <form method="POST" class="inline">
                      <?= csrfField() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" onclick="return confirmAction(event,{title:'Approve this account?',confirmText:'Approve'})" class="text-emerald-600 hover:text-emerald-800" title="Approve"><i class="fa-solid fa-user-check"></i></button>
                    </form>
                    <form method="POST" class="inline">
                      <?= csrfField() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" onclick="return confirmAction(event,{title:'Reject this registration?',danger:true,confirmText:'Reject'})" class="text-red-500 hover:text-red-700" title="Reject"><i class="fa-solid fa-user-xmark"></i></button>
                    </form>
                  <?php else: ?>
                    <form method="POST" class="inline">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="<?= $u['status']==='Active'?'deactivate':'activate' ?>">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" onclick="return confirmAction(event,{title:'<?= $u['status']==='Active' ? 'Deactivate this user?' : 'Activate this user?' ?>',confirmText:'<?= $u['status']==='Active'?'Deactivate':'Activate' ?>',danger:<?= $u['status']==='Active'?'true':'false' ?>})"
                            class="<?= $u['status']==='Active' ? 'text-red-500 hover:text-red-700' : 'text-emerald-600 hover:text-emerald-800' ?>" title="Toggle Status">
                        <i class="fa-solid <?= $u['status']==='Active'?'fa-user-slash':'fa-user-check' ?>"></i>
                      </button>
                    </form>
                    <?php if (in_array($u['status'], ['Inactive', 'Rejected'], true) && userHasPermission('users.delete')): ?>
                      <form method="POST" class="inline">
                        <?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                        <button type="submit" onclick="return confirmAction(event,{title:'Permanently delete this user?',text:'This cannot be undone.',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700" title="Delete"><i class="fa-solid fa-trash"></i></button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>
</div>

<div id="userModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="userModalTitle">Add User</h3>
    <form method="POST" class="space-y-3" id="userForm">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="u_id">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Full Name *</label><input required name="full_name" id="u_fullname" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Username *</label><input required name="username" id="u_username" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" id="u_email" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Role *</label>
        <select required name="role_id" id="u_role" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['role_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1" id="u_pw_label">Password *</label><input type="password" name="password" id="u_password" minlength="8" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal(data) {
  document.getElementById('userModalTitle').textContent = data ? 'Edit User' : 'Add User';
  document.getElementById('u_id').value = data ? data.id : '';
  document.getElementById('u_fullname').value = data ? data.full_name : '';
  document.getElementById('u_username').value = data ? data.username : '';
  document.getElementById('u_email').value = data ? (data.email || '') : '';
  document.getElementById('u_role').value = data ? data.role_id : '';
  document.getElementById('u_password').required = !data;
  document.getElementById('u_pw_label').textContent = data ? 'New Password (leave blank to keep current)' : 'Password *';
  const m = document.getElementById('userModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('userModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
