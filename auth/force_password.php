<?php
// Blocking page shown when the current user's password must be changed.
// Posts action=change_password back to pages/user_account.php which clears the flag.

$u = current_user();
$PAGE_TITLE = 'Change Password';
ob_start(); ?>
<div class="auth-card" style="max-width: 440px;">
  <div class="auth-brand">
    <div class="auth-brand-mark auth-brand-mark-logo">
      <?php if (stripos(brand_name(), 'yubee') !== false): ?>
        <img src="assets/img/yubee-logo.svg" alt="" width="56" height="56">
      <?php else: ?>
        <?= e(strtoupper(substr(brand_short(), 0, 1))) ?>
      <?php endif; ?>
    </div>
    <h1 class="auth-title">Set a new password<br><span>Required before continuing</span></h1>
  </div>

  <?php if ($f = read_flash()): ?>
    <div class="auth-error" style="background: <?= $f['level']==='ok' ? '#E6F6EE' : '#FDECEC' ?>; color: <?= $f['level']==='ok' ? '#1E874B' : '#991b1b' ?>; border-color: transparent;">
      <?= e($f['text']) ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="index.php?page=user_account" class="auth-form" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="change_password">
    <p class="muted" style="margin:0 0 var(--sp-4);">
      Hi <strong><?= e($u['first_name'] ?? '') ?></strong>, an administrator reset your account. Pick a new password (min 6 characters) to continue.
    </p>
    <label class="field">
      <span class="field-label">New password</span>
      <input type="password" name="new_password" minlength="6" required autofocus>
    </label>
    <label class="field">
      <span class="field-label">Confirm new password</span>
      <input type="password" name="confirm_password" minlength="6" required>
    </label>
    <button type="submit" class="btn blue btn-block">Save &amp; Continue</button>
  </form>

  <p class="auth-footer">
    <a href="index.php?page=logout" class="auth-forgot">Log out instead</a>
  </p>
</div>
<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../partials/auth_shell.php';
