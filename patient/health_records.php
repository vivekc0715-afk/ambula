<?php
// ============================================================
// Ambula Health — Patient: Health Records & Prescriptions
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

$viewRxId = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$selectedRx = null;

if ($viewRxId) {
    // Fetch specific prescription and verify it belongs to this patient
    $rxSt = $pdo->prepare("
        SELECT pr.*, a.booking_id, a.id AS appt_id,
               d.full_name AS doctor_name, d.specialization,
               s.slot_date, s.slot_time
        FROM prescriptions pr
        JOIN appointments a ON pr.appointment_id = a.id
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        WHERE pr.id = ? AND a.patient_id = ?
    ");
    $rxSt->execute([$viewRxId, $patientId]);
    $selectedRx = $rxSt->fetch();
}

// Fetch all health records / prescriptions for this patient
$recordsSt = $pdo->prepare("
    SELECT pr.id AS rx_id, pr.diagnosis, pr.created_at AS rx_date,
           a.booking_id, a.id AS appt_id,
           d.full_name AS doctor_name, d.specialization,
           s.slot_date,
           (SELECT dispensed_at FROM medicines_dispensed md WHERE md.appointment_id = a.id) AS dispensed_date
    FROM prescriptions pr
    JOIN appointments a ON pr.appointment_id = a.id
    JOIN doctors d ON a.doctor_id = d.id
    JOIN slots s ON a.slot_id = s.id
    WHERE a.patient_id = ?
    ORDER BY s.slot_date DESC, s.slot_time DESC
");
$recordsSt->execute([$patientId]);
$records = $recordsSt->fetchAll();

$pageTitle   = 'My Health Records';
$currentPage = 'Health Records';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">My Health Records</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <div class="row g-3">
      <?php if ($selectedRx): 
        $medicines = json_decode($selectedRx['medicines'], true) ?: [];
      ?>
        <!-- Prescription Details View -->
        <div class="col-12 col-lg-8 fade-in-up">
          <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
              <h5 class="mb-0"><i class="bi bi-file-earmark-medical text-primary me-2"></i>Prescription Details</h5>
              <a href="<?= APP_URL ?>/pdf/prescription_pdf.php?id=<?= $selectedRx['appt_id'] ?>" target="_blank" class="btn btn-sm btn-success-custom">
                <i class="bi bi-download me-1"></i>Download PDF
              </a>
            </div>
            <div class="card-body">
              <div class="row g-2 mb-4 p-3 rounded" style="background:rgba(255,255,255,.02);border:1px solid var(--border-color)">
                <div class="col-6">
                  <span class="text-muted d-block" style="font-size:11px">PRESCRIBING DOCTOR</span>
                  <strong>Dr. <?= htmlspecialchars($selectedRx['doctor_name']) ?></strong>
                  <small class="text-muted d-block"><?= htmlspecialchars($selectedRx['specialization']) ?></small>
                </div>
                <div class="col-6 text-end">
                  <span class="text-muted d-block" style="font-size:11px">VISIT DATE</span>
                  <strong><?= formatDate($selectedRx['slot_date']) ?></strong>
                  <small class="text-muted d-block"><?= formatTime($selectedRx['slot_time']) ?></small>
                </div>
                <div class="col-12 mt-2 pt-2 border-top border-secondary">
                  <span class="text-muted d-block" style="font-size:11px">BOOKING ID</span>
                  <code style="color:#60a5fa"><?= htmlspecialchars($selectedRx['booking_id']) ?></code>
                </div>
              </div>

              <!-- Diagnosis -->
              <h6 class="text-primary" style="font-weight:700">Diagnosis</h6>
              <p class="p-3 rounded mb-4" style="background:rgba(255,255,255,.01);border:1px solid var(--border-color);font-size:14px">
                <?= nl2br(htmlspecialchars($selectedRx['diagnosis'])) ?>
              </p>

              <!-- Medicines Table -->
              <h6 class="text-primary" style="font-weight:700">Prescribed Medicines</h6>
              <div class="table-responsive mb-4">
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
                      <tr><td colspan="4" class="text-center">No medicines prescribed.</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <!-- Additional Notes -->
              <?php if ($selectedRx['notes']): ?>
                <h6 class="text-primary" style="font-weight:700">Instructions / Notes</h6>
                <p class="p-3 rounded mb-4" style="background:rgba(255,255,255,.01);border:1px solid var(--border-color);font-size:13px;line-height:1.6">
                  <?= nl2br(htmlspecialchars($selectedRx['notes'])) ?>
                </p>
              <?php endif; ?>

              <!-- Follow up date -->
              <?php if ($selectedRx['follow_up_date']): ?>
                <div class="p-3 rounded text-warning d-flex align-items-center gap-2" style="background:rgba(234,179,8,.05);border:1px solid rgba(234,179,8,.2);font-size:13px">
                  <i class="bi bi-calendar-event-fill"></i>
                  <span>Follow-up scheduled on or after: <strong><?= formatDate($selectedRx['follow_up_date']) ?></strong></span>
                </div>
              <?php endif; ?>

            </div>
          </div>
        </div>
      <?php endif; ?>

      <!-- Records List -->
      <div class="col-12 <?= $selectedRx ? 'col-lg-4' : 'col-12' ?> fade-in-up">
        <div class="card">
          <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2 text-info"></i>History</h5>
          </div>
          <div class="card-body p-0">
            <div class="list-group list-group-flush bg-transparent">
              <?php if ($records): foreach ($records as $r): 
                $activeClass = ($viewRxId === (int)$r['rx_id']) ? 'active' : '';
              ?>
                <a href="?view=<?= $r['rx_id'] ?>" class="list-group-item list-group-item-action bg-transparent text-light border-secondary p-3 d-flex flex-column gap-1 <?= $activeClass ?>" style="border-left: 3px solid <?= $activeClass ? '#1a56db' : 'transparent' ?>">
                  <div class="d-flex justify-content-between align-items-start">
                    <strong style="font-size:14px">Dr. <?= htmlspecialchars($r['doctor_name']) ?></strong>
                    <small style="font-size:11px;color:var(--text-muted)"><?= formatDate($r['slot_date']) ?></small>
                  </div>
                  <div class="text-muted" style="font-size:12px"><?= htmlspecialchars($r['specialization']) ?></div>
                  <div class="text-muted line-clamp-1 mt-1" style="font-size:12px">
                    <span class="text-primary">Diag:</span> <?= htmlspecialchars($r['diagnosis']) ?>
                  </div>
                  <div class="mt-2 d-flex justify-content-between align-items-center">
                    <span class="badge bg-secondary-custom" style="font-size:10px">ID: <?= htmlspecialchars($r['booking_id']) ?></span>
                    <?php if ($r['dispensed_date']): ?>
                      <span class="badge bg-success bg-opacity-20 text-success" style="font-size:10px"><i class="bi bi-check-circle-fill me-1"></i>Dispensed</span>
                    <?php else: ?>
                      <span class="badge bg-warning bg-opacity-10 text-warning" style="font-size:10px"><i class="bi bi-hourglass-split me-1"></i>Pending Pharmacy</span>
                    <?php endif; ?>
                  </div>
                </a>
              <?php endforeach; else: ?>
                <div class="text-center py-5 text-muted">
                  <div style="font-size:40px">📁</div>
                  <p class="mb-0" style="font-size:13px">No medical records or prescriptions found.</p>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
