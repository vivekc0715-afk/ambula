<?php
// ============================================================
// Ambula Health — Patient: Doctor Profile & Booking Scheduler
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requirePatient();

$pdo = db();
$docId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch doctor details
$docSt = $pdo->prepare("SELECT d.*, u.email FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.id = ? AND d.status = 'active'");
$docSt->execute([$docId]);
$doctor = $docSt->fetch();

if (!$doctor) {
    redirectWithFlash(APP_URL . '/patient/search_doctors.php', 'danger', 'Doctor not found or inactive.');
}

// Fetch doctor schedule weekly availability
$schedSt = $pdo->prepare("SELECT * FROM doctor_schedule WHERE doctor_id = ? AND is_active = 1 ORDER BY day_of_week");
$schedSt->execute([$docId]);
$schedules = $schedSt->fetchAll();

$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$schedDays = [];
foreach ($schedules as $s) {
    $schedDays[(int)$s['day_of_week']] = $s;
}

// Generate the next 7 booking dates
$bookingDates = [];
for ($i = 0; $i < DAYS_AHEAD_BOOKING; $i++) {
    $timestamp = strtotime("+$i days");
    $dateVal   = date('Y-m-d', $timestamp);
    $dow       = (int)date('w', $timestamp);
    
    // Check if this weekday is active in doctor's schedule
    $isAvailable = isset($schedDays[$dow]);
    
    // Also check if this specific date is blocked
    $blockedCheck = $pdo->prepare("SELECT id FROM blocked_slots WHERE doctor_id = ? AND blocked_date = ?");
    $blockedCheck->execute([$docId, $dateVal]);
    if ($blockedCheck->fetch()) {
        $isAvailable = false;
    }
    
    $bookingDates[] = [
        'date' => $dateVal,
        'day_name' => date('D', $timestamp),
        'day_num' => date('d', $timestamp),
        'month' => date('M', $timestamp),
        'available' => $isAvailable
    ];
}

$pageTitle   = 'Dr. ' . $doctor['full_name'];
$currentPage = 'Find a Doctor';

// Load extra JS for booking
$extraJs = ['assets/js/booking.js'];

