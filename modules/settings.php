<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requirePermission('settings.view');
$pageTitle = 'System Settings';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePermission('settings.edit');
    csrfVerify();
    $action = inputStr('form_action', 'save_info');
    $existing = db()->query("SELECT * FROM system_settings LIMIT 1")->fetch();

    if ($action === 'remove_logo') {
        if ($existing) {
            deleteUpload($existing['barangay_logo'] ?? null);
            db()->prepare("UPDATE system_settings SET barangay_logo = NULL WHERE id = ?")->execute([$existing['id']]);
            auditLog('Settings', 'RemoveLogo');
            flash('success', 'Barangay logo removed. The default icon will be shown instead.');
        }
        redirect('settings.php');
    }

    $data = [
        'barangay_name' => inputStr('barangay_name'),
        'address' => inputStr('address') ?: null,
        'municipality_city' => inputStr('municipality_city') ?: null,
        'province' => inputStr('province') ?: null,
        'contact_number' => inputStr('contact_number') ?: null,
        'email' => inputStr('email') ?: null,
        'barangay_captain_name' => inputStr('barangay_captain_name') ?: null,
        'system_name' => inputStr('system_name'),
    ];

    if ($data['barangay_name'] === '' || $data['system_name'] === '') {
        flash('error', 'Barangay name and system name are required.');
        redirect('settings.php');
    }
    if ($data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid email address.');
        redirect('settings.php');
    }

    // Logo is optional on every save; only touch it if a new file was chosen.
    $newLogoPath = null;
    if (!empty($_FILES['barangay_logo']['name'])) {
        try {
            $newLogoPath = secureUpload($_FILES['barangay_logo'], UPLOAD_PROFILE_IMAGE_TYPES, 'logos', 2 * 1024 * 1024);
        } catch (UploadRejected $e) {
            flash('error', $e->getMessage());
            redirect('settings.php');
        }
    }

    if ($existing) {
        $sql = "UPDATE system_settings SET barangay_name=?, address=?, municipality_city=?, province=?,
                contact_number=?, email=?, barangay_captain_name=?, system_name=?" . ($newLogoPath ? ", barangay_logo=?" : "") . " WHERE id=?";
        $params = array_values($data);
        if ($newLogoPath) $params[] = $newLogoPath;
        $params[] = $existing['id'];
        db()->prepare($sql)->execute($params);
        if ($newLogoPath) deleteUpload($existing['barangay_logo'] ?? null);
    } else {
        $sql = "INSERT INTO system_settings (barangay_name, address, municipality_city, province, contact_number, email, barangay_captain_name, system_name" . ($newLogoPath ? ", barangay_logo" : "") . ")
                VALUES (?,?,?,?,?,?,?,?" . ($newLogoPath ? ",?" : "") . ")";
        $params = array_values($data);
        if ($newLogoPath) $params[] = $newLogoPath;
        db()->prepare($sql)->execute($params);
    }

    auditLog('Settings', 'Update');
    flash('success', 'System settings updated.');
    redirect('settings.php');
}

$settings = db()->query("SELECT * FROM system_settings LIMIT 1")->fetch() ?: [];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="stagger max-w-xl space-y-5">
  <div class="card p-6">
    <h2 class="font-semibold text-gray-800 mb-1">Barangay Logo</h2>
    <p class="text-xs text-gray-400 mb-4">Shown in the sidebar and throughout the system. PNG, JPG or WEBP, up to 2MB.</p>
    <div class="flex items-center gap-4">
      <div class="w-20 h-20 rounded-xl border border-gray-200 bg-gray-50 flex items-center justify-center overflow-hidden shrink-0">
        <img id="logoPreview" src="<?= !empty($settings['barangay_logo']) ? e(url($settings['barangay_logo'])) : '' ?>" alt="Barangay logo" class="w-full h-full object-cover <?= empty($settings['barangay_logo']) ? 'hidden' : '' ?>">
        <i id="logoPlaceholder" class="fa-solid fa-building-shield text-3xl text-gray-300 <?= !empty($settings['barangay_logo']) ? 'hidden' : '' ?>"></i>
      </div>
      <?php if (userHasPermission('settings.edit')): ?>
        <form method="POST" enctype="multipart/form-data" class="flex-1 flex flex-wrap items-center gap-2" id="logoUploadForm">
          <?= csrfField() ?>
          <input type="hidden" name="form_action" value="save_info">
          <?php foreach (['barangay_name','system_name','address','municipality_city','province','contact_number','email','barangay_captain_name'] as $f): ?>
            <input type="hidden" name="<?= e($f) ?>" value="<?= e($settings[$f] ?? '') ?>">
          <?php endforeach; ?>
          <label class="btn btn-secondary cursor-pointer">
            <i class="fa-solid fa-upload"></i> Choose Logo
            <input type="file" name="barangay_logo" id="logoInput" accept=".jpg,.jpeg,.png,.webp" class="hidden" onchange="previewLogo(this); this.form.submit()">
          </label>
          <?php if (!empty($settings['barangay_logo'])): ?>
            <button type="button" class="btn btn-danger" onclick="removeLogo()">
              <i class="fa-solid fa-trash"></i> Remove
            </button>
          <?php endif; ?>
        </form>
        <form method="POST" id="removeLogoForm" class="hidden">
          <?= csrfField() ?>
          <input type="hidden" name="form_action" value="remove_logo">
        </form>
      <?php else: ?>
        <p class="text-sm text-gray-400">You don't have permission to change the Barangay logo.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="card p-6">
    <h2 class="font-semibold text-gray-800 mb-4">Barangay Information</h2>
    <form method="POST" class="space-y-3">
      <?= csrfField() ?>
      <input type="hidden" name="form_action" value="save_info">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Barangay Name *</label><input required name="barangay_name" value="<?= e($settings['barangay_name'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">System Name *</label><input required name="system_name" value="<?= e($settings['system_name'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Address</label><input name="address" value="<?= e($settings['address'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div><label class="block text-xs font-medium text-gray-500 mb-1">City / Municipality</label><input name="municipality_city" value="<?= e($settings['municipality_city'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Province</label><input name="province" value="<?= e($settings['province'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Contact Number</label><input name="contact_number" value="<?= e($settings['contact_number'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Email</label><input type="email" name="email" value="<?= e($settings['email'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Barangay Captain</label><input name="barangay_captain_name" value="<?= e($settings['barangay_captain_name'] ?? '') ?>" class="w-full border rounded-lg px-3 py-2 text-sm" <?= userHasPermission('settings.edit') ? '' : 'disabled' ?>></div>
      <?php if (userHasPermission('settings.edit')): ?>
        <button type="submit" class="btn btn-primary w-full justify-center">Save Settings</button>
      <?php endif; ?>
    </form>
  </div>
</div>
<script>
function previewLogo(input) {
  if (!input.files || !input.files[0]) return;
  const img = document.getElementById('logoPreview');
  const ph = document.getElementById('logoPlaceholder');
  const reader = new FileReader();
  reader.onload = e => { img.src = e.target.result; img.classList.remove('hidden'); ph.classList.add('hidden'); };
  reader.readAsDataURL(input.files[0]);
}
function removeLogo() {
  Swal.fire({
    title: 'Remove Barangay logo?',
    text: 'The sidebar will show the default icon until a new logo is uploaded.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Remove',
    confirmButtonColor: '#dc2626',
  }).then(res => { if (res.isConfirmed) document.getElementById('removeLogoForm').submit(); });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
