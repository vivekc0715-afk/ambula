<?php
// ============================================================
// Ambula Health — Login Page (all roles)
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireGuest();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            $error = 'Please enter both email and password.';
        } else {
            $stmt = db()->prepare("SELECT id, email, password_hash, role, is_verified, first_login, is_active FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !verifyPassword($password, $user['password_hash'])) {
                $error = 'Invalid email or password.';
            } elseif (!$user['is_active']) {
                $error = 'Your account has been deactivated. Contact admin.';
            } elseif (!$user['is_verified']) {
                // Unverified patient — redirect to OTP page
                $_SESSION['pending_user_id'] = $user['id'];
                $_SESSION['pending_email']   = $user['email'];
                redirect(APP_URL . '/auth/verify_otp.php?purpose=registration');
            } elseif ($user['role'] === 'doctor' && $user['first_login']) {
                // Doctor first login — send OTP
                require_once __DIR__ . '/../config/mailer.php';
                $otp = generateOTP();
                storeOTP($user['id'], $otp, 'first_login');
                $doctorStmt = db()->prepare("SELECT full_name FROM doctors WHERE user_id=?");
                $doctorStmt->execute([$user['id']]);
                $doctor = $doctorStmt->fetch();
                $name   = $doctor['full_name'] ?? 'Doctor';
                sendOTPEmail($user['email'], $name, $otp, 'first_login');

                $_SESSION['pending_user_id']   = $user['id'];
                $_SESSION['pending_email']     = $user['email'];
                $_SESSION['pending_name']      = $name;
                $_SESSION['pending_role']      = $user['role'];
                redirect(APP_URL . '/auth/verify_otp.php?purpose=first_login');
            } else {
                // Successful login
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['email']   = $user['email'];
                $_SESSION['role']    = $user['role'];

                // Load role-specific name into session
                if ($user['role'] === 'doctor') {
                    $ds = db()->prepare("SELECT full_name FROM doctors WHERE user_id=?");
                    $ds->execute([$user['id']]);
                    $d = $ds->fetch();
                    $_SESSION['doctor_name'] = $d['full_name'] ?? '';
                } elseif ($user['role'] === 'patient') {
                    $ps = db()->prepare("SELECT full_name FROM patients WHERE user_id=?");
                    $ps->execute([$user['id']]);
                    $p = $ps->fetch();
                    $_SESSION['patient_name'] = $p['full_name'] ?? '';
                }

                auditLog($user['id'], 'Login from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
                redirect(dashboardUrl($user['role']));
            }
        }
    }
}

$pageTitle = 'Login';
include __DIR__ . '/../includes/header.php';
?>

<div class="auth-page">
  <div class="auth-card fade-in-up">
    <div class="auth-logo">
      <div class="logo-icon">🏥</div>
      <h1>Ambula Health</h1>
      <p>Sign in to your account</p>
    </div>

    <?php renderFlash(); ?>

    <?php if ($error): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        ❌ <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>

    <form method="POST" action="" data-loading>
      <?php csrfField(); ?>

      <div class="mb-3">
        <label for="email" class="form-label">Email Address</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-envelope"></i></span>
          <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus>
        </div>
      </div>

      <div class="mb-4">
        <label for="password" class="form-label">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-lock"></i></span>
          <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
          <button type="button" class="btn btn-outline-custom" id="togglePass" style="border-radius:0 8px 8px 0">
            <i class="bi bi-eye" id="togglePassIcon"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-primary-custom w-100 py-3 mb-3">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </button>

      <div class="d-flex justify-content-between align-items-center" style="font-size:13px">
        <a href="<?= APP_URL ?>/auth/forgot_password.php" style="color:var(--text-secondary)">Forgot password?</a>
        <a href="<?= APP_URL ?>/auth/register.php" style="color:var(--primary-light)">
          New patient? Register →
        </a>
      </div>
    </form>

    <!-- Role hints -->
    <div class="mt-4 p-3 rounded" style="background:rgba(255,255,255,.04);border:1px solid var(--border-color)">
      <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.08em;margin-bottom:8px">Quick Access (Dev)</div>
      <div style="font-size:12px;color:var(--text-secondary);line-height:1.8">
        🛡️ Admin: <code style="color:#60a5fa">admin@ambula.local</code> / <code style="color:#60a5fa">Admin@1234</code><br>
        💊 Counter: <code style="color:#34d399">counter@ambula.local</code> / <code style="color:#34d399">Counter@1234</code>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('togglePass')?.addEventListener('click', function() {
  const inp  = document.getElementById('password');
  const icon = document.getElementById('togglePassIcon');
  if (inp.type === 'password') { inp.type = 'text'; icon.className = 'bi bi-eye-slash'; }
  else { inp.type = 'password'; icon.className = 'bi bi-eye'; }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
