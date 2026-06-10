<?php
// ============================================================
// Ambula Health — Admin: Blocked Dates Overview
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo = db();
$blocked = $pdo->query("
    SELECT bs.*, d.full_name, d.specialization
    FROM blocked_slots bs JOIN doctors d ON bs.doctor_id=d.id
    ORDER BY bs.blocked_date DESC LIMIT 200
")->fetchAll();

$pageTitle   = 'Blocked Dates';
$currentPage = 'Blocked Dates';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Blocked Dates</div>
  </div>
  <div class="page-content">
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-calendar-x me-2"></i>Doctor Blocked Dates / Leaves</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Doctor</th><th>Specialization</th><th>Blocked Date</th><th>Reason</th><th>Added On</th></tr></thead>
            <tbody>
            <?php if ($blocked): foreach ($blocked as $b): ?>
              <tr>
                <td>Dr. <?= htmlspecialchars($b['full_name']) ?></td>
                <td><?= htmlspecialchars($b['specialization']) ?></td>
                <td><strong><?= formatDate($b['blocked_date']) ?></strong></td>
                <td><?= htmlspecialchars($b['reason'] ?: '—') ?></td>
                <td style="font-size:12px;color:var(--text-muted)"><?= formatDate($b['created_at']) ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="5" class="text-center py-5" style="color:var(--text-muted)">No blocked dates recorded.</td></tr>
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
