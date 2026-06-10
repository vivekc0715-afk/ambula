<?php
// ============================================================
// Ambula Health — API: Queue Status for Appointment
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';

startSecureSession();

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please log in.']);
    exit;
}

$apptId = isset($_GET['appointment_id']) ? (int)$_GET['appointment_id'] : 0;

if (!$apptId) {
    echo json_encode(['success' => false, 'message' => 'Missing appointment ID.']);
    exit;
}

try {
    $pdo = db();

    // Fetch this appointment's queue info
    $stmt = $pdo->prepare("
        SELECT a.queue_number, a.doctor_id, s.slot_date, a.status
        FROM appointments a
        JOIN slots s ON a.slot_id = s.id
        WHERE a.id = ?
    ");
    $stmt->execute([$apptId]);
    $appt = $stmt->fetch();

    if (!$appt) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found.']);
        exit;
    }

    // Count how many confirmed appointments are ahead of this one today
    $aheadSt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM appointments a
        JOIN slots s ON a.slot_id = s.id
        WHERE a.doctor_id = ? 
          AND s.slot_date = ? 
          AND a.status = 'confirmed' 
          AND a.queue_number < ?
    ");
    $aheadSt->execute([$appt['doctor_id'], $appt['slot_date'], $appt['queue_number']]);
    $patientsAhead = (int)$aheadSt->fetchColumn();

    echo json_encode([
        'success' => true,
        'queue_number' => (int)$appt['queue_number'],
        'patients_ahead' => $patientsAhead,
        'status' => $appt['status']
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
