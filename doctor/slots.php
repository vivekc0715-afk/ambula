<?php
// ============================================================
// Ambula Health — Doctor: Slot Management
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
$days   = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

// Save schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_schedule'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { setFlash('danger','Invalid request.'); redirect(APP_URL.'/doctor/slots.php'); }
    $pdo->prepare("DELETE FROM doctor_schedule WHERE doctor_id=?")->execute([$docId]);
    $days_on = $_POST['day_on'] ?? [];
    foreach ($days_on as $dow) {
        $dow = (int)$dow;
        $start = $_POST["start_$dow"] ?? '';
        $end   = $_POST["end_$dow"] ?? '';
        $dur   = (int)($_POST["dur_$dow"] ?? 15);
        if ($start && $end) {
            $pdo->prepare("INSERT INTO doctor_schedule (doctor_id,day_of_week,start_time,end_time,slot_duration) VALUES (?,?,?,?,?)")
                ->execute([$docId, $dow, $start, $end, $dur]);
        }
    }
    auditLog($userId, 'Updated schedule');
    redirectWithFlash(APP_URL . '/doctor/slots.php', 'success', 'Schedule saved.');
}

// Generate slots for next N days
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_slots'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) { setFlash('danger','Invalid request.'); redirect(APP_URL.'/doctor/slots.php'); }
    $schedules = $pdo->prepare("SELECT * FROM doctor_schedule WHERE doctor_id=? AND is_active=1");
    $schedules->execute([$docId]);
    $sched = $schedules->fetchAll();
    $blocked = $pdo->prepare("SELECT blocked_date FROM blocked_slots WHERE doctor_id=?");
    $blocked->execute([$docId]);
    $blockedDates = array_column($blocked->fetchAll(), 'blocked_date');

    $generated = 0;
    for ($d = 0; $d < DAYS_AHEAD_BOOKING; $d++) {
        $date    = date('Y-m-d', strtotime("+$d days"));
        $dow     = (int)date('w', strtotime($date));
        if (in_array($date, $blockedDates)) continue;
        foreach ($sched as $s) {
            if ((int)$s['day_of_week'] !== $dow) continue;
            $start   = strtotime($date . ' ' . $s['start_time']);
            $end     = strtotime($date . ' ' . $s['end_time']);
            $dur     = (int)$s['slot_duration'] * 60;
            for ($t = $start; $t < $end; $t += $dur) {
                $slotTime = date('H:i:s', $t);
                try {
                    $pdo->prepare("INSERT IGNORE INTO slots (doctor_id,slot_date,slot_time) VALUES (?,?,?)")
                        ->execute([$docId, $date, $slotTime]);
                    $generated++;
                } catch (PDOException) {}
            }
        }
    }
    redirectWithFlash(APP_URL . '/doctor/slots.php', 'success', "$generated slot(s) generated for next ".DAYS_AHEAD_BOOKING." days.");
}

// Toggle slot block
if (isset($_GET['toggle_slot']) && is_numeric($_GET['toggle_slot'])) {
    $slotId = (int)$_GET['toggle_slot'];
    $pdo->prepare("UPDATE slots SET is_blocked = 1-is_blocked WHERE id=? AND doctor_id=?")->execute([$slotId,$docId]);
    redirect(APP_URL . '/doctor/slots.php?date=' . ($_GET['date'] ?? date('Y-m-d')));
}

// Load schedule
$schedule = $pdo->prepare("SELECT * FROM doctor_schedule WHERE doctor_id=? ORDER BY day_of_week");
$schedule->execute([$docId]);
$schedRows = $schedule->fetchAll();
$schedMap  = [];
foreach ($schedRows as $row) $schedMap[$row['day_of_week']] = $row;

// Load slots for selected date
$selectedDate = $_GET['date'] ?? date('Y-m-d');
$slotsSt = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM appointments a WHERE a.slot_id=s.id AND a.status!='cancelled') AS booked FROM slots s WHERE s.doctor_id=? AND s.slot_date=? ORDER BY s.slot_time");
$slotsSt->execute([$docId, $selectedDate]);
$slots = $slotsSt->fetchAll();

