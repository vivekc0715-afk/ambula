<?php
// ============================================================
// Ambula Health — Doctor: Consultation & Prescription
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireDoctor();

$pdo    = db();
$userId = currentUserId();
$docSt  = $pdo->prepare("SELECT id FROM doctors WHERE user_id=?");
$docSt->execute([$userId]);
$doctor = $docSt->fetch();
if (!$doctor) redirect(APP_URL . '/auth/logout.php');
$docId = $doctor['id'];

$apptId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;
if (!$apptId) redirect(APP_URL . '/doctor/appointments.php');

// Load appointment — ensure it belongs to this doctor
$apptSt = $pdo->prepare("
    SELECT a.*, a.booking_id, a.status,
           p.full_name AS patient_name, p.age, p.gender, p.blood_group,
           p.phone, p.medical_conditions, p.current_medications,
           s.slot_date, s.slot_time
    FROM appointments a
    JOIN patients p ON a.patient_id=p.id
    JOIN slots    s ON a.slot_id=s.id
    WHERE a.id=? AND a.doctor_id=?");
$apptSt->execute([$apptId, $docId]);
$appt = $apptSt->fetch();
if (!$appt) redirectWithFlash(APP_URL . '/doctor/appointments.php', 'danger', 'Appointment not found.');

// Load existing prescription
$rxSt = $pdo->prepare("SELECT * FROM prescriptions WHERE appointment_id=?");
$rxSt->execute([$apptId]);
$rx = $rxSt->fetch();

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { $errors[] = 'Invalid request.'; }
    else {
        $diagnosis   = trim($_POST['diagnosis'] ?? '');
        $notes       = trim($_POST['notes'] ?? '');
        $followUp    = trim($_POST['follow_up_date'] ?? '') ?: null;
        $medNames    = $_POST['med_name']    ?? [];
        $medDosages  = $_POST['med_dosage']  ?? [];
        $medDuration = $_POST['med_duration'] ?? [];
        $medInstr    = $_POST['med_instruction'] ?? [];

        if (!$diagnosis) $errors[] = 'Diagnosis is required.';

        if (empty($errors)) {
            $medicines = [];
            foreach ($medNames as $i => $name) {
                $name = trim($name);
                if ($name) {
                    $medicines[] = [
                        'name'        => $name,
                        'dosage'      => trim($medDosages[$i] ?? ''),
                        'duration'    => trim($medDuration[$i] ?? ''),
                        'instruction' => trim($medInstr[$i] ?? ''),
                    ];
                }
            }
            $medJson = json_encode($medicines, JSON_UNESCAPED_UNICODE);

            if ($rx) {
                $pdo->prepare("UPDATE prescriptions SET diagnosis=?,medicines=?,notes=?,follow_up_date=? WHERE appointment_id=?")
                    ->execute([$diagnosis, $medJson, $notes, $followUp, $apptId]);
            } else {
                $pdo->prepare("INSERT INTO prescriptions (appointment_id,diagnosis,medicines,notes,follow_up_date) VALUES (?,?,?,?,?)")
                    ->execute([$apptId, $diagnosis, $medJson, $notes, $followUp]);
            }
            // Mark appointment completed
            $pdo->prepare("UPDATE appointments SET status='completed' WHERE id=?")->execute([$apptId]);
            auditLog($userId, "Prescription saved for appointment $apptId");
            $success = true;
            // Reload
            $rxSt->execute([$apptId]);
            $rx = $rxSt->fetch();
            $appt['status'] = 'completed';
        }
    }
}

$medicines = $rx ? json_decode($rx['medicines'], true) : [];

