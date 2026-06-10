<?php
// ============================================================
// Ambula Health — Admin: Audit Log
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';
startSecureSession();
requireAdmin();

$pdo   = db();
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = 50;
$total = (int)$pdo->query("SELECT COUNT(*) FROM audit_log")->fetchColumn();
$pages = (int)ceil($total / $limit);
$off   = ($page - 1) * $limit;

$logs  = $pdo->prepare("SELECT al.*, u.email FROM audit_log al LEFT JOIN users u ON al.user_id=u.id ORDER BY al.created_at DESC LIMIT $limit OFFSET $off");
$logs->execute();
$logs = $logs->fetchAll();

$pageTitle   = 'Audit Log';
$currentPage = 'Audit Log';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_admin.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Audit Log</div>
    <div class="topbar-actions"><span style="font-size:13px;color:var(--text-muted)"><?= $total ?> total records</span></div>
  </div>
  <div class="page-content">
    <div class="card">
      <div class="card-header"><h5><i class="bi bi-journal-text me-2"></i>System Activity Log</h5></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-dark-custom mb-0">
            <thead><tr><th>Date & Time</th><th>User</th><th>Action</th><th>IP Address</th></tr></thead>
            <tbody>
            <?php if ($logs): foreach ($logs as $log): ?>
              <tr>
                <td style="white-space:nowrap;font-size:12px;color:var(--text-muted)"><?= formatDateTime($log['created_at']) ?></td>
                <td style="font-size:13px"><?= $log['email'] ? htmlspecialchars($log['email']) : '<em style="color:var(--text-muted)">System</em>' ?></td>
                <td><?= htmlspecialchars($log['action']) ?></td>
                <td style="font-size:12px;font-family:monospace;color:var(--text-muted)"><?= htmlspecialchars($log['ip_address']) ?></td>
              </tr>
            <?php endforeach; else: ?>
              <tr><td colspan="4" class="text-center py-5" style="color:var(--text-muted)">No audit records yet.</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php if ($pages > 1): ?>
      <div class="card-body d-flex justify-content-center gap-2">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <a href="?page=<?= $i ?>" class="btn btn-sm <?= $i===$page?'btn-primary-custom':'btn-outline-custom' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
