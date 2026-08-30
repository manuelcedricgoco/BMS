<?php
$pageTitle = 'Access Denied';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card p-10 text-center max-w-lg mx-auto anim-fade-up">
  <i class="fa-solid fa-lock text-red-400 text-4xl mb-4"></i>
  <h2 class="text-lg font-semibold text-gray-800 mb-2">Access Denied</h2>
  <p class="text-sm text-gray-500 mb-4">You don't have permission to view this page. If you believe this is a mistake, contact your administrator.</p>
  <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-primary">Back to Dashboard</a>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
