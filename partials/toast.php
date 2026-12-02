<?php if (!empty($flash)): ?>
<div class="toast-host">
  <div class="toast-card toast-<?= e($flash['level']) ?>" role="status">
    <span class="toast-icon"><?= $flash['level'] === 'ok' ? '✓' : '!' ?></span>
    <span class="toast-text"><?= e($flash['text']) ?></span>
  </div>
</div>
<?php endif; ?>
