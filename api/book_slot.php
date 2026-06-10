<?php
// ============================================================
// Ambula Health — API: Book Slot (Transactional)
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

if (currentRole() !== 'patient') {
    echo json_encode(['success' => false, 'message' => 'Only patients can book appointments.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

// Get POST data (JSON or Form POST)
$data = json_decode(file_get_contents('php://input'), true);
$doctorId = isset($data['doctor_id']) ? (int)$data['doctor_id'] : (isset($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : 0);
$slotId   = isset($data['slot_id']) ? (int)$data['slot_id'] : (isset($_POST['slot_id']) ? (int)$_POST['slot_id'] : 0);
$date     = isset($data['date']) ? sanitize($data['date']) : (isset($_POST['date']) ? sanitize($_POST['date']) : '');

if (!$doctorId || !$slotId || !$date) {
    echo json_encode(['success' => false, 'message' => 'Missing required booking information.']);
    exit;
}

try {
    $pdo = db();
    $userId = currentUserId();
    
    // Fetch patient ID
    $patSt = $pdo->prepare("SELECT id FROM patients WHERE user_id = ?");
    $patSt->execute([$userId]);
    $patient = $patSt->fetch();
    if (!$patient) {
        echo json_encode(['success' => false, 'message' => 'Patient profile not found.']);
        exit;
    }
    $patientId = $patient['id'];

    // Start database transaction
    $pdo->beginTransaction();

    // 1. Lock and check if slot exists, belongs to doctor, is not blocked
    $slotSt = $pdo->prepare("SELECT id, slot_date, slot_time, is_blocked FROM slots WHERE id = ? AND doctor_id = ? AND slot_date = ? FOR UPDATE");
    $slotSt->execute([$slotId, $doctorId, $date]);
    $slot = $slotSt->fetch();

    if (!$slot) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Selected slot does not exist.']);
        exit;
    }

    if ($slot['is_blocked']) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Selected slot is blocked by the doctor.']);
        exit;
    }

    // 2. Lock and check if slot is already booked
    $apptCheck = $pdo->prepare("SELECT id FROM appointments WHERE slot_id = ? AND status != 'cancelled' FOR UPDATE");
    $apptCheck->execute([$slotId]);
    if ($apptCheck->fetch()) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'This slot has already been booked. Please choose another slot.']);
        exit;
    }

    // 3. Calculate queue number for the doctor on this date
    $queueSt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM appointments a 
        JOIN slots s ON a.slot_id = s.id 
        WHERE a.doctor_id = ? AND s.slot_date = ? AND a.status != 'cancelled'
    ");
    $queueSt->execute([$doctorId, $date]);
    $currentQueueCount = (int)$queueSt->fetchColumn();
    $newQueueNumber = $currentQueueCount + 1;

    // 4. Create appointment
    $bookingId = generateBookingId();
    $insertAppt = $pdo->prepare("
        INSERT INTO appointments (booking_id, patient_id, doctor_id, slot_id, queue_number, status)
        VALUES (?, ?, ?, ?, ?, 'confirmed')
    ");
    $insertAppt->execute([$bookingId, $patientId, $doctorId, $slotId, $newQueueNumber]);

    // 5. Commit transaction
    $pdo->commit();

    // Log audit
    auditLog($userId, "Booked appointment with ID $bookingId for doctor ID $doctorId (Queue: $newQueueNumber)");

    echo json_encode([
        'success' => true,
        'booking_id' => $bookingId,
        'queue_number' => $newQueueNumber,
        'message' => 'Appointment booked successfully!'
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Check for unique constraint violation as fallback
    if ($e->getCode() == '23000') {
        echo json_encode(['success' => false, 'message' => 'This slot was just booked by another patient. Please try again.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
