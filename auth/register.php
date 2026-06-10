<?php
// ============================================================
// Ambula Health — Patient Registration
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireGuest();

$errors = [];
$data   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {
        $data = [
            'full_name' => trim($_POST['full_name'] ?? ''),
            'email'     => trim($_POST['email'] ?? ''),
            'password'  => $_POST['password'] ?? '',
            'confirm'   => $_POST['confirm_password'] ?? '',
        ];

        if (!$data['full_name'])                        $errors[] = 'Full name is required.';
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
        if (strlen($data['password']) < 8)              $errors[] = 'Password must be at least 8 characters.';
        if ($data['password'] !== $data['confirm'])     $errors[] = 'Passwords do not match.';

        if (empty($errors)) {
            // Check duplicate
            $stmt = db()->prepare("SELECT id FROM users WHERE email=?");
            $stmt->execute([$data['email']]);
            if ($stmt->fetch()) {
                $errors[] = 'An account with this email already exists.';
            } else {
                // Create user
                $hash = hashPassword($data['password']);
                $pdo  = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare("INSERT INTO users (email,password_hash,role,is_verified,first_login) VALUES (?,?,'patient',0,0)")->execute([$data['email'], $hash]);
                    $userId = (int)$pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO patients (user_id,full_name) VALUES (?,?)")->execute([$userId, $data['full_name']]);

                    // Send OTP
                    $otp = generateOTP();
                    storeOTP($userId, $otp, 'registration');
                    sendOTPEmail($data['email'], $data['full_name'], $otp, 'registration');

                    $pdo->commit();
                    auditLog($userId, 'Patient registered');

                    $_SESSION['pending_user_id'] = $userId;
                    $_SESSION['pending_email']   = $data['email'];
                    $_SESSION['pending_name']    = $data['full_name'];
                    redirect(APP_URL . '/auth/verify_otp.php?purpose=registration');
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $errors[] = 'Registration failed. Please try again.';
                    error_log($e->getMessage());
                }
            }
        }
    }
}

$pageTitle = 'Patient Registration';
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card fade-in-up" style="max-width:500px">
    <div class="auth-logo">
      <div class="logo-icon">🙋</div>
      <h1>Create Account</h1>
      <p>Register as a new patient</p>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
          <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="POST" data-loading>
      <?php csrfField(); ?>

      <div class="mb-3">
        <label for="full_name" class="form-label">Full Name</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-person"></i></span>
          <input type="text" id="full_name" name="full_name" class="form-control" placeholder="Your full name"
                 value="<?= htmlspecialchars($data['full_name'] ?? '') ?>" required autofocus>
        </div>
      </div>

      <div class="mb-3">
        <label for="email" class="form-label">Email Address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com"
                 value="<?= htmlspecialchars($data['email'] ?? '') ?>" required>
        </div>
      </div>

      <div class="mb-3">
        <label for="password" class="form-label">Password <span style="color:var(--text-muted);font-size:11px">(min. 8 characters)</span></label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required minlength="8">
        </div>
      </div>

      <div class="mb-4">
        <label for="confirm_password" class="form-label">Confirm Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-shield-check"></i></span>
          <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat password" required>
        </div>
      </div>

      <button type="submit" class="btn btn-success-custom w-100 py-3 mb-3">
        <i class="bi bi-person-plus me-2"></i>Create Account & Verify Email
      </button>

      <p class="text-center mb-0" style="font-size:13px;color:var(--text-muted)">
        Already have an account? <a href="<?= APP_URL ?>/auth/login.php">Sign in</a>
      </p>
    </form>

    <div class="mt-3 p-3 rounded" style="background:rgba(6,182,212,.08);border:1px solid rgba(6,182,212,.2);font-size:12px;color:#7dd3fc">
      <i class="bi bi-info-circle me-1"></i>
      An OTP will be sent to your email to verify your account. OTPs expire in 10 minutes.
      <?php if (!MAIL_USE_SMTP): ?>
        <br><strong>Dev mode:</strong> OTP is saved to <code>logs/email_log.txt</code>.
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
