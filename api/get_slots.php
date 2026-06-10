<?php
// ============================================================
// Ambula Health — API: Get Slots for Doctor & Date
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';

startSecureSession();

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$doctorId = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;
$date     = $_GET['date'] ?? '';

if (!$doctorId || !$date) {
    echo json_encode(['success' => false, 'message' => 'Missing doctor_id or date']);
    exit;
}

try {
    $pdo = db();
    
    // Fetch slots for this doctor on this date
    // If a slot is blocked, or there is an active appointment (not cancelled), mark booked = true
    $stmt = $pdo->prepare("
        SELECT 
            s.id, 
            s.slot_time, 
            (s.is_blocked = 1 OR EXISTS (
                SELECT 1 FROM appointments a 
                WHERE a.slot_id = s.id AND a.status != 'cancelled'
            )) AS booked
        FROM slots s
        WHERE s.doctor_id = ? AND s.slot_date = ?
        ORDER BY s.slot_time
    ");
    $stmt->execute([$doctorId, $date]);
    $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Cast booked to boolean
    foreach ($slots as &$slot) {
        $slot['booked'] = (bool)$slot['booked'];
    }

    echo json_encode([
        'success' => true,
        'slots' => $slots
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
