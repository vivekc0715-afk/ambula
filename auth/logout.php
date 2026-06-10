<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
startSecureSession();
$userId = currentUserId();
if ($userId) auditLog($userId, 'Logout');
session_destroy();
redirectWithFlash(APP_URL . '/auth/login.php', 'success', 'You have been logged out.');
