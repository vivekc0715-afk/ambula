<?php
// ============================================================
// Ambula Health — OTP Verification
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();

$purpose = $_GET['purpose'] ?? 'registration';
$userId  = $_SESSION['pending_user_id'] ?? null;
$email   = $_SESSION['pending_email'] ?? null;

if (!$userId || !$email) {
    redirectWithFlash(APP_URL . '/auth/login.php', 'warning', 'Session expired. Please try again.');
}

$error = '';

// Handle resend
if (isset($_POST['resend'])) {
    $stmt = db()->prepare("SELECT id FROM users WHERE id=?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if ($user) {
        $otp  = generateOTP();
        storeOTP($userId, $otp, $purpose);
        $name = $_SESSION['pending_name'] ?? 'User';
        sendOTPEmail($email, $name, $otp, $purpose);
        setFlash('info', 'A new OTP has been sent to your email.');
        redirect(APP_URL . '/auth/verify_otp.php?purpose=' . $purpose);
    }
}

// Handle verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['resend'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request.';
    } else {
        $digits = array_map('trim', $_POST['digit'] ?? []);
        $otp    = implode('', $digits);

        if (strlen($otp) < OTP_LENGTH) {
            $error = 'Please enter the complete ' . OTP_LENGTH . '-digit OTP.';
        } elseif (!verifyOTP($userId, $otp, $purpose)) {
            $error = 'Invalid or expired OTP. Please try again.';
        } else {
            $pdo = db();
            if ($purpose === 'registration') {
                $pdo->prepare("UPDATE users SET is_verified=1 WHERE id=?")->execute([$userId]);
                $pdo->prepare("UPDATE patients SET user_id=user_id WHERE user_id=?")->execute([$userId]); // no-op, kept for clarity
                auditLog($userId, 'Email verified via OTP (registration)');
                unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['pending_name']);
                redirectWithFlash(APP_URL . '/auth/login.php', 'success', '✅ Email verified! You can now log in.');
            } else {
                // first_login
                $pdo->prepare("UPDATE users SET first_login=0 WHERE id=?")->execute([$userId]);
                auditLog($userId, 'Doctor first-login OTP verified');

                $role = $_SESSION['pending_role'] ?? 'doctor';
                $name = $_SESSION['pending_name'] ?? ($email ? explode('@', $email)[0] : 'Doctor');

                $ds = db()->prepare("SELECT id, full_name FROM doctors WHERE user_id=?");
                $ds->execute([$userId]);
                $d = $ds->fetch();

                if (!$d) {
                    $pdo->prepare("INSERT INTO doctors (user_id, full_name, specialization, location, phone, bio, experience_years, consultation_fee, created_by) VALUES (?, ?, 'General Physician', '', '', '', 0, 0.00, ?)")
                        ->execute([$userId, $name, $userId]);
                    $ds->execute([$userId]);
                    $d = $ds->fetch();
                }

                // Log them in
                session_regenerate_id(true);
                $_SESSION['user_id'] = $userId;
                $_SESSION['email']   = $email;
                $_SESSION['role']    = $role;
                $_SESSION['doctor_name'] = $d['full_name'] ?? $name;
                unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['pending_name'], $_SESSION['pending_role']);
                redirectWithFlash(APP_URL . '/doctor/dashboard.php', 'success', 'Welcome! Please complete your profile.');
            }
        }
    }
}

$pageTitle = 'Verify OTP';
$purposeLabel = $purpose === 'registration' ? 'Email Verification' : 'First Login Verification';
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card fade-in-up" style="max-width:460px">
    <div class="auth-logo">
      <div class="logo-icon">🔐</div>
      <h1>Verify OTP</h1>
      <p><?= htmlspecialchars($purposeLabel) ?></p>
    </div>

    <?php renderFlash(); ?>

    <?php if ($error): ?>
      <div class="alert alert-danger">❌ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <p style="font-size:14px;color:var(--text-secondary);text-align:center;margin-bottom:24px">
      We sent a <strong><?= OTP_LENGTH ?>-digit OTP</strong> to<br>
      <strong style="color:var(--text-primary)"><?= htmlspecialchars($email) ?></strong>
      <?php if (!MAIL_USE_SMTP): ?>
        <br><span style="font-size:12px;color:#fbbf24">Dev mode: check <code>logs/email_log.txt</code></span>
      <?php endif; ?>
    </p>

    <form method="POST" id="otpForm" data-loading>
      <?php csrfField(); ?>

      <!-- OTP digit inputs -->
      <div class="d-flex gap-2 justify-content-center mb-4" id="otpInputs">
        <?php for ($i = 0; $i < OTP_LENGTH; $i++): ?>
          <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]"
                 class="form-control text-center otp-digit"
                 style="width:52px;height:56px;font-size:22px;font-weight:700;padding:4px"
                 required autocomplete="off">
        <?php endfor; ?>
      </div>

      <button type="submit" class="btn btn-primary-custom w-100 py-3 mb-3">
        <i class="bi bi-check-circle me-2"></i>Verify OTP
      </button>

      <!-- Resend -->
      <div class="text-center">
        <form method="POST" class="d-inline-block w-100">
          <?php csrfField(); ?>
          <input type="hidden" name="resend" value="1">
          <button type="submit" class="btn btn-outline-custom w-100">
            <i class="bi bi-arrow-repeat me-2"></i>Resend OTP
          </button>
        </form>
      </div>
    </form>

    <div class="text-center mt-3">
      <a href="<?= APP_URL ?>/auth/login.php" style="font-size:13px;color:var(--text-muted)">← Back to Login</a>
    </div>
  </div>
</div>

<script>
// Auto-focus next digit input
const digits = document.querySelectorAll('.otp-digit');
digits.forEach((inp, i) => {
  inp.addEventListener('input', e => {
    const v = e.target.value.replace(/\D/g, '');
    e.target.value = v;
    if (v && i < digits.length - 1) digits[i + 1].focus();
  });
  inp.addEventListener('keydown', e => {
    if (e.key === 'Backspace' && !e.target.value && i > 0) digits[i - 1].focus();
  });
  // Handle paste
  inp.addEventListener('paste', e => {
    e.preventDefault();
    const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
    pasted.split('').forEach((ch, j) => {
      if (digits[j]) digits[j].value = ch;
    });
    if (digits[pasted.length - 1]) digits[pasted.length - 1].focus();
  });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