$pageTitle   = 'Manage Slots';
$currentPage = 'Manage Slots';
include __DIR__ . '/../includes/header.php';
?>
<div class="app-layout">
<?php include __DIR__ . '/../includes/sidebar_doctor.php'; ?>
<div class="main-content">
  <div class="topbar">
    <button class="sidebar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <div class="topbar-title">Manage Slots</div>
  </div>
  <div class="page-content">
    <?php renderFlash(); ?>
    <div class="row g-3">
      <!-- Schedule Setup -->
      <div class="col-12 col-xl-6">
        <div class="card">
          <div class="card-header"><h5><i class="bi bi-clock me-2 text-primary"></i>Weekly Schedule</h5></div>
          <div class="card-body">
            <form method="POST" data-loading>
              <?php csrfField(); ?>
              <?php for ($i = 0; $i < 7; $i++): $s = $schedMap[$i] ?? null; ?>
              <div class="mb-3 p-3 rounded" style="background:rgba(255,255,255,.03);border:1px solid var(--border-color)">
                <div class="d-flex align-items-center gap-3 mb-2">
                  <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" name="day_on[]" value="<?= $i ?>" id="day<?= $i ?>"
                           <?= $s ? 'checked' : '' ?> onchange="toggleDay(<?= $i ?>)">
                    <label class="form-check-label" for="day<?= $i ?>" style="font-weight:600"><?= $days[$i] ?></label>
                  </div>
                </div>
                <div id="dayConfig<?= $i ?>" class="row g-2" <?= !$s ? 'style="display:none"' : '' ?>>
                  <div class="col-4"><label class="form-label" style="font-size:11px">Start</label>
                    <input type="time" name="start_<?= $i ?>" class="form-control form-control-sm" value="<?= $s['start_time'] ?? '09:00' ?>">
                  </div>
                  <div class="col-4"><label class="form-label" style="font-size:11px">End</label>
                    <input type="time" name="end_<?= $i ?>" class="form-control form-control-sm" value="<?= $s['end_time'] ?? '17:00' ?>">
                  </div>
                  <div class="col-4"><label class="form-label" style="font-size:11px">Slot (min)</label>
                    <select name="dur_<?= $i ?>" class="form-select form-select-sm">
                      <?php foreach ([10,15,20,30] as $m): ?>
                        <option value="<?= $m ?>" <?= ($s['slot_duration'] ?? 15)==$m?'selected':'' ?>><?= $m ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
              <?php endfor; ?>
              <div class="d-flex gap-2">
                <button type="submit" name="save_schedule" class="btn btn-primary-custom flex-fill">Save Schedule</button>
                <button type="submit" name="generate_slots" class="btn btn-success-custom flex-fill">Generate Slots (<?= DAYS_AHEAD_BOOKING ?>d)</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Slot Viewer -->
      <div class="col-12 col-xl-6">
        <div class="card">
          <div class="card-header">
            <h5><i class="bi bi-grid-3x3-gap me-2 text-success"></i>Slots for Date</h5>
            <form method="GET" class="d-flex gap-2">
              <input type="date" name="date" class="form-control form-control-sm" value="<?= $selectedDate ?>" style="width:160px">
              <button type="submit" class="btn btn-sm btn-outline-custom">View</button>
            </form>
          </div>
          <div class="card-body">
            <?php if ($slots): ?>
            <div class="slot-grid">
              <?php foreach ($slots as $slot): ?>
                <div class="d-flex flex-column align-items-center gap-1">
                  <div class="slot-btn <?= $slot['is_blocked'] ? 'booked' : ($slot['booked'] ? 'booked' : '') ?>" style="min-width:80px;text-align:center">
                    <?= formatTime($slot['slot_time']) ?>
                    <?php if ($slot['booked']): ?><br><small style="font-size:10px;opacity:.7">Booked</small><?php endif; ?>
                  </div>
                  <?php if (!$slot['booked']): ?>
                  <a href="?toggle_slot=<?= $slot['id'] ?>&date=<?= $selectedDate ?>" class="btn btn-sm btn-outline-custom" style="font-size:10px;padding:2px 8px">
                    <?= $slot['is_blocked'] ? 'Unblock' : 'Block' ?>
                  </a>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="mt-3" style="font-size:12px;color:var(--text-muted)">
              Total: <?= count($slots) ?> | Booked: <?= count(array_filter($slots, fn($s)=>$s['booked'])) ?> | Blocked: <?= count(array_filter($slots, fn($s)=>$s['is_blocked'])) ?>
            </div>
            <?php else: ?>
              <p class="text-center py-4" style="color:var(--text-muted)">No slots for this date. Set schedule and generate slots.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</div>
<script>
function toggleDay(i) {
  const cfg = document.getElementById('dayConfig' + i);
  const chk = document.getElementById('day' + i);
  cfg.style.display = chk.checked ? 'flex' : 'none';
}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
