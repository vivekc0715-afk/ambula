<?php
// ============================================================
// Ambula Health — Patient: My Appointments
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

// Handle direct cancel request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment_id'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid session. Please try again.');
        redirect(APP_URL . '/patient/my_appointments.php');
    }
    
    $apptId = (int)$_POST['cancel_appointment_id'];
    
    // Check if appointment belongs to this patient and is active
    $checkSt = $pdo->prepare("SELECT id, booking_id, status FROM appointments WHERE id = ? AND patient_id = ?");
    $checkSt->execute([$apptId, $patientId]);
    $appt = $checkSt->fetch();
    
    if ($appt && $appt['status'] === 'confirmed') {
        $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?")->execute([$apptId]);
        auditLog($userId, "Cancelled appointment ID " . $appt['booking_id']);
        setFlash('success', "Appointment " . $appt['booking_id'] . " was cancelled successfully.");
    } else {
        setFlash('danger', "Could not cancel appointment. It may already be completed or cancelled.");
    }
    redirect(APP_URL . '/patient/my_appointments.php');
}

$filter = $_GET['filter'] ?? 'all';
$sql = "
    SELECT a.id, a.booking_id, a.queue_number, a.status, a.notes,
           d.full_name AS doctor_name, d.specialization,
           s.slot_date, s.slot_time,
           (SELECT p.id FROM prescriptions p WHERE p.appointment_id = a.id) AS prescription_id
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.id
    JOIN slots s ON a.slot_id = s.id
    WHERE a.patient_id = ?
";
$params = [$patientId];

switch ($filter) {
    case 'upcoming':
        $sql .= " AND s.slot_date >= CURDATE() AND a.status = 'confirmed'";
        break;
    case 'completed':
        $sql .= " AND a.status = 'completed'";
        break;
    case 'cancelled':
        $sql .= " AND a.status = 'cancelled'";
        break;
    default:
        // All
        break;
}

$sql .= " ORDER BY s.slot_date DESC, s.slot_time DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$pageTitle   = 'My Appointments';
$currentPage = 'My Appointments';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">My Appointments</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Filter Tabs -->
    <div class="d-flex gap-2 mb-4 flex-wrap fade-in-up">
      <?php foreach (['all'=>'All','upcoming'=>'Upcoming','completed'=>'Completed','cancelled'=>'Cancelled'] as $k=>$v): ?>
        <a href="?filter=<?= $k ?>" class="btn btn-sm <?= $filter===$k?'btn-primary-custom':'btn-outline-custom' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>

    <!-- Appointment list -->
    <div class="card fade-in-up">
      <div class="card-header">
        <h5><i class="bi bi-calendar-check me-2"></i><?= ucfirst($filter) ?> Appointments (<?= count($appointments) ?>)</h5>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead>
              <tr>
                <th>Booking ID</th>
                <th>Doctor</th>
                <th>Specialization</th>
                <th>Date / Time</th>
                <th>Queue</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($appointments): foreach ($appointments as $a): ?>
                <tr>
                  <td><code style="color:#60a5fa;font-size:13px"><?= htmlspecialchars($a['booking_id']) ?></code></td>
                  <td><strong>Dr. <?= htmlspecialchars($a['doctor_name']) ?></strong></td>
                  <td><span class="badge bg-secondary-custom"><?= htmlspecialchars($a['specialization']) ?></span></td>
                  <td>
                    <div style="font-weight:600"><?= formatDate($a['slot_date']) ?></div>
                    <small class="text-muted"><?= formatTime($a['slot_time']) ?></small>
                  </td>
                  <td><div class="queue-badge-sm"><?= $a['queue_number'] ?></div></td>
                  <td><span class="badge-status badge-<?= $a['status'] ?>">● <?= ucfirst($a['status']) ?></span></td>
                  <td>
                    <div class="d-flex gap-2">
                      <?php if ($a['status'] === 'confirmed'): ?>
                        <a href="<?= APP_URL ?>/patient/queue_status.php?appointment_id=<?= $a['id'] ?>" class="btn btn-sm btn-outline-custom">
                          <i class="bi bi-people-fill me-1"></i>Queue
                        </a>
                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this appointment?');" style="display:inline">
                          <?php csrfField(); ?>
                          <input type="hidden" name="cancel_appointment_id" value="<?= $a['id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-x-circle me-1"></i>Cancel
                          </button>
                        </form>
                      <?php elseif ($a['status'] === 'completed'): ?>
                        <?php if ($a['prescription_id']): ?>
                          <a href="<?= APP_URL ?>/patient/health_records.php?view=<?= $a['prescription_id'] ?>" class="btn btn-sm btn-success-custom">
                            <i class="bi bi-file-earmark-medical me-1"></i>Prescription
                          </a>
                        <?php else: ?>
                          <span class="text-muted" style="font-size:12px">No prescription</span>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="text-muted" style="font-size:12px">—</span>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; else: ?>
                <tr>
                  <td colspan="7" class="text-center py-5" style="color:var(--text-muted)">No appointments found.</td>
                </tr>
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
