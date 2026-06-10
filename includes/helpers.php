<?php
// ============================================================
// Ambula Health — Helper Functions
// ============================================================
require_once __DIR__ . '/../config/config.php';

// ── Session ─────────────────────────────────────────────────
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => false,   // set TRUE on HTTPS
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function currentRole(): ?string {
    return $_SESSION['role'] ?? null;
}

function currentUserId(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// ── OTP ──────────────────────────────────────────────────────
function generateOTP(int $length = OTP_LENGTH): string {
    return str_pad((string)random_int(0, (int)str_repeat('9', $length)), $length, '0', STR_PAD_LEFT);
}

function storeOTP(int $userId, string $otp, string $purpose): void {
    $pdo     = db();
    $expires = date('Y-m-d H:i:s', strtotime('+' . OTP_EXPIRY_MINUTES . ' minutes'));
    // Invalidate previous
    $pdo->prepare("UPDATE otp_verification SET is_used=1 WHERE user_id=? AND purpose=? AND is_used=0")->execute([$userId, $purpose]);
    $pdo->prepare("INSERT INTO otp_verification (user_id,otp_code,expires_at,purpose,is_used) VALUES (?,?,?,?,0)")->execute([$userId, $otp, $expires, $purpose]);
}

function verifyOTP(int $userId, string $otp, string $purpose): bool {
    $pdo  = db();
    $stmt = $pdo->prepare("SELECT id FROM otp_verification WHERE user_id=? AND otp_code=? AND purpose=? AND is_used=0 AND expires_at > NOW()");
    $stmt->execute([$userId, $otp, $purpose]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare("UPDATE otp_verification SET is_used=1 WHERE id=?")->execute([$row['id']]);
        return true;
    }
    return false;
}

// ── Booking ID ───────────────────────────────────────────────
function generateBookingId(): string {
    return BOOKING_ID_PREFIX . strtoupper(bin2hex(random_bytes(4)));
}

// ── Password ─────────────────────────────────────────────────
function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function verifyPassword(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

function generateRandomPassword(int $length = 12): string {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789!@#$%';
    $pass  = '';
    for ($i = 0; $i < $length; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

// ── Flash Messages ───────────────────────────────────────────
function setFlash(string $type, string $message): void {
    startSecureSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash(): void {
    $flash = getFlash();
    if (!$flash) return;
    $icons = ['success' => '✅', 'danger' => '❌', 'warning' => '⚠️', 'info' => 'ℹ️'];
    $icon  = $icons[$flash['type']] ?? 'ℹ️';
    echo "<div class='alert alert-{$flash['type']} alert-dismissible fade show' role='alert'>
        {$icon} {$flash['message']}
        <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
    </div>";
}

// ── CSRF ─────────────────────────────────────────────────────
function csrfToken(): string {
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): void {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

// ── Sanitize ─────────────────────────────────────────────────
function sanitize(string $value): string {
    return htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
}

function sanitizeAll(array $data): array {
    return array_map('sanitize', $data);
}

// ── Audit Log ────────────────────────────────────────────────
function auditLog(int $userId, string $action): void {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        db()->prepare("INSERT INTO audit_log (user_id,action,ip_address,created_at) VALUES (?,?,?,NOW())")->execute([$userId, $action, $ip]);
    } catch (Throwable) {}
}

// ── Date / Time Helpers ──────────────────────────────────────
function formatDate(string $date): string {
    return date('d M Y', strtotime($date));
}

function formatTime(string $time): string {
    return date('h:i A', strtotime($time));
}

function formatDateTime(string $dt): string {
    return date('d M Y, h:i A', strtotime($dt));
}

// ── Redirect ─────────────────────────────────────────────────
function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function redirectWithFlash(string $url, string $type, string $message): void {
    setFlash($type, $message);
    redirect($url);
}

// ── Role-based dashboard URL ─────────────────────────────────
function dashboardUrl(string $role): string {
    return match($role) {
        'admin'   => APP_URL . '/admin/dashboard.php',
        'doctor'  => APP_URL . '/doctor/dashboard.php',
        'patient' => APP_URL . '/patient/dashboard.php',
        'counter' => APP_URL . '/counter/index.php',
        default   => APP_URL . '/auth/login.php',
    };
}

// ── Pagination ───────────────────────────────────────────────
function paginate(int $total, int $perPage, int $current): array {
    $pages = (int)ceil($total / $perPage);
    return ['total' => $total, 'perPage' => $perPage, 'current' => $current, 'pages' => $pages, 'offset' => ($current - 1) * $perPage];
}
