<?php
// ============================================================
// Ambula Health — Doctor: Block Dates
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
$docId  = $doctor['id'];

// Add block
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['block_date'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { setFlash('danger','Invalid request.'); redirect(APP_URL.'/doctor/block_dates.php'); }
    $date   = trim($_POST['block_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    if ($date >= date('Y-m-d')) {
        try {
            $pdo->prepare("INSERT INTO blocked_slots (doctor_id,blocked_date,reason) VALUES (?,?,?)")->execute([$docId,$date,$reason]);
            // Also block all slots for that date
            $pdo->prepare("UPDATE slots SET is_blocked=1 WHERE doctor_id=? AND slot_date=?")->execute([$docId,$date]);
            setFlash('success', 'Date blocked: ' . formatDate($date));
        } catch (PDOException) { setFlash('warning','Date already blocked.'); }
    } else { setFlash('danger','Cannot block past dates.'); }
    redirect(APP_URL . '/doctor/block_dates.php');
}

// Remove block
if (isset($_GET['remove']) && is_numeric($_GET['remove'])) {
    $bId = (int)$_GET['remove'];
    $row = $pdo->prepare("SELECT blocked_date FROM blocked_slots WHERE id=? AND doctor_id=?");
    $row->execute([$bId, $docId]);
    $bl  = $row->fetch();
    if ($bl) {
        $pdo->prepare("DELETE FROM blocked_slots WHERE id=?")->execute([$bId]);
        $pdo->prepare("UPDATE slots SET is_blocked=0 WHERE doctor_id=? AND slot_date=?")->execute([$docId, $bl['blocked_date']]);
    }
    redirectWithFlash(APP_URL . '/doctor/block_dates.php', 'success', 'Block removed.');
}

$blocked = $pdo->prepare("SELECT * FROM blocked_slots WHERE doctor_id=? ORDER BY blocked_date DESC");
$blocked->execute([$docId]);
$blocked = $blocked->fetchAll();

$pageTitle   = 'Block Dates';
$currentPage = 'Block Dates';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Block Dates / Leave</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>
    <div class="row g-3">
      <div class="col-12 col-md-5">
        <div class="card">
          <div class="card-header"><h5><i class="bi bi-calendar-x me-2 text-danger"></i>Block a Date</h5></div>
          <div class="card-body">
            <form method="POST" data-loading>
              <?php csrfField(); ?>
              <div class="mb-3">
                <label class="form-label">Date to Block</label>
                <input type="date" name="block_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Reason (optional)</label>
                <input type="text" name="reason" class="form-control" placeholder="Leave, emergency, etc.">
              </div>
              <button type="submit" class="btn btn-danger w-100">
                <i class="bi bi-calendar-x me-2"></i>Block Date
              </button>
            </form>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-7">
        <div class="card">
          <div class="card-header"><h5><i class="bi bi-list-ul me-2"></i>Blocked Dates</h5></div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-dark-custom mb-0">
                <thead><tr><th>Date</th><th>Reason</th><th>Added</th><th></th></tr></thead>
                <tbody>
                <?php if ($blocked): foreach ($blocked as $b): ?>
                  <tr>
                    <td><strong><?= formatDate($b['blocked_date']) ?></strong>
                      <?php if ($b['blocked_date'] < date('Y-m-d')): ?><br><small style="color:var(--text-muted)">Past</small><?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($b['reason'] ?: '—') ?></td>
                    <td style="font-size:12px;color:var(--text-muted)"><?= formatDate($b['created_at']) ?></td>
                    <td>
                      <?php if ($b['blocked_date'] >= date('Y-m-d')): ?>
                        <a href="?remove=<?= $b['id'] ?>" class="btn btn-sm btn-outline-custom text-danger"
                           data-confirm="Remove block for <?= formatDate($b['blocked_date']) ?>?">
                          <i class="bi bi-x-lg"></i>
                        </a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; else: ?>
                  <tr><td colspan="4" class="text-center py-5" style="color:var(--text-muted)">No dates blocked.</td></tr>
                <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
