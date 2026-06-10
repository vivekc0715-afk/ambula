<?php
// ============================================================
// Ambula Health — Forgot Password
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireGuest();

$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $email = trim($_POST['email'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $stmt = db()->prepare("SELECT id, email FROM users WHERE email=? AND is_active=1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // Always show success to prevent email enumeration
            $message = 'If that email exists in our system, a password reset OTP has been sent.';

            if ($user) {
                $otp = generateOTP();
                storeOTP($user['id'], $otp, 'password_reset');
                $html = "Your password reset OTP is: <strong>$otp</strong>. Expires in 10 minutes.";
                sendEmail($email, $email, APP_NAME . ' — Password Reset OTP', $html);
                $_SESSION['reset_user_id'] = $user['id'];
                $_SESSION['reset_email']   = $email;
            }
        }
    }
}

// Handle OTP + new password step
$step2 = isset($_SESSION['reset_user_id']);
$resetError = '';
$resetDone  = false;

if ($step2 && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $resetError = 'Invalid request.';
    } else {
        $digits = array_map('trim', $_POST['digit'] ?? []);
        $otp    = implode('', $digits);
        $np     = $_POST['new_password'] ?? '';
        $cp     = $_POST['confirm_password'] ?? '';

        if (strlen($otp) < OTP_LENGTH)  $resetError = 'Enter the full OTP.';
        elseif (strlen($np) < 8)        $resetError = 'Password must be at least 8 characters.';
        elseif ($np !== $cp)            $resetError = 'Passwords do not match.';
        elseif (!verifyOTP($_SESSION['reset_user_id'], $otp, 'password_reset')) {
            $resetError = 'Invalid or expired OTP.';
        } else {
            db()->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([hashPassword($np), $_SESSION['reset_user_id']]);
            auditLog($_SESSION['reset_user_id'], 'Password reset completed');
            unset($_SESSION['reset_user_id'], $_SESSION['reset_email']);
            redirectWithFlash(APP_URL . '/auth/login.php', 'success', '✅ Password reset successfully. Please log in.');
        }
    }
}

$pageTitle = 'Forgot Password';
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card fade-in-up" style="max-width:460px">
    <div class="auth-logo">
      <div class="logo-icon">🔑</div>
      <h1>Reset Password</h1>
      <p><?= $step2 ? 'Enter OTP and new password' : 'Enter your registered email' ?></p>
    </div>

    <?php if ($message): ?>
      <div class="alert alert-info">ℹ️ <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if (!$step2): ?>
    <form method="POST" data-loading>
      <?php csrfField(); ?>
      <?php if ($error): ?><div class="alert alert-danger">❌ <?= htmlspecialchars($error) ?></div><?php endif; ?>
      <div class="mb-4">
        <label class="form-label">Email Address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" name="email" class="form-control" placeholder="you@example.com" required autofocus>
        </div>
      </div>
      <button type="submit" class="btn btn-primary-custom w-100 py-3">Send Reset OTP</button>
    </form>
    <?php else: ?>
    <form method="POST" data-loading>
      <?php csrfField(); ?>
      <?php if ($resetError): ?><div class="alert alert-danger">❌ <?= htmlspecialchars($resetError) ?></div><?php endif; ?>
      <p style="font-size:13px;color:var(--text-secondary);text-align:center">OTP sent to <strong><?= htmlspecialchars($_SESSION['reset_email']) ?></strong></p>
      <div class="d-flex gap-2 justify-content-center mb-3">
        <?php for ($i = 0; $i < OTP_LENGTH; $i++): ?>
          <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]"
                 class="form-control text-center otp-digit"
                 style="width:52px;height:56px;font-size:22px;font-weight:700;padding:4px" required>
        <?php endfor; ?>
      </div>
      <div class="mb-3">
        <label class="form-label">New Password</label>
        <input type="password" name="new_password" class="form-control" placeholder="Min. 8 characters" required minlength="8">
      </div>
      <div class="mb-4">
        <label class="form-label">Confirm Password</label>
        <input type="password" name="confirm_password" class="form-control" placeholder="Repeat password" required>
      </div>
      <button type="submit" class="btn btn-primary-custom w-100 py-3">Reset Password</button>
    </form>
    <?php endif; ?>

    <div class="text-center mt-3">
      <a href="<?= APP_URL ?>/auth/login.php" style="font-size:13px;color:var(--text-muted)">← Back to Login</a>
    </div>
  </div>
</div>

<script>
const digits = document.querySelectorAll('.otp-digit');
digits.forEach((inp, i) => {
  inp.addEventListener('input', e => { e.target.value = e.target.value.replace(/\D/,''); if (e.target.value && i < digits.length-1) digits[i+1].focus(); });
  inp.addEventListener('keydown', e => { if (e.key==='Backspace' && !e.target.value && i>0) digits[i-1].focus(); });
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
