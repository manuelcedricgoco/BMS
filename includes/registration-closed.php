<?php
declare(strict_types=1);
/** Included by register.php when PUBLIC_REGISTRATION_ENABLED is false. */
$settings = systemSettings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registration Closed | <?= e($settings['system_name'] ?? 'Barangay Management System') ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/tailwind.build.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="min-h-screen bg-gradient-to-b from-brand-900 to-brand-700 flex items-center justify-center px-4 py-10">
<div class="w-full max-w-md anim-fade-up">
  <div class="card p-8 text-center">
    <div class="w-14 h-14 mx-auto rounded-full bg-amber-50 flex items-center justify-center mb-4">
      <i class="fa-solid fa-lock text-amber-600 text-xl"></i>
    </div>
    <h2 class="text-xl font-semibold text-gray-800 mb-1">Registration Closed</h2>
    <p class="text-sm text-gray-500 mb-6">Self-service account creation is currently disabled. Please contact the barangay office if you need portal access.</p>
    <a href="login.php" class="btn btn-primary w-full justify-center py-2.5"><i class="fa-solid fa-arrow-right-to-bracket"></i> Back to Login</a>
  </div>
</div>
</body>
</html>
