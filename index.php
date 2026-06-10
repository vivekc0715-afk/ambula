<?php
// ============================================================
// Ambula Health — Landing Page
// ============================================================
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth_guard.php';
startSecureSession();

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    redirect(dashboardUrl(currentRole()));
}

$pageTitle = 'Welcome';
include __DIR__ . '/includes/header.php';
?>

<div class="landing-hero">
  <div class="hero-content fade-in-up">
    <div class="hero-badge">
      <i class="bi bi-heart-pulse-fill"></i>
      Trusted Health Management Platform
    </div>

    <h1 class="hero-title">
      Your Health,<br>
      <span>Managed Smartly</span>
    </h1>

    <p class="hero-subtitle">
      Book appointments, access health records, and connect with doctors — all in one secure platform.
    </p>

    <div class="hero-actions">
      <a href="<?= APP_URL ?>/auth/login.php" class="btn btn-primary-custom px-5 py-3">
        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
      </a>
      <a href="<?= APP_URL ?>/auth/register.php" class="btn btn-outline-custom px-5 py-3">
        <i class="bi bi-person-plus me-2"></i>Register as Patient
      </a>
    </div>

    <!-- Portal Cards -->
    <div class="hero-portal-cards fade-in-up-delay-2">
      <a href="<?= APP_URL ?>/auth/login.php" class="portal-card">
        <span class="portal-icon">🛡️</span>
        <div class="portal-name">Admin</div>
        <div class="portal-desc">System control</div>
      </a>
      <a href="<?= APP_URL ?>/auth/login.php" class="portal-card">
        <span class="portal-icon">🩺</span>
        <div class="portal-name">Doctor</div>
        <div class="portal-desc">Manage patients</div>
      </a>
      <a href="<?= APP_URL ?>/auth/register.php" class="portal-card">
        <span class="portal-icon">🙋</span>
        <div class="portal-name">Patient</div>
        <div class="portal-desc">Book appointments</div>
      </a>
      <a href="<?= APP_URL ?>/auth/login.php" class="portal-card">
        <span class="portal-icon">💊</span>
        <div class="portal-name">Counter</div>
        <div class="portal-desc">Dispense medicines</div>
      </a>
    </div>
  </div>

  <!-- Floating stats -->
  <div class="position-absolute bottom-0 start-0 end-0 pb-4 text-center fade-in-up-delay-3">
    <div class="d-inline-flex gap-4 flex-wrap justify-content-center">
      <div class="text-center">
        <div style="font-size:22px;font-weight:800;font-family:'Outfit',sans-serif;color:#60a5fa">4</div>
        <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.08em">Portals</div>
      </div>
      <div style="width:1px;background:var(--border-color)"></div>
      <div class="text-center">
        <div style="font-size:22px;font-weight:800;font-family:'Outfit',sans-serif;color:#34d399">100%</div>
        <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.08em">Secure</div>
      </div>
      <div style="width:1px;background:var(--border-color)"></div>
      <div class="text-center">
        <div style="font-size:22px;font-weight:800;font-family:'Outfit',sans-serif;color:#f472b6">OTP</div>
        <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.08em">Verified</div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
