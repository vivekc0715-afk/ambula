<?php
// ============================================================
// Ambula Health System — Application Configuration
// ============================================================

define('APP_NAME',    'Ambula Health');
define('APP_URL',     'http://localhost/ambula');
define('APP_VERSION', '1.0.0');

// Database
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ambula_health');

// Session
define('SESSION_LIFETIME', 7200); // 2 hours

// OTP Settings
define('OTP_EXPIRY_MINUTES', 10);
define('OTP_LENGTH', 6);

// Email (SMTP — configure before go-live)
define('MAIL_HOST',       'smtp.gmail.com');
define('MAIL_PORT',       587);
define('MAIL_USERNAME',   'superhumanthunder@gmail.com');
define('MAIL_PASSWORD',   'qjya hwio xytm yyby');
define('MAIL_FROM_EMAIL', 'superhumanthunder@gmail.com');
define('MAIL_FROM_NAME',  'Ambula Health');
define('MAIL_USE_SMTP',   true); // Set TRUE when SMTP is configured; FALSE logs OTPs to file


// Booking
define('BOOKING_ID_PREFIX', 'AMB');
define('SLOT_DURATION_MINS', 15);
define('DAYS_AHEAD_BOOKING', 7);

// Paths
define('ROOT_PATH',   dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/assets/uploads/');
define('LOG_PATH',    ROOT_PATH . '/logs/');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);
