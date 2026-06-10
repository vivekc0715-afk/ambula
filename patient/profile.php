<?php
// ============================================================
// Ambula Health — Patient: Profile
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requirePatient();

$pdo = db();
$userId = currentUserId();

// Fetch patient and user credentials
$patSt = $pdo->prepare("SELECT p.*, u.email FROM patients p JOIN users u ON p.user_id = u.id WHERE p.user_id = ?");
$patSt->execute([$userId]);
$patient = $patSt->fetch();

if (!$patient) {
    redirect(APP_URL . '/auth/logout.php');
}

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request session.';
    } else {
        $fields = [
            'age' => isset($_POST['age']) && $_POST['age'] !== '' ? (int)$_POST['age'] : null,
            'gender' => sanitize($_POST['gender'] ?? '') ?: null,
            'phone' => sanitize($_POST['phone'] ?? '') ?: null,
            'blood_group' => sanitize($_POST['blood_group'] ?? '') ?: null,
            'medical_conditions' => sanitize($_POST['medical_conditions'] ?? '') ?: null,
            'current_medications' => sanitize($_POST['current_medications'] ?? '') ?: null,
        ];

        // Basic validation
        if ($fields['age'] !== null && ($fields['age'] < 0 || $fields['age'] > 120)) {
            $errors[] = 'Please enter a valid age between 0 and 120.';
        }

        if (empty($errors)) {
            // Update patient details
            $updateSt = $pdo->prepare("
                UPDATE patients 
                SET age = ?, gender = ?, phone = ?, blood_group = ?, medical_conditions = ?, current_medications = ?
                WHERE id = ?
            ");
            $updateSt->execute([
                $fields['age'],
                $fields['gender'],
                $fields['phone'],
                $fields['blood_group'],
                $fields['medical_conditions'],
                $fields['current_medications'],
                $patient['id']
            ]);

            // Password change
            $np = $_POST['new_password'] ?? '';
            $cp = $_POST['confirm_password'] ?? '';
            if ($np) {
                if (strlen($np) < 8) {
                    $errors[] = 'Password must be at least 8 characters.';
                } elseif ($np !== $cp) {
                    $errors[] = 'Passwords do not match.';
                } else {
                    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([hashPassword($np), $userId]);
                }
            }

            if (empty($errors)) {
                $success = true;
                // Reload patient data
                $patSt->execute([$userId]);
                $patient = $patSt->fetch();
                $_SESSION['patient_name'] = $patient['full_name']; // update session if name changes (name doesn't change here, but good practice)
            }
        }
    }
}

$pageTitle   = 'My Profile';
$currentPage = 'My Profile';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">My Profile</div>
  </div>
  <div class="page-content" style="max-width:750px">
    <?php if ($success): ?>
      <div class="alert alert-success alert-auto-dismiss">✅ Profile updated successfully.</div>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
    <?php endif; ?>

    <div class="card fade-in-up">
      <div class="card-header">
        <h5><i class="bi bi-person-circle me-2"></i>Edit Patient Details</h5>
      </div>
      <div class="card-body">
        <form method="POST" data-loading>
          <?php csrfField(); ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($patient['full_name']) ?>" disabled>
              <small class="text-muted" style="font-size:11px">Contact administrator to request a name change.</small>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email Address</label>
              <input type="email" class="form-control" value="<?= htmlspecialchars($patient['email']) ?>" disabled>
            </div>
            <div class="col-md-4">
              <label class="form-label">Age</label>
              <input type="number" name="age" class="form-control" min="0" max="120" value="<?= htmlspecialchars($patient['age'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Gender</label>
              <select name="gender" class="form-select">
                <option value="">Select Gender</option>
                <option value="male" <?= ($patient['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                <option value="female" <?= ($patient['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                <option value="other" <?= ($patient['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Blood Group</label>
              <select name="blood_group" class="form-select">
                <option value="">Select Blood Group</option>
                <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
                  <option value="<?= $bg ?>" <?= ($patient['blood_group'] ?? '') === $bg ? 'selected' : '' ?>><?= $bg ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone Number</label>
              <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($patient['phone'] ?? '') ?>">
            </div>
            
            <div class="col-12">
              <label class="form-label">Medical Conditions / Allergies</label>
              <textarea name="medical_conditions" class="form-control" rows="2" placeholder="List details of any chronic illnesses, severe allergies, or prior surgeries..."><?= htmlspecialchars($patient['medical_conditions'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Current Medications</label>
              <textarea name="current_medications" class="form-control" rows="2" placeholder="List medications you are taking currently..."><?= htmlspecialchars($patient['current_medications'] ?? '') ?></textarea>
            </div>

            <!-- Password Change Section -->
            <div class="col-12"><hr style="border-color:var(--border-color)">
              <h6 style="color:var(--text-secondary)">Security: Update Password (leave blank to keep current)</h6>
            </div>
            <div class="col-md-6">
              <label class="form-label">New Password</label>
              <input type="password" name="new_password" class="form-control" placeholder="Min. 8 characters">
            </div>
            <div class="col-md-6">
              <label class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password" class="form-control" placeholder="Confirm new password">
            </div>
          </div>

          <button type="submit" class="btn btn-primary-custom px-5 mt-4">
            <i class="bi bi-check-lg me-2"></i>Save Profile Details
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
