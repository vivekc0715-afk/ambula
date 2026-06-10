<?php
// ============================================================
// Ambula Health — Admin: Reports
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo   = db();
$from  = $_GET['from'] ?? date('Y-m-01');
$to    = $_GET['to']   ?? date('Y-m-d');

// Appointments per day (last 30 days)
$perDay = $pdo->prepare("
    SELECT DATE(s.slot_date) AS day, COUNT(*) AS cnt
    FROM appointments a JOIN slots s ON a.slot_id=s.id
    WHERE s.slot_date BETWEEN ? AND ? AND a.status != 'cancelled'
    GROUP BY DATE(s.slot_date) ORDER BY day");
$perDay->execute([$from, $to]);
$perDayData = $perDay->fetchAll();

// Top doctors
$topDocs = $pdo->prepare("
    SELECT d.full_name, d.specialization, COUNT(a.id) AS total
    FROM appointments a JOIN doctors d ON a.doctor_id=d.id
    WHERE a.status='completed'
    GROUP BY a.doctor_id ORDER BY total DESC LIMIT 10");
$topDocs->execute();
$topDoctors = $topDocs->fetchAll();

// Status breakdown
$breakdown = $pdo->query("
    SELECT status, COUNT(*) AS cnt FROM appointments GROUP BY status")->fetchAll();

// Dispensed prescriptions
$dispensed = $pdo->query("SELECT COUNT(*) FROM medicines_dispensed")->fetchColumn();

// Revenue (fees)
$revenue = $pdo->query("
    SELECT COALESCE(SUM(d.consultation_fee),0) AS total
    FROM appointments a JOIN doctors d ON a.doctor_id=d.id
    WHERE a.status='completed'")->fetchColumn();

$pageTitle   = 'Reports';
$currentPage = 'Reports';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Reports & Analytics</div>
  </div>
  <div class="page-content">
    <!-- Date Range Filter -->
    <form method="GET" class="card mb-4">
      <div class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-md-3"><label class="form-label">From</label>
            <input type="date" name="from" class="form-control" value="<?= $from ?>"></div>
          <div class="col-md-3"><label class="form-label">To</label>
            <input type="date" name="to" class="form-control" value="<?= $to ?>"></div>
          <div class="col-md-2"><button type="submit" class="btn btn-primary-custom w-100 mt-3">Apply</button></div>
        </div>
      </div>
    </form>

    <!-- Summary Stats -->
    <div class="row g-3 mb-4">
      <?php
      $statMap = ['confirmed'=>0,'completed'=>0,'cancelled'=>0,'pending'=>0];
      foreach ($breakdown as $b) $statMap[$b['status']] = $b['cnt'];
      $total = array_sum($statMap);
      ?>
      <div class="col-6 col-md-3"><div class="stat-card primary">
        <div class="stat-icon primary"><i class="bi bi-calendar-check"></i></div>
        <div class="stat-value"><?= $total ?></div>
        <div class="stat-label">Total Appointments</div>
      </div></div>
      <div class="col-6 col-md-3"><div class="stat-card success">
        <div class="stat-icon success"><i class="bi bi-check-circle"></i></div>
        <div class="stat-value"><?= $statMap['completed'] ?></div>
        <div class="stat-label">Completed</div>
      </div></div>
      <div class="col-6 col-md-3"><div class="stat-card warning">
        <div class="stat-icon warning"><i class="bi bi-capsule"></i></div>
        <div class="stat-value"><?= $dispensed ?></div>
        <div class="stat-label">Medicines Dispensed</div>
      </div></div>
      <div class="col-6 col-md-3"><div class="stat-card info">
        <div class="stat-icon info"><i class="bi bi-currency-rupee"></i></div>
        <div class="stat-value">₹<?= number_format((float)$revenue,0) ?></div>
        <div class="stat-label">Est. Revenue</div>
      </div></div>
    </div>

    <div class="row g-3">
      <!-- Appointments per day chart -->
      <div class="col-12 col-xl-7">
        <div class="card">
          <div class="card-header"><h5><i class="bi bi-bar-chart me-2"></i>Appointments Per Day</h5></div>
          <div class="card-body">
            <canvas id="apptChart" height="200"></canvas>
          </div>
        </div>
      </div>
      <!-- Top Doctors -->
      <div class="col-12 col-xl-5">
        <div class="card">
          <div class="card-header"><h5><i class="bi bi-trophy me-2"></i>Top Doctors (Completed)</h5></div>
          <div class="card-body p-0">
            <?php if ($topDoctors): foreach ($topDoctors as $i => $d): ?>
            <div class="d-flex align-items-center gap-3 px-3 py-3" style="border-bottom:1px solid var(--border-color)">
              <div style="width:28px;height:28px;border-radius:50%;background:var(--gradient-primary);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0"><?= $i+1 ?></div>
              <div style="flex:1">
                <div style="font-size:14px;font-weight:600">Dr. <?= htmlspecialchars($d['full_name']) ?></div>
                <div style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($d['specialization']) ?></div>
              </div>
              <div style="font-size:18px;font-weight:800;font-family:'Outfit',sans-serif;color:#60a5fa"><?= $d['total'] ?></div>
            </div>
            <?php endforeach; else: ?>
              <p class="text-center py-4" style="color:var(--text-muted)">No completed consultations yet.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const labels = <?= json_encode(array_column($perDayData, 'day')) ?>;
const data   = <?= json_encode(array_column($perDayData, 'cnt')) ?>;
new Chart(document.getElementById('apptChart'), {
  type: 'bar',
  data: {
    labels,
    datasets: [{
      label: 'Appointments',
      data,
      backgroundColor: 'rgba(26,86,219,.6)',
      borderColor: '#1a56db',
      borderWidth: 2,
      borderRadius: 6,
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color: '#64748b' }, grid: { color: 'rgba(255,255,255,.05)' } },
      y: { ticks: { color: '#64748b', stepSize: 1 }, grid: { color: 'rgba(255,255,255,.05)' } }
    }
  }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
