<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$settings = systemSettings();

$announcements = db()->query(
    "SELECT id, title, category, content, image, published_at
     FROM announcements
     WHERE status = 'Published' AND (expiration_date IS NULL OR expiration_date >= CURDATE())
     ORDER BY published_at DESC LIMIT 3"
)->fetchAll();

$events = db()->query(
    "SELECT id, title, event_date, start_time, venue, description
     FROM events
     WHERE status IN ('Upcoming','Ongoing') AND event_date >= CURDATE()
     ORDER BY event_date ASC LIMIT 3"
)->fetchAll();

$stats = [
    'residents'  => (int)db()->query("SELECT COUNT(*) c FROM residents WHERE resident_status='Active'")->fetch()['c'],
    'households' => (int)db()->query("SELECT COUNT(*) c FROM households WHERE status='Active'")->fetch()['c'],
    'puroks'     => (int)db()->query("SELECT COUNT(*) c FROM puroks WHERE status='Active'")->fetch()['c'],
    'officials'  => (int)db()->query("SELECT COUNT(*) c FROM barangay_officials WHERE status='Active'")->fetch()['c'],
    'users'      => (int)db()->query("SELECT COUNT(*) c FROM users WHERE status='Active'")->fetch()['c'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($settings['system_name'] ?? 'Barangay Management System') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/favicon-32x32.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/apple-touch-icon.png')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/tailwind.build.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="bg-white text-gray-800 antialiased">

<!-- NAV -->
<header class="sticky top-0 z-40 bg-white/90 backdrop-blur border-b">
  <div class="max-w-7xl mx-auto px-4 md:px-6 h-16 flex items-center justify-between">
    <div class="flex items-center gap-2">
      <?php if (!empty($settings['barangay_logo'])): ?>
        <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="<?= e($settings['barangay_name'] ?? 'Barangay') ?> logo" class="w-8 h-8 rounded-full object-cover">
      <?php else: ?>
        <i class="fa-solid fa-building-shield text-brand-600 text-2xl"></i>
      <?php endif; ?>
      <span class="font-bold text-brand-800"><?= e($settings['barangay_name'] ?? 'Barangay 7 Lumang Bayan') ?></span>
    </div>
    <nav class="hidden md:flex items-center gap-8 text-sm font-medium text-gray-600">
      <a href="#home" class="hover:text-brand-700">Home</a>
      <a href="#services" class="hover:text-brand-700">Services</a>
      <a href="#announcements" class="hover:text-brand-700">Announcements</a>
      <a href="#events" class="hover:text-brand-700">Events</a>
    </nav>
    <div class="hidden md:flex items-center gap-3">
      <a href="login.php" class="btn btn-primary"><i class="fa-solid fa-right-to-bracket"></i> Login to Portal</a>
    </div>
    <button id="navToggle" class="md:hidden text-xl text-gray-600"><i class="fa-solid fa-bars"></i></button>
  </div>
  <div id="mobileNav" class="hidden md:hidden border-t bg-white px-4 py-3 space-y-2 text-sm">
    <a href="#home" class="block py-1">Home</a>
    <a href="#services" class="block py-1">Services</a>
    <a href="#announcements" class="block py-1">Announcements</a>
    <a href="#events" class="block py-1">Events</a>
    <a href="login.php" class="block py-2 mt-2 btn btn-primary justify-center">Login to Portal</a>
  </div>
</header>

<!-- HERO -->
<section id="home" class="relative overflow-hidden bg-gradient-to-b from-brand-900 to-brand-700 text-white">
  <div class="max-w-7xl mx-auto px-4 md:px-6 py-20 md:py-28 grid md:grid-cols-2 gap-10 items-center">
    <div class="anim-fade-up">
      <p class="uppercase tracking-widest text-brand-200 text-xs font-semibold mb-3">Republic of the Philippines</p>
      <h1 class="text-3xl md:text-5xl font-bold leading-tight mb-4"><?= e($settings['barangay_name'] ?? 'Barangay 7 Lumang Bayan') ?></h1>
      <p class="text-brand-100 text-lg mb-2">Digital Barangay Management System</p>
      <p class="text-brand-200 mb-8">Faster. Organized. Accessible. Connected.</p>
      <div class="flex flex-wrap gap-3">
        <a href="login.php" class="btn bg-white text-brand-800 hover:bg-brand-50"><i class="fa-solid fa-right-to-bracket"></i> Login to Portal</a>
        <a href="#services" class="btn bg-brand-800/60 text-white hover:bg-brand-800"><i class="fa-solid fa-compass"></i> Explore Services</a>
      </div>
    </div>
    <div class="anim-fade-in hidden md:flex justify-center">
      <div class="w-72 h-72 rounded-full bg-white/10 flex items-center justify-center overflow-hidden">
        <?php if (!empty($settings['barangay_logo'])): ?>
          <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="<?= e($settings['barangay_name'] ?? 'Barangay') ?> logo" class="w-full h-full object-cover">
        <?php else: ?>
          <i class="fa-solid fa-building-shield text-white text-8xl"></i>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- PUBLIC STATS -->
<section class="max-w-7xl mx-auto px-4 md:px-6 -mt-10 relative z-10">
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4 stagger">
    <?php
    $cards = [
      ['fa-people-group', number_format($stats['residents']), 'Total Residents'],
      ['fa-house', number_format($stats['households']), 'Total Households'],
      ['fa-map-location-dot', number_format($stats['puroks']), 'Puroks'],
      ['fa-users', number_format($stats['users']), 'Registered System Users'],
    ];
    foreach ($cards as [$icon, $num, $label]): ?>
      <div class="card p-5 text-center">
        <i class="fa-solid <?= $icon ?> text-brand-600 text-2xl mb-2"></i>
        <p class="text-2xl font-bold text-gray-800"><?= $num ?></p>
        <p class="text-xs text-gray-500 mt-1"><?= e($label) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- SERVICES -->
<section id="services" class="max-w-7xl mx-auto px-4 md:px-6 py-20">
  <div class="text-center mb-12">
    <h2 class="text-2xl md:text-3xl font-bold text-gray-800">Barangay Services</h2>
    <p class="text-gray-500 mt-2">Everything you need, organized in one place.</p>
  </div>
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
    <?php
    $services = [
      ['fa-file-lines', 'Certificate Requests', 'Request barangay clearance, residency, indigency and more.'],
      ['fa-hand-holding-heart', 'Barangay Assistance', 'Financial, medical, food and disaster relief assistance.'],
      ['fa-bullhorn', 'Announcements', 'Stay updated with the latest barangay news.'],
      ['fa-calendar-days', 'Community Events', 'Join upcoming barangay events and activities.'],
      ['fa-shop', 'Business Registry', 'Business permit and clearance records.'],
      ['fa-house-flood-water', 'Disaster Information', 'Evacuation centers and disaster response updates.'],
      ['fa-triangle-exclamation', 'Incident Reporting', 'Report incidents within the community.'],
      ['fa-people-roof', 'Resident Records', 'Official records for residents and households.'],
    ];
    foreach ($services as [$icon, $title, $desc]): ?>
      <div class="card p-6 hover:shadow-lg hover:-translate-y-1 transition-all duration-300">
        <div class="w-11 h-11 rounded-xl bg-brand-50 text-brand-600 flex items-center justify-center mb-4">
          <i class="fa-solid <?= $icon ?>"></i>
        </div>
        <h3 class="font-semibold text-gray-800 mb-1"><?= e($title) ?></h3>
        <p class="text-sm text-gray-500"><?= e($desc) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ANNOUNCEMENTS -->
<section id="announcements" class="bg-gray-50 py-20">
  <div class="max-w-7xl mx-auto px-4 md:px-6">
    <div class="flex items-end justify-between mb-10">
      <div>
        <h2 class="text-2xl md:text-3xl font-bold text-gray-800">Latest Announcements</h2>
        <p class="text-gray-500 mt-1">Official updates from the barangay.</p>
      </div>
    </div>
    <?php if (empty($announcements)): ?>
      <div class="card p-10 text-center text-gray-400">
        <i class="fa-regular fa-folder-open text-3xl mb-3"></i>
        <p>No announcements published yet.</p>
      </div>
    <?php else: ?>
      <div class="grid md:grid-cols-3 gap-6">
        <?php foreach ($announcements as $a): ?>
          <div class="card overflow-hidden hover:shadow-lg transition-all duration-300">
            <?php if (!empty($a['image'])): ?>
              <div class="h-40 bg-brand-50">
                <img src="<?= e(url($a['image'])) ?>" alt="<?= e($a['title']) ?>" class="w-full h-full object-cover">
              </div>
            <?php else: ?>
              <div class="h-40 bg-brand-100 flex items-center justify-center text-brand-400">
                <i class="fa-regular fa-image text-3xl"></i>
              </div>
            <?php endif; ?>
            <div class="p-5">
              <p class="text-xs text-brand-600 font-semibold uppercase mb-1"><?= e($a['category'] ?? 'General') ?></p>
              <h3 class="font-semibold text-gray-800 mb-2"><?= e($a['title']) ?></h3>
              <p class="text-sm text-gray-500 line-clamp-3"><?= e(mb_strimwidth(strip_tags($a['content']), 0, 140, '...')) ?></p>
              <p class="text-xs text-gray-400 mt-3"><?= $a['published_at'] ? date('M d, Y', strtotime($a['published_at'])) : '' ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- EVENTS -->
<section id="events" class="max-w-7xl mx-auto px-4 md:px-6 py-20">
  <div class="mb-10">
    <h2 class="text-2xl md:text-3xl font-bold text-gray-800">Upcoming Events</h2>
    <p class="text-gray-500 mt-1">Join community activities and programs.</p>
  </div>
  <?php if (empty($events)): ?>
    <div class="card p-10 text-center text-gray-400">
      <i class="fa-regular fa-calendar text-3xl mb-3"></i>
      <p>No upcoming events at the moment.</p>
    </div>
  <?php else: ?>
    <div class="grid md:grid-cols-3 gap-6">
      <?php foreach ($events as $ev): ?>
        <div class="card p-5 hover:shadow-lg transition-all duration-300">
          <div class="flex items-center gap-3 mb-3">
            <div class="w-12 h-12 rounded-xl bg-brand-600 text-white flex flex-col items-center justify-center text-xs font-bold">
              <span><?= date('M', strtotime($ev['event_date'])) ?></span>
              <span class="text-base"><?= date('d', strtotime($ev['event_date'])) ?></span>
            </div>
            <div>
              <h3 class="font-semibold text-gray-800"><?= e($ev['title']) ?></h3>
              <p class="text-xs text-gray-400"><?= e($ev['venue'] ?? '') ?> <?= $ev['start_time'] ? '· ' . date('g:i A', strtotime($ev['start_time'])) : '' ?></p>
            </div>
          </div>
          <p class="text-sm text-gray-500 line-clamp-2"><?= e(mb_strimwidth(strip_tags($ev['description'] ?? ''), 0, 110, '...')) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- FOOTER -->
<footer class="bg-brand-950 bg-brand-900 text-brand-200">
  <div class="max-w-7xl mx-auto px-4 md:px-6 py-12 grid sm:grid-cols-2 md:grid-cols-4 gap-8 text-sm">
    <div>
      <div class="flex items-center gap-2 text-white font-bold mb-3">
        <?php if (!empty($settings['barangay_logo'])): ?>
          <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="" class="w-6 h-6 rounded-full object-cover">
        <?php else: ?>
          <i class="fa-solid fa-building-shield"></i>
        <?php endif; ?>
        <?= e($settings['barangay_name'] ?? '') ?>
      </div>
      <p class="text-brand-300"><?= e($settings['address'] ?? '') ?><?= !empty($settings['municipality_city']) ? ', ' . e($settings['municipality_city']) : '' ?></p>
    </div>
    <div>
      <p class="text-white font-semibold mb-3">Quick Links</p>
      <ul class="space-y-1">
        <li><a href="#services" class="hover:text-white">Services</a></li>
        <li><a href="#announcements" class="hover:text-white">Announcements</a></li>
        <li><a href="login.php" class="hover:text-white">Portal Login</a></li>
      </ul>
    </div>
    <div>
      <p class="text-white font-semibold mb-3">Contact</p>
      <p><?= e($settings['contact_number'] ?? '') ?></p>
      <p><?= e($settings['email'] ?? '') ?></p>
    </div>
    <div>
      <p class="text-white font-semibold mb-3">System</p>
      <p><?= e($settings['system_name'] ?? '') ?></p>
    </div>
  </div>
  <div class="border-t border-brand-800 text-center text-xs text-brand-400 py-4">
    &copy; <?= date('Y') ?> <?= e($settings['barangay_name'] ?? '') ?>. All rights reserved.
  </div>
</footer>

<script src="assets/js/app.js"></script>
</body>
</html>
