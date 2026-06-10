<?php
// ============================================================
// Ambula Health — Admin: All Appointments
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo    = db();
$search = trim($_GET['q']      ?? '');
$status = trim($_GET['status'] ?? '');
$date   = trim($_GET['date']   ?? '');

$sql    = "SELECT a.booking_id, a.status, a.queue_number, a.created_at,
                  p.full_name AS patient_name, p.phone AS patient_phone,
                  d.full_name AS doctor_name, d.specialization,
                  s.slot_date, s.slot_time
           FROM appointments a
           JOIN patients p ON a.patient_id=p.id
           JOIN doctors  d ON a.doctor_id=d.id
           JOIN slots    s ON a.slot_id=s.id
           WHERE 1=1";
$params = [];

if ($search) { $sql .= " AND (a.booking_id LIKE ? OR p.full_name LIKE ? OR d.full_name LIKE ?)"; $params = array_merge($params, ["%$search%","%$search%","%$search%"]); }
if ($status) { $sql .= " AND a.status=?"; $params[] = $status; }
if ($date)   { $sql .= " AND s.slot_date=?"; $params[] = $date; }
$sql .= " ORDER BY s.slot_date DESC, s.slot_time DESC LIMIT 200";

$stmt = $pdo->prepare($sql); $stmt->execute($params);
$appts = $stmt->fetchAll();

$pageTitle   = 'Appointments';
$currentPage = 'Appointments';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">All Appointments</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>
    <form method="GET" class="card mb-4">
      <div class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-md-4"><label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Booking ID, patient, doctor…" value="<?= htmlspecialchars($search) ?>"></div>
          <div class="col-md-2"><label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="">All</option>
              <?php foreach (['confirmed','pending','completed','cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="col-md-3"><label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>"></div>
          <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary-custom flex-fill">Filter</button>
            <a href="<?= APP_URL ?>/admin/appointments.php" class="btn btn-outline-custom">Reset</a>
          </div>
        </div>
      </div>
    </form>
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-calendar-check me-2"></i>Appointments (<?= count($appts) ?>)</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Booking ID</th><th>Patient</th><th>Doctor</th><th>Specialization</th><th>Date</th><th>Time</th><th>Queue</th><th>Status</th></tr></thead>
            <tbody>
            <?php if ($appts): foreach ($appts as $a): ?>
              <tr>
                <td><code style="color:#60a5fa"><?= htmlspecialchars($a['booking_id']) ?></code></td>
                <td><?= htmlspecialchars($a['patient_name']) ?><br><small style="color:var(--text-muted)"><?= htmlspecialchars($a['patient_phone'] ?? '') ?></small></td>
                <td>Dr. <?= htmlspecialchars($a['doctor_name']) ?></td>
                <td><?= htmlspecialchars($a['specialization']) ?></td>
                <td><?= formatDate($a['slot_date']) ?></td>
                <td><?= formatTime($a['slot_time']) ?></td>
                <td><div class="queue-badge-sm"><?= $a['queue_number'] ?></div></td>
                <td><span class="badge-status badge-<?= $a['status'] ?>">● <?= ucfirst($a['status']) ?></span></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="8" class="text-center py-5" style="color:var(--text-muted)">No appointments found.</td></tr>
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
