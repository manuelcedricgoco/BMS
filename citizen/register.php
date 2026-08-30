<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
requireGuest();

// Same public on/off switch the staff registration page already respects.
if (!PUBLIC_REGISTRATION_ENABLED) {
    require_once __DIR__ . '/../includes/registration-closed.php';
    exit;
}

const CITIZEN_REG_MAX_ATTEMPTS = 5;
const CITIZEN_REG_LOCKOUT_SECONDS = 900;

$errors = [];
$old = ['resident_code' => '', 'last_name' => '', 'birth_date' => '', 'username' => '', 'email' => ''];

$regKey = 'citizen_register|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();

    $regData = $_SESSION['reg_attempts'][$regKey] ?? null;
    if ($regData && $regData['count'] >= CITIZEN_REG_MAX_ATTEMPTS && (time() - $regData['last']) < CITIZEN_REG_LOCKOUT_SECONDS) {
        $errors[] = 'Too many attempts from this location. Please try again later.';
    }

    $old['resident_code'] = inputStr('resident_code');
    $old['last_name']     = inputStr('last_name');
    $old['birth_date']    = inputStr('birth_date');
    $old['username']      = inputStr('username');
    $old['email']         = inputStr('email');
    $password  = (string)($_POST['password'] ?? '');
    $confirm   = (string)($_POST['confirm_password'] ?? '');

    if ($old['resident_code'] === '' || $old['last_name'] === '' || $old['birth_date'] === '') {
        $errors[] = 'Resident ID, last name, and birth date are all required to verify your identity.';
    }
    if (!preg_match('/^[a-zA-Z0-9_.]{4,60}$/', $old['username'])) $errors[] = 'Username must be 4-60 characters (letters, numbers, dot, underscore).';
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    $resident = null;
    if (!$errors) {
        // Identity verification: resident code + last name + birth date must
        // all match one Active resident. This is what stands in for a
        // physical ID check in the online flow — matching on a single
        // field (e.g. just the name) would let anyone claim to be anyone.
        $stmt = db()->prepare(
            "SELECT id, first_name, last_name FROM residents
             WHERE resident_code = ? AND last_name = ? AND birth_date = ? AND resident_status = 'Active' LIMIT 1"
        );
        $stmt->execute([$old['resident_code'], $old['last_name'], $old['birth_date']]);
        $resident = $stmt->fetch();
        if (!$resident) {
            $errors[] = 'We could not verify a matching resident record. Please check your Resident ID, last name, and birth date, or visit the barangay office for assistance.';
        }
    }

    if (!$errors && $resident) {
        // A resident may only ever be linked to one account. Checking here
        // gives a clear message; the `uniq_users_resident` constraint is
        // the actual enforcement backstop against a race condition.
        $linkStmt = db()->prepare("SELECT id FROM users WHERE resident_id = ? LIMIT 1");
        $linkStmt->execute([$resident['id']]);
        if ($linkStmt->fetch()) {
            $errors[] = 'A citizen account is already linked to this resident record. If this is you, use the login page or contact the barangay office to recover access.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare("SELECT id FROM users WHERE username = ? OR (email IS NOT NULL AND email = ?)");
        $stmt->execute([$old['username'], $old['email'] ?: null]);
        if ($stmt->fetch()) {
            $errors[] = 'That username or email is already registered.';
        }
    }

    if (!$errors && $resident) {
        $roleStmt = db()->prepare("SELECT id FROM roles WHERE role_name = 'Citizen' LIMIT 1");
        $roleStmt->execute();
        $role = $roleStmt->fetch();

        if (!$role) {
            $errors[] = 'Citizen Portal registration is not available yet. Please contact the barangay office.';
        } else {
            try {
                db()->prepare(
                    "INSERT INTO users (full_name, username, email, password, role_id, resident_id, status)
                     VALUES (?,?,?,?,?,?, 'Pending')"
                )->execute([
                    trim($resident['first_name'] . ' ' . $resident['last_name']),
                    $old['username'],
                    $old['email'] ?: null,
                    password_hash($password, PASSWORD_DEFAULT),
                    (int)$role['id'],
                    (int)$resident['id'],
                ]);
                $newId = (int)db()->lastInsertId();
                auditLog('Citizen Portal', 'Registration', $newId);
                // Reuses the existing admin approval workflow — the same
                // Pending -> approve/reject actions already in modules/users.
                notifyRole(2, 'Citizen Portal', 'New citizen account pending approval',
                    trim($resident['first_name'] . ' ' . $resident['last_name']) . ' registered for portal access.',
                    'modules/users/index.php', 'fa-user-clock');

                unset($_SESSION['reg_attempts'][$regKey]);
                flash('success', 'Your account request was submitted. A barangay staff member will review and approve it before you can log in.');
                redirect(url('login.php'));
            } catch (PDOException $e) {
                $_SESSION['reg_attempts'][$regKey]['count'] = ($_SESSION['reg_attempts'][$regKey]['count'] ?? 0) + 1;
                $_SESSION['reg_attempts'][$regKey]['last'] = time();
                $errors[] = 'Could not submit your registration due to a system error. Please try again.';
            }
        }
    } elseif ($errors) {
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
<title>Citizen Portal Registration | <?= e($settings['system_name'] ?? 'Barangay Management System') ?></title>
<link rel="icon" type="image/x-icon" href="<?= e(url('assets/favicon.ico')) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= e(url('assets/css/tailwind.build.css')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="min-h-screen relative flex items-center justify-center px-4 py-10 overflow-hidden bg-auth">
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

<div class="w-full max-w-lg anim-fade-up relative z-10">
  <div class="glass-card p-8">
    <div class="flex flex-col items-center mb-6">
      <div class="w-16 h-16 rounded-full bg-white/90 ring-1 ring-white/60 flex items-center justify-center mb-3 overflow-hidden shadow-lg">
        <i class="fa-solid fa-id-card text-brand-600 text-2xl"></i>
      </div>
      <h1 class="font-bold text-gray-800 text-lg text-center">Citizen Portal Registration</h1>
      <p class="text-xs text-gray-400">Track certificate requests and more, online.</p>
    </div>

    <?php if ($errors): ?>
      <div class="mb-4 px-4 py-3 rounded-lg text-sm bg-red-50 text-red-700 border border-red-200">
        <ul class="list-disc pl-4 space-y-0.5"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <form method="POST" class="space-y-4">
      <?= csrfField() ?>
      <div class="bg-brand-50 border border-brand-100 rounded-lg p-3 space-y-3">
        <p class="text-xs font-semibold text-brand-700 uppercase tracking-wide">Step 1 · Verify your identity as a resident</p>
        <div>
          <label class="block text-sm font-medium text-gray-600 mb-1">Resident ID (e.g. RES-000123)</label>
          <input type="text" name="resident_code" value="<?= e($old['resident_code']) ?>" required
                 class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-sm font-medium text-gray-600 mb-1">Last Name</label>
            <input type="text" name="last_name" value="<?= e($old['last_name']) ?>" required
                   class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-600 mb-1">Birth Date</label>
            <input type="date" name="birth_date" value="<?= e($old['birth_date']) ?>" required
                   class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
          </div>
        </div>
        <p class="text-xs text-gray-400">Don't know your Resident ID? Check a previously issued certificate, or visit the barangay office.</p>
      </div>

      <div class="space-y-3">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Step 2 · Choose your login</p>
        <div>
          <label class="block text-sm font-medium text-gray-600 mb-1">Username</label>
          <input type="text" name="username" value="<?= e($old['username']) ?>" required
                 class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-600 mb-1">Email (optional)</label>
          <input type="email" name="email" value="<?= e($old['email']) ?>"
                 class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-sm font-medium text-gray-600 mb-1">Password</label>
            <input type="password" name="password" required
                   class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-600 mb-1">Confirm Password</label>
            <input type="password" name="confirm_password" required
                   class="w-full border rounded-lg px-3 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-full justify-center py-2.5">
        <i class="fa-solid fa-user-plus"></i> Submit Registration
      </button>
    </form>

    <p class="text-center text-sm text-gray-500 mt-5">Already have an account? <a href="<?= e(url('login.php')) ?>" class="text-brand-700 font-medium hover:underline">Log in</a></p>
    <p class="text-center text-sm mt-2"><a href="<?= e(url('index.php')) ?>" class="text-gray-400 hover:text-gray-600"><i class="fa-solid fa-arrow-left"></i> Back to Home</a></p>
  </div>
</div>
</body>
</html>
