<?php
// ============================================================
// Ambula Health — Admin: Doctor Schedules
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo  = db();
$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

$schedules = $pdo->query("
    SELECT ds.*, d.full_name, d.specialization
    FROM doctor_schedule ds
    JOIN doctors d ON ds.doctor_id=d.id
    ORDER BY d.full_name, ds.day_of_week
")->fetchAll();

$pageTitle   = 'Schedules';
$currentPage = 'Schedules';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Doctor Schedules</div>
  </div>
  <div class="page-content">
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-calendar-week me-2"></i>All Doctor Schedules</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Doctor</th><th>Specialization</th><th>Day</th><th>Start</th><th>End</th><th>Slot Duration</th><th>Active</th></tr></thead>
            <tbody>
            <?php if ($schedules): foreach ($schedules as $s): ?>
              <tr>
                <td>Dr. <?= htmlspecialchars($s['full_name']) ?></td>
                <td><?= htmlspecialchars($s['specialization']) ?></td>
                <td><?= $days[$s['day_of_week']] ?></td>
                <td><?= formatTime($s['start_time']) ?></td>
                <td><?= formatTime($s['end_time']) ?></td>
                <td><?= $s['slot_duration'] ?> min</td>
                <td><?= $s['is_active'] ? '<span class="badge-status badge-confirmed">Yes</span>' : '<span class="badge-status badge-inactive">No</span>' ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="7" class="text-center py-5" style="color:var(--text-muted)">No schedules set. Doctors set their own schedules from the Doctor Portal.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
