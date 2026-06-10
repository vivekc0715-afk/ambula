<?php
// ============================================================
// Ambula Health — Medicine Counter Portal
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireCounter();

$pdo = db();
$search = trim($_GET['q'] ?? '');
$appointment = null;
$prescription = null;
$medicines = [];
$dispensed = null;

if ($search) {
    // Lookup appointment by Booking ID or Patient Name
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.status,
               p.full_name AS patient_name, p.age, p.gender, p.phone,
               d.full_name AS doctor_name,
               s.slot_date
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        WHERE a.booking_id = ? OR p.full_name LIKE ?
        ORDER BY s.slot_date DESC LIMIT 1
    ");
    $stmt->execute([$search, "%$search%"]);
    $appointment = $stmt->fetch();

    if ($appointment) {
        // Fetch prescription
        $rxSt = $pdo->prepare("SELECT * FROM prescriptions WHERE appointment_id = ?");
        $rxSt->execute([$appointment['id']]);
        $prescription = $rxSt->fetch();

        if ($prescription) {
            $medicines = json_decode($prescription['medicines'], true) ?: [];
        }

        // Fetch dispensing status
        $dispSt = $pdo->prepare("SELECT * FROM medicines_dispensed WHERE appointment_id = ?");
        $dispSt->execute([$appointment['id']]);
        $dispensed = $dispSt->fetch();
    }
}

// Handle POST to mark dispensed
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dispense_appt_id'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid session.');
        redirect(APP_URL . '/counter/index.php' . ($search ? '?q=' . urlencode($search) : ''));
    }

    $apptId = (int)$_POST['dispense_appt_id'];
    $userEmail = $_SESSION['email'] ?? 'counter@ambula.local';

    // Verify it is completed and has prescription
    $checkSt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.status,
               (SELECT COUNT(*) FROM prescriptions p WHERE p.appointment_id = a.id) AS has_rx
        FROM appointments a
        WHERE a.id = ?
    ");
    $checkSt->execute([$apptId]);
    $appt = $checkSt->fetch();

    if ($appt && $appt['status'] === 'completed' && $appt['has_rx']) {
        // Double check if already dispensed
        $doubleSt = $pdo->prepare("SELECT id FROM medicines_dispensed WHERE appointment_id = ?");
        $doubleSt->execute([$apptId]);
        if (!$doubleSt->fetch()) {
            $pdo->prepare("INSERT INTO medicines_dispensed (appointment_id, dispensed_by, dispensed_at) VALUES (?, ?, NOW())")
                ->execute([$apptId, $userEmail]);
            
            auditLog(currentUserId(), "Dispensed medicines for appointment ID " . $appt['booking_id']);
            setFlash('success', "Medicines for Booking ID " . $appt['booking_id'] . " marked as dispensed.");
        } else {
            setFlash('warning', "Medicines already dispensed for this booking.");
        }
    } else {
        setFlash('danger', "Invalid appointment or prescription not generated yet.");
    }

    redirect(APP_URL . '/counter/index.php?q=' . urlencode($search ?: $appt['booking_id']));
}

$pageTitle = 'Medicine Counter';
include __DIR__ . '/../includes/header.php';
?>
<!-- Top Navigation Header -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark-custom border-bottom border-secondary px-3 mb-4" style="background:#0f172a">
  <div class="container-fluid">
    <span class="navbar-brand d-flex align-items-center gap-2" style="font-weight:800;color:#f8fafc">
      <span style="font-size:24px">💊</span> Ambula Medicine Counter
    </span>
    <div class="d-flex align-items-center gap-3">
      <span class="text-muted" style="font-size:13px"><i class="bi bi-person me-1"></i><?= htmlspecialchars($_SESSION['email'] ?? 'Counter Staff') ?></span>
      <a href="<?= APP_URL ?>/auth/logout.php" class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-left me-1"></i>Logout</a>
    </div>
  </div>
</nav>

