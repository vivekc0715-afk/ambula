<?php
// ============================================================
// Ambula Health — Patient: Search Doctors
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requirePatient();

$pdo = db();
$search = trim($_GET['q'] ?? '');
$specialization = trim($_GET['spec'] ?? '');
$location = trim($_GET['loc'] ?? '');

// Fetch unique specializations and locations for filter dropdowns
$specsSt = $pdo->query("SELECT DISTINCT specialization FROM doctors WHERE status='active' AND specialization != '' ORDER BY specialization");
$specializations = $specsSt->fetchAll(PDO::FETCH_COLUMN);

$locsSt = $pdo->query("SELECT DISTINCT location FROM doctors WHERE status='active' AND location != '' ORDER BY location");
$locations = $locsSt->fetchAll(PDO::FETCH_COLUMN);

// Build search query
$sql = "SELECT d.*, u.email FROM doctors d JOIN users u ON d.user_id = u.id WHERE d.status = 'active'";
$params = [];

if ($search) {
    $sql .= " AND (d.full_name LIKE ? OR d.bio LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($specialization) {
    $sql .= " AND d.specialization = ?";
    $params[] = $specialization;
}
if ($location) {
    $sql .= " AND d.location = ?";
    $params[] = $location;
}

$sql .= " ORDER BY d.full_name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$doctors = $stmt->fetchAll();

$pageTitle   = 'Find a Doctor';
$currentPage = 'Find a Doctor';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_patient.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Find a Doctor</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>

    <!-- Search Form -->
    <div class="card mb-4 fade-in-up">
      <div class="card-body">
        <form method="GET" class="row g-3">
          <div class="col-12 col-md-5">
            <label class="form-label" style="font-weight:600">Search Doctor Name or Keyword</label>
            <div class="input-group">
              <span class="input-group-text bg-dark-custom border-secondary text-muted"><i class="bi bi-search"></i></span>
              <input type="text" name="q" class="form-control" placeholder="Search by name, bio..." value="<?= htmlspecialchars($search) ?>">
            </div>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label" style="font-weight:600">Specialization</label>
            <select name="spec" class="form-select">
              <option value="">All Specializations</option>
              <?php foreach ($specializations as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>" <?= $specialization===$s?'selected':'' ?>><?= htmlspecialchars($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-2">
            <label class="form-label" style="font-weight:600">Location</label>
            <select name="loc" class="form-select">
              <option value="">All Locations</option>
              <?php foreach ($locations as $l): ?>
                <option value="<?= htmlspecialchars($l) ?>" <?= $location===$l?'selected':'' ?>><?= htmlspecialchars($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-2 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary-custom flex-fill w-100">Search</button>
            <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-outline-custom" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
          </div>
        </form>
      </div>
    </div>

    <!-- Doctor Listings -->
    <h5 class="mb-3 text-muted">Results (<?= count($doctors) ?>)</h5>
    <div class="row g-3">
      <?php if ($doctors): foreach ($doctors as $d): ?>
        <div class="col-12 col-lg-6 fade-in-up">
          <div class="card h-100">
            <div class="card-body d-flex flex-column flex-sm-row gap-3">
              <div class="text-center">
                <?php if ($d['photo']): ?>
                  <img src="<?= APP_URL . '/' . htmlspecialchars($d['photo']) ?>" alt="Doctor Photo" class="rounded-circle img-thumbnail bg-dark-custom" style="width:100px;height:100px;object-fit:cover;border-color:var(--border-color)">
                <?php else: ?>
                  <div class="rounded-circle d-flex align-items-center justify-content-center bg-dark-custom text-primary" style="width:100px;height:100px;font-size:48px;border:1px solid var(--border-color)">
                    👨‍⚕️
                  </div>
                <?php endif; ?>
                <div class="mt-2 text-warning" style="font-size:13px">
                  <i class="bi bi-star-fill"></i> 4.8 <span class="text-muted">(120+)</span>
                </div>
              </div>
              <div class="flex-fill d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start mb-1">
                  <div>
                    <h5 class="card-title mb-0" style="font-weight:700">Dr. <?= htmlspecialchars($d['full_name']) ?></h5>
                    <span class="badge bg-primary-custom mt-1"><?= htmlspecialchars($d['specialization']) ?></span>
                  </div>
                  <div class="text-end">
                    <span style="font-size:11px;color:var(--text-muted);display:block">FEE</span>
                    <span style="font-weight:700;color:#10b981;font-size:16px">₹<?= number_format($d['consultation_fee'], 2) ?></span>
                  </div>
                </div>
                <div style="font-size:13px;color:var(--text-muted);margin:8px 0" class="line-clamp-2">
                  <?= htmlspecialchars($d['bio'] ?: 'No bio available.') ?>
                </div>
                <div class="mt-auto pt-2 border-top border-secondary d-flex justify-content-between align-items-center flex-wrap gap-2">
                  <div style="font-size:12px;color:var(--text-muted)">
                    <span class="me-3"><i class="bi bi-briefcase me-1"></i><?= (int)$d['experience_years'] ?> Yrs Exp</span>
                    <span><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($d['location'] ?: 'Not Specified') ?></span>
                  </div>
                  <a href="<?= APP_URL ?>/patient/doctor_profile.php?id=<?= $d['id'] ?>" class="btn btn-sm btn-outline-custom">
                    View Profile & Book <i class="bi bi-chevron-right ms-1"></i>
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; else: ?>
        <div class="col-12 text-center py-5 fade-in-up">
          <div class="card py-5" style="border-style:dashed">
            <div class="card-body">
              <div style="font-size:48px;margin-bottom:12px">🔍</div>
              <h5 class="card-title text-muted">No Doctors Found</h5>
              <p class="card-text text-muted">Try adjusting your filters or search keywords.</p>
              <a href="<?= APP_URL ?>/patient/search_doctors.php" class="btn btn-primary-custom">Clear All Filters</a>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
