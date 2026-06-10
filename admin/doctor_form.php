<?php
// ============================================================
// Ambula Health — Admin: Create / Edit Doctor
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo    = db();
$editId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;
$isEdit = $editId !== null;
$errors = [];
$doc    = [];

// Load existing doctor for edit
if ($isEdit) {
    $stmt = $pdo->prepare("SELECT d.*, u.email FROM doctors d JOIN users u ON d.user_id=u.id WHERE d.id=?");
    $stmt->execute([$editId]);
    $doc = $stmt->fetch();
    if (!$doc) redirectWithFlash(APP_URL . '/admin/doctors.php', 'danger', 'Doctor not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { $errors[] = 'Invalid request.'; }
    else {
        $fields = [
            'full_name'        => trim($_POST['full_name'] ?? ''),
            'email'            => trim($_POST['email'] ?? ''),
            'specialization'   => trim($_POST['specialization'] ?? ''),
            'location'         => trim($_POST['location'] ?? ''),
            'phone'            => trim($_POST['phone'] ?? ''),
            'bio'              => trim($_POST['bio'] ?? ''),
            'experience_years' => (int)($_POST['experience_years'] ?? 0),
            'consultation_fee' => (float)($_POST['consultation_fee'] ?? 0),
        ];

        if (!$fields['full_name'])  $errors[] = 'Full name is required.';
        if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email required.';
        if (!$fields['specialization']) $errors[] = 'Specialization is required.';

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                if ($isEdit) {
                    // Check email conflict
                    $chk = $pdo->prepare("SELECT id FROM users WHERE email=? AND id!=?");
                    $chk->execute([$fields['email'], $doc['user_id']]);
                    if ($chk->fetch()) { $errors[] = 'Email already in use.'; $pdo->rollBack(); }
                    else {
                        $pdo->prepare("UPDATE users SET email=? WHERE id=?")->execute([$fields['email'], $doc['user_id']]);
                        $pdo->prepare("UPDATE doctors SET full_name=?,specialization=?,location=?,phone=?,bio=?,experience_years=?,consultation_fee=? WHERE id=?")
                            ->execute([$fields['full_name'],$fields['specialization'],$fields['location'],$fields['phone'],$fields['bio'],$fields['experience_years'],$fields['consultation_fee'],$editId]);
                        $pdo->commit();
                        auditLog(currentUserId(), "Updated doctor id=$editId");
                        redirectWithFlash(APP_URL . '/admin/doctors.php', 'success', 'Doctor updated successfully.');
                    }
                } else {
                    // Check email conflict
                    $chk = $pdo->prepare("SELECT id FROM users WHERE email=?");
                    $chk->execute([$fields['email']]);
                    if ($chk->fetch()) { $errors[] = 'Email already in use.'; $pdo->rollBack(); }
                    else {
                        $rawPass = generateRandomPassword();
                        $hash    = hashPassword($rawPass);
                        $pdo->prepare("INSERT INTO users (email,password_hash,role,is_verified,first_login) VALUES (?,?,'doctor',1,1)")
                            ->execute([$fields['email'], $hash]);
                        $userId = (int)$pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO doctors (user_id,full_name,specialization,location,phone,bio,experience_years,consultation_fee,created_by) VALUES (?,?,?,?,?,?,?,?,?)")
                            ->execute([$userId,$fields['full_name'],$fields['specialization'],$fields['location'],$fields['phone'],$fields['bio'],$fields['experience_years'],$fields['consultation_fee'],currentUserId()]);
                        $pdo->commit();

                        // Send credentials email
                        $html = "
                        <h2>Welcome to Ambula Health, Dr. {$fields['full_name']}!</h2>
                        <p>Your doctor account has been created. Use these credentials to log in:</p>
                        <p><strong>Email:</strong> {$fields['email']}<br>
                        <strong>Password:</strong> $rawPass</p>
                        <p>You will be asked to verify your email with an OTP on first login.</p>
                        <p><a href='".APP_URL."/auth/login.php'>Login to Ambula Health →</a></p>";
                        sendEmail($fields['email'], 'Dr. '.$fields['full_name'], APP_NAME.' — Your Account Credentials', $html);

                        auditLog(currentUserId(), "Created doctor user_id=$userId name={$fields['full_name']}");
                        redirectWithFlash(APP_URL . '/admin/doctors.php', 'success', "Dr. {$fields['full_name']} created. Credentials sent to {$fields['email']}.");
                    }
                }
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Populate form from POST or existing record
$f = [
    'full_name'        => $_POST['full_name']        ?? ($doc['full_name'] ?? ''),
    'email'            => $_POST['email']            ?? ($doc['email'] ?? ''),
    'specialization'   => $_POST['specialization']   ?? ($doc['specialization'] ?? ''),
    'location'         => $_POST['location']         ?? ($doc['location'] ?? ''),
    'phone'            => $_POST['phone']            ?? ($doc['phone'] ?? ''),
    'bio'              => $_POST['bio']              ?? ($doc['bio'] ?? ''),
    'experience_years' => $_POST['experience_years'] ?? ($doc['experience_years'] ?? ''),
    'consultation_fee' => $_POST['consultation_fee'] ?? ($doc['consultation_fee'] ?? ''),
];

$specs = ['General Physician','Cardiologist','Dermatologist','Orthopedic','Neurologist','Pediatrician','Gynecologist','ENT Specialist','Ophthalmologist','Psychiatrist','Dentist','Radiologist','Urologist','Oncologist','Endocrinologist','Pulmonologist','Gastroenterologist','Nephrologist','Rheumatologist','Other'];

$pageTitle   = $isEdit ? 'Edit Doctor' : 'Add Doctor';
$currentPage = 'Doctors';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title"><?= $isEdit ? 'Edit Doctor' : 'Add New Doctor' ?></div>
  </div>
  <div class="page-content" style="max-width:760px">
    <?php if ($errors): ?>
      <div class="alert alert-danger mb-4">
        <ul class="mb-0 ps-3"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <?php if (!$isEdit): ?>
    <div class="alert alert-info mb-4">
      <i class="bi bi-info-circle me-2"></i>
      A secure password will be auto-generated and emailed to the doctor. They must verify OTP on first login.
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header"><h5><i class="bi bi-person-badge me-2"></i><?= $isEdit ? 'Edit' : 'New' ?> Doctor Account</h5></div>
      <div class="card-body">
        <form method="POST" data-loading>
          <?php csrfField(); ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name *</label>
              <input type="text" name="full_name" class="form-control" placeholder="Dr. Full Name" value="<?= htmlspecialchars($f['full_name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Email Address *</label>
              <input type="email" name="email" class="form-control" placeholder="doctor@example.com" value="<?= htmlspecialchars($f['email']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Specialization *</label>
              <select name="specialization" class="form-select" required>
                <option value="">— Select Specialization —</option>
                <?php foreach ($specs as $sp): ?>
                  <option value="<?= $sp ?>" <?= $f['specialization']===$sp?'selected':'' ?>><?= $sp ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Location / Clinic</label>
              <input type="text" name="location" class="form-control" placeholder="City or Clinic name" value="<?= htmlspecialchars($f['location']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone Number</label>
              <input type="tel" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX" value="<?= htmlspecialchars($f['phone']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Experience (Years)</label>
              <input type="number" name="experience_years" class="form-control" min="0" max="60" value="<?= htmlspecialchars($f['experience_years']) ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Consultation Fee (₹)</label>
              <input type="number" name="consultation_fee" class="form-control" min="0" step="0.01" value="<?= htmlspecialchars($f['consultation_fee']) ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Bio / About</label>
              <textarea name="bio" class="form-control" rows="3" placeholder="Brief professional background…"><?= htmlspecialchars($f['bio']) ?></textarea>
            </div>
          </div>

          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary-custom px-4">
              <i class="bi bi-<?= $isEdit?'check-lg':'person-plus' ?> me-2"></i><?= $isEdit ? 'Update Doctor' : 'Create Doctor & Send Credentials' ?>
            </button>
            <a href="<?= APP_URL ?>/admin/doctors.php" class="btn btn-outline-custom px-4">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