<div class="container" style="max-width:960px">
  <?php renderFlash(); ?>

  <!-- Search Card -->
  <div class="card mb-4 fade-in-up">
    <div class="card-body">
      <h4 style="font-weight:700" class="mb-3 text-light">Prescription Lookup</h4>
      <form method="GET" class="row g-2">
        <div class="col-12 col-md-9">
          <div class="input-group">
            <span class="input-group-text bg-dark-custom border-secondary text-muted"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control form-control-lg" placeholder="Enter Booking ID (e.g. AMB...) or Patient Full Name" value="<?= htmlspecialchars($search) ?>" required autocomplete="off">
          </div>
        </div>
        <div class="col-12 col-md-3">
          <button type="submit" class="btn btn-primary-custom btn-lg w-100">Find Prescription</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Results Section -->
  <?php if ($search): ?>
    <?php if ($appointment): ?>
      <?php if ($prescription): ?>
        <div class="row g-3 fade-in-up">
          <!-- Patient & Visit Details -->
          <div class="col-12 col-md-4">
            <div class="card h-100">
              <div class="card-header">
                <h5><i class="bi bi-person-circle text-info me-2"></i>Patient Details</h5>
              </div>
              <div class="card-body">
                <div class="mb-3">
                  <span class="text-muted d-block" style="font-size:11px">NAME</span>
                  <strong class="text-light" style="font-size:15px"><?= htmlspecialchars($appointment['patient_name']) ?></strong>
                </div>
                <div class="mb-3 row">
                  <div class="col-6">
                    <span class="text-muted d-block" style="font-size:11px">AGE / GENDER</span>
                    <strong class="text-light"><?= $appointment['age'] ? $appointment['age'] . 'y' : '—' ?> / <?= $appointment['gender'] ? ucfirst($appointment['gender']) : '—' ?></strong>
                  </div>
                  <div class="col-6">
                    <span class="text-muted d-block" style="font-size:11px">BOOKING ID</span>
                    <code style="color:#60a5fa;font-weight:bold"><?= htmlspecialchars($appointment['booking_id']) ?></code>
                  </div>
                </div>
                <div class="mb-3">
                  <span class="text-muted d-block" style="font-size:11px">PHONE</span>
                  <strong class="text-light"><?= htmlspecialchars($appointment['phone'] ?: '—') ?></strong>
                </div>
                <div class="mb-3">
                  <span class="text-muted d-block" style="font-size:11px">VISIT DATE & DOCTOR</span>
                  <strong class="text-light"><?= formatDate($appointment['slot_date']) ?></strong>
                  <small class="text-muted d-block">Dr. <?= htmlspecialchars($appointment['doctor_name']) ?></small>
                </div>
              </div>
            </div>
          </div>

          <!-- Prescription Details -->
          <div class="col-12 col-md-8">
            <div class="card h-100">
              <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="bi bi-prescription text-primary me-2"></i>Prescribed Medicines</h5>
                <?php if ($dispensed): ?>
                  <span class="badge bg-success bg-opacity-20 text-success"><i class="bi bi-check-circle-fill me-1"></i>Dispensed</span>
                <?php else: ?>
                  <span class="badge bg-warning bg-opacity-10 text-warning"><i class="bi bi-hourglass-split me-1"></i>Pending</span>
                <?php endif; ?>
              </div>
              <div class="card-body">
                <div class="mb-3">
                  <span class="text-muted d-block" style="font-size:11px">DIAGNOSIS</span>
                  <p class="p-2 rounded bg-dark-custom border border-secondary text-light mb-0" style="font-size:13px">
                    <?= nl2br(htmlspecialchars($prescription['diagnosis'])) ?>
                  </p>
                </div>

                <div class="table-responsive mb-3">
                  <table class="table table-dark-custom" style="font-size:13px">
                    <thead>
                      <tr>
                        <th>Medicine</th>
                        <th>Dosage</th>
                        <th>Duration</th>
                        <th>Instruction</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php if ($medicines): foreach ($medicines as $med): ?>
                        <tr>
                          <td><strong><?= htmlspecialchars($med['name']) ?></strong></td>
                          <td><?= htmlspecialchars($med['dosage'] ?: '—') ?></td>
                          <td><?= htmlspecialchars($med['duration'] ?: '—') ?></td>
                          <td><span class="text-muted"><?= htmlspecialchars($med['instruction'] ?: '—') ?></span></td>
                        </tr>
                      <?php endforeach; else: ?>
                        <tr><td colspan="4" class="text-center text-muted">No medicines listed.</td></tr>
                      <?php endif; ?>
                    </tbody>
                  </table>
                </div>

                <?php if ($prescription['notes']): ?>
                  <div class="mb-4">
                    <span class="text-muted d-block" style="font-size:11px">DOCTOR INSTRUCTIONS</span>
                    <p class="text-muted" style="font-size:12px;line-height:1.4"><?= nl2br(htmlspecialchars($prescription['notes'])) ?></p>
                  </div>
                <?php endif; ?>

                <div class="border-top border-secondary pt-3 mt-3">
                  <?php if ($dispensed): ?>
                    <div class="alert alert-success d-flex align-items-center gap-2 mb-0" style="font-size:13px">
                      <i class="bi bi-check-circle-fill"></i>
                      <div>
                        Dispensed on: <strong><?= formatDateTime($dispensed['dispensed_at']) ?></strong><br>
                        Dispensed by: <strong><?= htmlspecialchars($dispensed['dispensed_by']) ?></strong>
                      </div>
                    </div>
                  <?php else: ?>
                    <form method="POST">
                      <?php csrfField(); ?>
                      <input type="hidden" name="dispense_appt_id" value="<?= $appointment['id'] ?>">
                      <button type="submit" class="btn btn-success-custom w-100 btn-lg">
                        <i class="bi bi-check-lg me-2"></i>Mark as Dispensed & Handover
                      </button>
                    </form>
                  <?php endif; ?>
                </div>

              </div>
            </div>
          </div>
        </div>
      <?php else: ?>
        <!-- Appointment completed but no prescription yet -->
        <div class="card text-center py-5 fade-in-up">
          <div class="card-body">
            <div style="font-size:48px">📝</div>
            <h4 class="text-light mt-3" style="font-weight:700">Prescription Pending</h4>
            <p class="text-muted">The appointment for <strong><?= htmlspecialchars($appointment['patient_name']) ?></strong> exists, but the doctor has not saved a prescription yet.</p>
          </div>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <!-- Appointment not found -->
      <div class="card text-center py-5 fade-in-up" style="border-style:dashed">
        <div class="card-body">
          <div style="font-size:48px">❓</div>
          <h4 class="text-light mt-3" style="font-weight:700">No Booking Found</h4>
          <p class="text-muted">Could not find any active booking or patient matching "<strong><?= htmlspecialchars($search) ?></strong>".</p>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
