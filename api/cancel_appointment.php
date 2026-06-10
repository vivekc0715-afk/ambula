<?php
// ============================================================
// Ambula Health — API: Cancel Appointment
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
    $role = currentRole();

    // Fetch details of the appointment
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.patient_id, a.doctor_id, a.status,
               p.user_id AS patient_user_id,
               d.user_id AS doctor_user_id
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN doctors d ON a.doctor_id = d.id
        WHERE a.id = ?
    ");
    $stmt->execute([$apptId]);
    $appt = $stmt->fetch();

    if (!$appt) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found.']);
        exit;
    }

    if ($appt['status'] === 'cancelled') {
        echo json_encode(['success' => false, 'message' => 'Appointment is already cancelled.']);
        exit;
    }

    if ($appt['status'] === 'completed') {
        echo json_encode(['success' => false, 'message' => 'Completed appointments cannot be cancelled.']);
        exit;
    }

    // Permission check:
    // Admin can cancel anything.
    // Doctor can cancel only their own.
    // Patient can cancel only their own.
    $canCancel = false;
    if ($role === 'admin') {
        $canCancel = true;
    } elseif ($role === 'doctor' && $appt['doctor_user_id'] == $userId) {
        $canCancel = true;
    } elseif ($role === 'patient' && $appt['patient_user_id'] == $userId) {
        $canCancel = true;
    }

    if (!$canCancel) {
        echo json_encode(['success' => false, 'message' => 'You do not have permission to cancel this appointment.']);
        exit;
    }

    // Cancel appointment
    $cancelSt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
    $cancelSt->execute([$apptId]);

    // Log audit
    auditLog($userId, "Cancelled appointment with ID " . $appt['booking_id']);

    echo json_encode([
        'success' => true,
        'message' => 'Appointment cancelled successfully.'
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
