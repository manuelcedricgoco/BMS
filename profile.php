<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
requireLogin();
$pageTitle = 'My Profile';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $fullName = inputStr('full_name');
    $email = inputStr('email') ?: null;
    $newPassword = (string)($_POST['new_password'] ?? '');
    $currentPassword = (string)($_POST['current_password'] ?? '');

    $emailTaken = false;
    if ($email !== null) {
        $dup = db()->prepare("SELECT 1 FROM users WHERE email = ? AND id != ?");
        $dup->execute([$email, $_SESSION['user_id']]);
        $emailTaken = (bool)$dup->fetchColumn();
    }

    if ($fullName === '' || mb_strlen($fullName) > 150) {
        flash('error', 'Full name is required (150 characters max).');
    } elseif ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid email address.');
    } elseif ($emailTaken) {
        flash('error', 'That email address is already used by another account.');
    } else {
        $stmt = db()->prepare("SELECT password, profile_image FROM users WHERE id=?");
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();

        if ($newPassword !== '') {
            if (!password_verify($currentPassword, $row['password'])) {
                auditLog('Users', 'PasswordChangeFailed', (int)$_SESSION['user_id']);
                flash('error', 'Current password is incorrect.');
                redirect('profile.php');
            }
            if (strlen($newPassword) < 8) {
                flash('error', 'New password must be at least 8 characters.');
                redirect('profile.php');
            }
        }

        // Profile picture is optional on every save; only touch it if a
        // new file was actually chosen.
        $newImagePath = null;
        if (!empty($_FILES['profile_image']['name'])) {
            try {
                $newImagePath = secureUpload($_FILES['profile_image'], UPLOAD_PROFILE_IMAGE_TYPES, 'profiles', 2 * 1024 * 1024);
            } catch (UploadRejected $e) {
                flash('error', $e->getMessage());
                redirect('profile.php');
            }
        }

        if ($newPassword !== '') {
            db()->prepare("UPDATE users SET full_name=?, email=?, password=?" . ($newImagePath ? ", profile_image=?" : "") . " WHERE id=?")
                ->execute($newImagePath
                    ? [$fullName, $email, password_hash($newPassword, PASSWORD_DEFAULT), $newImagePath, $_SESSION['user_id']]
                    : [$fullName, $email, password_hash($newPassword, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        } else {
            db()->prepare("UPDATE users SET full_name=?, email=?" . ($newImagePath ? ", profile_image=?" : "") . " WHERE id=?")
                ->execute($newImagePath
                    ? [$fullName, $email, $newImagePath, $_SESSION['user_id']]
                    : [$fullName, $email, $_SESSION['user_id']]);
        }

        if ($newImagePath) {
            deleteUpload($row['profile_image'] ?? null);
        }

        $_SESSION['user']['full_name'] = $fullName;
        $_SESSION['user']['email'] = $email;
        if ($newImagePath) {
            $_SESSION['user']['profile_image'] = $newImagePath;
        }
        if ($newPassword !== '') {
            // Rotate the session id after a credential change.
            session_regenerate_id(true);
        }
        auditLog('Users', $newPassword !== '' ? 'UpdateProfile+Password' : 'UpdateProfile', (int)$_SESSION['user_id']);
        flash('success', 'Profile updated successfully.');
    }
    redirect('profile.php');
}

$stmt = db()->prepare("SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?");
$stmt->execute([$_SESSION['user_id']]);
$me = $stmt->fetch();

require_once __DIR__ . '/includes/header.php';
?>
<div class="stagger max-w-lg space-y-5">
  <div class="card p-6">
    <div class="flex items-center gap-4 mb-6">
      <div class="avatar-wrap shrink-0">
        <img id="avatarPreview" src="<?= !empty($me['profile_image']) ? e(url($me['profile_image'])) : '' ?>"
             class="w-20 h-20 rounded-full object-cover ring-2 ring-white shadow <?= empty($me['profile_image']) ? 'hidden' : '' ?>" alt="">
        <div id="avatarFallback" class="w-20 h-20 rounded-full bg-brand-600 text-white flex items-center justify-center text-2xl font-bold ring-2 ring-white shadow <?= !empty($me['profile_image']) ? 'hidden' : '' ?>">
          <?= e(strtoupper(substr($me['full_name'],0,1))) ?>
        </div>
        <label for="profile_image" class="avatar-cam-btn">
          <i class="fa-solid fa-camera text-xs"></i>
        </label>
      </div>
      <div>
        <h2 class="font-semibold text-gray-800"><?= e($me['full_name']) ?></h2>
        <p class="text-sm text-gray-400"><?= e($me['role_name']) ?></p>
      </div>
    </div>
    <form method="POST" enctype="multipart/form-data" class="space-y-3">
      <?= csrfField() ?>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Profile Picture</label>
        <input type="file" name="profile_image" id="profile_image" accept=".jpg,.jpeg,.png,.webp" class="hidden">
        <div class="flex items-center gap-3">
          <label for="profile_image" class="btn btn-outline cursor-pointer text-sm py-2 px-3">
            <i class="fa-solid fa-upload"></i> Choose Photo
          </label>
          <span id="fileNameLabel" class="text-sm text-gray-400 truncate">No file chosen</span>
        </div>
        <p class="text-[11px] text-gray-400 mt-1">JPG, PNG or WEBP.</p>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Full Name</label><input name="full_name" required maxlength="150" value="<?= e($me['full_name']) ?>" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Username</label><input disabled value="<?= e($me['username']) ?>" class="w-full border rounded-lg px-3 py-2 text-sm bg-gray-50 text-gray-400"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" value="<?= e($me['email'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <hr class="my-3">
      <p class="text-xs text-gray-400">Leave password fields blank to keep your current password.</p>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Current Password</label><input type="password" name="current_password" autocomplete="current-password" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div id="password"><label class="block text-xs font-medium text-gray-500 mb-1">New Password</label><input type="password" name="new_password" minlength="8" autocomplete="new-password" class="w-full border rounded-lg px-3 py-2 text-sm"><p class="text-[11px] text-gray-400 mt-1">At least 8 characters.</p></div>
      <button type="submit" class="btn btn-primary w-full justify-center">Save Changes</button>
    </form>
  </div>
</div>
<script>
document.getElementById('profile_image').addEventListener('change', function () {
  const file = this.files[0];
  const label = document.getElementById('fileNameLabel');
  label.textContent = file ? file.name : 'No file chosen';
  if (file) {
    const reader = new FileReader();
    reader.onload = e => {
      const img = document.getElementById('avatarPreview');
      img.src = e.target.result;
      img.classList.remove('hidden');
      document.getElementById('avatarFallback').classList.add('hidden');
    };
    reader.readAsDataURL(file);
  }
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
