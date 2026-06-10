<?php
// ============================================================
// Ambula Health — Admin: Manage Doctors
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo = db();

// Toggle status
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $docId = (int)$_GET['toggle'];
    $pdo->prepare("UPDATE doctors SET status = IF(status='active','inactive','active') WHERE id=?")->execute([$docId]);
    auditLog(currentUserId(), "Toggled doctor status id=$docId");
    redirectWithFlash(APP_URL . '/admin/doctors.php', 'success', 'Doctor status updated.');
}

// Delete doctor
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $docId = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM doctors WHERE id=?")->execute([$docId]);
    auditLog(currentUserId(), "Deleted doctor id=$docId");
    redirectWithFlash(APP_URL . '/admin/doctors.php', 'success', 'Doctor removed.');
}

// Search / filter
$search = trim($_GET['q'] ?? '');
$spec   = trim($_GET['spec'] ?? '');

$sql    = "SELECT d.*, u.email FROM doctors d JOIN users u ON d.user_id=u.id WHERE 1=1";
$params = [];
if ($search) { $sql .= " AND (d.full_name LIKE ? OR u.email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($spec)   { $sql .= " AND d.specialization LIKE ?"; $params[] = "%$spec%"; }
$sql .= " ORDER BY d.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$doctors = $stmt->fetchAll();

$specs = $pdo->query("SELECT DISTINCT specialization FROM doctors ORDER BY specialization")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle   = 'Manage Doctors';
$currentPage = 'Doctors';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Doctors</div>
    <div class="topbar-actions">
      <a href="<?= APP_URL ?>/admin/doctor_form.php" class="btn btn-primary-custom">
        <i class="bi bi-plus-lg me-1"></i>Add Doctor
      </a>
    </div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Filters -->
    <form method="GET" class="card mb-4">
      <div class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-md-5">
            <label class="form-label">Search</label>
            <input type="text" name="q" class="form-control" placeholder="Name or email…" value="<?= htmlspecialchars($search) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Specialization</label>
            <select name="spec" class="form-select">
              <option value="">All Specializations</option>
              <?php foreach ($specs as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>" <?= $spec===$s?'selected':'' ?>><?= htmlspecialchars($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary-custom flex-fill">Filter</button>
            <a href="<?= APP_URL ?>/admin/doctors.php" class="btn btn-outline-custom">Reset</a>
          </div>
        </div>
      </div>
    </form>

    <div class="card">
      <div class="card-header">
        <h5><i class="bi bi-person-badge me-2"></i>All Doctors (<?= count($doctors) ?>)</h5>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr>
              <th>#</th><th>Doctor</th><th>Specialization</th><th>Location</th>
              <th>Phone</th><th>Email</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php if ($doctors): foreach ($doctors as $i => $d): ?>
              <tr>
                <td style="color:var(--text-muted)"><?= $i+1 ?></td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div style="width:36px;height:36px;border-radius:50%;background:var(--gradient-primary);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0">
                      <?= strtoupper(substr($d['full_name'],0,1)) ?>
                    </div>
                    <div>
                      <div style="font-weight:600">Dr. <?= htmlspecialchars($d['full_name']) ?></div>
                      <div style="font-size:11px;color:var(--text-muted)"><?= $d['experience_years'] ?> yrs exp</div>
                    </div>
                  </div>
                </td>
                <td><?= htmlspecialchars($d['specialization']) ?></td>
                <td><?= htmlspecialchars($d['location'] ?: '—') ?></td>
                <td><?= htmlspecialchars($d['phone'] ?: '—') ?></td>
                <td style="font-size:12px"><?= htmlspecialchars($d['email']) ?></td>
                <td><span class="badge-status badge-<?= $d['status'] ?>">● <?= ucfirst($d['status']) ?></span></td>
                <td>
                  <div class="d-flex gap-1">
                    <a href="<?= APP_URL ?>/admin/doctor_form.php?id=<?= $d['id'] ?>" class="btn btn-sm btn-outline-custom" title="Edit"><i class="bi bi-pencil"></i></a>
                    <a href="<?= APP_URL ?>/admin/doctors.php?toggle=<?= $d['id'] ?>" class="btn btn-sm btn-outline-custom" title="Toggle Status"><i class="bi bi-toggle-<?= $d['status']==='active'?'on text-success':'off' ?>"></i></a>
                    <a href="<?= APP_URL ?>/admin/doctors.php?delete=<?= $d['id'] ?>" class="btn btn-sm btn-outline-custom text-danger" data-confirm="Delete Dr. <?= htmlspecialchars($d['full_name']) ?>? This cannot be undone." title="Delete"><i class="bi bi-trash"></i></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="8" class="text-center py-5" style="color:var(--text-muted)">No doctors found. <a href="<?= APP_URL ?>/admin/doctor_form.php">Add one →</a></td></tr>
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
