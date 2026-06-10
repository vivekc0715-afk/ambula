<?php
// ============================================================
// Ambula Health — Global Footer
// ============================================================
$appUrl = defined('APP_URL') ? APP_URL : 'http://localhost/ambula';
?>
  <!-- Bootstrap JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <!-- App JS -->
  <script src="<?= $appUrl ?>/assets/js/main.js" defer></script>
  <?php if (isset($extraJs)): ?>
    <?php foreach ((array)$extraJs as $js): ?>
      <script src="<?= $appUrl . '/' . $js ?>"></script>
    <?php endforeach; ?>
  <?php endif; ?>
</body>
</html>
