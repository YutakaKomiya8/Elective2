<?php
// App shell. Pages set $PAGE_TITLE + $PAGE_KEY and echo their body into $CONTENT
// via ob_start()/ob_get_clean(), then include this file.
$PAGE_TITLE = $PAGE_TITLE ?? brand_name();
$PAGE_KEY   = $PAGE_KEY   ?? 'dashboard';
$CONTENT    = $CONTENT    ?? '';
$flash      = read_flash();
$popbox     = read_popbox();
$theme      = (string)(get_setting('theme')   ?: 'light');
$density    = (string)(get_setting('density') ?: 'comfortable');
$auto_min   = (int)(get_setting('auto_logout_min') ?: 0);
$confirm_us = (string)(get_setting('confirm_unsaved') ?: '1');
?>
<!doctype html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($PAGE_TITLE) ?> · <?= e(brand_name()) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="app-body density-<?= e($density) ?><?= is_impersonating() ? ' is-impersonating' : '' ?>" data-auto-logout-min="<?= (int)$auto_min ?>" data-confirm-unsaved="<?= e($confirm_us) ?>">
<?php if (is_impersonating()): $me = current_user(); $imp = impersonator_user(); ?>
<div class="impersonation-banner" role="status">
  <div class="impersonation-text">
    <span class="impersonation-eye">👁</span>
    Impersonating <strong><?= e(trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? ''))) ?></strong>
    (<?= e(role_label($me['user_type'] ?? '')) ?>)
    — original admin: <?= e(trim(($imp['first_name'] ?? '') . ' ' . ($imp['last_name'] ?? ''))) ?>
  </div>
  <form method="POST" action="index.php?page=stop_impersonate" class="impersonation-stop">
    <?= csrf_field() ?>
    <button type="submit" class="btn-outline">Stop impersonating</button>
  </form>
</div>
<?php endif; ?>
  <div class="app-shell">
    <?php require __DIR__ . '/partials/sidebar.php'; ?>
    <div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>
    <div class="app-main">
      <?php require __DIR__ . '/partials/nav_header.php'; ?>
      <main class="app-content">
        <?= $CONTENT ?>
      </main>
    </div>
  </div>

  <?php require __DIR__ . '/partials/toast.php'; ?>

  <!-- Global confirm modal (used by logout, delete buttons, etc.) -->
  <?php require __DIR__ . '/partials/confirm_modal.php'; ?>

  <!-- Hidden logout form — submitted by the sidebar Logout button after confirm -->
  <form id="form-logout" method="POST" action="index.php?page=logout" style="display:none">
    <?= csrf_field() ?>
  </form>

  <?php if ($popbox): ?>
  <div class="modal fade" id="popboxModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content popbox">
        <div class="modal-body text-center">
          <div class="popbox-icon">✓</div>
          <p class="popbox-text"><?= e($popbox) ?></p>
          <button type="button" class="btn blue" data-dismiss="modal">OK</button>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
  <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
  <script src="assets/js/app.js"></script>
  <?php if ($popbox): ?>
  <script>$(function(){ $('#popboxModal').modal('show'); });</script>
  <?php endif; ?>
</body>
</html>
