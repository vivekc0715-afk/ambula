<?php
// ============================================================
// Ambula Health — Auth Guard (role-based access control)
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/db.php';

function requireLogin(): void {
    startSecureSession();
    if (!isLoggedIn()) {
        redirectWithFlash(APP_URL . '/auth/login.php', 'warning', 'Please log in to continue.');
    }
}

function requireRole(string ...$roles): void {
    requireLogin();
    if (!in_array(currentRole(), $roles, true)) {
        redirectWithFlash(APP_URL . '/auth/login.php', 'danger', 'Access denied. You do not have permission to view this page.');
    }
}

function requireAdmin(): void   { requireRole('admin'); }
function requireDoctor(): void  { requireRole('doctor'); }
function requirePatient(): void { requireRole('patient'); }
function requireCounter(): void { requireRole('counter', 'admin'); }

// Redirect already-logged-in users away from login/register
function requireGuest(): void {
    startSecureSession();
    if (isLoggedIn()) {
        redirect(dashboardUrl(currentRole()));
    }
}
