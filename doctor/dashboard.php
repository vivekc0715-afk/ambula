<?php
// ============================================================
// Ambula Health — Doctor Dashboard
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireDoctor();

$pdo      = db();
$userId   = currentUserId();
$doctorSt = $pdo->prepare("SELECT * FROM doctors WHERE user_id=?");
$doctorSt->execute([$userId]);
$doctor   = $doctorSt->fetch();

if (!$doctor) {
    $fallbackName = $_SESSION['doctor_name'] ?? ($_SESSION['email'] ? explode('@', $_SESSION['email'])[0] : 'Doctor');
    $pdo->prepare("INSERT INTO doctors (user_id, full_name, specialization, location, phone, bio, experience_years, consultation_fee, created_by) VALUES (?, ?, 'General Physician', '', '', '', 0, 0.00, ?)")
        ->execute([$userId, $fallbackName, $userId]);
    $doctorSt->execute([$userId]);
    $doctor = $doctorSt->fetch();
}

if (!$doctor) {
    redirectWithFlash(APP_URL . '/auth/logout.php', 'danger', 'Doctor profile could not be created. Please contact support.');
}

$docId = $doctor['id'];

// Stats
$todayAppts = $pdo->prepare("SELECT COUNT(*) FROM appointments a JOIN slots s ON a.slot_id=s.id WHERE a.doctor_id=? AND DATE(s.slot_date)=CURDATE() AND a.status!='cancelled'");
$todayAppts->execute([$docId]);
$todayCount = $todayAppts->fetchColumn();

$upcomingCnt = $pdo->prepare("SELECT COUNT(*) FROM appointments a JOIN slots s ON a.slot_id=s.id WHERE a.doctor_id=? AND s.slot_date > CURDATE() AND a.status='confirmed'");
$upcomingCnt->execute([$docId]);
$upcoming = $upcomingCnt->fetchColumn();

$completedCnt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id=? AND status='completed'");
$completedCnt->execute([$docId]);
$completed = $completedCnt->fetchColumn();

// Today's appointments list
$todayList = $pdo->prepare("
    SELECT a.*, a.booking_id, a.queue_number, a.status,
           p.full_name AS patient_name, p.age, p.blood_group, p.phone,
           s.slot_time
    FROM appointments a
    JOIN patients p ON a.patient_id=p.id
    JOIN slots    s ON a.slot_id=s.id
    WHERE a.doctor_id=? AND DATE(s.slot_date)=CURDATE() AND a.status!='cancelled'
    ORDER BY s.slot_time");
$todayList->execute([$docId]);
$todayApptList = $todayList->fetchAll();

$pageTitle   = 'Doctor Dashboard';
$currentPage = 'Dashboard';
$_SESSION['doctor_name'] = $doctor['full_name'];
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Welcome, Dr. <?= htmlspecialchars($doctor['full_name']) ?></div>
    <div class="topbar-actions">
      <span style="font-size:13px;color:var(--text-muted)"><?= date('l, d M Y') ?></span>
    </div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Stats -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card warning">
          <div class="stat-icon warning"><i class="bi bi-calendar2-day"></i></div>
          <div class="stat-value" data-count="<?= $todayCount ?>"><?= $todayCount ?></div>
          <div class="stat-label">Today's Patients</div>
        </div>
      </div>
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card primary">
          <div class="stat-icon primary"><i class="bi bi-calendar-check"></i></div>
          <div class="stat-value" data-count="<?= $upcoming ?>"><?= $upcoming ?></div>
          <div class="stat-label">Upcoming</div>
        </div>
      </div>
      <div class="col-6 col-md-4 fade-in-up">
        <div class="stat-card success">
          <div class="stat-icon success"><i class="bi bi-check-circle"></i></div>
          <div class="stat-value" data-count="<?= $completed ?>"><?= $completed ?></div>
          <div class="stat-label">Completed</div>
        </div>
      </div>
    </div>

    <!-- Today's Queue -->
    <div class="card fade-in-up">
      <div class="card-header">
        <h5><i class="bi bi-people me-2 text-warning"></i>Today's Consultation Queue — <?= date('d M Y') ?></h5>
        <a href="<?= APP_URL ?>/doctor/appointments.php" class="btn btn-outline-custom btn-sm">All Appointments</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Queue</th><th>Patient</th><th>Age / Blood</th><th>Phone</th><th>Time</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php if ($todayApptList): foreach ($todayApptList as $a): ?>
              <tr>
                <td><div class="queue-badge-sm"><?= $a['queue_number'] ?></div></td>
                <td><strong><?= htmlspecialchars($a['patient_name']) ?></strong></td>
                <td><?= $a['age'] ? $a['age'].'y' : '—' ?> / <?= htmlspecialchars($a['blood_group'] ?: '—') ?></td>
                <td><?= htmlspecialchars($a['phone'] ?: '—') ?></td>
                <td><?= formatTime($a['slot_time']) ?></td>
                <td><span class="badge-status badge-<?= $a['status'] ?>">● <?= ucfirst($a['status']) ?></span></td>
                <td>
                  <a href="<?= APP_URL ?>/doctor/consultation.php?id=<?= $a['id'] ?>" class="btn btn-sm btn-primary-custom">
                    <i class="bi bi-clipboard2-pulse me-1"></i>Consult
                  </a>
                </td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="7" class="text-center py-5" style="color:var(--text-muted)">No appointments today. 🎉</td></tr>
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
