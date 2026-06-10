<?php
// ============================================================
// Ambula Health — Global HTML Header
// Usage: include at top of every page, set $pageTitle first
// ============================================================
$pageTitle = $pageTitle ?? 'Ambula Health';
$appUrl    = defined('APP_URL') ? APP_URL : 'http://localhost/ambula';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Ambula Health — Doctor Appointment & Health Record Management System">
  <title><?= htmlspecialchars($pageTitle) ?> — Ambula Health</title>

  <!-- Bootstrap 5 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <!-- Custom Theme -->
  <link rel="stylesheet" href="<?= $appUrl ?>/assets/css/style.css">

  <script>window.APP_URL = '<?= $appUrl ?>';</script>
</head>
<body>
