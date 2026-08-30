<?php
// Build a path relative to the app root (e.g. "modules/users/index.php") for active-link matching
$scriptPath = trim(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/');
$appRoot = trim(str_replace('\\', '/', dirname(__DIR__)), '/');
$appRootName = basename($appRoot);
$pos = strrpos($scriptPath, $appRootName . '/');
$current = $pos !== false ? substr($scriptPath, $pos + strlen($appRootName) + 1) : basename($scriptPath);
$settings = $settings ?? systemSettings();

function navLink(string $href, string $icon, string $label, string $current): string
{
    // $href values in $groups are app-root-relative (e.g. "modules/residents/index.php").
    // Active-state matching uses that root-relative form; the rendered href is
    // resolved to an absolute app URL via url() so it works from any page depth.
    $active = ($current === $href);
    $cls = $active
        ? 'bg-brand-700/90 text-white font-medium nav-link-active'
        : 'text-brand-100/90 hover:bg-brand-800/50 hover:text-white';
    return '<a href="' . e(url($href)) . '" data-label="' . e($label) . '" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm transition-colors duration-150 ' . $cls . '">
        <i class="fa-solid ' . e($icon) . ' w-5 text-center text-[.9em]"></i>
        <span class="nav-label truncate">' . e($label) . '</span>
    </a>';
}

// 4th element (nullable) is the permission key required to see the link.
// null means "visible to any logged-in user" (no dedicated view-permission exists for it).
$groups = [
    'DASHBOARD' => [
        ['dashboard.php', 'fa-gauge-high', 'Dashboard', null],
    ],
    'COMMUNITY MANAGEMENT' => [
        ['modules/residents/index.php', 'fa-people-group', 'Residents', 'residents.view'],
        ['modules/households/index.php', 'fa-house', 'Households', 'households.view'],
        ['modules/puroks/index.php', 'fa-map-location-dot', 'Puroks', 'puroks.view'],
        ['modules/officials/index.php', 'fa-user-tie', 'Barangay Officials', 'officials.view'],
    ],
    'SERVICES' => [
        ['modules/certificates/index.php', 'fa-file-lines', 'Certificate Requests', 'certificates.view'],
        ['modules/assistance/index.php', 'fa-hand-holding-heart', 'Assistance Records', 'assistance.view'],
    ],
    'COMMUNITY' => [
        ['modules/events/index.php', 'fa-calendar-days', 'Events', 'events.view'],
        ['modules/announcements/index.php', 'fa-bullhorn', 'Announcements', 'announcements.view'],
    ],
    'PEACE & SAFETY' => [
        ['modules/blotter/index.php', 'fa-gavel', 'Blotter Cases', 'blotter.view'],
        ['modules/incidents/index.php', 'fa-triangle-exclamation', 'Incident Reports', 'incidents.view'],
        ['modules/disasters/index.php', 'fa-house-flood-water', 'Disaster & Evacuation', 'disasters.view'],
    ],
    'ECONOMY & ASSETS' => [
        ['modules/businesses/index.php', 'fa-store', 'Businesses', 'businesses.view'],
        ['modules/facilities/index.php', 'fa-building', 'Facilities', 'facilities.view'],
    ],
    'INSIGHTS' => [
        ['modules/reports/index.php', 'fa-chart-column', 'Reports & Analytics', 'reports.view'],
    ],
    'SYSTEM' => [
        ['modules/users/index.php', 'fa-users-gear', 'Users', 'users.view'],
        ['modules/roles/index.php', 'fa-user-shield', 'Roles', 'roles.view'],
        ['modules/login-activity.php', 'fa-right-to-bracket', 'Login Activity', 'auditlogs.view'],
        ['modules/audit-logs.php', 'fa-clipboard-list', 'Audit Logs', 'auditlogs.view'],
        ['modules/settings.php', 'fa-gear', 'System Settings', 'settings.view'],
    ],
];

// Drop links the current user isn't permitted to see, and drop any group left empty.
foreach ($groups as $label => $links) {
    $groups[$label] = array_filter($links, fn($l) => $l[3] === null || userHasPermission($l[3]));
    if (empty($groups[$label])) unset($groups[$label]);
}
?>
<div id="sidebarOverlay" class="fixed inset-0 bg-black/50 backdrop-blur-[1px] z-30 hidden md:hidden transition-opacity"></div>
<aside id="sidebar" class="fixed md:static z-40 h-full w-64 bg-brand-900 text-white flex flex-col shadow-xl md:shadow-none transition-transform duration-300 ease-out -translate-x-full md:translate-x-0">
  <script>
    // Every sidebar link click is a full page reload, so the collapsed/expanded
    // state (a JS-only class on #sidebar) was never actually persisted anywhere —
    // the server always re-renders the sidebar expanded, which is why collapse
    // mode looked like it "expanded itself" on every click even though only the
    // collapse button should trigger that. Applying the saved state here, inline,
    // right as the parser reaches this element (rather than waiting for
    // DOMContentLoaded in app.js), also avoids a visible flash of the expanded
    // sidebar before it snaps back to collapsed.
    (function () {
      try {
        if (localStorage.getItem('sidebarCollapsed') === '1') {
          document.getElementById('sidebar').classList.add('collapsed');
        }
      } catch (e) {}
    })();
  </script>
  <div class="min-h-16 flex items-center gap-3 px-4 py-3 border-b border-white/10 shrink-0">
    <div class="w-9 h-9 rounded-full bg-white/10 flex items-center justify-center overflow-hidden shrink-0 ring-1 ring-white/10">
      <?php if (!empty($settings['barangay_logo'])): ?>
        <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="<?= e($settings['barangay_name'] ?? 'Barangay') ?> logo" class="w-full h-full object-cover">
      <?php else: ?>
        <i class="fa-solid fa-building-shield text-brand-200"></i>
      <?php endif; ?>
    </div>
    <div class="nav-label leading-tight min-w-0">
      <p class="font-semibold text-sm leading-snug break-words"><?= e($settings['barangay_name'] ?? 'Barangay') ?></p>
      <p class="text-[11px] text-brand-300/90 truncate">Management System</p>
    </div>
    <button id="sidebarClose" class="ml-auto md:hidden w-8 h-8 flex items-center justify-center rounded-lg text-brand-200 hover:bg-white/10"><i class="fa-solid fa-xmark"></i></button>
  </div>

  <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-6">
    <?php foreach ($groups as $label => $links): ?>
      <div>
        <p class="nav-label text-[10.5px] tracking-widest text-brand-400/80 font-bold px-3 mb-1.5"><?= e($label) ?></p>
        <div class="space-y-0.5">
          <?php foreach ($links as [$href, $icon, $text]) echo navLink($href, $icon, $text, $current); // 4th (permission) element already filtered above ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div>
      <p class="nav-label text-[10.5px] tracking-widest text-brand-400/80 font-bold px-3 mb-1.5">ACCOUNT</p>
      <div class="space-y-0.5">
        <?= navLink('profile.php', 'fa-id-badge', 'My Profile', $current) ?>
        <form method="POST" action="<?= e(url('logout.php')) ?>" id="logoutForm">
          <?= csrfField() ?>
          <a href="#" onclick="return confirmLogout(event)" data-label="Logout" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-brand-100/90 hover:bg-red-700/50 hover:text-white transition-colors duration-150">
            <i class="fa-solid fa-arrow-right-from-bracket w-5 text-center text-[.9em]"></i>
            <span class="nav-label">Logout</span>
          </a>
        </form>
      </div>
    </div>
  </nav>
</aside>
