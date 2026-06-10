<?php
// ============================================================
// Ambula Health — Admin: Manage Patients
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo    = db();
$search = trim($_GET['q'] ?? '');

$sql    = "SELECT p.*, u.email, u.is_verified, u.created_at AS registered_at
           FROM patients p JOIN users u ON p.user_id=u.id WHERE 1=1";
$params = [];
if ($search) { $sql .= " AND (p.full_name LIKE ? OR u.email LIKE ? OR p.phone LIKE ?)"; $params = ["%$search%","%$search%","%$search%"]; }
$sql .= " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$patients = $stmt->fetchAll();

$pageTitle   = 'Patients';
$currentPage = 'Patients';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Patients</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>
    <form method="GET" class="card mb-4">
      <div class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-md-7"><label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Name, email or phone…" value="<?= htmlspecialchars($search) ?>"></div>
          <div class="col-md-3 d-flex gap-2 align-items-end">
            <button type="submit" class="btn btn-primary-custom flex-fill">Search</button>
            <a href="<?= APP_URL ?>/admin/patients.php" class="btn btn-outline-custom">Reset</a>
          </div>
        </div>
      </div>
    </form>
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-people me-2"></i>All Patients (<?= count($patients) ?>)</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Age/Gender</th><th>Blood Group</th><th>Phone</th><th>Verified</th><th>Registered</th></tr></thead>
            <tbody>
            <?php if ($patients): foreach ($patients as $i => $p): ?>
              <tr>
                <td style="color:var(--text-muted)"><?= $i+1 ?></td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div style="width:34px;height:34px;border-radius:50%;background:var(--gradient-success);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0">
                      <?= strtoupper(substr($p['full_name'],0,1)) ?>
                    </div>
                    <span style="font-weight:500"><?= htmlspecialchars($p['full_name']) ?></span>
                  </div>
                </td>
                <td style="font-size:13px"><?= htmlspecialchars($p['email']) ?></td>
                <td><?= $p['age'] ? $p['age'].'y' : '—' ?> / <?= $p['gender'] ? ucfirst($p['gender']) : '—' ?></td>
                <td><?= htmlspecialchars($p['blood_group'] ?: '—') ?></td>
                <td><?= htmlspecialchars($p['phone'] ?: '—') ?></td>
                <td>
                  <?php if ($p['is_verified']): ?>
                    <span class="badge-status badge-confirmed">✓ Verified</span>
                  <?php else: ?>
                    <span class="badge-status badge-pending">⏳ Pending</span>
                  <?php endif; ?>
                </td>
                <td style="font-size:12px;color:var(--text-muted)"><?= formatDate($p['registered_at']) ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="8" class="text-center py-5" style="color:var(--text-muted)">No patients found.</td></tr>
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
