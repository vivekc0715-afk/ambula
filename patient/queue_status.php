<?php
// ============================================================
// Ambula Health — Patient: Live Queue Status Tracking
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requirePatient();

$pdo = db();
$userId = currentUserId();

// Find patient ID
$patSt = $pdo->prepare("SELECT id FROM patients WHERE user_id = ?");
$patSt->execute([$userId]);
$patient = $patSt->fetch();
if (!$patient) {
    redirectWithFlash(APP_URL . '/patient/dashboard.php', 'danger', 'Patient profile not found.');
}
$patientId = $patient['id'];

$apptId = isset($_GET['appointment_id']) ? (int)$_GET['appointment_id'] : 0;

if ($apptId) {
    // Verify appointment belongs to this patient
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.queue_number, a.status,
               d.full_name AS doctor_name, d.specialization,
               s.slot_date, s.slot_time
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        WHERE a.id = ? AND a.patient_id = ? AND a.status = 'confirmed'
    ");
    $stmt->execute([$apptId, $patientId]);
    $appt = $stmt->fetch();
} else {
    // Find the next upcoming confirmed appointment
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.queue_number, a.status,
               d.full_name AS doctor_name, d.specialization,
               s.slot_date, s.slot_time
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        WHERE a.patient_id = ? AND s.slot_date >= CURDATE() AND a.status = 'confirmed'
        ORDER BY s.slot_date, s.slot_time LIMIT 1
    ");
    $stmt->execute([$patientId]);
    $appt = $stmt->fetch();
}

$pageTitle   = 'Live Queue Status';
$currentPage = 'Queue Status';

// Use booking.js for real-time queue checking
$extraJs = ['assets/js/booking.js'];

include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Live Queue Status</div>
  </div>
  <div class="page-content d-flex justify-content-center">
    
    <?php if ($appt): 
      // Calculate patients ahead
      $aheadSt = $pdo->prepare("
          SELECT COUNT(*) 
          FROM appointments a
          JOIN slots s ON a.slot_id = s.id
          WHERE a.doctor_id = ? 
            AND s.slot_date = ? 
            AND a.status = 'confirmed' 
            AND a.queue_number < ?
      ");
      $aheadSt->execute([$appt['doctor_id'] ?? 0, $appt['slot_date'], $appt['queue_number']]);
      $patientsAhead = (int)$aheadSt->fetchColumn();
    ?>
    <div class="card w-100 fade-in-up text-center" id="queueStatus" data-appointment-id="<?= $appt['id'] ?>" style="max-width:550px">
      <div class="card-header text-start">
        <h5 class="mb-0"><i class="bi bi-broadcast text-danger pulse me-2"></i>Live Tracking</h5>
      </div>
      <div class="card-body py-5">
        
        <p class="text-muted mb-2">Live queue for <strong>Dr. <?= htmlspecialchars($appt['doctor_name']) ?></strong></p>
        <span class="badge bg-primary-custom mb-4 px-3 py-1"><?= htmlspecialchars($appt['specialization']) ?></span>
        
        <div class="row g-3 justify-content-center mb-5">
          <!-- Queue Number -->
          <div class="col-5">
            <div class="p-3 rounded" style="background:rgba(255,255,255,.02);border:1px solid var(--border-color)">
              <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase">Your Queue Position</div>
              <div id="queueNumber" class="text-primary" style="font-size:42px;font-weight:800;line-height:1.2;margin:8px 0">
                <?= $appt['queue_number'] ?>
              </div>
            </div>
          </div>
          
          <!-- Patients Ahead -->
          <div class="col-5">
            <div class="p-3 rounded" style="background:rgba(255,255,255,.02);border:1px solid var(--border-color)">
              <div style="font-size:11px;color:var(--text-muted);text-transform:uppercase">Patients Ahead</div>
              <div id="patientsAhead" class="text-warning" style="font-size:42px;font-weight:800;line-height:1.2;margin:8px 0">
                <?= $patientsAhead ?>
              </div>
            </div>
          </div>
        </div>

        <!-- Progress visual / status -->
        <div class="px-4 py-3 rounded mb-4 text-start d-flex align-items-center gap-3" style="background:rgba(16,185,129,.05);border:1px solid rgba(16,185,129,.2)">
          <div style="font-size:24px" class="text-success"><i class="bi bi-clock-history"></i></div>
          <div style="font-size:13px;line-height:1.4">
            <strong class="text-light d-block">Scheduled: <?= formatDate($appt['slot_date']) ?> at <?= formatTime($appt['slot_time']) ?></strong>
            <span class="text-muted">Status updates in real-time. Please arrive at the clinic 15 minutes prior to your time.</span>
          </div>
        </div>

        <div style="font-size:12px;color:var(--text-muted)">
          <span class="spinner-grow spinner-grow-sm text-danger me-2" role="status" style="width:8px;height:8px"></span>
          Auto-refreshing queue status every 30 seconds...
        </div>

        <div class="mt-4 border-top border-secondary pt-4">
          <div class="row g-2 text-start text-muted" style="font-size:13px">
            <div class="col-6">Booking Reference:</div>
            <div class="col-6 text-end"><code style="color:#60a5fa"><?= htmlspecialchars($appt['booking_id']) ?></code></div>
          </div>
        </div>

      </div>
    </div>
    <?php else: ?>
    <div class="card w-100 fade-in-up text-center py-5" style="max-width:550px;border-style:dashed">
      <div class="card-body">
        <div style="font-size:64px" class="mb-3">📡</div>
        <h4 style="font-weight:700" class="text-light">No Active Appointments Found</h4>
        <p class="text-muted">You do not have any confirmed upcoming appointments today or in the future.</p>
        <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-primary-custom mt-3">Book an Appointment Now</a>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
