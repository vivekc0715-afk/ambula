<?php
// ============================================================
// Ambula Health — Patient: Book Appointment (Form Handler / Receipt)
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
$patSt = $pdo->prepare("SELECT id, full_name FROM patients WHERE user_id = ?");
$patSt->execute([$userId]);
$patient = $patSt->fetch();
if (!$patient) {
    redirectWithFlash(APP_URL . '/patient/dashboard.php', 'danger', 'Patient profile not found.');
}
$patientId = $patient['id'];

$bookingSuccess = false;
$bookingData = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check CSRF
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectWithFlash(APP_URL . '/patient/search_doctors.php', 'danger', 'Invalid request session. Please try booking again.');
    }

    $doctorId = isset($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : 0;
    $slotId   = isset($_POST['slot_id']) ? (int)$_POST['slot_id'] : 0;
    $date     = sanitize($_POST['date'] ?? '');
    $notes    = sanitize($_POST['notes'] ?? '');

    if (!$doctorId || !$slotId || !$date) {
        redirectWithFlash(APP_URL . '/patient/search_doctors.php', 'danger', 'Missing booking information.');
    }

    try {
        $pdo->beginTransaction();

        // 1. Lock slot
        $slotSt = $pdo->prepare("SELECT id, slot_date, slot_time, is_blocked FROM slots WHERE id = ? AND doctor_id = ? AND slot_date = ? FOR UPDATE");
        $slotSt->execute([$slotId, $doctorId, $date]);
        $slot = $slotSt->fetch();

        if (!$slot) {
            $pdo->rollBack();
            redirectWithFlash(APP_URL . "/patient/doctor_profile.php?id=$doctorId", 'danger', 'Selected slot does not exist.');
        }

        if ($slot['is_blocked']) {
            $pdo->rollBack();
            redirectWithFlash(APP_URL . "/patient/doctor_profile.php?id=$doctorId", 'danger', 'Selected slot is blocked by the doctor.');
        }

        // 2. Lock and check if slot is already booked
        $apptCheck = $pdo->prepare("SELECT id FROM appointments WHERE slot_id = ? AND status != 'cancelled' FOR UPDATE");
        $apptCheck->execute([$slotId]);
        if ($apptCheck->fetch()) {
            $pdo->rollBack();
            redirectWithFlash(APP_URL . "/patient/doctor_profile.php?id=$doctorId", 'danger', 'This slot has already been booked by another patient. Please choose a different slot.');
        }

        // 3. Calculate queue number
        $queueSt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM appointments a 
            JOIN slots s ON a.slot_id = s.id 
            WHERE a.doctor_id = ? AND s.slot_date = ? AND a.status != 'cancelled'
        ");
        $queueSt->execute([$doctorId, $date]);
        $currentQueueCount = (int)$queueSt->fetchColumn();
        $newQueueNumber = $currentQueueCount + 1;

        // 4. Create appointment
        $bookingId = generateBookingId();
        $insertAppt = $pdo->prepare("
            INSERT INTO appointments (booking_id, patient_id, doctor_id, slot_id, queue_number, status, notes)
            VALUES (?, ?, ?, ?, ?, 'confirmed', ?)
        ");
        $insertAppt->execute([$bookingId, $patientId, $doctorId, $slotId, $newQueueNumber, $notes]);

        $appointmentId = $pdo->lastInsertId();

        // 5. Commit transaction
        $pdo->commit();

        // Audit log
        auditLog($userId, "Booked appointment with ID $bookingId (Queue: $newQueueNumber)");

        // Redirect to booking details screen to prevent resubmission
        $_SESSION['last_booking'] = [
            'booking_id' => $bookingId,
            'queue_number' => $newQueueNumber,
            'appointment_id' => $appointmentId
        ];
        redirect(APP_URL . '/patient/book_appointment.php?success=1');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirectWithFlash(APP_URL . "/patient/doctor_profile.php?id=$doctorId", 'danger', 'Booking failed: ' . $e->getMessage());
    }
}

// GET Success Screen
if (isset($_GET['success']) && isset($_SESSION['last_booking'])) {
    $bookingSuccess = true;
    $lastBooking = $_SESSION['last_booking'];
    
    // Fetch newly created appointment details
    $detailSt = $pdo->prepare("
        SELECT a.booking_id, a.queue_number, a.id AS appointment_id,
               d.full_name AS doctor_name, d.specialization, d.location,
               s.slot_date, s.slot_time
        FROM appointments a
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        WHERE a.id = ? AND a.patient_id = ?
    ");
    $detailSt->execute([$lastBooking['appointment_id'], $patientId]);
    $bookingData = $detailSt->fetch();
    
    // Clear the session so refreshing doesn't show success forever
    // Keep it just in case, but clean up after loading
    unset($_SESSION['last_booking']);
}

if (!$bookingSuccess || !$bookingData) {
    redirect(APP_URL . '/patient/search_doctors.php');
}

$pageTitle   = 'Booking Confirmed';
$currentPage = 'My Appointments';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Appointment Confirmed</div>
  </div>
  <div class="page-content d-flex justify-content-center">
    <div class="card w-100 fade-in-up" style="max-width:550px; border-color:#10b981">
      <div class="card-body text-center py-5">
        <div class="mx-auto bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center mb-4" style="width:80px;height:80px;font-size:40px">
          <i class="bi bi-check-circle-fill"></i>
        </div>
        
        <h2 style="font-weight:800;color:#f8fafc" class="mb-1">Appointment Confirmed!</h2>
        <p class="text-muted mb-4">Your appointment has been successfully scheduled.</p>
        
        <!-- Ticket Design -->
        <div class="p-4 rounded text-start mb-4 position-relative" style="background:#0f172a;border:1px dashed var(--border-color)">
          <div style="font-size:12px;color:var(--text-muted);text-transform:uppercase;letter-spacing:1px">Booking Reference ID</div>
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 style="font-family:monospace;font-weight:800;color:#60a5fa;margin:0"><?= htmlspecialchars($bookingData['booking_id']) ?></h3>
            <button class="btn btn-sm btn-outline-custom" data-copy="<?= htmlspecialchars($bookingData['booking_id']) ?>">Copy</button>
          </div>
          
          <div class="row g-3">
            <div class="col-6">
              <span class="text-muted d-block" style="font-size:11px">DOCTOR</span>
              <strong class="text-light">Dr. <?= htmlspecialchars($bookingData['doctor_name']) ?></strong>
              <small class="text-muted d-block" style="font-size:11px"><?= htmlspecialchars($bookingData['specialization']) ?></small>
            </div>
            <div class="col-6 text-end">
              <span class="text-muted d-block" style="font-size:11px">QUEUE NUMBER</span>
              <span class="queue-badge m-0 ms-auto" style="width:40px;height:40px;font-size:16px;display:flex"><?= $bookingData['queue_number'] ?></span>
            </div>
            <div class="col-6">
              <span class="text-muted d-block" style="font-size:11px">DATE</span>
              <strong class="text-light"><?= formatDate($bookingData['slot_date']) ?></strong>
            </div>
            <div class="col-6 text-end">
              <span class="text-muted d-block" style="font-size:11px">TIME</span>
              <strong class="text-light"><?= formatTime($bookingData['slot_time']) ?></strong>
            </div>
            <?php if ($bookingData['location']): ?>
            <div class="col-12 border-top border-secondary pt-2 mt-2">
              <span class="text-muted d-block" style="font-size:11px">CLINIC LOCATION</span>
              <strong class="text-light" style="font-size:13px"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($bookingData['location']) ?></strong>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="d-flex gap-2">
          <a href="<?= APP_URL ?>/patient/queue_status.php" class="btn btn-primary-custom flex-fill">
            <i class="bi bi-people me-1"></i>Track Queue Live
          </a>
          <a href="<?= APP_URL ?>/patient/my_appointments.php" class="btn btn-outline-custom flex-fill">
            My Appointments
          </a>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
