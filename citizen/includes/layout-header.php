<?php
/** Expects: $pageTitle, requireCitizen() already called by the page. */
$settings = systemSettings();
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? 'Citizen Portal') ?> | <?= e($settings['barangay_name'] ?? 'Barangay') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.10.1/sweetalert2.all.min.js"></script>
<link rel="stylesheet" href="<?= e(url('assets/css/tailwind.build.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<script>
  window.APP_BASE_URL = <?= json_encode(rtrim(appBaseUrl(), '/')) ?>;
  window.CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
</script>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen">

<header class="h-16 bg-white border-b border-gray-100 flex items-center justify-between px-4 md:px-6 sticky top-0 z-20">
  <a href="<?= e(url('citizen/dashboard.php')) ?>" class="flex items-center gap-2.5 min-w-0">
    <?php if (!empty($settings['barangay_logo'])): ?>
      <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="" class="w-9 h-9 rounded-full object-cover">
    <?php else: ?>
      <i class="fa-solid fa-building-shield text-brand-600 text-2xl"></i>
    <?php endif; ?>
    <div class="leading-tight min-w-0">
      <p class="font-semibold text-gray-800 text-sm truncate"><?= e($settings['barangay_name'] ?? 'Barangay') ?></p>
      <p class="text-[11px] text-gray-400">Citizen Portal</p>
    </div>
  </a>
  <nav class="hidden md:flex items-center gap-1 text-sm font-medium">
    <a href="<?= e(url('citizen/dashboard.php')) ?>" class="px-3 py-2 rounded-lg text-gray-600 hover:bg-gray-100">Dashboard</a>
    <a href="<?= e(url('citizen/certificates.php')) ?>" class="px-3 py-2 rounded-lg text-gray-600 hover:bg-gray-100">Certificate Requests</a>
    <a href="<?= e(url('citizen/profile.php')) ?>" class="px-3 py-2 rounded-lg text-gray-600 hover:bg-gray-100">My Profile</a>
  </nav>
  <div class="flex items-center gap-3">
    <div class="hidden sm:block text-right leading-tight">
      <p class="text-sm font-medium"><?= e($user['full_name'] ?? '') ?></p>
      <p class="text-xs text-gray-400">Citizen Account</p>
    </div>
    <form method="POST" action="<?= e(url('logout.php')) ?>" id="logoutFormHeader">
      <?= csrfField() ?>
      <a href="#" onclick="return confirmLogout(event)" class="w-9 h-9 flex items-center justify-center rounded-full text-red-600 hover:bg-red-50" title="Logout"><i class="fa-solid fa-arrow-right-from-bracket"></i></a>
    </form>
  </div>
</header>

<nav class="md:hidden flex items-center gap-1 text-xs font-medium bg-white border-b border-gray-100 px-2 py-1.5 overflow-x-auto">
  <a href="<?= e(url('citizen/dashboard.php')) ?>" class="px-3 py-1.5 rounded-lg text-gray-600 hover:bg-gray-100 whitespace-nowrap">Dashboard</a>
  <a href="<?= e(url('citizen/certificates.php')) ?>" class="px-3 py-1.5 rounded-lg text-gray-600 hover:bg-gray-100 whitespace-nowrap">Certificates</a>
  <a href="<?= e(url('citizen/profile.php')) ?>" class="px-3 py-1.5 rounded-lg text-gray-600 hover:bg-gray-100 whitespace-nowrap">Profile</a>
</nav>

<main class="max-w-5xl mx-auto p-4 md:p-6">
  <?php foreach (getFlashes() as $f): ?>
    <div class="mb-4 px-4 py-3 rounded-lg text-sm flex items-start gap-2.5 <?= $f['type']==='success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
      <i class="fa-solid <?= $f['type']==='success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5"></i>
      <span><?= e($f['message']) ?></span>
    </div>
  <?php endforeach; ?>
