<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
requireGuest();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $username = inputStr('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $result = attemptLogin($username, $password);
        if ($result['ok']) {
            redirect(isCitizen() ? 'citizen/dashboard.php' : 'dashboard.php');
        }
        $error = $result['message'];
    }
}

$settings = systemSettings();
$userCount = (int)db()->query("SELECT COUNT(*) c FROM users WHERE status='Active'")->fetch()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | <?= e($settings['system_name'] ?? 'Barangay Management System') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/favicon-32x32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/apple-touch-icon.png')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/tailwind.build.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="min-h-screen relative flex items-center justify-center px-4 py-10 bg-auth">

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
    <div class="flex flex-col items-center mb-6">
      <div class="w-16 h-16 rounded-full bg-white/90 ring-1 ring-white/60 flex items-center justify-center mb-3 overflow-hidden shadow-lg">
        <?php if (!empty($settings['barangay_logo'])): ?>
          <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="<?= e($settings['barangay_name'] ?? 'Barangay') ?> logo" class="w-full h-full object-cover">
        <?php else: ?>
          <i class="fa-solid fa-building-shield text-brand-600 text-2xl"></i>
        <?php endif; ?>
      </div>
      <h1 class="font-bold text-gray-800 text-lg text-center"><?= e($settings['barangay_name'] ?? 'Barangay 7 Lumang Bayan') ?></h1>
      <p class="text-xs text-gray-400">Management System</p>
    </div>

    <h2 class="text-xl font-semibold text-gray-800 mb-1">Welcome Back!</h2>
    <p class="text-sm text-gray-400 mb-6">Sign in to access your portal.</p>

    <?php // Messages queued by other pages (registration submitted, signed out after inactivity, account deactivated...) ?>
    <?php foreach (getFlashes() as $f): ?>
      <div role="status" class="mb-4 px-4 py-3 rounded-lg text-sm flex items-start gap-2 <?= $f['type'] === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' ?>">
        <i class="fa-solid <?= $f['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-info' ?> mt-0.5"></i><span><?= e($f['message']) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if ($error): ?>
      <div role="alert" class="mb-4 px-4 py-3 rounded-lg text-sm bg-red-50 text-red-700 border border-red-200"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="loginForm" class="space-y-4">
      <?= csrfField() ?>
      <div>
        <label for="username" class="block text-sm font-medium text-gray-600 mb-1">Username or Email</label>
        <input type="text" name="username" id="username" required autofocus autocomplete="username" maxlength="150" value="<?= e(inputStr('username')) ?>"
               class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
      </div>
      <div>
        <label for="password" class="block text-sm font-medium text-gray-600 mb-1">Password</label>
        <div class="relative">
          <input type="password" name="password" id="password" required autocomplete="current-password"
                 class="w-full border rounded-lg px-3 py-2.5 text-sm pr-10 bg-white/80 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:bg-white transition">
          <button type="button" onclick="togglePw()" aria-label="Show or hide password" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">
            <i class="fa-regular fa-eye" id="pwIcon"></i>
          </button>
        </div>
      </div>
      <button type="submit" id="loginBtn" class="btn btn-primary w-full justify-center py-2.5">
        <i class="fa-solid fa-right-to-bracket"></i> Login
      </button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-5">
      <?php if (PUBLIC_REGISTRATION_ENABLED): ?>
        Don't have an account? <a href="register.php" class="text-brand-700 font-medium hover:underline">Register</a>
      <?php else: ?>
        Need an account? Contact the barangay office.
      <?php endif; ?>
    </p>
    <p class="text-center text-sm text-gray-500 mt-1">
      Are you a resident? <a href="citizen/register.php" class="text-brand-700 font-medium hover:underline">Sign up for the Citizen Portal</a>
    </p>
    <p class="text-center text-sm mt-2">
      <a href="index.php" class="text-gray-400 hover:text-gray-600"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
    </p>
  </div>

  <div class="glass-card p-4 mt-4 flex items-center gap-4 justify-center">
    <i class="fa-solid fa-users text-brand-600 text-xl"></i>
    <div>
      <p class="text-lg font-bold text-gray-800"><?= number_format($userCount) ?> Registered</p>
      <p class="text-xs text-gray-400">System Users</p>
    </div>
  </div>
</div>

<script>
function togglePw() {
  const pw = document.getElementById('password');
  const icon = document.getElementById('pwIcon');
  const show = pw.type === 'password';
  pw.type = show ? 'text' : 'password';
  icon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
}
document.getElementById('loginForm').addEventListener('submit', () => {
  const btn = document.getElementById('loginBtn');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Signing in...';
});
</script>
</body>
</html>
