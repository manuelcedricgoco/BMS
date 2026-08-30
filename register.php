<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
requireGuest();

// Default role for public sign-ups: lowest privilege ("Staff", level 5)
const DEFAULT_REGISTRATION_ROLE_NAME = 'Staff';
const REGISTRATION_MAX_ATTEMPTS = 5;
const REGISTRATION_LOCKOUT_SECONDS = 900;

// Public registration can be switched off entirely (PUBLIC_REGISTRATION_ENABLED
// in .env). New accounts always land as "Pending" and need admin approval
// in Users regardless, but this lets an admin close the door completely too.
if (!PUBLIC_REGISTRATION_ENABLED) {
    require_once __DIR__ . '/includes/registration-closed.php';
    exit;
}

$errors = [];
$old = ['full_name' => '', 'username' => '', 'email' => ''];

// Simple per-IP rate limiting to discourage automated mass sign-up abuse,
// reusing the same session-based counter approach as login attempts.
$regKey = 'register|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    $regData = $_SESSION['reg_attempts'][$regKey] ?? null;
    if ($regData && $regData['count'] >= REGISTRATION_MAX_ATTEMPTS && (time() - $regData['last']) < REGISTRATION_LOCKOUT_SECONDS) {
        $errors[] = 'Too many registration attempts from this location. Please try again later.';
    }

    $old['full_name'] = inputStr('full_name');
    $old['username']  = inputStr('username');
    $old['email']     = inputStr('email');
    $password  = (string)($_POST['password'] ?? '');
    $confirm   = (string)($_POST['confirm_password'] ?? '');

    if ($old['full_name'] === '') $errors[] = 'Full name is required.';
    if (!preg_match('/^[a-zA-Z0-9_.]{4,60}$/', $old['username'])) $errors[] = 'Username must be 4-60 characters (letters, numbers, dot, underscore).';
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $stmt = db()->prepare("SELECT id FROM users WHERE username = ? OR (email IS NOT NULL AND email = ?)");
        $stmt->execute([$old['username'], $old['email'] ?: null]);
        if ($stmt->fetch()) {
            $errors[] = 'That username or email is already registered.';
        }
    }

    if (!$errors) {
        $roleStmt = db()->prepare("SELECT id FROM roles WHERE role_name = ? LIMIT 1");
        $roleStmt->execute([DEFAULT_REGISTRATION_ROLE_NAME]);
        $role = $roleStmt->fetch();
        $roleId = $role ? (int)$role['id'] : null;

        if (!$roleId) {
            $errors[] = 'Registration is temporarily unavailable. Please contact the barangay office.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                // New self-registered accounts start "Pending" and cannot log in
                // until an administrator approves them from Users (see modules/users).
                $ins = db()->prepare(
                    "INSERT INTO users (full_name, username, email, password, role_id, status)
                     VALUES (?, ?, ?, ?, ?, 'Pending')"
                );
                $ins->execute([$old['full_name'], $old['username'], $old['email'] ?: null, $hash, $roleId]);
                $newUserId = (int)db()->lastInsertId();
                auditLog('Users', 'Register', $newUserId);
                notifyRole(2, 'Users', 'New account pending approval', $old['full_name'] . ' (' . $old['username'] . ') registered and is awaiting approval.', 'modules/users/index.php', 'fa-user-plus');
                unset($_SESSION['reg_attempts'][$regKey]);
                flash('success', 'Account created. An administrator must approve it before you can log in.');
                redirect('login.php');
            } catch (PDOException $e) {
                // Most likely a race on the unique username/email constraint.
                $errors[] = 'That username or email is already registered.';
            }
        }
    }

    if ($errors) {
        $_SESSION['reg_attempts'][$regKey]['count'] = ($_SESSION['reg_attempts'][$regKey]['count'] ?? 0) + 1;
        $_SESSION['reg_attempts'][$regKey]['last'] = time();
    }
}

$settings = systemSettings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Account | <?= e($settings['system_name'] ?? 'Barangay Management System') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/favicon-32x32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/apple-touch-icon.png')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/tailwind.build.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="min-h-screen relative flex items-center justify-center px-4 py-10 overflow-hidden bg-auth">

  <!-- Blurred logo backdrop -->
  <div class="auth-bg-logo">
    <?php if (!empty($settings['barangay_logo'])): ?>
      <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="">
    <?php else: ?>
      <i class="fa-solid fa-building-shield"></i>
    <?php endif; ?>
  </div>
  <div class="auth-bg-overlay"></div>
  <div class="auth-blob auth-blob-1"></div>
  <div class="auth-blob auth-blob-2"></div>

<div class="w-full max-w-md anim-fade-up relative z-10">
  <div class="glass-card p-8">
    <div class="flex flex-col items-center mb-4">
      <div class="w-14 h-14 rounded-full bg-white/90 ring-1 ring-white/60 flex items-center justify-center mb-2 overflow-hidden shadow-lg">
        <?php if (!empty($settings['barangay_logo'])): ?>
          <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="<?= e($settings['barangay_name'] ?? 'Barangay') ?> logo" class="w-full h-full object-cover">
        <?php else: ?>
          <i class="fa-solid fa-building-shield text-brand-600 text-xl"></i>
        <?php endif; ?>
      </div>
    </div>
    <h2 class="text-xl font-semibold text-gray-800 mb-1 text-center">Create Account</h2>
    <p class="text-sm text-gray-400 mb-6 text-center">Register for portal access.</p>

    <?php if ($errors): ?>
      <div class="mb-4 px-4 py-3 rounded-lg text-sm bg-red-50 text-red-700 border border-red-200">
        <ul class="list-disc pl-4 space-y-0.5">
          <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="POST" id="regForm" class="space-y-4">
      <?= csrfField() ?>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Full Name</label>
        <input type="text" name="full_name" required value="<?= e($old['full_name']) ?>"
               class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Username</label>
        <input type="text" name="username" required value="<?= e($old['username']) ?>"
               class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Email <span class="text-gray-400 font-normal">(optional)</span></label>
        <input type="email" name="email" value="<?= e($old['email']) ?>"
               class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Password</label>
        <div class="relative">
          <input type="password" name="password" id="password" required minlength="8"
                 class="w-full border rounded-lg px-3 py-2.5 text-sm pr-10 bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
          <button type="button" onclick="togglePw('password','pwIcon')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
            <i class="fa-regular fa-eye" id="pwIcon"></i>
          </button>
        </div>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-600 mb-1">Confirm Password</label>
        <div class="relative">
          <input type="password" name="confirm_password" id="confirm_password" required minlength="8"
                 class="w-full border rounded-lg px-3 py-2.5 text-sm pr-10 bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
          <button type="button" onclick="togglePw('confirm_password','cpwIcon')" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
            <i class="fa-regular fa-eye" id="cpwIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" id="regBtn" class="btn btn-primary w-full justify-center py-2.5">
        <i class="fa-solid fa-user-plus"></i> Create Account
      </button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-5">
      Already have an account? <a href="login.php" class="text-brand-700 font-medium hover:underline">Login</a>
    </p>
  </div>
</div>
<script>
function togglePw(inputId, iconId) {
  const pw = document.getElementById(inputId);
  const icon = document.getElementById(iconId);
  const show = pw.type === 'password';
  pw.type = show ? 'text' : 'password';
  icon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
}
document.getElementById('regForm').addEventListener('submit', () => {
  const btn = document.getElementById('regBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Creating account...';
});
</script>
</body>
</html>
