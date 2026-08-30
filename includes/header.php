<?php
/** Expects: $pageTitle, requireLogin() already called by the page */
$settings = systemSettings();
$user = currentUser();
// Only true on the single page load right after a successful login — every
// other navigation (clicking a sidebar link, submitting a form, etc.) is a
// full page reload too, but shouldn't re-show the "entering your portal"
// animation, so the flag is consumed (read + cleared) here, once.
$showEntryLoader = !empty($_SESSION['show_entry_loader']);
unset($_SESSION['show_entry_loader']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? 'Portal') ?> | <?= e($settings['barangay_name'] ?? 'Barangay') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/favicon-32x32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/apple-touch-icon.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/sweetalert2/11.10.1/sweetalert2.all.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<link rel="stylesheet" href="<?= e(url('assets/css/tailwind.build.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
<script>
  window.APP_BASE_URL = <?= json_encode(rtrim(appBaseUrl(), '/')) ?>;
  window.CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
</script>
</head>
<body class="bg-gray-50 text-gray-800">
<?php if ($showEntryLoader): ?>
<div id="global-loader" class="fixed inset-0 z-[999] bg-white flex flex-col items-center justify-center gap-3 transition-opacity duration-300">
  <?php if (!empty($settings['barangay_logo'])): ?>
    <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="" class="w-16 h-16 rounded-full object-cover animate-pulse">
  <?php else: ?>
    <i class="fa-solid fa-building-shield text-brand-600 text-5xl animate-pulse"></i>
  <?php endif; ?>
  <p class="text-brand-800 font-semibold"><?= e($settings['barangay_name'] ?? 'Barangay') ?></p>
  <p class="text-gray-400 text-sm">Loading your portal...</p>
</div>
<?php endif; ?>

<div class="flex h-screen overflow-hidden">
  <?php include __DIR__ . '/sidebar.php'; ?>

  <div class="flex-1 flex flex-col min-w-0">
    <header class="h-16 bg-white/90 backdrop-blur border-b border-gray-100 flex items-center justify-between px-4 md:px-6 shrink-0 sticky top-0 z-20<?= $showEntryLoader ? ' anim-fade-down' : '' ?>">
      <div class="flex items-center gap-2 min-w-0">
        <button id="sidebarToggle" aria-label="Open menu" class="md:hidden w-9 h-9 flex items-center justify-center text-gray-500 hover:bg-gray-100 rounded-lg text-lg"><i class="fa-solid fa-bars"></i></button>
        <button id="sidebarCollapse" aria-label="Toggle sidebar" class="hidden md:flex w-9 h-9 items-center justify-center text-gray-400 hover:text-brand-700 hover:bg-gray-100 rounded-lg text-base"><i class="fa-solid fa-bars-staggered"></i></button>
        <h1 class="font-semibold text-gray-800 text-base md:text-lg truncate ml-1 hidden lg:block"><?= e($pageTitle ?? '') ?></h1>
      </div>
      <div class="flex-1 max-w-md mx-2 hidden sm:block relative" id="globalSearchWrap">
        <form action="<?= e(url('modules/search.php')) ?>" method="GET">
          <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
          <input type="text" name="q" id="globalSearchInput" autocomplete="off" placeholder="Search anything..."
                 class="w-full bg-gray-100 border border-transparent focus:bg-white focus:border-brand-300 rounded-lg pl-9 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-100 transition-colors">
        </form>
        <div id="globalSearchResults" class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-xl shadow-popover border border-gray-100 z-[70] max-h-[70vh] overflow-y-auto"></div>
      </div>
      <div class="flex items-center gap-1.5 md:gap-3 shrink-0">
        <div class="relative" id="notifWrap">
          <button id="notifBtn" type="button" aria-label="Notifications" class="relative text-gray-500 hover:text-brand-700 w-9 h-9 flex items-center justify-center rounded-full hover:bg-gray-100 transition-colors">
            <i class="fa-regular fa-bell text-lg"></i>
            <span id="notifBadge" class="hidden absolute top-1 right-1 min-w-[16px] h-4 px-1 rounded-full bg-red-500 text-white text-[10px] leading-4 text-center font-semibold ring-2 ring-white"></span>
          </button>
          <div id="notifPanel" class="hidden fixed sm:absolute inset-x-2 top-16 sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 w-auto sm:w-80 bg-white rounded-xl shadow-popover border border-gray-100 z-[60] anim-fade-down overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
              <p class="font-semibold text-sm text-gray-700">Notifications</p>
              <button id="notifMarkAll" type="button" class="text-xs font-medium text-brand-600 hover:text-brand-800">Mark all read</button>
            </div>
            <div id="notifList" class="max-h-80 overflow-y-auto divide-y divide-gray-50">
              <div class="px-4 py-8 text-center text-sm text-gray-400"><i class="fa-solid fa-spinner fa-spin"></i> Loading...</div>
            </div>
          </div>
        </div>
        <div class="relative" id="profileWrap">
          <button id="profileBtn" type="button" class="flex items-center gap-2 rounded-lg hover:bg-gray-100 px-1.5 py-1 transition-colors">
            <?php if (!empty($user['profile_image'])): ?>
              <img src="<?= e(url($user['profile_image'])) ?>" alt="" class="w-9 h-9 rounded-full object-cover border border-gray-200">
            <?php else: ?>
              <div class="w-9 h-9 rounded-full bg-brand-600 text-white flex items-center justify-center font-semibold shrink-0">
                <?= e(strtoupper(substr($user['full_name'] ?? 'U', 0, 1))) ?>
              </div>
            <?php endif; ?>
            <div class="hidden sm:block leading-tight text-left">
              <p class="text-sm font-medium whitespace-nowrap"><?= e($user['full_name'] ?? '') ?></p>
              <p class="text-xs text-gray-400 truncate"><?= e($user['role_name'] ?? '') ?></p>
            </div>
            <i class="fa-solid fa-chevron-down text-[10px] text-gray-400 hidden sm:inline"></i>
          </button>
          <div id="profilePanel" class="hidden absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-popover border border-gray-100 z-[60] anim-fade-down overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100">
              <p class="text-sm font-medium text-gray-800 leading-snug break-words"><?= e($user['full_name'] ?? '') ?></p>
              <p class="text-xs text-gray-400 truncate"><?= e($user['role_name'] ?? '') ?></p>
            </div>
            <a href="<?= e(url('profile.php')) ?>" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50"><i class="fa-regular fa-id-badge w-4 text-center text-gray-400"></i> View Profile</a>
            <a href="<?= e(url('profile.php')) ?>" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50"><i class="fa-regular fa-pen-to-square w-4 text-center text-gray-400"></i> Edit Profile</a>
            <a href="<?= e(url('profile.php')) ?>#password" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50"><i class="fa-solid fa-key w-4 text-center text-gray-400"></i> Change Password</a>
            <div class="border-t border-gray-100"></div>
            <form method="POST" action="<?= e(url('logout.php')) ?>" id="logoutFormHeader">
              <?= csrfField() ?>
              <a href="#" onclick="return confirmLogout(event)" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50"><i class="fa-solid fa-arrow-right-from-bracket w-4 text-center"></i> Logout</a>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main class="flex-1 overflow-y-auto p-4 md:p-6">
      <?php foreach (getFlashes() as $f): ?>
        <div class="mb-4 px-4 py-3 rounded-lg text-sm flex items-start gap-2.5 anim-fade-down <?= $f['type']==='success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
          <i class="fa-solid <?= $f['type']==='success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5"></i>
          <span><?= e($f['message']) ?></span>
        </div>
      <?php endforeach; ?>
