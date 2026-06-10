<?php
// ============================================================
// Ambula Health — API: Dispense Medicine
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

// Counter or Admin only
if (!in_array(currentRole(), ['counter', 'admin'], true)) {
    echo json_encode(['success' => false, 'message' => 'Access denied. Only medicine counter staff can dispense medicines.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$apptId = isset($data['appointment_id']) ? (int)$data['appointment_id'] : (isset($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : 0);

if (!$apptId) {
    echo json_encode(['success' => false, 'message' => 'Missing appointment ID.']);
    exit;
}

try {
    $pdo = db();
    $userId = currentUserId();
    $userEmail = $_SESSION['email'] ?? 'counter@ambula.local';

    // Verify appointment exists and is completed (meaning prescription has been generated)
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.status,
               (SELECT COUNT(*) FROM prescriptions p WHERE p.appointment_id = a.id) AS has_prescription
        FROM appointments a
        WHERE a.id = ?
    ");
    $stmt->execute([$apptId]);
    $appt = $stmt->fetch();

    if (!$appt) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found.']);
        exit;
    }

    if ($appt['status'] !== 'completed' || !$appt['has_prescription']) {
        echo json_encode(['success' => false, 'message' => 'Cannot dispense medicines for an incomplete appointment.']);
        exit;
    }

    // Check if already dispensed
    $dispCheck = $pdo->prepare("SELECT id FROM medicines_dispensed WHERE appointment_id = ?");
    $dispCheck->execute([$apptId]);
    if ($dispCheck->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Medicines have already been dispensed for this appointment.']);
        exit;
    }

    // Record dispensing
    $dispSt = $pdo->prepare("INSERT INTO medicines_dispensed (appointment_id, dispensed_by, dispensed_at) VALUES (?, ?, NOW())");
    $dispSt->execute([$apptId, $userEmail]);

    // Log audit
    auditLog($userId, "Dispensed medicines for appointment ID " . $appt['booking_id']);

    echo json_encode([
        'success' => true,
        'message' => 'Medicines marked as dispensed successfully!'
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
