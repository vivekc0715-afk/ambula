<?php
// ============================================================
// Ambula Health — Patient Sidebar
// ============================================================
$currentPage = $currentPage ?? '';
$appUrl      = defined('APP_URL') ? APP_URL : 'http://localhost/ambula';
$userEmail   = $_SESSION['email'] ?? '';
$userName    = $_SESSION['patient_name'] ?? 'Patient';
$initials    = strtoupper(substr($userName, 0, 1));

function patientNavLink(string $href, string $icon, string $label, string $current): void {
    $active = ($current === $label) ? ' active' : '';
    echo "<a href='$href' class='nav-link$active'><span class='nav-icon'><i class='bi bi-$icon'></i></span> $label</a>";
}
?>
<div id="sidebarOverlay" class="position-fixed bg-black bg-opacity-50" style="z-index:999;inset:0;display:none"></div>

<aside class="sidebar" id="appSidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">💊</div>
    <div>
      <div class="brand-name">Ambula</div>
      <div class="brand-role">Patient Portal</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Overview</div>
    <?php patientNavLink("$appUrl/patient/dashboard.php",       'house',         'Dashboard',       $currentPage) ?>
    <?php patientNavLink("$appUrl/patient/profile.php",         'person-circle', 'My Profile',      $currentPage) ?>

    <div class="nav-section-label">Appointments</div>
    <?php patientNavLink("$appUrl/patient/search_doctors.php",  'search',        'Find a Doctor',   $currentPage) ?>
    <?php patientNavLink("$appUrl/patient/my_appointments.php", 'calendar-check','My Appointments', $currentPage) ?>
    <?php patientNavLink("$appUrl/patient/queue_status.php",    'people',        'Queue Status',    $currentPage) ?>

    <div class="nav-section-label">Health</div>
    <?php patientNavLink("$appUrl/patient/health_records.php",  'file-medical',  'Health Records',  $currentPage) ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= $initials ?></div>
      <div class="user-info">
        <div class="user-name"><?= htmlspecialchars($userName) ?></div>
        <div class="user-email"><?= htmlspecialchars($userEmail) ?></div>
      </div>
    </div>
    <a href="<?= $appUrl ?>/auth/logout.php" class="btn btn-outline-custom w-100">
      <i class="bi bi-box-arrow-left me-2"></i>Logout
    </a>
  </div>
</aside>
