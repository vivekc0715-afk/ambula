<?php
// ============================================================
// Ambula Health — Admin Dashboard
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo = db();

// Stats
$stats = [
    'doctors'    => $pdo->query("SELECT COUNT(*) FROM doctors WHERE status='active'")->fetchColumn(),
    'patients'   => $pdo->query("SELECT COUNT(*) FROM patients")->fetchColumn(),
    'total_appt' => $pdo->query("SELECT COUNT(*) FROM appointments WHERE status!='cancelled'")->fetchColumn(),
    'today_appt' => $pdo->query("SELECT COUNT(*) FROM appointments a JOIN slots s ON a.slot_id=s.id WHERE DATE(s.slot_date)=CURDATE() AND a.status!='cancelled'")->fetchColumn(),
];

// Recent appointments
$recentAppts = $pdo->query("
    SELECT a.booking_id, a.status, a.created_at,
           p.full_name AS patient_name, d.full_name AS doctor_name,
           s.slot_date, s.slot_time
    FROM appointments a
    JOIN patients p ON a.patient_id=p.id
    JOIN doctors  d ON a.doctor_id=d.id
    JOIN slots    s ON a.slot_id=s.id
    ORDER BY a.created_at DESC LIMIT 10
")->fetchAll();

// Recent doctors
$recentDoctors = $pdo->query("
    SELECT d.full_name, d.specialization, d.status, d.created_at, u.email
    FROM doctors d JOIN users u ON d.user_id=u.id
    ORDER BY d.created_at DESC LIMIT 5
")->fetchAll();

$pageTitle   = 'Admin Dashboard';
$currentPage = 'Dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <!-- Topbar -->
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Dashboard</div>
    <div class="topbar-actions">
      <span style="font-size:13px;color:var(--text-muted)"><?= date('D, d M Y') ?></span>
      <a href="<?= APP_URL ?>/admin/doctor_form.php" class="btn btn-primary-custom btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Add Doctor
      </a>
    </div>
  </div>

  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Stats -->
    <div class="row g-3 mb-4">
      <?php
      $statData = [
        ['label'=>'Active Doctors',      'value'=>$stats['doctors'],    'icon'=>'person-badge',    'type'=>'primary'],
        ['label'=>'Total Patients',      'value'=>$stats['patients'],   'icon'=>'people',          'type'=>'success'],
        ['label'=>'Total Appointments',  'value'=>$stats['total_appt'], 'icon'=>'calendar-check',  'type'=>'info'],
        ['label'=>"Today's Appointments",'value'=>$stats['today_appt'], 'icon'=>'calendar2-day',   'type'=>'warning'],
      ];
      foreach ($statData as $s): ?>
      <div class="col-6 col-xl-3 fade-in-up">
        <div class="stat-card <?= $s['type'] ?>">
          <div class="stat-icon <?= $s['type'] ?>"><i class="bi bi-<?= $s['icon'] ?>"></i></div>
          <div class="stat-value" data-count="<?= $s['value'] ?>"><?= $s['value'] ?></div>
          <div class="stat-label"><?= $s['label'] ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-3">
      <!-- Recent Appointments -->
      <div class="col-12 col-xl-8 fade-in-up">
        <div class="card">
          <div class="card-header">
            <h5><i class="bi bi-calendar-check me-2 text-primary"></i>Recent Appointments</h5>
            <a href="<?= APP_URL ?>/admin/appointments.php" class="btn btn-outline-custom btn-sm">View All</a>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-dark-custom mb-0">
                <thead><tr>
                  <th>Booking ID</th><th>Patient</th><th>Doctor</th>
                  <th>Date & Time</th><th>Status</th>
                </tr></thead>
                <tbody>
                <?php if ($recentAppts): foreach ($recentAppts as $a): ?>
                  <tr>
                    <td><code style="color:#60a5fa"><?= htmlspecialchars($a['booking_id']) ?></code></td>
                    <td><?= htmlspecialchars($a['patient_name']) ?></td>
                    <td>Dr. <?= htmlspecialchars($a['doctor_name']) ?></td>
                    <td><?= formatDate($a['slot_date']) ?>, <?= formatTime($a['slot_time']) ?></td>
                    <td><span class="badge-status badge-<?= $a['status'] ?>">● <?= ucfirst($a['status']) ?></span></td>
                  </tr>
                <?php endforeach; else: ?>
                  <tr><td colspan="5" class="text-center py-4" style="color:var(--text-muted)">No appointments yet.</td></tr>
                <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- Recent Doctors -->
      <div class="col-12 col-xl-4 fade-in-up">
        <div class="card">
          <div class="card-header">
            <h5><i class="bi bi-person-badge me-2 text-success"></i>Recent Doctors</h5>
            <a href="<?= APP_URL ?>/admin/doctors.php" class="btn btn-outline-custom btn-sm">View All</a>
          </div>
          <div class="card-body p-0">
            <?php if ($recentDoctors): foreach ($recentDoctors as $d): ?>
            <div class="d-flex align-items-center gap-3 px-3 py-3" style="border-bottom:1px solid var(--border-color)">
              <div class="avatar" style="width:40px;height:40px;border-radius:50%;background:var(--gradient-primary);display:flex;align-items:center;justify-content:center;font-weight:700;flex-shrink:0">
                <?= strtoupper(substr($d['full_name'],0,1)) ?>
              </div>
              <div style="flex:1;min-width:0">
                <div style="font-size:14px;font-weight:600">Dr. <?= htmlspecialchars($d['full_name']) ?></div>
                <div style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($d['specialization']) ?></div>
              </div>
              <span class="badge-status badge-<?= $d['status'] ?>"><?= ucfirst($d['status']) ?></span>
            </div>
            <?php endforeach; else: ?>
            <p class="text-center py-4" style="color:var(--text-muted)">No doctors yet.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
