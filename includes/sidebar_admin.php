<?php
// ============================================================
// Ambula Health — Admin Sidebar
// Requires: $currentPage variable set before include
// ============================================================
$currentPage = $currentPage ?? '';
$appUrl      = defined('APP_URL') ? APP_URL : 'http://localhost/ambula';
$userEmail   = $_SESSION['email'] ?? 'admin@ambula.local';
$userName    = 'Administrator';

function adminNavLink(string $href, string $icon, string $label, string $current): void {
    $active = ($current === $label) ? ' active' : '';
    echo "<a href='$href' class='nav-link$active'><span class='nav-icon'><i class='bi bi-$icon'></i></span> $label</a>";
}
?>
<!-- Sidebar Overlay (mobile) -->
<div id="sidebarOverlay" class="position-fixed inset-0 bg-black bg-opacity-50 d-none d-lg-none" style="z-index:999;inset:0"></div>

<aside class="sidebar" id="appSidebar">
  <!-- Brand -->
  <div class="sidebar-brand">
    <div class="brand-icon">🏥</div>
    <div>
      <div class="brand-name">Ambula</div>
      <div class="brand-role">Admin Portal</div>
    </div>
  </div>

  <!-- Nav -->
  <nav class="sidebar-nav">
    <div class="nav-section-label">Overview</div>
    <?php adminNavLink("$appUrl/admin/dashboard.php",    'speedometer2',  'Dashboard',         $currentPage) ?>
    <?php adminNavLink("$appUrl/admin/reports.php",      'bar-chart-line','Reports',            $currentPage) ?>
    <?php adminNavLink("$appUrl/admin/audit_log.php",    'journal-text',  'Audit Log',          $currentPage) ?>

    <div class="nav-section-label">Doctors</div>
    <?php adminNavLink("$appUrl/admin/doctors.php",      'person-badge',  'Doctors',            $currentPage) ?>
    <?php adminNavLink("$appUrl/admin/schedules.php",    'calendar-week', 'Schedules',          $currentPage) ?>
    <?php adminNavLink("$appUrl/admin/blocked_dates.php",'calendar-x',   'Blocked Dates',      $currentPage) ?>

    <div class="nav-section-label">Patients & Appointments</div>
    <?php adminNavLink("$appUrl/admin/patients.php",     'people',        'Patients',           $currentPage) ?>
    <?php adminNavLink("$appUrl/admin/appointments.php", 'calendar-check','Appointments',       $currentPage) ?>
  </nav>

  <!-- User Info -->
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar">A</div>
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
