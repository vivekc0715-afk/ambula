<?php
// ============================================================
// Ambula Health — Doctor: All Appointments
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireDoctor();

$pdo    = db();
$userId = currentUserId();
$docSt  = $pdo->prepare("SELECT id FROM doctors WHERE user_id=?"); $docSt->execute([$userId]);
$doctor = $docSt->fetch();
if (!$doctor) redirect(APP_URL . '/auth/logout.php');
$docId  = $doctor['id'];

$filter = $_GET['filter'] ?? 'upcoming';
$sql    = "SELECT a.*, p.full_name AS patient_name, p.phone, p.age, p.blood_group,
                  s.slot_date, s.slot_time
           FROM appointments a
           JOIN patients p ON a.patient_id=p.id
           JOIN slots s ON a.slot_id=s.id
           WHERE a.doctor_id=?";
$params = [$docId];

switch ($filter) {
    case 'today':    $sql .= " AND DATE(s.slot_date)=CURDATE()"; break;
    case 'completed':$sql .= " AND a.status='completed'"; break;
    case 'cancelled':$sql .= " AND a.status='cancelled'"; break;
    default:         $sql .= " AND s.slot_date >= CURDATE() AND a.status IN ('confirmed','pending')"; break;
}
$sql .= " ORDER BY s.slot_date, s.slot_time LIMIT 200";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$appts = $stmt->fetchAll();

$pageTitle   = 'Appointments';
$currentPage = 'Appointments';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">My Appointments</div>
  </div>
  <div class="page-content">
    <!-- Filter Tabs -->
    <div class="d-flex gap-2 mb-4 flex-wrap">
      <?php foreach (['upcoming'=>'Upcoming','today'=>'Today','completed'=>'Completed','cancelled'=>'Cancelled'] as $k=>$v): ?>
        <a href="?filter=<?= $k ?>" class="btn btn-sm <?= $filter===$k?'btn-primary-custom':'btn-outline-custom' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-calendar-check me-2"></i><?= ucfirst($filter) ?> Appointments (<?= count($appts) ?>)</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Queue</th><th>Patient</th><th>Age / Blood</th><th>Phone</th><th>Date</th><th>Time</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php if ($appts): foreach ($appts as $a): ?>
              <tr>
                <td><div class="queue-badge-sm"><?= $a['queue_number'] ?></div></td>
                <td><strong><?= htmlspecialchars($a['patient_name']) ?></strong></td>
                <td><?= $a['age']?$a['age'].'y':'—' ?> / <?= htmlspecialchars($a['blood_group']?:'—') ?></td>
                <td><?= htmlspecialchars($a['phone']?:'—') ?></td>
                <td><?= formatDate($a['slot_date']) ?></td>
                <td><?= formatTime($a['slot_time']) ?></td>
                <td><span class="badge-status badge-<?= $a['status'] ?>">● <?= ucfirst($a['status']) ?></span></td>
                <td>
                  <a href="<?= APP_URL ?>/doctor/consultation.php?id=<?= $a['id'] ?>" class="btn btn-sm btn-primary-custom">
                    <i class="bi bi-clipboard2-pulse"></i>
                    <?= $a['status']==='completed' ? ' View' : ' Consult' ?>
                  </a>
                </td>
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
