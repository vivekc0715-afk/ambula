<?php
// ============================================================
// Ambula Health — Patient Dashboard
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requirePatient();

$pdo      = db();
$userId   = currentUserId();
$patSt    = $pdo->prepare("SELECT * FROM patients WHERE user_id=?"); $patSt->execute([$userId]);
$patient  = $patSt->fetch();
if (!$patient) redirectWithFlash(APP_URL . '/auth/logout.php', 'danger', 'Patient profile not found.');
$patId    = $patient['id'];

// Counts
$upcoming = $pdo->prepare("SELECT COUNT(*) FROM appointments a JOIN slots s ON a.slot_id=s.id WHERE a.patient_id=? AND s.slot_date>=CURDATE() AND a.status='confirmed'");
$upcoming->execute([$patId]);
$upcomingCount = $upcoming->fetchColumn();

$completed = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE patient_id=? AND status='completed'");
$completed->execute([$patId]);
$completedCount = $completed->fetchColumn();

$rxCount = $pdo->prepare("SELECT COUNT(*) FROM prescriptions pr JOIN appointments a ON pr.appointment_id=a.id WHERE a.patient_id=?");
$rxCount->execute([$patId]);
$prescriptions = $rxCount->fetchColumn();

// Next appointment
$next = $pdo->prepare("
    SELECT a.booking_id, a.queue_number, a.status,
           d.full_name AS doctor_name, d.specialization,
           s.slot_date, s.slot_time
    FROM appointments a
    JOIN doctors d ON a.doctor_id=d.id
    JOIN slots   s ON a.slot_id=s.id
    WHERE a.patient_id=? AND s.slot_date>=CURDATE() AND a.status='confirmed'
    ORDER BY s.slot_date, s.slot_time LIMIT 1");
$next->execute([$patId]);
$nextAppt = $next->fetch();

// Recent appointments
$recentSt = $pdo->prepare("
    SELECT a.booking_id, a.status, a.queue_number,
           d.full_name AS doctor_name, d.specialization,
           s.slot_date, s.slot_time
    FROM appointments a
    JOIN doctors d ON a.doctor_id=d.id
    JOIN slots   s ON a.slot_id=s.id
    WHERE a.patient_id=?
    ORDER BY s.slot_date DESC LIMIT 5");
$recentSt->execute([$patId]);
$recentAppts = $recentSt->fetchAll();

$pageTitle   = 'Patient Dashboard';
$currentPage = 'Dashboard';
$_SESSION['patient_name'] = $patient['full_name'];
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Welcome, <?= htmlspecialchars($patient['full_name']) ?></div>
    <div class="topbar-actions">
      <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-primary-custom">
        <i class="bi bi-plus-lg me-1"></i>Book Appointment
      </a>
    </div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Stats -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card primary">
          <div class="stat-icon primary"><i class="bi bi-calendar-check"></i></div>
          <div class="stat-value"><?= $upcomingCount ?></div>
          <div class="stat-label">Upcoming</div>
        </div>
      </div>
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card success">
          <div class="stat-icon success"><i class="bi bi-check-circle"></i></div>
          <div class="stat-value"><?= $completedCount ?></div>
          <div class="stat-label">Completed</div>
        </div>
      </div>
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card info">
          <div class="stat-icon info"><i class="bi bi-file-medical"></i></div>
          <div class="stat-value"><?= $prescriptions ?></div>
          <div class="stat-label">Prescriptions</div>
        </div>
      </div>
    </div>

    <div class="row g-3">
      <!-- Next Appointment -->
      <div class="col-12 col-lg-5 fade-in-up">
        <?php if ($nextAppt): ?>
        <div class="card" style="border-color:rgba(26,86,219,.3)">
          <div class="card-header" style="background:rgba(26,86,219,.1)">
            <h5><i class="bi bi-alarm me-2 text-primary"></i>Next Appointment</h5>
            <a href="<?= APP_URL ?>/patient/queue_status.php" class="btn btn-sm btn-outline-custom">Queue</a>
          </div>
          <div class="card-body text-center">
            <div style="font-size:14px;color:var(--text-muted);margin-bottom:4px">Booking ID</div>
            <div style="font-size:22px;font-weight:800;color:#60a5fa;letter-spacing:4px;margin-bottom:16px"><?= htmlspecialchars($nextAppt['booking_id']) ?></div>
            <div style="font-size:20px;font-weight:700">Dr. <?= htmlspecialchars($nextAppt['doctor_name']) ?></div>
            <div style="font-size:14px;color:var(--text-muted);margin-bottom:12px"><?= htmlspecialchars($nextAppt['specialization']) ?></div>
            <div class="d-flex justify-content-center gap-4 mb-3">
              <div class="text-center">
                <div style="font-size:11px;color:var(--text-muted)">DATE</div>
                <div style="font-weight:600"><?= formatDate($nextAppt['slot_date']) ?></div>
              </div>
              <div style="width:1px;background:var(--border-color)"></div>
              <div class="text-center">
                <div style="font-size:11px;color:var(--text-muted)">TIME</div>
                <div style="font-weight:600"><?= formatTime($nextAppt['slot_time']) ?></div>
              </div>
              <div style="width:1px;background:var(--border-color)"></div>
              <div class="text-center">
                <div style="font-size:11px;color:var(--text-muted)">QUEUE</div>
                <div><div class="queue-badge" style="width:40px;height:40px;font-size:16px;display:inline-flex"><?= $nextAppt['queue_number'] ?></div></div>
              </div>
            </div>
          </div>
        </div>
        <?php else: ?>
        <div class="card" style="border-style:dashed">
          <div class="card-body text-center py-5">
            <div style="font-size:48px;margin-bottom:12px">📅</div>
            <div style="font-weight:600;margin-bottom:8px">No upcoming appointments</div>
            <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-primary-custom">Book Now</a>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Recent Appointments -->
      <div class="col-12 col-lg-7 fade-in-up">
        <div class="card">
          <div class="card-header">
            <h5><i class="bi bi-clock-history me-2"></i>Recent Appointments</h5>
            <a href="<?= APP_URL ?>/patient/my_appointments.php" class="btn btn-sm btn-outline-custom">View All</a>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-dark-custom mb-0">
                <thead><tr><th>Booking ID</th><th>Doctor</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                <?php if ($recentAppts): foreach ($recentAppts as $a): ?>
                  <tr>
                    <td><code style="color:#60a5fa;font-size:12px"><?= htmlspecialchars($a['booking_id']) ?></code></td>
                    <td>Dr. <?= htmlspecialchars($a['doctor_name']) ?></td>
                    <td style="font-size:13px"><?= formatDate($a['slot_date']) ?></td>
                    <td><span class="badge-status badge-<?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span></td>
                  </tr>
                <?php endforeach; else: ?>
                  <tr><td colspan="4" class="text-center py-4" style="color:var(--text-muted)">No appointments yet.</td></tr>
                <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
