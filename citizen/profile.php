<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requireCitizen();

$residentId = currentCitizenResidentId();
if (!$residentId) {
    flash('error', 'Your account is not linked to a resident record. Please contact the barangay office.');
    redirect(url('citizen/dashboard.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    // Controlled update: a citizen may only ever change their own contact
    // details, never identity fields (name, birth date, classifications,
    // etc.) or which resident/household they're linked to.
    $mobile = inputStr('mobile_number');
    $email = inputStr('email');
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
        flash('error', 'Please enter a valid email address.');
    } elseif ($mobile !== '' && !isValidPhone($mobile)) {
        flash('error', 'Please enter a valid mobile number (digits, spaces, +, - only).');
    } else {
        db()->prepare("UPDATE residents SET mobile_number = ?, email = ? WHERE id = ?")
            ->execute([$mobile ?: null, $email ?: null, $residentId]);
        auditLog('Citizen Portal', 'Update Contact Info', $residentId);
        flash('success', 'Your contact information was updated.');
    }
    redirect(url('citizen/profile.php'));
}

$stmt = db()->prepare(
    "SELECT r.*, p.purok_name, h.household_number FROM residents r
     LEFT JOIN puroks p ON p.id = r.purok_id
     LEFT JOIN households h ON h.id = r.household_id
     WHERE r.id = ?"
);
$stmt->execute([$residentId]);
$resident = $stmt->fetch();
if (!$resident) { flash('error', 'Resident record not found.'); redirect(url('citizen/dashboard.php')); }

$age = (new DateTime($resident['birth_date']))->diff(new DateTime())->y;
$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/layout-header.php';
?>
<div class="space-y-6">
  <div class="card p-6 flex flex-col sm:flex-row gap-5 items-start sm:items-center">
    <div class="w-16 h-16 rounded-full bg-brand-600 text-white flex items-center justify-center text-xl font-bold shrink-0">
      <?= e(strtoupper(substr($resident['first_name'],0,1) . substr($resident['last_name'],0,1))) ?>
    </div>
    <div>
      <h2 class="text-lg font-bold text-gray-800"><?= e($resident['first_name'].' '.$resident['middle_name'].' '.$resident['last_name']) ?></h2>
      <p class="text-sm text-gray-400"><?= e($resident['resident_code']) ?> · <?= $age ?> years old · <?= e($resident['gender']) ?></p>
      <div class="flex flex-wrap gap-2 mt-2">
        <?php if ($resident['senior_citizen_status']): ?><span class="badge bg-amber-100 text-amber-700">Senior Citizen</span><?php endif; ?>
        <?php if ($resident['pwd_status']): ?><span class="badge bg-blue-100 text-blue-700">PWD</span><?php endif; ?>
        <?php if ($resident['solo_parent_status']): ?><span class="badge bg-purple-100 text-purple-700">Solo Parent</span><?php endif; ?>
        <?php if ($resident['four_ps_status']): ?><span class="badge bg-emerald-100 text-emerald-700">4Ps</span><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Personal Information</h3>
      <dl class="text-sm space-y-2">
        <div class="flex justify-between"><dt class="text-gray-400">Birth Date</dt><dd><?= date('M d, Y', strtotime($resident['birth_date'])) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Civil Status</dt><dd><?= e($resident['civil_status']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Occupation</dt><dd><?= e($resident['occupation'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Voter Status</dt><dd><?= e($resident['voter_status']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Purok</dt><dd><?= e($resident['purok_name'] ?: '—') ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-400">Household</dt><dd><?= e($resident['household_number'] ?: '—') ?></dd></div>
      </dl>
      <p class="text-xs text-gray-400 mt-4"><i class="fa-solid fa-lock mr-1"></i> To correct any of the above, please visit the barangay office.</p>
    </div>

    <div class="card p-5">
      <h3 class="font-semibold text-gray-700 mb-3">Contact Information</h3>
      <p class="text-xs text-gray-400 mb-3">You can keep this up to date yourself.</p>
      <form method="POST" class="space-y-3">
        <?= csrfField() ?>
        <div>
          <label class="block text-sm font-medium text-gray-600 mb-1">Mobile Number</label>
          <input type="tel" name="mobile_number" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($resident['mobile_number'] ?? '') ?>"
                 class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-600 mb-1">Email</label>
          <input type="email" name="email" value="<?= e($resident['email'] ?? '') ?>"
                 class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
        </div>
        <button type="submit" class="btn btn-primary py-2 px-4"><i class="fa-solid fa-floppy-disk"></i> Save Changes</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/layout-footer.php'; ?>
