<?php
// ============================================================
// Ambula Health — One-Time Database Installer
// Access: http://localhost/ambula/setup/install.php
// ============================================================
$configPath = __DIR__ . '/../config/config.php';
require_once $configPath;

// Safety lock
$lockFile = __DIR__ . '/install.lock';
if (file_exists($lockFile)) {
    die('<h2 style="font-family:sans-serif;color:#059669">✅ Already installed. Delete <code>setup/install.lock</code> to re-run.</h2>');
}

// Connect without DB name to create it
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    die('<h2 style="color:red">DB Connection Error: ' . $e->getMessage() . '</h2>');
}

$errors   = [];
$messages = [];

function run(PDO $pdo, string $sql, array &$errors, array &$messages): void {
    try {
        $pdo->exec($sql);
        $messages[] = '✅ ' . substr(trim($sql), 0, 80) . '...';
    } catch (PDOException $e) {
        $errors[] = '❌ ' . $e->getMessage() . ' | SQL: ' . substr($sql, 0, 100);
    }
}

// ── Create Database ──────────────────────────────────────────
run($pdo, "CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci", $errors, $messages);
$pdo->exec("USE `" . DB_NAME . "`");

// ── Tables ───────────────────────────────────────────────────
$tables = [

"CREATE TABLE IF NOT EXISTS `users` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `email`        VARCHAR(180) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role`         ENUM('admin','doctor','patient','counter') NOT NULL DEFAULT 'patient',
  `is_verified`  TINYINT(1) NOT NULL DEFAULT 0,
  `first_login`  TINYINT(1) NOT NULL DEFAULT 1,
  `is_active`    TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `doctors` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`         INT UNSIGNED NOT NULL UNIQUE,
  `full_name`       VARCHAR(120) NOT NULL,
  `specialization`  VARCHAR(100) NOT NULL,
  `location`        VARCHAR(150) NOT NULL DEFAULT '',
  `phone`           VARCHAR(20)  NOT NULL DEFAULT '',
  `bio`             TEXT,
  `photo`           VARCHAR(255) DEFAULT NULL,
  `experience_years` TINYINT UNSIGNED DEFAULT 0,
  `consultation_fee` DECIMAL(8,2) DEFAULT 0.00,
  `status`          ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_by`      INT UNSIGNED NOT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_doctor_user`   FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_doctor_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `patients` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`             INT UNSIGNED NOT NULL UNIQUE,
  `full_name`           VARCHAR(120) NOT NULL,
  `age`                 TINYINT UNSIGNED DEFAULT NULL,
  `gender`              ENUM('male','female','other') DEFAULT NULL,
  `phone`               VARCHAR(20) DEFAULT NULL,
  `blood_group`         VARCHAR(5) DEFAULT NULL,
  `medical_conditions`  TEXT DEFAULT NULL,
  `current_medications` TEXT DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_patient_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `doctor_schedule` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `doctor_id`       INT UNSIGNED NOT NULL,
  `day_of_week`     TINYINT UNSIGNED NOT NULL COMMENT '0=Sun,1=Mon,...,6=Sat',
  `start_time`      TIME NOT NULL,
  `end_time`        TIME NOT NULL,
  `slot_duration`   TINYINT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'minutes',
  `is_active`       TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY `uq_doctor_day` (`doctor_id`,`day_of_week`),
  CONSTRAINT `fk_schedule_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `slots` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `doctor_id`   INT UNSIGNED NOT NULL,
  `slot_date`   DATE NOT NULL,
  `slot_time`   TIME NOT NULL,
  `is_blocked`  TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_slot` (`doctor_id`,`slot_date`,`slot_time`),
  CONSTRAINT `fk_slot_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `blocked_slots` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `doctor_id`     INT UNSIGNED NOT NULL,
  `blocked_date`  DATE NOT NULL,
  `reason`        VARCHAR(255) DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_blocked` (`doctor_id`,`blocked_date`),
  CONSTRAINT `fk_blocked_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `appointments` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id`    VARCHAR(20) NOT NULL UNIQUE,
  `patient_id`    INT UNSIGNED NOT NULL,
  `doctor_id`     INT UNSIGNED NOT NULL,
  `slot_id`       INT UNSIGNED NOT NULL UNIQUE COMMENT 'UNIQUE prevents double-booking',
  `queue_number`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `status`        ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'confirmed',
  `notes`         TEXT DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_appt_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients`(`id`),
  CONSTRAINT `fk_appt_doctor`  FOREIGN KEY (`doctor_id`)  REFERENCES `doctors`(`id`),
  CONSTRAINT `fk_appt_slot`    FOREIGN KEY (`slot_id`)    REFERENCES `slots`(`id`)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `prescriptions` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `appointment_id` INT UNSIGNED NOT NULL UNIQUE,
  `diagnosis`      TEXT NOT NULL,
  `medicines`      TEXT NOT NULL COMMENT 'JSON array of medicine objects',
  `notes`          TEXT DEFAULT NULL,
  `follow_up_date` DATE DEFAULT NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_presc_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `medicines_dispensed` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `appointment_id` INT UNSIGNED NOT NULL,
  `dispensed_by`   VARCHAR(120) NOT NULL,
  `dispensed_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_dispensed_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `otp_verification` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT UNSIGNED NOT NULL,
  `otp_code`   VARCHAR(10) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `purpose`    ENUM('registration','first_login','password_reset') NOT NULL,
  `is_used`    TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS `audit_log` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `action`     VARCHAR(500) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_user` (`user_id`),
  INDEX `idx_audit_date` (`created_at`)
) ENGINE=InnoDB",

];

foreach ($tables as $sql) {
    run($pdo, $sql, $errors, $messages);
}

// ── Seed Admin User ──────────────────────────────────────────
$adminEmail = 'admin@ambula.local';
$adminPass  = password_hash('Admin@1234', PASSWORD_BCRYPT, ['cost' => 12]);

$existing = $pdo->prepare("SELECT id FROM users WHERE email=?");
$existing->execute([$adminEmail]);
if (!$existing->fetch()) {
    $pdo->prepare("INSERT INTO users (email,password_hash,role,is_verified,first_login) VALUES (?,?,'admin',1,0)")->execute([$adminEmail, $adminPass]);
    $messages[] = '✅ Admin seeded: admin@ambula.local / Admin@1234';
} else {
    $messages[] = 'ℹ️ Admin already exists.';
}

// ── Seed Medicine Counter user ────────────────────────────────
$counterEmail = 'counter@ambula.local';
$counterPass  = password_hash('Counter@1234', PASSWORD_BCRYPT, ['cost' => 12]);
$existingC    = $pdo->prepare("SELECT id FROM users WHERE email=?");
$existingC->execute([$counterEmail]);
if (!$existingC->fetch()) {
    $pdo->prepare("INSERT INTO users (email,password_hash,role,is_verified,first_login) VALUES (?,?,'counter',1,0)")->execute([$counterEmail, $counterPass]);
    $messages[] = '✅ Counter seeded: counter@ambula.local / Counter@1234';
}

// ── Write lock ───────────────────────────────────────────────
if (empty($errors)) {
    file_put_contents($lockFile, date('Y-m-d H:i:s'));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Ambula Install</title>
<style>
  body{font-family:'Segoe UI',sans-serif;background:#0f172a;color:#e2e8f0;display:flex;justify-content:center;padding:40px}
  .box{max-width:700px;width:100%}
  h1{color:#38bdf8;font-size:28px;margin-bottom:8px}
  p.sub{color:#94a3b8;margin-bottom:24px}
  .msg{font-size:13px;margin:4px 0;padding:6px 10px;border-radius:6px;background:#1e293b}
  .err{border-left:3px solid #ef4444}
  .ok{border-left:3px solid #10b981}
  .creds{background:#0f4c32;border:1px solid #10b981;border-radius:12px;padding:20px;margin:24px 0}
  .creds h3{color:#10b981;margin:0 0 12px}
  .cred-row{display:flex;gap:12px;margin:6px 0;font-size:14px}
  .cred-label{color:#94a3b8;width:120px}
  .cred-value{color:#f0fdf4;font-weight:600;font-family:monospace}
  a.btn{display:inline-block;margin-top:20px;padding:12px 28px;background:linear-gradient(135deg,#1a56db,#6366f1);color:#fff;text-decoration:none;border-radius:8px;font-weight:600}
  .warn{background:#431407;border:1px solid #ea580c;border-radius:8px;padding:12px;margin-top:16px;font-size:13px;color:#fed7aa}
</style>
</head>
<body>
<div class="box">
  <h1>🏥 Ambula Health — Database Setup</h1>
  <p class="sub">One-time installation complete</p>

  <?php foreach ($messages as $m): ?>
    <div class="msg ok"><?= htmlspecialchars($m) ?></div>
  <?php endforeach; ?>
  <?php foreach ($errors as $e): ?>
    <div class="msg err"><?= htmlspecialchars($e) ?></div>
  <?php endforeach; ?>

  <?php if (empty($errors)): ?>
  <div class="creds">
    <h3>🔐 Default Credentials</h3>
    <div class="cred-row"><span class="cred-label">Admin Email</span><span class="cred-value">admin@ambula.local</span></div>
    <div class="cred-row"><span class="cred-label">Admin Pass</span><span class="cred-value">Admin@1234</span></div>
    <div class="cred-row"><span class="cred-label">Counter Email</span><span class="cred-value">counter@ambula.local</span></div>
    <div class="cred-row"><span class="cred-label">Counter Pass</span><span class="cred-value">Counter@1234</span></div>
  </div>
  <div class="warn">⚠️ Change all default passwords immediately after first login. This installer is now locked.</div>
  <a class="btn" href="<?= APP_URL ?>/auth/login.php">→ Go to Login</a>
  <?php endif; ?>
</div>
</body>
</html>
