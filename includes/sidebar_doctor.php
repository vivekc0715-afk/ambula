<?php
// ============================================================
// Ambula Health — Doctor Sidebar
// ============================================================
$currentPage = $currentPage ?? '';
$appUrl      = defined('APP_URL') ? APP_URL : 'http://localhost/ambula';
$userEmail   = $_SESSION['email'] ?? '';
$userName    = $_SESSION['doctor_name'] ?? 'Doctor';
$initials    = strtoupper(substr($userName, 0, 1));

function doctorNavLink(string $href, string $icon, string $label, string $current): void {
    $active = ($current === $label) ? ' active' : '';
    echo "<a href='$href' class='nav-link$active'><span class='nav-icon'><i class='bi bi-$icon'></i></span> $label</a>";
}
?>
<div id="sidebarOverlay" class="position-fixed bg-black bg-opacity-50" style="z-index:999;inset:0;display:none"></div>

<aside class="sidebar" id="appSidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">🩺</div>
    <div>
      <div class="brand-name">Ambula</div>
      <div class="brand-role">Doctor Portal</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Overview</div>
    <?php doctorNavLink("$appUrl/doctor/dashboard.php",    'speedometer2',  'Dashboard',    $currentPage) ?>
    <?php doctorNavLink("$appUrl/doctor/profile.php",      'person-circle', 'My Profile',   $currentPage) ?>

    <div class="nav-section-label">Appointments</div>
    <?php doctorNavLink("$appUrl/doctor/appointments.php", 'calendar-check','Appointments', $currentPage) ?>
    <?php doctorNavLink("$appUrl/doctor/consultation.php", 'clipboard2-pulse','Consultation',$currentPage) ?>

    <div class="nav-section-label">Schedule</div>
    <?php doctorNavLink("$appUrl/doctor/slots.php",        'clock',         'Manage Slots', $currentPage) ?>
    <?php doctorNavLink("$appUrl/doctor/block_dates.php",  'calendar-x',    'Block Dates',  $currentPage) ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= $initials ?></div>
      <div class="user-info">
        <div class="user-name">Dr. <?= htmlspecialchars($userName) ?></div>
        <div class="user-email"><?= htmlspecialchars($userEmail) ?></div>
      </div>
    </div>
    <a href="<?= $appUrl ?>/auth/logout.php" class="btn btn-outline-custom w-100">
      <i class="bi bi-box-arrow-left me-2"></i>Logout
    </a>
  </div>
</aside>
