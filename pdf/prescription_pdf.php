<?php
// ============================================================
// Ambula Health — Prescription PDF Generator
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth_guard.php';

startSecureSession();

if (!isLoggedIn()) {
    die('Unauthorized. Please log in.');
}

$apptId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$apptId) {
    die('Missing appointment ID.');
}

try {
    $pdo = db();
    $userId = currentUserId();
    $role = currentRole();

    // Fetch appointment and prescription details
    $stmt = $pdo->prepare("
        SELECT a.id, a.booking_id, a.status,
               p.full_name AS patient_name, p.age, p.gender, p.blood_group,
               p.phone AS patient_phone, p.user_id AS patient_user_id,
               d.full_name AS doctor_name, d.specialization, d.phone AS doctor_phone,
               d.user_id AS doctor_user_id,
               s.slot_date, s.slot_time,
               pr.diagnosis, pr.medicines, pr.notes, pr.follow_up_date, pr.created_at AS rx_created_at
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN doctors d ON a.doctor_id = d.id
        JOIN slots s ON a.slot_id = s.id
        JOIN prescriptions pr ON pr.appointment_id = a.id
        WHERE a.id = ?
    ");
    $stmt->execute([$apptId]);
    $data = $stmt->fetch();

    if (!$data) {
        die('Prescription not found or appointment is not completed.');
    }

    // Permission check
    $allowed = false;
    if (in_array($role, ['admin', 'counter'], true)) {
        $allowed = true;
    } elseif ($role === 'doctor' && $data['doctor_user_id'] == $userId) {
        $allowed = true;
    } elseif ($role === 'patient' && $data['patient_user_id'] == $userId) {
        $allowed = true;
    }

    if (!$allowed) {
        die('Access denied. You do not have permission to view this prescription.');
    }

    $medicines = json_decode($data['medicines'], true) ?: [];

    // HTML Content for the Prescription
    $html = '
    <div style="font-family: sans-serif; color: #333;">
        <!-- Header / Clinic Letterhead -->
        <table width="100%" style="border-bottom: 2px solid #3b82f6; padding-bottom: 10px; margin-bottom: 20px;">
            <tr>
                <td>
                    <span style="font-size: 26px; font-weight: bold; color: #1e3a8a;">🏥 AMBULA HEALTH</span><br>
                    <span style="font-size: 12px; color: #666;">Modern Doctor Appointment & Health Record System</span>
                </td>
                <td align="right" style="font-size: 13px; line-height: 1.4;">
                    <strong style="color: #1e3a8a;">Dr. ' . htmlspecialchars($data['doctor_name']) . '</strong><br>
                    <span style="color: #555;">' . htmlspecialchars($data['specialization']) . '</span><br>
                    <span style="color: #777;">Ph: ' . htmlspecialchars($data['doctor_phone'] ?: '—') . '</span>
                </td>
            </tr>
        </table>

        <!-- Appointment Info / Ticket Details -->
        <table width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; padding: 12px; margin-bottom: 20px; font-size: 13px;">
            <tr>
                <td width="50%">
                    <strong style="color: #475569;">PATIENT DETAILS</strong><br>
                    Name: <strong>' . htmlspecialchars($data['patient_name']) . '</strong><br>
                    Age / Gender: ' . ($data['age'] ? $data['age'] . ' Yrs' : '—') . ' / ' . ($data['gender'] ? ucfirst($data['gender']) : '—') . '<br>
                    Blood Group: ' . htmlspecialchars($data['blood_group'] ?: '—') . '<br>
                    Contact: ' . htmlspecialchars($data['patient_phone'] ?: '—') . '
                </td>
                <td width="50%" align="right" valign="top">
                    <strong style="color: #475569;">VISIT DETAILS</strong><br>
                    Booking ID: <strong style="font-family: monospace; font-size: 14px; color: #2563eb;">' . htmlspecialchars($data['booking_id']) . '</strong><br>
                    Date: ' . formatDate($data['slot_date']) . ' (' . formatTime($data['slot_time']) . ')<br>
                    Prescribed On: ' . formatDate($data['rx_created_at']) . '
                </td>
            </tr>
        </table>

        <!-- Diagnosis Section -->
        <div style="margin-bottom: 25px;">
            <h4 style="color: #1e3a8a; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; margin-bottom: 8px;">DIAGNOSIS</h4>
            <div style="font-size: 14px; line-height: 1.5; background: #fafafa; padding: 10px; border-left: 3px solid #3b82f6;">
                ' . nl2br(htmlspecialchars($data['diagnosis'])) . '
            </div>
        </div>

        <!-- Rx / Medicines Section -->
        <div style="margin-bottom: 25px;">
            <h4 style="color: #1e3a8a; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; margin-bottom: 8px;">Rx (PRESCRIBED MEDICINES)</h4>
            <table width="100%" style="border-collapse: collapse; font-size: 13px;">
                <thead>
                    <tr style="background-color: #f1f5f9;">
                        <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: left;">Medicine Name</th>
                        <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: center; width: 100px;">Dosage</th>
                        <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: center; width: 100px;">Duration</th>
                        <th style="border: 1px solid #cbd5e1; padding: 8px; text-align: left;">Instructions</th>
                    </tr>
                </thead>
                <tbody>';
                if ($medicines) {
                    foreach ($medicines as $med) {
                        $html .= '
                        <tr>
                            <td style="border: 1px solid #cbd5e1; padding: 8px; font-weight: bold;">' . htmlspecialchars($med['name']) . '</td>
                            <td style="border: 1px solid #cbd5e1; padding: 8px; text-align: center;">' . htmlspecialchars($med['dosage'] ?: '—') . '</td>
                            <td style="border: 1px solid #cbd5e1; padding: 8px; text-align: center;">' . htmlspecialchars($med['duration'] ?: '—') . '</td>
                            <td style="border: 1px solid #cbd5e1; padding: 8px; color: #555;">' . htmlspecialchars($med['instruction'] ?: '—') . '</td>
                        </tr>';
                    }
                } else {
                    $html .= '<tr><td colspan="4" style="border: 1px solid #cbd5e1; padding: 12px; text-align: center; color: #666;">No medicines prescribed.</td></tr>';
                }
                $html .= '
                </tbody>
            </table>
        </div>';

        // Notes / Additional instructions
        if ($data['notes']) {
            $html .= '
            <div style="margin-bottom: 25px;">
                <h4 style="color: #1e3a8a; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; margin-bottom: 8px;">INSTRUCTIONS / NOTES</h4>
                <div style="font-size: 13px; line-height: 1.5; color: #444;">
                    ' . nl2br(htmlspecialchars($data['notes'])) . '
                </div>
            </div>';
        }

        // Follow up date
        if ($data['follow_up_date']) {
            $html .= '
            <div style="margin-bottom: 30px; background-color: #fef9c3; border: 1px solid #fef08a; padding: 10px; font-size: 13px; color: #854d0e;">
                📅 <strong>Follow-up date:</strong> Please consult again on or after <strong>' . formatDate($data['follow_up_date']) . '</strong>.
            </div>';
        }

        // Footer Signoff
        $html .= '
        <br><br>
        <table width="100%" style="margin-top: 50px;">
            <tr>
                <td>
                    <span style="font-size: 11px; color: #999;">Generated by Ambula Health on ' . date('d M Y, h:i A') . '</span>
                </td>
                <td align="right" valign="bottom" style="font-size: 13px;">
                    <div style="border-top: 1px solid #94a3b8; width: 200px; text-align: center; padding-top: 5px;">
                        <strong>Dr. ' . htmlspecialchars($data['doctor_name']) . '</strong><br>
                        <span style="font-size: 11px; color: #666;">Authorized Signature</span>
                    </div>
                </td>
            </tr>
        </table>
    </div>';

    // Try creating PDF using mpdf, fall back to print-friendly HTML page if vendor autoload/mpdf is missing.
    $vendorPath = __DIR__ . '/../vendor/autoload.php';
    if (file_exists($vendorPath)) {
        require_once $vendorPath;
        if (class_exists('\Mpdf\Mpdf')) {
            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'margin_left' => 15,
                'margin_right' => 15,
                'margin_top' => 15,
                'margin_bottom' => 15,
            ]);
            $mpdf->SetTitle('Prescription - ' . $data['booking_id']);
            $mpdf->WriteHTML($html);
            $mpdf->Output('Prescription_' . $data['booking_id'] . '.pdf', \Mpdf\Output\Destination::INLINE);
            exit;
        }
    }

    // Fallback Page: Styled Print Layout
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Prescription - <?= htmlspecialchars($data['booking_id']) ?></title>
        <style>
            body { background: #f1f5f9; padding: 20px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
            .paper { background: #fff; max-width: 800px; margin: 0 auto; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); border-radius: 8px; padding: 40px; }
            @media print {
                body { background: none; padding: 0; }
                .paper { box-shadow: none; border-radius: 0; padding: 0; }
                .no-print { display: none; }
            }
        </style>
    </head>
    <body>
        <div class="no-print" style="max-width: 800px; margin: 0 auto 15px; text-align: right;">
            <button onclick="window.print()" style="padding: 10px 20px; background: #2563eb; color: white; border: none; border-radius: 5px; font-weight: bold; cursor: pointer;">🖨️ Print Prescription</button>
        </div>
        <div class="paper">
            <?= $html ?>
        </div>
        <script>
            // Auto trigger print for convenient workflow
            window.addEventListener('DOMContentLoaded', () => {
                // optional: window.print();
            });
        </script>
    </body>
    </html>
    <?php

} catch (Exception $e) {
    die('Error generating prescription PDF: ' . $e->getMessage());
}