$pageTitle   = 'Consultation';
$currentPage = 'Consultation';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Consultation — <?= htmlspecialchars($appt['patient_name']) ?></div>
    <div class="topbar-actions">
      <?php if ($appt['status'] === 'completed'): ?>
        <a href="<?= APP_URL ?>/pdf/prescription_pdf.php?id=<?= $apptId ?>" target="_blank" class="btn btn-success-custom btn-sm">
          <i class="bi bi-download me-1"></i>Download PDF
        </a>
      <?php endif; ?>
    </div>
  </div>
  <div class="page-content">
    <?php if ($success): ?>
      <div class="alert alert-success alert-auto-dismiss">✅ Prescription saved and appointment marked as completed!</div>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
    <?php endif; ?>

    <div class="row g-3">
      <!-- Patient Info Card -->
      <div class="col-12 col-lg-4">
        <div class="card mb-3">
          <div class="card-header"><h5><i class="bi bi-person-circle me-2 text-info"></i>Patient Details</h5></div>
          <div class="card-body">
            <?php
            $fields = [
              'Name'               => $appt['patient_name'],
              'Age'                => $appt['age'] ? $appt['age'].' years' : '—',
              'Gender'             => $appt['gender'] ? ucfirst($appt['gender']) : '—',
              'Blood Group'        => $appt['blood_group'] ?: '—',
              'Phone'              => $appt['phone'] ?: '—',
              'Slot'               => formatDate($appt['slot_date']).' '.formatTime($appt['slot_time']),
              'Booking ID'         => $appt['booking_id'],
            ];
            foreach ($fields as $label => $val): ?>
            <div class="d-flex justify-content-between mb-2" style="font-size:13px">
              <span style="color:var(--text-muted);width:120px;flex-shrink:0"><?= $label ?></span>
              <strong><?= htmlspecialchars($val) ?></strong>
            </div>
            <?php endforeach; ?>

            <?php if ($appt['medical_conditions']): ?>
            <hr style="border-color:var(--border-color)">
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Known Conditions</div>
            <div style="font-size:13px"><?= nl2br(htmlspecialchars($appt['medical_conditions'])) ?></div>
            <?php endif; ?>

            <?php if ($appt['current_medications']): ?>
            <hr style="border-color:var(--border-color)">
            <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px">Current Medications</div>
            <div style="font-size:13px"><?= nl2br(htmlspecialchars($appt['current_medications'])) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Prescription Form -->
      <div class="col-12 col-lg-8">
        <div class="card">
          <div class="card-header">
            <h5><i class="bi bi-clipboard2-pulse me-2 text-primary"></i>Digital Prescription</h5>
            <span class="badge-status badge-<?= $appt['status'] ?>"><?= ucfirst($appt['status']) ?></span>
          </div>
          <div class="card-body">
            <form method="POST" data-loading>
              <?php csrfField(); ?>

              <div class="mb-3">
                <label class="form-label">Diagnosis *</label>
                <textarea name="diagnosis" class="form-control" rows="3" placeholder="Enter diagnosis…" required><?= htmlspecialchars($rx['diagnosis'] ?? '') ?></textarea>
              </div>

              <!-- Medicines Table -->
              <div class="mb-3">
                <label class="form-label">Medicines</label>
                <div id="medTable">
                  <?php
                  $meds = $medicines ?: [['name'=>'','dosage'=>'','duration'=>'','instruction'=>'']];
                  foreach ($meds as $i => $med): ?>
                  <div class="med-row row g-2 mb-2 align-items-end">
                    <div class="col-md-3">
                      <input type="text" name="med_name[]" class="form-control" placeholder="Medicine name" value="<?= htmlspecialchars($med['name']) ?>">
                    </div>
                    <div class="col-md-2">
                      <input type="text" name="med_dosage[]" class="form-control" placeholder="Dosage" value="<?= htmlspecialchars($med['dosage']) ?>">
                    </div>
                    <div class="col-md-2">
                      <input type="text" name="med_duration[]" class="form-control" placeholder="Duration" value="<?= htmlspecialchars($med['duration']) ?>">
                    </div>
                    <div class="col-md-4">
                      <input type="text" name="med_instruction[]" class="form-control" placeholder="Instruction (e.g. After meals)" value="<?= htmlspecialchars($med['instruction']) ?>">
                    </div>
                    <div class="col-md-1">
                      <button type="button" class="btn btn-outline-custom btn-sm remove-med" title="Remove"><i class="bi bi-x-lg"></i></button>
                    </div>
                  </div>
                  <?php endforeach; ?>
                </div>
                <button type="button" id="addMed" class="btn btn-outline-custom btn-sm mt-2">
                  <i class="bi bi-plus-lg me-1"></i>Add Medicine
                </button>
              </div>

              <div class="mb-3">
                <label class="form-label">Notes / Instructions</label>
                <textarea name="notes" class="form-control" rows="2" placeholder="Additional notes for patient…"><?= htmlspecialchars($rx['notes'] ?? '') ?></textarea>
              </div>

              <div class="mb-4">
                <label class="form-label">Follow-up Date</label>
                <input type="date" name="follow_up_date" class="form-control" style="max-width:220px" value="<?= htmlspecialchars($rx['follow_up_date'] ?? '') ?>" min="<?= date('Y-m-d') ?>">
              </div>

              <button type="submit" class="btn btn-primary-custom px-5">
                <i class="bi bi-check-circle me-2"></i>Save Prescription & Complete
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>

<script>
const template = `<div class="med-row row g-2 mb-2 align-items-end">
  <div class="col-md-3"><input type="text" name="med_name[]" class="form-control" placeholder="Medicine name"></div>
  <div class="col-md-2"><input type="text" name="med_dosage[]" class="form-control" placeholder="Dosage"></div>
  <div class="col-md-2"><input type="text" name="med_duration[]" class="form-control" placeholder="Duration"></div>
  <div class="col-md-4"><input type="text" name="med_instruction[]" class="form-control" placeholder="Instruction"></div>
  <div class="col-md-1"><button type="button" class="btn btn-outline-custom btn-sm remove-med"><i class="bi bi-x-lg"></i></button></div>
</div>`;

document.getElementById('addMed').addEventListener('click', () => {
  document.getElementById('medTable').insertAdjacentHTML('beforeend', template);
});

document.getElementById('medTable').addEventListener('click', e => {
  if (e.target.closest('.remove-med')) {
    const rows = document.querySelectorAll('.med-row');
    if (rows.length > 1) e.target.closest('.med-row').remove();
  }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