include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Doctor Profile</div>
    <div class="topbar-actions">
      <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-outline-custom">
        <i class="bi bi-arrow-left me-1"></i>Back to Search
      </a>
    </div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <div class="row g-3">
      <!-- Doctor Detail Card -->
      <div class="col-12 col-lg-5 fade-in-up">
        <div class="card h-100">
          <div class="card-body text-center">
            <?php if ($doctor['photo']): ?>
              <img src="<?= APP_URL . '/' . htmlspecialchars($doctor['photo']) ?>" alt="Doctor Photo" class="rounded-circle img-thumbnail bg-dark-custom mb-3" style="width:140px;height:140px;object-fit:cover;border-color:var(--border-color)">
            <?php else: ?>
              <div class="rounded-circle d-flex align-items-center justify-content-center bg-dark-custom text-primary mb-3 mx-auto" style="width:140px;height:140px;font-size:72px;border:1px solid var(--border-color)">
                👨‍⚕️
              </div>
            <?php endif; ?>
            
            <h3 style="font-weight:800;color:#f8fafc">Dr. <?= htmlspecialchars($doctor['full_name']) ?></h3>
            <span class="badge bg-primary-custom px-3 py-2" style="font-size:13px"><?= htmlspecialchars($doctor['specialization']) ?></span>
            
            <div class="my-3 d-flex justify-content-center gap-3 text-muted" style="font-size:14px">
              <span><i class="bi bi-briefcase me-1"></i><?= (int)$doctor['experience_years'] ?> Yrs Exp</span>
              <span>•</span>
              <span><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($doctor['location'] ?: 'Not Specified') ?></span>
            </div>

            <div class="p-3 rounded mb-4 text-start" style="background:rgba(255,255,255,.02);border:1px solid var(--border-color)">
              <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:14px">
                <span class="text-muted"><i class="bi bi-telephone me-2"></i>Contact</span>
                <span style="font-weight:600"><?= htmlspecialchars($doctor['phone'] ?: '—') ?></span>
              </div>
              <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:14px">
                <span class="text-muted"><i class="bi bi-envelope me-2"></i>Email</span>
                <span style="font-weight:600;font-size:13px"><?= htmlspecialchars($doctor['email']) ?></span>
              </div>
              <div class="d-flex justify-content-between align-items-center" style="font-size:14px">
                <span class="text-muted"><i class="bi bi-currency-rupee me-2"></i>Consultation Fee</span>
                <span style="font-weight:700;color:#10b981">₹<?= number_format($doctor['consultation_fee'], 2) ?></span>
              </div>
            </div>

            <div class="text-start">
              <h5 style="font-weight:700">Biography</h5>
              <p style="font-size:13px;color:var(--text-muted);line-height:1.6">
                <?= nl2br(htmlspecialchars($doctor['bio'] ?: 'No biography provided.')) ?>
              </p>
            </div>
          </div>
        </div>
      </div>

      <!-- Scheduler Widget -->
      <div class="col-12 col-lg-7 fade-in-up">
        <div class="card h-100">
          <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-calendar-event me-2 text-primary"></i>Book an Appointment</h5>
          </div>
          <div class="card-body">
            <!-- Booking steps visual indicator -->
            <div class="booking-steps mb-4">
              <div class="step active">
                <div class="step-num">1</div>
                <div class="step-label">Select Date</div>
              </div>
              <div class="step-line"></div>
              <div class="step">
                <div class="step-num">2</div>
                <div class="step-label">Select Time</div>
              </div>
              <div class="step-line"></div>
              <div class="step">
                <div class="step-num">3</div>
                <div class="step-label">Confirm</div>
              </div>
            </div>

            <input type="hidden" id="doctorId" value="<?= $doctor['id'] ?>">

            <!-- Step 1: Date Picker -->
            <h6 class="mb-2" style="font-weight:700"><i class="bi bi-calendar3 me-2 text-muted"></i>1. Select Date</h6>
            <div class="d-flex gap-2 overflow-auto pb-2 mb-4">
              <?php foreach ($bookingDates as $bd): ?>
                <?php if ($bd['available']): ?>
                  <button type="button" class="date-btn" data-date="<?= $bd['date'] ?>">
                    <span class="month"><?= $bd['month'] ?></span>
                    <span class="day"><?= $bd['day_num'] ?></span>
                    <span class="weekday"><?= $bd['day_name'] ?></span>
                  </button>
                <?php else: ?>
                  <button type="button" class="date-btn disabled" disabled title="Not Available">
                    <span class="month"><?= $bd['month'] ?></span>
                    <span class="day"><?= $bd['day_num'] ?></span>
                    <span class="weekday" style="color:#ef4444">Closed</span>
                  </button>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>

            <!-- Step 2: Time Slots -->
            <h6 class="mb-2" style="font-weight:700"><i class="bi bi-clock me-2 text-muted"></i>2. Choose Time Slot</h6>
            <div id="slotContainer" class="mb-4">
              <p class="text-muted text-center py-4">Select a date first to view available slots.</p>
            </div>

            <!-- Step 3: Booking Summary & Confirm Form -->
            <div id="bookingSummary" class="card d-none" style="background:rgba(26,86,219,.08);border:1px solid rgba(26,86,219,.3)">
              <div class="card-body">
                <h6 style="font-weight:700;color:#60a5fa"><i class="bi bi-info-circle-fill me-2"></i>Booking Summary</h6>
                <div class="row g-2 my-2 text-muted" style="font-size:14px">
                  <div class="col-6">Doctor: <strong class="text-light">Dr. <?= htmlspecialchars($doctor['full_name']) ?></strong></div>
                  <div class="col-6">Fee: <strong class="text-success">₹<?= number_format($doctor['consultation_fee'], 2) ?></strong></div>
                  <div class="col-6">Date: <strong class="text-light" id="summaryDate">—</strong></div>
                  <div class="col-6">Time: <strong class="text-light" id="summaryTime">—</strong></div>
                </div>
                <form action="<?= APP_URL ?>/patient/book_appointment.php" method="POST" class="mt-3">
                  <?php csrfField(); ?>
                  <input type="hidden" name="doctor_id" value="<?= $doctor['id'] ?>">
                  <input type="hidden" name="slot_id" id="selectedSlotId">
                  <input type="hidden" name="date" id="selectedDate">
                  <input type="hidden" name="slot_time" id="selectedSlotTime">
                  
                  <div class="mb-3">
                    <label class="form-label" style="font-size:12px;font-weight:600">Chief Complaint / Notes (Optional)</label>
                    <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Briefly describe symptoms..."></textarea>
                  </div>
                  
                  <button type="submit" class="btn btn-primary-custom w-100">
                    <i class="bi bi-calendar-check me-1"></i>Confirm Appointment Bookings
                  </button>
                </form>
              </div>
            </div>

          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
