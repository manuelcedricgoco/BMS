<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('users.view');
$pageTitle = 'Users';

/** Number of Active accounts holding a level-1 (Super Admin) role, optionally excluding one user. */
function activeSuperAdminCount(int $excludeUserId = 0): int
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.level = 1 AND u.status = 'Active' AND u.id != ?"
    );
    $stmt->execute([$excludeUserId]);
    return (int)$stmt->fetchColumn();
}

/** Role level of an existing user, or null. */
function userRoleLevel(int $userId): ?int
{
    $stmt = db()->prepare("SELECT r.level FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?");
    $stmt->execute([$userId]);
    $level = $stmt->fetchColumn();
    return $level === false ? null : (int)$level;
}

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

        $roleStmt = db()->prepare("SELECT id, role_name, level FROM roles WHERE id = ?");
        $roleStmt->execute([$roleId ?: 0]);
        $role = $roleStmt->fetch();
        $target = null;
        if ($id) {
            $t = db()->prepare("SELECT id, role_id, resident_id FROM users WHERE id = ?");
            $t->execute([$id]);
            $target = $t->fetch() ?: null;
        }

        if ($fullName === '' || mb_strlen($fullName) > 150 || !preg_match('/^[a-zA-Z0-9_.]{4,60}$/', $username) || !$role) {
            flash('error', 'Please fill in all required fields correctly.');
        } elseif ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
            flash('error', 'Please enter a valid email address.');
        } elseif ($id && $id === (int)$_SESSION['user_id'] && $target && (int)$target['role_id'] !== (int)$role['id']) {
            // Changing your own role is how an administrator accidentally locks
            // everyone (including themselves) out of user management.
            flash('error', 'You cannot change your own role. Ask another administrator to do it.');
        } elseif ($id && userRoleLevel($id) === 1 && (int)$role['level'] !== 1 && activeSuperAdminCount($id) === 0) {
            flash('error', 'This is the last active Super Admin account. Assign another Super Admin before changing its role.');
        } elseif ($role['role_name'] === 'Citizen' && (!$target || empty($target['resident_id']))) {
            // Citizen accounts must be linked to a verified resident record,
            // which only the Citizen Portal registration flow does.
            flash('error', 'Citizen accounts are created through Citizen Portal registration so they are linked to a resident record.');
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
                auditLog('Users', 'Update', $id, ['role_id' => (int)$target['role_id']], ['full_name' => $fullName, 'username' => $username, 'email' => $email, 'role_id' => (int)$role['id'], 'password_changed' => $password !== '']);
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
        } elseif ($action === 'deactivate' && userRoleLevel($id) === 1 && activeSuperAdminCount($id) === 0) {
            flash('error', 'This is the last active Super Admin account and cannot be deactivated.');
        } elseif ($action === 'approve' && $target['status'] !== 'Pending') {
            flash('error', 'Only pending accounts can be approved.');
        } elseif ($action === 'reject' && $target['status'] !== 'Pending') {
            flash('error', 'Only pending accounts can be rejected.');
        } elseif (in_array($action, ['activate', 'deactivate'], true) && $target['status'] === 'Pending') {
            flash('error', 'This account is still pending approval. Approve or reject it first.');
        } else {
            $map = ['activate' => 'Active', 'deactivate' => 'Inactive', 'approve' => 'Active', 'reject' => 'Rejected'];
            db()->prepare("UPDATE users SET status=? WHERE id=?")->execute([$map[$action], $id]);
            auditLog('Users', ucfirst($action), $id, ['status' => $target['status']], ['status' => $map[$action]]);
            if ($action === 'approve') {
                notifyUser($id, 'Users', 'Your account was approved', 'You can now use the portal.', null, 'fa-user-check');
            }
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
            try {
                db()->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
                auditLog('Users', 'Delete', $id);
                flash('success', 'User permanently deleted.');
            } catch (PDOException $e) {
                flash('error', 'This account is still referenced by other records and cannot be deleted. Keep it deactivated instead.');
            }
        }
    }
    redirect('index.php');
}

$users = db()->query(
    "SELECT u.id, u.full_name, u.username, u.email, u.status, u.last_login, r.role_name, r.id role_id
     FROM users u JOIN roles r ON r.id = u.role_id
     ORDER BY (u.status = 'Pending') DESC, u.full_name"
)->fetchAll();
$pendingCount = count(array_filter($users, fn($u) => $u['status'] === 'Pending'));
$roles = db()->query("SELECT id, role_name FROM roles WHERE role_name != 'Citizen' ORDER BY level, role_name")->fetchAll();
$citizenRole = db()->query("SELECT id, role_name FROM roles WHERE role_name = 'Citizen'")->fetch();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Users</h2><p class="text-sm text-gray-400">Manage system accounts and role assignments.</p></div>
    <?php if (userHasPermission('users.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add User</button>
    <?php endif; ?>
  </div>

  <?php if ($pendingCount > 0): ?>
    <div class="px-4 py-3 rounded-lg text-sm bg-amber-50 text-amber-800 border border-amber-200 flex items-start gap-2.5">
      <i class="fa-solid fa-user-clock mt-0.5"></i>
      <span><strong><?= (int)$pendingCount ?></strong> account<?= $pendingCount === 1 ? '' : 's' ?> waiting for approval — listed first below.</span>
    </div>
  <?php endif; ?>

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
                <button onclick="openModal(<?= e(jsonAttr($u)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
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
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Full Name *</label><input required name="full_name" id="u_fullname" maxlength="150" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Username *</label><input required name="username" id="u_username" pattern="[A-Za-z0-9_.]{4,60}" title="4-60 characters: letters, numbers, dot or underscore" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" id="u_email" maxlength="150" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Role *</label>
        <select required name="role_id" id="u_role" class="w-full border rounded-lg px-3 py-2 text-sm">
          <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['role_name']) ?></option><?php endforeach; ?>
          <?php if ($citizenRole): ?><option value="<?= (int)$citizenRole['id'] ?>" id="u_role_citizen" hidden disabled>Citizen</option><?php endif; ?>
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
  const citizenOpt = document.getElementById('u_role_citizen');
  if (citizenOpt) {
    // The Citizen role is only shown when editing an existing citizen account.
    const isCitizen = !!data && data.role_name === 'Citizen';
    citizenOpt.hidden = !isCitizen; citizenOpt.disabled = !isCitizen;
  }
  document.getElementById('u_role').value = data ? data.role_id : '';
  document.getElementById('u_password').required = !data;
  document.getElementById('u_pw_label').textContent = data ? 'New Password (leave blank to keep current)' : 'Password *';
  const m = document.getElementById('userModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('userModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
