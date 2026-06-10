<?php
// ============================================================
// Ambula Health — Doctor: Profile
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireDoctor();

$pdo    = db();
$userId = currentUserId();
$docSt  = $pdo->prepare("SELECT d.*, u.email FROM doctors d JOIN users u ON d.user_id=u.id WHERE d.user_id=?");
$docSt->execute([$userId]);
$doctor = $docSt->fetch();
if (!$doctor) redirect(APP_URL . '/auth/logout.php');

$errors = []; $success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { $errors[] = 'Invalid request.'; }
    else {
        $fields = [
            'location'         => trim($_POST['location'] ?? ''),
            'phone'            => trim($_POST['phone'] ?? ''),
            'bio'              => trim($_POST['bio'] ?? ''),
            'experience_years' => (int)($_POST['experience_years'] ?? 0),
            'consultation_fee' => (float)($_POST['consultation_fee'] ?? 0),
        ];
        $pdo->prepare("UPDATE doctors SET location=?,phone=?,bio=?,experience_years=?,consultation_fee=? WHERE id=?")
            ->execute([$fields['location'],$fields['phone'],$fields['bio'],$fields['experience_years'],$fields['consultation_fee'],$doctor['id']]);

        // Password change
        $np = $_POST['new_password'] ?? '';
        $cp = $_POST['confirm_password'] ?? '';
        if ($np) {
            if (strlen($np) < 8) { $errors[] = 'Password must be at least 8 characters.'; }
            elseif ($np !== $cp) { $errors[] = 'Passwords do not match.'; }
            else {
                $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([hashPassword($np), $userId]);
            }
        }
        if (empty($errors)) { $success = true; $docSt->execute([$userId]); $doctor = $docSt->fetch(); }
    }
}

$pageTitle   = 'My Profile';
$currentPage = 'My Profile';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">My Profile</div>
  </div>
  <div class="page-content" style="max-width:720px">
    <?php if ($success): ?><div class="alert alert-success alert-auto-dismiss">✅ Profile updated successfully.</div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><?= implode('<br>', array_map('htmlspecialchars',$errors)) ?></div><?php endif; ?>
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-person-circle me-2"></i>Doctor Profile</h5></div>
      <div class="card-body">
        <form method="POST" data-loading>
          <?php csrfField(); ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name</label>
              <input type="text" class="form-control" value="Dr. <?= htmlspecialchars($doctor['full_name']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" class="form-control" value="<?= htmlspecialchars($doctor['email']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label">Specialization</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($doctor['specialization']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label">Location / Clinic</label>
              <input type="text" name="location" class="form-control" value="<?= htmlspecialchars($doctor['location']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone</label>
              <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($doctor['phone']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Experience (Years)</label>
              <input type="number" name="experience_years" class="form-control" min="0" value="<?= htmlspecialchars($doctor['experience_years']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Consultation Fee (₹)</label>
              <input type="number" name="consultation_fee" class="form-control" min="0" step="0.01" value="<?= htmlspecialchars($doctor['consultation_fee']) ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Bio</label>
              <textarea name="bio" class="form-control" rows="3"><?= htmlspecialchars($doctor['bio']) ?></textarea>
            </div>
            <div class="col-12"><hr style="border-color:var(--border-color)">
              <h6 style="color:var(--text-secondary)">Change Password (leave blank to keep current)</h6>
            </div>
            <div class="col-md-6">
              <label class="form-label">New Password</label>
              <input type="password" name="new_password" class="form-control" placeholder="Min. 8 characters">
            </div>
            <div class="col-md-6">
              <label class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password" class="form-control" placeholder="Repeat password">
            </div>
          </div>
          <button type="submit" class="btn btn-primary-custom px-5 mt-4">
            <i class="bi bi-check-lg me-2"></i>Save Profile
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
